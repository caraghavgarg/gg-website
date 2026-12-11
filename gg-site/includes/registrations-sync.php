<?php
/**
 * Portal sync: lets the office portal fetch registration submissions from this website.
 *
 * - The portal calls /wp-json/gg/v1/sync/... with the header X-GG-Key (a long secret kept in
 *   Registrations > Portal sync). Nothing is pushed to the office PC; the portal pulls.
 * - A submission stays on this website until the portal confirms it has saved it (ack);
 *   then the documents and details are deleted from the website.
 * - Staff-made links carry ?app=<application no>&t=<token>; the token is checked with the
 *   same key so the portal can attach the submission to the application it created.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GGS_SYNC_OPT = 'ggs_sync_key';

function ggs_sync_key() {
	$k = get_option( GGS_SYNC_OPT, '' );
	return is_string( $k ) ? $k : '';
}

function ggs_sync_token( $app ) {
	$key = ggs_sync_key();
	if ( strlen( $key ) < 32 ) {
		return '';
	}
	return substr( hash_hmac( 'sha256', (string) $app, $key ), 0, 16 );
}

function ggs_sync_auth( $req ) {
	$key = ggs_sync_key();
	if ( strlen( $key ) < 32 ) {
		return new WP_Error( 'no_key', 'The sync key is not set on the website.', array( 'status' => 503 ) );
	}
	$tk  = 'ggs_sync_bad_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	$bad = (int) get_transient( $tk );
	if ( $bad >= 10 ) {
		return new WP_Error( 'locked', 'Too many wrong keys. Try again later.', array( 'status' => 429 ) );
	}
	if ( ! hash_equals( $key, (string) $req->get_header( 'x-gg-key' ) ) ) {
		set_transient( $tk, $bad + 1, 15 * MINUTE_IN_SECONDS );
		return new WP_Error( 'bad_key', 'Not allowed.', array( 'status' => 403 ) );
	}
	return true;
}

function ggs_sync_ref_ok( $ref ) {
	return (bool) preg_match( '/^GG-[A-Z]{2,3}-\d{6}-[A-Z0-9]{4}$/', (string) $ref );
}

function ggs_sync_find_post( $ref ) {
	$q = get_posts( array(
		'post_type' => 'gg_registration', 'post_status' => 'any', 'numberposts' => 1,
		'meta_query' => array( array( 'key' => '_ggr', 'value' => '"ref";s:' . strlen( $ref ) . ':"' . $ref . '"', 'compare' => 'LIKE' ) ),
	) );
	return $q ? $q[0] : null;
}

add_action( 'rest_api_init', function () {
	$base = 'gg/v1';
	$perm = 'ggs_sync_auth';

	register_rest_route( $base, '/sync/ping', array( 'methods' => 'GET', 'permission_callback' => $perm, 'callback' => function () {
		$types = array();
		foreach ( ggs_reg_forms() as $type => $d ) {
			$page = get_page_by_path( 'registration/' . GGS_REG_SLUGS[ $type ] );
			$types[ $type ] = array( 'title' => $d['title'], 'url' => $page ? get_permalink( $page ) : '' );
		}
		return array( 'ok' => true, 'version' => GGS_VER, 'site' => home_url( '/' ), 'types' => $types );
	} ) );

	register_rest_route( $base, '/sync/list', array( 'methods' => 'GET', 'permission_callback' => $perm, 'callback' => function () {
		$posts = get_posts( array(
			'post_type' => 'gg_registration', 'post_status' => 'any', 'numberposts' => 100, 'orderby' => 'date', 'order' => 'ASC',
			'meta_query' => array( array( 'key' => '_ggs_synced', 'compare' => 'NOT EXISTS' ) ),
		) );
		$out = array();
		foreach ( $posts as $p ) {
			$m = get_post_meta( $p->ID, '_ggr', true );
			if ( ! empty( $m['ref'] ) ) {
				$out[] = array( 'ref' => $m['ref'], 'type' => $m['type'], 'client' => $m['client'] ?? '', 'mobile' => $m['mobile'] ?? '', 'received' => $p->post_date );
			}
		}
		return array( 'ok' => true, 'items' => $out );
	} ) );

	register_rest_route( $base, '/sync/get', array( 'methods' => 'GET', 'permission_callback' => $perm, 'callback' => function ( $req ) {
		$ref = (string) $req->get_param( 'ref' );
		if ( ! ggs_sync_ref_ok( $ref ) ) {
			return new WP_Error( 'bad_ref', 'Bad reference.', array( 'status' => 400 ) );
		}
		$file = ggs_reg_dir( $ref ) . '/details.json';
		$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'missing', 'Submission not found.', array( 'status' => 404 ) );
		}
		$files = array();
		foreach ( (array) ( $data['files'] ?? array() ) as $n ) {
			$p = ggs_reg_dir( $ref ) . '/' . basename( $n );
			if ( is_file( $p ) ) {
				$files[] = array( 'name' => basename( $n ), 'size' => filesize( $p ) );
			}
		}
		list( $map, $pmap ) = ggs_reg_label_map( $data['type'] );
		return array( 'ok' => true, 'data' => $data, 'files' => $files, 'labels' => array( 'entity' => $map, 'people' => $pmap ), 'app_token_ok' => ! empty( $data['app'] ) && hash_equals( ggs_sync_token( $data['app'] ), (string) ( $data['app_t'] ?? '' ) ) );
	} ) );

	register_rest_route( $base, '/sync/file', array( 'methods' => 'GET', 'permission_callback' => $perm, 'callback' => function ( $req ) {
		$ref  = (string) $req->get_param( 'ref' );
		$name = basename( (string) $req->get_param( 'name' ) );
		if ( ! ggs_sync_ref_ok( $ref ) || '' === $name ) {
			return new WP_Error( 'bad_ref', 'Bad request.', array( 'status' => 400 ) );
		}
		$dir  = ggs_reg_dir( $ref );
		$data = json_decode( (string) @file_get_contents( $dir . '/details.json' ), true ); // phpcs:ignore
		if ( ! is_array( $data ) || ! in_array( $name, (array) ( $data['files'] ?? array() ), true ) || ! is_file( $dir . '/' . $name ) ) {
			return new WP_Error( 'missing', 'File not found.', array( 'status' => 404 ) );
		}
		return array( 'ok' => true, 'name' => $name, 'b64' => base64_encode( (string) file_get_contents( $dir . '/' . $name ) ) ); // phpcs:ignore
	} ) );

	register_rest_route( $base, '/sync/ack', array( 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => function ( $req ) {
		$ref = (string) $req->get_param( 'ref' );
		if ( ! ggs_sync_ref_ok( $ref ) ) {
			return new WP_Error( 'bad_ref', 'Bad reference.', array( 'status' => 400 ) );
		}
		$post = ggs_sync_find_post( $ref );
		if ( ! $post ) {
			return new WP_Error( 'missing', 'Submission not found.', array( 'status' => 404 ) );
		}
		ggs_reg_rmdir( ggs_reg_dir( $ref ) );
		update_post_meta( $post->ID, '_ggs_synced', wp_date( 'Y-m-d H:i' ) );
		wp_update_post( array( 'ID' => $post->ID, 'post_title' => $post->post_title . ' · saved in office portal, removed from website' ) );
		return array( 'ok' => true );
	} ) );
} );

/* ---------------------------------------------------------------- admin page */

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=gg_registration', 'Portal sync', 'Portal sync', 'manage_options', 'ggs-portal-sync', 'ggs_sync_page' );
} );

