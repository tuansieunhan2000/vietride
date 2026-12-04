<?php
defined('ABSPATH') || exit;

$featured_images = array(
    'kymco-hermosa-fi-50cc' => 'kymco-hermosa',
    'honda-air-blade-g4-125cc' => 'honda-air-blade',
    'honda-sh' => 'honda-sh',
    'yadea-voltguard' => 'yadea-voltguard',
    'piaggio-vespa-lx125' => 'vespa-lx125',
);
$catalog = array_column(vr_data('bikes'), null, 'slug');
$featured_images = array_intersect_key($featured_images, $catalog);
$total = count($featured_images);
if ($total < 2) {
    echo vr_image_html('img/Vietride1.webp', 'VietRide scooter rental fleet in Ho Chi Minh City', array('width'=>1493, 'height'=>1054, 'fetchpriority'=>'high', 'sizes'=>vr_hero_sizes(), 'max_width'=>1440, 'class'=>'vr-hero-fallback'));
    return;
}
$sizes = '(min-width: 1280px) 403px, (min-width: 800px) 32vw, (min-width: 660px) 369px, calc((100vw - 3.1rem) * .62)';
$side_sizes = '(min-width: 1280px) 254px, (min-width: 800px) 20vw, (min-width: 660px) 233px, calc((100vw - 3.1rem) * .39)';
$index = 0;
?>
<div class="vr-hero-carousel" data-hero-carousel data-hero-sizes="<?php echo esc_attr($sizes); ?>" role="group" aria-roledescription="carousel" aria-label="Featured motorbikes">
  <div class="vr-hero-stage" data-hero-stage>
    <?php foreach ($featured_images as $slug => $file) :
        $bike = $catalog[$slug];
        $name = $bike['brand'].' '.$bike['name'];
        $image = 'img/hero/'.$file.'.webp';
        $photo = vr_image_data($image, array('width'=>400, 'max_width'=>640, 'sizes'=>$sizes));
        $position = $index > $total / 2 ? $index - $total : $index;
        $index++;
        $visible = abs($position) <= 1;
        $src = $visible ? 'src' : 'data-src';
        $srcset = $visible ? 'srcset' : 'data-srcset';
        $avif = array_filter(vr_image_manifest()[$image]['avif_variants'] ?? array(), static function ($variant) { return $variant['width'] <= 640; });
        $avif_srcset = implode(', ', array_map(static function ($variant) { return get_theme_file_uri($variant['file']) . ' ' . $variant['width'] . 'w'; }, $avif));
    ?>
      <a class="vr-hero-slide" data-hero-slide data-position="<?php echo esc_attr($position); ?>" data-bike-name="<?php echo esc_attr($name); ?>" href="<?php echo vr_url('motorbikes/'.$slug.'/'); ?>" aria-label="<?php echo esc_attr('View '.$name); ?>" <?php if (!$visible) echo 'inert'; ?> >
        <picture><?php if ($avif_srcset) : ?><source type="image/avif" <?php echo $srcset; ?>="<?php echo esc_attr($avif_srcset); ?>" sizes="<?php echo esc_attr($position === 0 ? $sizes : $side_sizes); ?>"><?php endif; ?>
        <img alt="" width="800" height="896" decoding="async" draggable="false" <?php echo $position === 0 ? 'fetchpriority="high"' : 'loading="lazy" fetchpriority="low"'; ?> <?php echo $src; ?>="<?php echo esc_url($photo['src']); ?>" <?php if (!empty($photo['srcset'])) : echo $srcset; ?>="<?php echo esc_attr($photo['srcset']); ?>" sizes="<?php echo esc_attr($position === 0 ? $sizes : $side_sizes); ?>"<?php endif; ?>>
        </picture>
      </a>
    <?php endforeach; ?>
  </div>
  <div class="vr-hero-controls" hidden>
    <button type="button" data-hero-prev aria-label="Previous motorbike"><?php vr_icon('arrow-left-s'); ?></button>
    <output data-hero-bike-name aria-live="polite"></output>
    <button type="button" data-hero-next aria-label="Next motorbike"><?php vr_icon('arrow-right-s'); ?></button>
  </div>
</div>
