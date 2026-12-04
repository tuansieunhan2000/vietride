<?php
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_menu_page( 'VietRide Bikes', 'VietRide Bikes', 'manage_options', 'vietride-bikes', 'vr_fb_admin', 'dashicons-car', 25 );
} );

add_action( 'admin_init', function () {
	if ( is_admin() && current_user_can( 'manage_options' ) && ( $_GET['page'] ?? '' ) === 'vietride-bikes' && $_SERVER['REQUEST_METHOD'] === 'POST' ) {
		check_admin_referer( 'vr_firebase_admin' );
		$state = vr_fb_admin_post();
		if ( $state['saved_bike'] ) {
			$slug = $state['saved_bike']['slug'];
			if ( $state['filter_slug'] ) {
				wp_safe_redirect( add_query_arg( 'filters_saved', '1', vr_fb_admin_url() ) . '#vr-bike-row-' . rawurlencode( $slug ) );
			} else {
				$url = add_query_arg( array( 'saved' => '1', 'bike' => $slug ), vr_fb_admin_url() );
				wp_safe_redirect( $url . '#vr-bike-editor' );
			}
			exit;
		}
		$GLOBALS['vr_fb_admin_result'] = $state;
	}
} );

add_action( 'wp_ajax_vr_firebase_admin', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to manage bikes.' ), 403 );
	}
	if ( $_SERVER['REQUEST_METHOD'] !== 'POST' || ! check_ajax_referer( 'vr_firebase_admin', '_wpnonce', false ) ) {
		wp_send_json_error( array( 'message' => 'Your session has expired. Reload this page and try again.' ), 403 );
	}

	$state = vr_fb_admin_post();
	if ( $state['error'] ) {
		$data = array( 'message' => $state['error']->get_error_message(), 'uploaded_photo' => $state['uploaded_photo'] );
		$code = $state['error']->get_error_code();
		if ( $code === 'stale_bike' ) {
			$bikes = vr_fb_list();
			if ( ! is_wp_error( $bikes ) && $state['filter_slug'] ) {
				foreach ( $bikes as $bike ) {
					if ( $bike['slug'] !== $state['filter_slug'] ) { continue; }
					$data['bike'] = $bike;
					$data['row'] = vr_fb_admin_row_html( $bike );
					$data['message'] = 'This bike changed while you were editing. Select its filters again.';
					break;
				}
			} elseif ( ! is_wp_error( $bikes ) ) {
				ob_start();
				vr_fb_admin_inventory( $bikes );
				$data['inventory'] = ob_get_clean();
				$data['message'] = 'This bike changed after you opened it. Copy any unsaved changes, then close and reopen the bike from the refreshed fleet.';
			}
		}
		wp_send_json_error( $data, in_array( $code, array( 'slug_exists', 'stale_bike' ), true ) ? 409 : 400 );
	}

	$data = array( 'message' => $state['notice'] );
	if ( $state['saved_bike'] ) {
		$data['row'] = vr_fb_admin_row_html( $state['saved_bike'] );
		$data['bike'] = $state['saved_bike'];
	} else {
		ob_start();
		vr_fb_admin_inventory( vr_fb_ready() ? vr_fb_list() : null );
		$data['inventory'] = ob_get_clean();
		ob_start();
		vr_fb_admin_tools();
		$data['tools'] = ob_get_clean();
	}
	wp_send_json_success( $data );
} );

function vr_fb_admin_url() {
	return admin_url( 'admin.php?page=vietride-bikes' );
}
function vr_fb_admin_row_html( $bike ) {
	ob_start();
	vr_fb_admin_bike_row( $bike );
	return ob_get_clean();
}

