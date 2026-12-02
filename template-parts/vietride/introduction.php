<section class="header__container" aria-labelledby="vr-hero-title">
  <div class="vr-hero-backdrop" aria-hidden="true">
    <?php echo vr_image_html('img/saigon-streets.jpg', '', array('width'=>1000, 'height'=>633, 'sizes'=>'(max-width: 520px) 480px, 640px', 'max_width'=>640, 'fetchpriority'=>'high', 'inline_avif_media'=>'(max-width: 799px)')); ?>
  </div>
  <div class="vr-wrap vr-hero-inner">
    <div class="header__content">
      <h1 id="vr-hero-title"><?php
        $parts = explode(' in ', vr_meta()['title'], 2);
        echo esc_html($parts[0]);
        if (isset($parts[1])) {
            echo ' <em>in ' . esc_html($parts[1]) . '</em>';
        }
      ?></h1>
      <p>Whether you’re exploring Saigon for a few days or settling in for the long haul, we’d love to get you on the road. Our <a href="<?php echo vr_url('motorbikes/'); ?>">well-maintained scooters</a> offer genuine value for money, giving you a reliable, comfortable ride without the guesswork. Drop by our An Khanh (Thao Dien) shop anytime for friendly, attentive service that makes renting feel effortless.</p>
    </div>
    <div class="header__image">
      <div class="vr-hero-disc" aria-hidden="true"></div>
      <div class="vr-hero-bike">
        <?php get_template_part('template-parts/vietride/hero-carousel'); ?>
      </div>
    </div>
  </div>
</section>
