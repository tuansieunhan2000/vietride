import { spawnSync } from 'node:child_process';
import { existsSync, readdirSync, realpathSync } from 'node:fs';
import { homedir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import browserSync from 'browser-sync';

const root = fileURLToPath(new URL('..', import.meta.url));
const localTheme = process.env.VIETRIDE_LOCAL_THEME ?? path.join(
  homedir(), 'Local Sites', 'tuantran', 'app', 'public', 'wp-content', 'themes', 'vietride',
);
const localSite = process.env.VIETRIDE_LOCAL_URL ?? 'http://tuantran.local';

if (!existsSync(path.join(localTheme, 'style.css'))) {
  console.error(`Không tìm thấy theme VietRide trong Local tại ${localTheme}`);
  process.exit(1);
}

const themeFolders = [
  'assets', 'css', 'fonts', 'global-templates', 'img', 'inc', 'js', 'languages',
  'loop-templates', 'page-templates', 'sidebar-templates', 'template-parts', 'woocommerce',
];
const cssInputs = [
  'src/sass/custom-style.scss',
  'src/sass/_vietride-fonts.scss',
  'css/vietride-base.css',
  'css/vietride-reference.css',
  'css/vietride-nojs.css',
  'css/vietride-solar.css',
  'css/vietride-lenis.css',
  'fonts/remix/vietride-icons.css',
  'fonts/remix/vietride-icons.woff2',
];
const jsInputs = ['js/vietride.js', 'js/vietride-motion.js'];

function run(command, args) {
  const result = spawnSync(command, args, { cwd: root, stdio: 'inherit' });
  if (result.error) throw result.error;
  if (result.status !== 0) throw new Error(`${command} kết thúc với mã ${result.status}`);
}

function updateTheme({ css = false, js = false } = {}) {
  if (css || js) {
    const buildArgs = ['scripts/build-vietride-assets.mjs'];
    if (css !== js) buildArgs.push(css ? '--css' : '--js');
    run(process.execPath, buildArgs);
  }

  if (realpathSync(localTheme) !== realpathSync(root)) {
    const phpFiles = readdirSync(root).filter((file) => file.endsWith('.php'));
    run('rsync', [
      '-ac', ...phpFiles, 'style.css', 'screenshot.png', ...themeFolders, `${localTheme}/`,
    ]);
  }
}

updateTheme({ css: true, js: true });

const preview = browserSync.create();
preview.init({
  proxy: localSite,
  listen: '127.0.0.1',
  host: '127.0.0.1',
  open: false,
  ui: false,
  notify: false,
  ghostMode: false,
}, (error) => {
  if (error) {
    console.error(error.message);
    process.exitCode = 1;
    return;
  }

  const watchedFiles = [
    '*.php', 'style.css', 'screenshot.png', ...cssInputs, ...jsInputs,
    ...themeFolders.filter((folder) => !['css', 'fonts', 'js'].includes(folder)),
    'js/vietride-admin.js', 'css/vietride-admin.css',
  ];
  const changed = new Set();
  let debounce;
  const watcher = preview.watch(watchedFiles, { cwd: root, ignoreInitial: true });
  watcher.on('ready', () => console.log('Đang theo dõi các thay đổi của theme.'));
  watcher.on('all', (event, file) => {
    if (event !== 'add' && event !== 'change') return;
    changed.add(file);
    clearTimeout(debounce);
    debounce = setTimeout(() => {
      const css = cssInputs.some((input) => changed.has(input));
      const js = jsInputs.some((input) => changed.has(input));
      changed.clear();
      try {
        updateTheme({ css, js });
        preview.reload();
        console.log('Đã đồng bộ theme với Local.');
      } catch (buildError) {
        console.error(buildError.message);
      }
    }, 150);
  });
  watcher.on('error', (watchError) => console.error(watchError.message));
});