function vr_fb_admin_post() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$error = null;
	$notice = '';
	$edit = sanitize_title( wp_unslash( $_GET['bike'] ?? '' ) );
	$posted_bike = null;
	$saved_bike = null;
	$uploaded_photo = '';
	$filter_slug = '';
	if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
		$action = sanitize_key( wp_unslash( $_POST['vr_action'] ?? '' ) );
		if ( ! in_array( $action, array( 'settings', 'save', 'filters', 'sync', 'seed', 'delete' ), true ) ) {
			$error = new WP_Error( 'action', 'Unknown fleet action.' );
		}
		if ( $action === 'settings' ) {
			$project = sanitize_text_field( wp_unslash( $_POST['project'] ?? '' ) );
			$bucket = sanitize_text_field( wp_unslash( $_POST['bucket'] ?? '' ) );
			$file = trim( wp_unslash( $_POST['credentials'] ?? '' ) );
			if ( ! preg_match( '/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/', $project ) || ( $bucket !== '' && ! preg_match( '/^[a-z0-9][a-z0-9.-]+$/', $bucket ) ) ) {
				$error = new WP_Error( 'config', 'Enter a valid Project ID and bucket name, without gs:// or https://.' );
			} else {
				update_option( 'vr_firebase', array( 'project' => $project, 'bucket' => $bucket, 'credentials' => $file ), false );
				$notice = 'Connection settings saved.';
			}
		}
		if ( $action === 'save' ) {
			$bike = array();
			foreach ( array( 'slug', 'name', 'brand', 'engine', 'type', 'description', 'price', 'deposit', 'thumb', 'price_daily', 'price_weekly', 'price_monthly', 'availability', 'fuel' ) as $field ) {
				$bike[$field] = sanitize_text_field( wp_unslash( $_POST[$field] ?? '' ) );
			}
			foreach ( array( 'images', 'docs', 'included' ) as $field ) {
				$bike[$field] = preg_split( '/\r?\n/', trim( wp_unslash( $_POST[$field] ?? '' ) ) );
			}
			$bike['fuel'] = $bike['fuel'] ?: ( strcasecmp($bike['engine'], 'Electric') === 0 ? 'electric' : 'petrol' );
			$bike['availability'] = $bike['availability'] ?: 'on_request';
			$bike['published'] = isset( $_POST['published'] );
			$filter_mode = sanitize_key( wp_unslash( $_POST['filter_mode'] ?? '' ) );
			if ( $filter_mode === 'custom' ) {
				$bike['fleet_filters'] = (array) wp_unslash( $_POST['fleet_filters'] ?? array() );
			} elseif ( $filter_mode === '' ) {
				$filters = json_decode( sanitize_text_field( wp_unslash( $_POST['saved_fleet_filters'] ?? '' ) ), true );
				if ( is_array( $filters ) ) { $bike['fleet_filters'] = $filters; }
			}
			$posted_bike = $bike;
			// Validate before uploading a photo.
			$validation = $bike;
			$has_upload = ( $_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_NO_FILE;
			if ( $has_upload && ! array_filter( $validation['images'] ) ) { $validation['images'] = array( 'img/Vietride1.webp' ); }
			$valid = vr_fb_validate_bike( $validation );
			if ( is_wp_error( $valid ) ) {
				$error = $valid;
			} else {
				if ( $has_upload ) {
					$photo = vr_fb_upload( $_FILES['photo'], $bike['slug'] );
					if ( is_wp_error( $photo ) ) {
						$error = $photo;
					} else {
						$bike['images'][] = $photo;
						$bike['images'] = array_values( array_filter( $bike['images'] ) );
						$posted_bike = $bike;
						$uploaded_photo = $photo;
					}
				}
				if ( ! $error ) {
					$version = sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) );
					$result = vr_fb_save( $bike, ! $version, $version );
					if ( is_wp_error( $result ) ) {
						$error = $result;
					} else {
						$saved_bike = $result;
						$notice = 'Bike saved to Firebase.';
					}
				}
			}
		}
		if ( $action === 'delete' ) {
   $result = vr_fb_delete( sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) ), sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) ) );
   if ( is_wp_error( $result ) ) { $error = $result; } else { $notice = 'Bike deleted from Firebase. Photos were preserved.'; }
  }
		if ( $action === 'filters' ) {
			$filter_slug = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
			$version = sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) );
			$filters = isset( $_POST['reset_filters'] ) ? null : (array) wp_unslash( $_POST['fleet_filters'] ?? array() );
			$result = vr_fb_save_filters( $filter_slug, $filters, $version );
			if ( is_wp_error( $result ) ) {
				$error = $result;
			} else {
				$saved_bike = $result;
				$notice = $filters === null ? 'Automatic filters restored.' : 'Filters saved.';
			}
		}
		if ( $action === 'sync' ) {
			$existing = vr_fb_list();
			if ( is_wp_error( $existing ) ) {
				$error = $existing;
			} else {
			vr_fb_cache_bikes( $existing );
				update_option( vr_fb_key('active'), true, false );
				$notice = 'Connected to the existing Firebase fleet.';
			}
		}
		if ( $action === 'seed' ) {
			$existing = vr_fb_list();
			if ( is_wp_error( $existing ) ) {
				$error = $existing;
			} else {
				$slugs = array_column( $existing, 'slug' );
				$writes = array();
			$imported = array();
				$local = json_decode( file_get_contents( __DIR__ . '/bikes.json' ), true );
				foreach ( $local as $bike ) {
					if ( in_array( $bike['slug'], $slugs, true ) ) { continue; }
				$imported[] = $bike;
					$writes[] = array(
						'update' => array( 'name' => 'projects/' . vr_fb_config()['project'] . '/databases/(default)/documents/bikes/' . $bike['slug'], 'fields' => vr_fb_fields( $bike ) ),
						'currentDocument' => array( 'exists' => false ),
					);
				}
				if ( $writes ) {
					$url = substr( vr_fb_collection(), 0, -strlen( '/bikes' ) ) . ':commit';
					$result = vr_fb_request( $url, array( 'method' => 'POST', 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'writes' => $writes ) ) ) );
					if ( is_wp_error( $result ) ) { $error = $result; }
				}
				if ( ! $error ) {
				vr_fb_cache_bikes( array_merge( $existing, $imported ) );
					update_option( vr_fb_key( 'active' ), true, false );
					$notice = count( $writes ) . ' bikes imported. Existing Firebase bikes were preserved.';
				}
			}
		}
	}
	return compact( 'error', 'notice', 'edit', 'posted_bike', 'saved_bike', 'uploaded_photo', 'filter_slug' );
}

