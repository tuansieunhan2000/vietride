<?php defined('ABSPATH') || exit;
$bikes=vr_data('bikes');
$preview=!vr_route();
$heading=($args['heading'] ?? '')==='h2'?'h2':'h3';
$availability_order = array('available' => 0, 'on_request' => 1, 'unavailable' => 2);
$featured_order = array_flip(array('honda-air-blade', 'piaggio-vespa-lx125', 'honda-wave-alpha'));
$monthly_rate = static function ($bike) {
	foreach (array('price_monthly' => 1, 'price_weekly' => 30 / 7, 'price_daily' => 30) as $field => $multiplier) {
		$rate = $bike[$field] ?? '';
		if (is_numeric($rate)) { return (float) $rate * $multiplier; }
	}
	return -1;
};
usort($bikes, static function ($a, $b) use ($availability_order, $featured_order, $monthly_rate) {
	$availability_a = $availability_order[$a['availability'] ?? 'on_request'] ?? 1;
	$availability_b = $availability_order[$b['availability'] ?? 'on_request'] ?? 1;
	return ($availability_a <=> $availability_b)
		?: ($monthly_rate($b) <=> $monthly_rate($a))
		?: (($featured_order[$a['slug']] ?? 99) <=> ($featured_order[$b['slug']] ?? 99));
});
?>
<div data-fleet<?php if ($preview) echo ' class="vr-preview"'; ?>>
<div class="vr-filterbar"><div class="vr-filters" role="group" aria-label="Filter motorbikes" hidden>
<?php foreach(array('all'=>'All') + vr_fleet_filters() as $filter=>$label): ?><button type="button" data-filter="<?php echo esc_attr($filter); ?>" aria-pressed="<?php echo $filter==='all'?'true':'false'; ?>"><?php echo esc_html($label); ?></button><?php endforeach; ?></div>
<div class="vr-fleet-status"><output aria-live="polite"><?php if ($preview && count($bikes) > 3) echo 'Showing 3 of '; echo count($bikes); ?> bikes</output>
<?php if ($preview) : ?>
<div class="vr-shelf-controls" hidden>
	<button type="button" aria-label="Previous bikes" aria-controls="vr-home-fleet-results" data-shelf-prev><?php vr_icon('arrow-left-s'); ?></button>
	<button type="button" aria-label="Next bikes" aria-controls="vr-home-fleet-results" data-shelf-next><?php vr_icon('arrow-right-s'); ?></button>
</div>
<?php endif; ?>
</div></div>
<div class="vr-bikes"<?php if ($preview) echo ' id="vr-home-fleet-results" role="region" aria-label="Motorbike results" tabindex="0" data-lenis-prevent-horizontal'; ?>><?php foreach($bikes as $i=>$bike): $name=$bike['brand'].' '.$bike['name']; $url=vr_url('motorbikes/'.$bike['slug'].'/'); $cover=vr_fleet_cover($bike['thumb']); ?>
<?php if ($preview && $i === 3) echo '<template data-fleet-extra>'; ?>
<article class="vr-bike" data-tags="<?php echo esc_attr(implode(' ',vr_bike_tags($bike))); ?>">
<div class="vr-bike-media">
	<a href="<?php echo $url; ?>"><?php echo vr_image_html($cover,$name.' rental bike in Ho Chi Minh City',array('width'=>600,'height'=>600,'loading'=>!$preview && $i===0?'eager':'lazy','sizes'=>vr_fleet_image_sizes($cover, $preview))); ?></a>
</div>
<div class="vr-bike-info">
	<div class="vr-bike-meta">
		<p class="vr-availability" data-availability="<?php echo esc_attr($bike['availability'] ?? 'on_request'); ?>"><?php echo esc_html(vr_availability($bike)); ?></p>
		<p class="vr-meta"><?php echo esc_html($bike['engine'].' · '.$bike['type']); ?></p>
	</div>
	<<?php echo $heading; ?>><a href="<?php echo $url; ?>"><?php echo esc_html($name); ?></a></<?php echo $heading; ?>>
	<p class="vr-bike-description"><?php echo esc_html(rtrim(vr_use($bike), '.')); ?>.</p>
	<?php get_template_part('template-parts/vietride/rates', null, array('bike'=>$bike, 'compact'=>true)); ?>
	<a class="vr-link vr-bike-link" href="<?php echo $url; ?>" aria-label="<?php echo esc_attr('View bike: '.$name); ?>">View bike <?php vr_icon('arrow-right'); ?></a>
</div>
</article><?php endforeach; if ($preview && count($bikes) > 3) echo '</template>'; ?></div></div>