add_action( 'admin_post_ggs_sync_key', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'ggs_sync_key' ) ) {
		wp_die( 'Not allowed.' );
	}
	$new = wp_generate_password( 48, false, false );
	update_option( GGS_SYNC_OPT, $new, false );
	set_transient( 'ggs_sync_shown_' . get_current_user_id(), $new, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'edit.php?post_type=gg_registration&page=ggs-portal-sync' ) );
	exit;
} );

function ggs_sync_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$shown = get_transient( 'ggs_sync_shown_' . get_current_user_id() );
	if ( $shown ) {
		delete_transient( 'ggs_sync_shown_' . get_current_user_id() );
	}
	$pending = count( get_posts( array( 'post_type' => 'gg_registration', 'post_status' => 'any', 'numberposts' => 500, 'fields' => 'ids', 'meta_query' => array( array( 'key' => '_ggs_synced', 'compare' => 'NOT EXISTS' ) ) ) ) );
	echo '<div class="wrap"><h1>Portal sync</h1>';
	echo '<p>The office portal fetches new registration forms from this website at the times set in the portal (and when staff press <b>Sync now</b>). After the portal has saved a submission, its documents and details are deleted from this website.</p>';
	echo '<p><b>Waiting to be fetched:</b> ' . (int) $pending . '</p>';
	if ( $shown ) {
		echo '<div class="notice notice-warning"><p><b>New sync key (shown only now). Copy it into the portal server settings:</b></p><p><code style="font-size:14px;user-select:all">' . esc_html( $shown ) . '</code></p></div>';
	} else {
		echo '<p><b>Key:</b> ' . ( strlen( ggs_sync_key() ) >= 32 ? 'set (hidden)' : 'not set yet' ) . '</p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="ggs_sync_key">';
	wp_nonce_field( 'ggs_sync_key' );
	submit_button( strlen( ggs_sync_key() ) >= 32 ? 'Make a new key (the old one stops working)' : 'Create sync key', 'secondary' );
	echo '</form></div>';
}