function vr_fb_admin() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	$state = $GLOBALS['vr_fb_admin_result'] ?? array();
	$error = $state['error'] ?? null;
	$notice = $state['notice'] ?? '';
	$config = vr_fb_config();
	$ready = vr_fb_ready();
	$bikes = $ready ? vr_fb_list() : null;
	$duplicate = sanitize_title( wp_unslash( $_GET['duplicate'] ?? '' ) );
	$edit = $duplicate ?: ( $state['edit'] ?? sanitize_title( wp_unslash( $_GET['bike'] ?? '' ) ) );
	$mode = $duplicate ? 'duplicate' : ( $edit ? 'edit' : 'new' );
	$bike = array();
	if ( is_array( $bikes ) && $edit ) {
		foreach ( $bikes as $record ) {
			if ( $record['slug'] === $edit ) { $bike = $record; break; }
		}
	}
	if ( $duplicate && $bike ) {
		$slugs = array_column( $bikes, 'slug' );
		$base = $bike['slug'] . '-copy';
		$bike['slug'] = $base;
		for ( $number = 2; in_array( $bike['slug'], $slugs, true ); $number++ ) {
			$bike['slug'] = $base . '-' . $number;
		}
		unset( $bike['_version'], $bike['fleet_filters'] );
		$bike['published'] = false;
		$bike['availability'] = 'on_request';
	}
	if ( ! empty( $state['posted_bike'] ) ) {
		$bike = $state['posted_bike'] + array( '_version' => sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) ) );
	}
	$open = $bike || ( $ready && ! empty( $_GET['new'] ) );
	if ( ! empty( $_GET['saved'] ) ) { $notice = 'Bike saved to Firebase.'; }
	if ( ! empty( $_GET['filters_saved'] ) ) { $notice = 'Filters saved.'; }
	?>
	<div class="wrap" id="vr-fleet-admin" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
	<h1>VietRide Bikes</h1>
	<div id="vr-admin-status" class="<?php echo $error ? 'notice notice-error' : ( $notice ? 'notice notice-success' : '' ); ?>" role="status" tabindex="-1"><p><?php echo esc_html( $error ? $error->get_error_message() : $notice ); ?></p></div>
	<?php vr_fb_admin_editor( $bike, $mode, $open ); ?>
	<div id="vr-fleet-inventory"><?php vr_fb_admin_inventory( $bikes ); ?></div>
	<details class="vr-admin-panel vr-firebase-connection" <?php if ( ! $ready || is_wp_error( $bikes ) ) { echo 'open'; } ?>>
		<summary><strong>Firebase connection</strong></summary>
		<div id="vr-connection-status" role="status" tabindex="-1"><p></p></div>
		<p>Use Firestore for bike information. With an empty Storage bucket, photos are saved in the WordPress media library. The service account needs the Cloud Datastore User role.</p>
		<form method="post">
			<?php wp_nonce_field( 'vr_firebase_admin' ); ?>
			<input type="hidden" name="vr_action" value="settings">
			<table class="form-table">
				<tr><th><label for="project">Project ID</label></th><td><input class="regular-text" id="project" name="project" required value="<?php echo esc_attr( $config['project'] ?? '' ); ?>"></td></tr>
				<tr><th><label for="bucket">Storage bucket (optional)</label></th><td><input class="regular-text" id="bucket" name="bucket" placeholder="project-id.firebasestorage.app" value="<?php echo esc_attr( $config['bucket'] ?? '' ); ?>"></td></tr>
				<tr><th><label for="credentials">Service account file</label></th><td><input class="large-text" id="credentials" name="credentials" required value="<?php echo esc_attr( $config['credentials'] ?? '' ); ?>"><p class="description">Absolute path to a private JSON file outside the WordPress public directory. Keep the file readable only by the server account.</p></td></tr>
			</table>
			<?php submit_button( 'Save connection' ); ?>
		</form>
		<div id="vr-firebase-tools"><?php vr_fb_admin_tools(); ?></div>
	</details>
	</div>
	<?php
}

