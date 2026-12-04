<?php
/** Keep managed editorial pages small; preserve legacy and widget dependencies. */
defined( 'ABSPATH' ) || exit;

function vr_lightweight_page() {
	return (bool) vr_meta() && ! is_active_sidebar( 'footerfull' );
}
add_action( 'wp_enqueue_scripts', function () {
	if ( vr_lightweight_page() ) {
		// Plugins can still request jQuery through their own dependency lists.
		remove_action( 'wp_enqueue_scripts', 'understrap_scripts' );
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
	}
}, 1 );
add_action( 'wp_enqueue_scripts', function () {
	$light = vr_lightweight_page();
	foreach ( array( 'vietride-icons', 'custom-styles' ) as $handle ) { wp_dequeue_style( $handle ); }
	foreach ( array( 'vietride-ui', 'lozad', 'scrollreveal' ) as $handle ) { wp_dequeue_script( $handle ); }
	if ( $light ) {
		foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'global-styles' ) as $handle ) { wp_dequeue_style( $handle ); }
		$file = 'css/vietride-visitor.min.css';
		$path = get_theme_file_path( $file );
		// The small compressed homepage stylesheet can arrive with the HTML.
		$css = is_front_page() && is_readable( $path ) ? file_get_contents( $path ) : '';
		if ( $css ) {
			$base = trailingslashit( esc_url_raw( get_theme_file_uri() ) );
			wp_register_style( 'vr-design', false );
			wp_enqueue_style( 'vr-design' );
			wp_add_inline_style( 'vr-design', str_replace( 'url("../', 'url("' . $base, $css ) );
		} else {
			wp_enqueue_style( 'vr-design', get_theme_file_uri( $file ), array(), filemtime( $path ) );
		}
	} else {
		$files = array(
			'vr-icons' => 'fonts/remix/remixicon.css',
			'vr-solar' => 'css/vietride-solar.min.css',
			'vr-reference' => 'css/vietride-reference.min.css',
			'vr-design' => 'css/vietride.min.css',
		);
		foreach ( $files as $id => $file ) {
			wp_enqueue_style( $id, get_theme_file_uri( $file ), array( 'understrap-styles' ), filemtime( get_theme_file_path( $file ) ) );
		}
	}
	wp_enqueue_script( 'vr-navigation', get_theme_file_uri( 'js/vietride.min.js' ), array(), filemtime( get_theme_file_path( 'js/vietride.min.js' ) ), true );
	if ( vr_meta() ) {
		if ( ! $light ) {
			$file = 'css/vietride-lenis.min.css';
			wp_enqueue_style( 'vr-lenis', get_theme_file_uri( $file ), array(), filemtime( get_theme_file_path( $file ) ) );
		}
		wp_enqueue_script( 'vr-lenis', get_theme_file_uri( 'js/vendor/lenis.min.js' ), array(), filemtime( get_theme_file_path( 'js/vendor/lenis.min.js' ) ), true );
		wp_enqueue_script( 'vr-motion', get_theme_file_uri( 'js/vietride-motion.min.js' ), array( 'vr-lenis' ), filemtime( get_theme_file_path( 'js/vietride-motion.min.js' ) ), true );
	}
	foreach ( array( 'vr-navigation', 'vr-lenis', 'vr-motion' ) as $handle ) {
		wp_script_add_data( $handle, 'strategy', 'defer' );
	}
}, 100 );

add_filter( 'wp_preload_resources', function ( $resources ) {
	if ( vr_lightweight_page() ) {
		$fonts = is_front_page() ? array( 'montserrat' ) : array( 'montserrat', 'inter' );
		foreach ( $fonts as $family ) {
			$font = array( 'href' => get_theme_file_uri( "fonts/vietride/{$family}-latin.woff2" ), 'as' => 'font', 'type' => 'font/woff2', 'crossorigin' => 'anonymous' );
			$resources[] = $font;
		}
	}
	return $resources;
} );

/** Discover the decorative hero image before parsing the body, without embedding it in HTML. */
add_action( 'wp_head', function () {
 if ( ! is_front_page() || ! vr_lightweight_page() ) { return; }
 $entry = vr_image_manifest()['img/saigon-streets.jpg'] ?? array();
 $variants = array_values( array_filter( $entry['avif_variants'] ?? array(), static function ( $image ) { return $image['width'] <= 640; } ) );
 if ( ! $variants ) { return; }
 $srcset = implode( ', ', array_map( static function ( $image ) { return get_theme_file_uri( $image['file'] ) . ' ' . $image['width'] . 'w'; }, $variants ) );
 echo '<link rel="preload" as="image" type="image/avif" fetchpriority="high" href="' . esc_url( get_theme_file_uri( $variants[0]['file'] ) ) . '" imagesrcset="' . esc_attr( $srcset ) . '" imagesizes="(max-width: 520px) 480px, 640px">' . "\n";
}, 2 );
