// Run with: npm exec --package=sharp-cli -- node scripts/optimize-vietride-delivery.mjs
// Adds smaller AVIF sources to the existing manifest, retaining all WebP fallbacks.
import fs from 'node:fs';
import path from 'node:path';
import { createHash } from 'node:crypto';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
const root = fileURLToPath(new URL('..', import.meta.url));
const executable = process.env.PATH.split(path.delimiter).map(dir => path.join(dir, 'sharp')).find(file => fs.existsSync(file));
if (!executable) throw Error('Run through npm exec --package=sharp-cli.');
const sharp = createRequire(fs.realpathSync(executable))('sharp');
const manifestFile = path.join(root, 'img/responsive/manifest.json');
const manifest = JSON.parse(fs.readFileSync(manifestFile));
const optimized = new Map();
let before = 0, after = 0;
for (const [key, entry] of Object.entries(manifest.images)) {
  if (!(key.startsWith('img/hero/') || key.startsWith('img/fleet/featured-') || ['img/vietride-story.webp', 'img/mekong-delta.jpg', 'img/Vietride2.webp'].includes(key))) continue;
  if (optimized.has(entry.source)) { entry.avif_variants = optimized.get(entry.source); continue; }
  const source = fs.readFileSync(path.join(root, entry.source));
  const options = { quality: 50, effort: 5, chromaSubsampling: '4:4:4' };
  const hash = createHash('sha256').update(source).update(JSON.stringify(options) + JSON.stringify(sharp.versions)).digest('hex').slice(0, 12);
  const stem = path.basename(entry.source, path.extname(entry.source)).toLowerCase().replace(/[^a-z0-9-]+/g, '-');
  const widths = [...new Set([...entry.variants.map(image => image.width), ...(entry.source === 'img/vietride-story.webp' ? [640, 768] : [])])].sort((a,b)=>a-b);
  const variants = [];
  for (const width of widths) {
    const file = `img/responsive/${stem}-${hash}-${width}.avif`;
    const target = path.join(root, file);
    if (!fs.existsSync(target)) await sharp(source).resize({ width, withoutEnlargement: true }).avif(options).toFile(target);
    const metadata = await sharp(target).metadata();
    if (metadata.width !== width || metadata.height !== Math.round(entry.height * width / entry.width)) throw Error('Unexpected dimensions: ' + file);
    const bytes = fs.statSync(target).size;
    variants.push({ file, width, height: metadata.height, bytes });
    const fallback = entry.variants.find(image => image.width === width);
    if (fallback) { before += fallback.bytes; after += bytes; }
  }
  entry.avif_variants = variants;
  optimized.set(entry.source, variants);
}
fs.writeFileSync(manifestFile, JSON.stringify(manifest, null, 2) + '\n');
console.log(JSON.stringify({ sources: optimized.size, comparableWebpBytes: before, avifBytes: after, savingsPercent: Math.round((1-after/before)*100) }));