function vr_fb_admin_tools() {
	if ( ! vr_fb_ready() ) { return; }
	$config = vr_fb_config();
	?>
	<p>Connected to <strong><?php echo esc_html( $config['project'] ); ?></strong>. Public fleet refreshes within five minutes of changes made in the Firebase Console.</p>
	<?php if ( empty( $config['bucket'] ) ) : ?>
		<p>Bike information is saved in Firestore. Photos use the WordPress media library.</p>
	<?php endif; ?>
	<div class="vr-admin-toolbar">
		<form method="post"><?php wp_nonce_field( 'vr_firebase_admin' ); ?><input type="hidden" name="vr_action" value="sync"><?php submit_button( 'Use existing Firebase fleet', 'secondary', 'vr_sync', false ); ?></form>
		<form method="post"><?php wp_nonce_field( 'vr_firebase_admin' ); ?><input type="hidden" name="vr_action" value="seed"><?php submit_button( 'Import missing bikes', 'secondary', 'vr_seed', false ); ?></form>
	</div>
	<?php
}

function vr_fb_admin_inventory( $bikes ) {
	if ( $bikes === null ) {
		echo '<p>Configure the Firebase connection to manage bikes.</p>';
		return;
	}
	if ( is_wp_error( $bikes ) ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $bikes->get_error_message() ) . '</p></div>';
		return;
	}
	?>
	<div class="vr-admin-toolbar">
		<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'new', '1', vr_fb_admin_url() ) . '#vr-bike-editor' ); ?>" data-editor-mode="new">Add bike</a>
		<label id="vr-bike-search-label" hidden>Search bikes <input type="search" id="vr-bike-search" placeholder="Model, brand or engine"></label>
	</div>
	<div class="vr-admin-table">
	<table class="widefat striped"><thead><tr><th scope="col">Photo</th><th scope="col">Bike</th><th scope="col">Fleet filters</th><th scope="col">Rental rates (VND)</th><th scope="col">Availability</th><th scope="col">Visibility</th><th scope="col">Actions</th></tr></thead><tbody id="vr-bike-rows">
		<?php foreach ( $bikes as $record ) { vr_fb_admin_bike_row( $record ); } ?>
		<tr id="vr-bike-empty" <?php if ( $bikes ) { echo 'hidden'; } ?>><td colspan="7">No bikes found.</td></tr>
	</tbody></table>
	</div>
	<?php
}

function vr_fb_admin_filter_checkboxes( $tags ) {
	?>
	<div class="vr-admin-filter-options">
		<?php foreach ( vr_fleet_filters() as $filter => $label ) : ?>
			<label><input type="checkbox" name="fleet_filters[]" value="<?php echo esc_attr( $filter ); ?>" <?php checked( in_array( $filter, $tags, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
		<?php endforeach; ?>
	</div>
	<?php
}

function vr_fb_admin_bike_row( $record ) {
	$name = $record['brand'] . ' ' . $record['name'];
	$slug = $record['slug'];
	$tags = vr_bike_tags( $record );
	$custom = isset( $record['fleet_filters'] );
	?>
	<tr id="vr-bike-row-<?php echo esc_attr( $slug ); ?>" data-bike="<?php echo esc_attr( wp_json_encode( $record, JSON_INVALID_UTF8_SUBSTITUTE ) ); ?>">
		<td><img class="vr-admin-list-photo" src="<?php echo vr_asset( $record['thumb'] ); ?>" width="76" height="56" loading="lazy" alt=""></td>
		<th scope="row"><strong><?php echo esc_html( $name ); ?></strong><br><?php echo esc_html( $record['engine'] . ' · ' . $record['type'] ); ?></th>
		<td>
			<form method="post" action="<?php echo esc_url( vr_fb_admin_url() ); ?>" class="vr-admin-filters">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'vr_firebase_admin' ) ); ?>">
				<input type="hidden" name="vr_action" value="filters">
				<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
				<input type="hidden" name="version" value="<?php echo esc_attr( $record['_version'] ?? '' ); ?>">
				<fieldset>
					<legend class="screen-reader-text"><?php echo esc_html( 'Fleet filters for ' . $name . ' ' . $record['engine'] ); ?></legend>
					<?php vr_fb_admin_filter_checkboxes( $tags ); ?>
					<div class="vr-admin-row-actions">
						<button type="submit" class="button button-small">Save filters</button>
						<?php if ( $custom ) : ?>
							<button type="submit" class="button button-small" name="reset_filters" value="1">Use automatic</button>
						<?php else : ?>
							<span class="description">Automatic</span>
						<?php endif; ?>
					</div>
				</fieldset>
				<div class="vr-admin-filter-status" role="status" tabindex="-1"><p></p></div>
			</form>
		</td>
		<td><?php get_template_part( 'template-parts/vietride/rates', null, array( 'bike' => $record ) ); ?></td>
		<td><?php echo esc_html( vr_availability( $record ) ); ?></td>
		<td><?php echo $record['published'] ? 'Published' : 'Hidden'; ?></td>
		<td><div class="vr-admin-row-actions">
			<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'bike', $slug, vr_fb_admin_url() ) . '#vr-bike-editor' ); ?>" data-editor-mode="edit" aria-label="<?php echo esc_attr( 'Edit ' . $name . ' ' . $record['engine'] ); ?>">Edit</a>
			<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'duplicate', $slug, vr_fb_admin_url() ) . '#vr-bike-editor' ); ?>" data-editor-mode="duplicate" aria-label="<?php echo esc_attr( 'Duplicate ' . $name . ' ' . $record['engine'] ); ?>">Duplicate</a>
   <form method="post" action="<?php echo esc_url( vr_fb_admin_url() ); ?>" data-delete-bike>
    <?php wp_nonce_field( 'vr_firebase_admin' ); ?>
    <input type="hidden" name="vr_action" value="delete">
    <input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
    <input type="hidden" name="version" value="<?php echo esc_attr( $record['_version'] ?? '' ); ?>">
    <button type="submit" class="button button-small button-link-delete" aria-label="<?php echo esc_attr( 'Delete ' . $name ); ?>">Delete</button>
   </form>
		</div></td>
	</tr>
	<?php
}

function vr_fb_admin_editor( $bike, $mode, $open ) {
	$titles = array( 'new' => 'Add bike', 'edit' => 'Edit bike', 'duplicate' => 'Duplicate bike' );
	?>
	<section id="vr-bike-editor" class="vr-admin-panel" aria-labelledby="vr-bike-editor-title" data-mode="<?php echo esc_attr( $mode ); ?>" <?php if ( ! $open ) { echo 'hidden'; } ?>>
		<div class="vr-admin-editor-heading">
			<h2 id="vr-bike-editor-title" tabindex="-1"><?php echo esc_html( $titles[$mode] ); ?></h2>
			<a class="button" id="vr-close-editor" href="<?php echo esc_url( vr_fb_admin_url() ); ?>">Close editor</a>
		</div>
		<p id="vr-duplicate-note" <?php if ( $mode !== 'duplicate' ) { echo 'hidden'; } ?>>Review the engine size, URL slug, rates and photos. The copy stays hidden unless you choose to publish it.</p>
	<form method="post" enctype="multipart/form-data" id="vr-bike-form" data-premium-slugs="<?php echo esc_attr( wp_json_encode( vr_fleet_premium_slugs() ) ); ?>">
		<?php wp_nonce_field( 'vr_firebase_admin' ); ?>
		<input type="hidden" name="vr_action" value="save">
		<input type="hidden" name="version" value="<?php echo esc_attr( $bike['_version'] ?? '' ); ?>">
		<fieldset id="vr-bike-fields">
		<table class="form-table">
		<?php foreach ( array( 'name' => 'Model name', 'brand' => 'Brand', 'engine' => 'Engine / displacement', 'slug' => 'URL slug', 'description' => 'Recommended use / description', 'price' => 'Legacy price note (optional)', 'deposit' => 'Deposit' ) as $field => $label ) : ?>
			<tr><th><label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label></th><td><input class="large-text" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $bike[$field] ?? '' ); ?>" <?php if ( in_array( $field, array( 'slug', 'name', 'brand', 'engine' ), true ) ) { echo 'required'; } ?> <?php if ( $field === 'slug' && ! empty( $bike['_version'] ) ) { echo 'readonly'; } ?>></td></tr>
		<?php endforeach; ?>
			<tr><th>Rental rates (VND)</th><td><div class="vr-admin-rates">
				<?php foreach(array('price_daily'=>'1 day', 'price_weekly'=>'1 week', 'price_monthly'=>'1 month') as $field=>$label): ?>
				<label for="<?php echo esc_attr($field); ?>"><?php echo esc_html($label); ?><input type="number" min="0" max="999999999999" step="1" id="<?php echo esc_attr($field); ?>" name="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr($bike[$field] ?? ''); ?>"></label>
				<?php endforeach; ?>
			</div><p class="description">Enter the total price for each rental period. Leave blank to show “Not Available”.</p></td></tr>
			<tr><th><label for="availability">Rental availability</label></th><td><select name="availability" id="availability">
				<?php foreach(vr_availability_options() as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected($bike['availability'] ?? 'on_request', $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
			</select><p class="description">Currently unavailable bikes remain visible, with an enquiry button to check future dates. Visibility below controls whether the listing is published.</p></td></tr>
			<tr><th><label for="fuel">Fuel / power</label></th><td><select id="fuel" name="fuel"><?php foreach(array('petrol'=>'Petrol', 'electric'=>'Electric') as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected(empty($bike) ? 'petrol' : vr_bike_fuel($bike), $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select><p class="description">For electric bikes, enter motor power or “Electric” in the engine field.</p></td></tr>
			<tr><th><label for="type">Transmission</label></th><td><select id="type" name="type"><?php foreach ( array( 'Automatic', 'Semi-Automatic' ) as $type ) : ?><option <?php selected( $bike['type'] ?? '', $type ); ?>><?php echo esc_html( $type ); ?></option><?php endforeach; ?></select></td></tr>
			<tr><th scope="row">Fleet filters</th><td>
				<fieldset class="vr-admin-editor-filters">
					<legend class="screen-reader-text">Fleet filters</legend>
					<label for="vr-filter-mode" class="screen-reader-text">Filter mode</label>
					<select id="vr-filter-mode" name="filter_mode">
						<option value="automatic" <?php selected( ! isset( $bike['fleet_filters'] ) ); ?>>Automatic</option>
						<option value="custom" <?php selected( isset( $bike['fleet_filters'] ) ); ?>>Custom selection</option>
					</select>
					<?php vr_fb_admin_filter_checkboxes( vr_bike_tags( $bike + array( 'slug' => '', 'engine' => '', 'type' => 'Automatic' ) ) ); ?>
					<p class="description">Choose Custom selection to assign groups. All includes every published bike.</p>
				</fieldset>
			</td></tr>
			<tr><th>Visibility</th><td><label><input type="checkbox" name="published" value="1" <?php checked( $bike['published'] ?? true ); ?>> Publish on the website</label></td></tr>
		</table>
		<details class="vr-admin-editor-group" id="vr-bike-photos">
			<summary>Photos</summary>
			<table class="form-table">
				<tr><th><label for="thumb">Cover photo URL or img/ path</label></th><td>
					<input class="large-text" id="thumb" name="thumb" value="<?php echo esc_attr( $bike['thumb'] ?? '' ); ?>">
					<button type="button" class="button" id="vr-choose-preview">Choose cover photo</button><div id="vr-cover-preview" class="vr-cover-preview"></div>
				</td></tr>
				<tr><th><label for="images">Gallery images</label></th><td>
					<textarea class="large-text" rows="5" id="images" name="images"><?php echo esc_textarea( implode( "\n", $bike['images'] ?? array() ) ); ?></textarea>
					<p class="description">One URL per line. The first image is the main gallery photo.</p>
					<button type="button" class="button" id="vr-choose-photos">Choose from media library</button><div id="vr-gallery-editor" class="vr-gallery-editor"></div>
				</td></tr>
				<tr><th><label for="photo">Upload photo</label></th><td><input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp"><p class="description">JPEG, PNG or WebP, up to 8 MB. Added to the gallery when you save.</p></td></tr>
			</table>
		</details>
		<details class="vr-admin-editor-group">
			<summary>Rental documents and inclusions</summary>
			<table class="form-table">
			<?php foreach ( array( 'docs' => 'Required documents', 'included' => 'Included with rental' ) as $field => $label ) : ?>
				<tr><th><label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label></th><td>
					<textarea class="large-text" rows="4" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $field ); ?>"><?php echo esc_textarea( implode( "\n", $bike[$field] ?? array() ) ); ?></textarea>
					<p class="description">One item per line.</p>
				</td></tr>
			<?php endforeach; ?>
			</table>
		</details>
		</fieldset>
		<div class="vr-admin-editor-footer">
			<?php submit_button( 'Save bike', 'primary', 'vr_save_bike', false ); ?>
			<div id="vr-bike-status" role="status" tabindex="-1"><p></p></div>
		</div>
	</form>
	</section>
	<?php
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( $hook !== 'toplevel_page_vietride-bikes' || ! current_user_can( 'manage_options' ) ) { return; }
	wp_enqueue_media();
	wp_enqueue_style('vr-fleet-admin', get_theme_file_uri('css/vietride-admin.css'), array(), filemtime(get_theme_file_path('css/vietride-admin.css')));
	wp_enqueue_script(
		'vr-fleet-media',
		get_theme_file_uri( 'js/vietride-admin.js' ),
		array( 'media-views' ),
		filemtime( get_theme_file_path( 'js/vietride-admin.js' ) ),
		true
	);
	wp_localize_script( 'vr-fleet-media', 'vrFleetMedia', array( 'themeUrl' => trailingslashit( get_theme_file_uri() ) ) );
} );
