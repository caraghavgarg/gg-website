<?php
/**
 * Acts and Rules sent in by the office PC.
 *
 * The Income Tax Department's site refuses requests from the hosting server, so a small job on the
 * office PC (office-law-sync/ in the repository) reads the Income-tax Acts and Rules and sends them here.
 * Only public law travels. The job proves itself with a long key made on the Acts & Rules page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GGS_LAW_PC_KEY = 'ggs_law_pc_key';
const GGS_LAW_PC     = 'ggs_law_pc';
const GGS_LAW_PC_ASK = 'ggs_law_pc_ask';

/** Is the office PC job set up? Then the website leaves the Income Tax site to it. */
function ggs_law_pc_on() {
	return strlen( (string) get_option( GGS_LAW_PC_KEY, '' ) ) >= 32;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'gg/v1', '/law', array(
		array( 'methods' => 'GET', 'callback' => 'ggs_law_pc_ask', 'permission_callback' => 'ggs_law_pc_auth' ),
		array( 'methods' => 'POST', 'callback' => 'ggs_law_pc_receive', 'permission_callback' => 'ggs_law_pc_auth' ),
	) );
} );

function ggs_law_pc_auth( $req ) {
	if ( ! ggs_law_pc_on() ) {
		return new WP_Error( 'no_key', 'Make the office PC key on the website first.', array( 'status' => 503 ) );
	}
	$tk  = 'ggs_law_bad_' . md5( (string) ( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ) ); // phpcs:ignore
	$bad = (int) get_transient( $tk );
	if ( $bad >= 10 ) {
		return new WP_Error( 'locked', 'Too many wrong keys. Try again in 15 minutes.', array( 'status' => 429 ) );
	}
	if ( ! hash_equals( (string) get_option( GGS_LAW_PC_KEY ), (string) $req->get_header( 'x-gg-key' ) ) ) {
		set_transient( $tk, $bad + 1, 15 * MINUTE_IN_SECONDS );
		return new WP_Error( 'bad_key', 'The key is not right.', array( 'status' => 403 ) );
	}
	return true;
}

/** The job asks: has "Sync now" been pressed since you last sent? */
function ggs_law_pc_ask() {
	nocache_headers();
	do_action( 'litespeed_control_set_nocache', 'gg-site office PC job' );
	return array( 'requested' => (int) get_option( GGS_LAW_PC_ASK, 0 ) );
}

function ggs_law_pc_error( $msg ) {
	return new WP_Error( 'bad_data', $msg, array( 'status' => 400 ) );
}

/** Body: { data: base64( gzip( json ) ) }, so the host's firewall does not mistake law text for an attack. */
function ggs_law_pc_receive( $req ) {
	$raw  = base64_decode( (string) $req->get_param( 'data' ), true );
	$json = $raw && function_exists( 'gzdecode' ) ? @gzdecode( $raw, 20 * MB_IN_BYTES ) : false; // phpcs:ignore
	$o    = $json ? json_decode( $json, true ) : null;
	if ( ! is_array( $o ) || empty( $o['do'] ) ) {
		return ggs_law_pc_error( 'The data could not be read.' );
	}
	$fixed = ggs_law_fixed_books();
	$id    = isset( $o['book'] ) ? sanitize_key( $o['book'] ) : '';
	// Only the Income-tax books may be written this way.
	$want = in_array( $o['do'], array( 'docs', 'docs-finish' ), true ) ? 'itddocs' : 'itd';
	if ( 'done' !== $o['do'] && ( empty( $fixed[ $id ] ) || $want !== $fixed[ $id ]['src'] ) ) {
		return ggs_law_pc_error( 'Unknown Act.' );
	}
	$run = isset( $o['run'] ) ? (int) $o['run'] : 0;
	if ( $run < 1 ) {
		return ggs_law_pc_error( 'No run number.' );
	}
	$job = array( 'run' => $run, 'added' => 0, 'changed' => 0, 'errors' => array(), 'bad' => array(), 'seen' => array() );
	if ( 'items' === $o['do'] ) {
		foreach ( array_slice( (array) $o['items'], 0, 200 ) as $i ) {
			$key = isset( $i['key'] ) ? (string) $i['key'] : '';
			if ( ! preg_match( '/^[sr][a-z0-9-]{1,70}$/', $key ) ) {
				continue;
			}
			ggs_law_save( $id, $key, array(
				'kind'    => 'r' === $key[0] ? 'rule' : 'sec',
				'num'     => ggs_law_num( sanitize_text_field( $i['num'] ) ),
				'name'    => ggs_law_num( sanitize_text_field( $i['name'] ), 400 ),
				'chapter' => ggs_law_num( sanitize_text_field( $i['chapter'] ), 250 ),
				'ord'     => (int) $i['ord'],
			), ggs_law_clean( isset( $i['html'] ) ? $i['html'] : '' ), $job );
		}
	} elseif ( 'docs' === $o['do'] ) {
		foreach ( array_slice( (array) $o['items'], 0, 200 ) as $i ) {
			$key = isset( $i['key'] ) ? (string) $i['key'] : '';
			if ( ! preg_match( '/^d[0-9]{1,18}$/', $key ) ) {
				continue;
			}
			$url = isset( $i['url'] ) && preg_match( '#^/[A-Za-z0-9][^\\\\\s<>"]*$#', $i['url'] ) ? $i['url'] : '';
			ggs_law_doc( $id, $key, 'circular' === $i['type'] ? 'circular' : 'notification', sanitize_text_field( $i['num'] ), sanitize_text_field( $i['name'] ), sanitize_text_field( $i['date'] ), $url, $job );
		}
	} elseif ( 'docs-finish' === $o['do'] ) {
		ggs_law_finish( $id, $job );
		do_action( 'litespeed_purge_all' );
	} elseif ( 'finish' === $o['do'] ) {
		$job['seen'][ $id ] = array( 'sec' => (int) $o['sec'], 'rule' => (int) $o['rule'] );
		ggs_law_finish( $id, $job );
		ggs_law_book_set( $id, array( 'upto' => sanitize_text_field( isset( $o['upto'] ) ? $o['upto'] : '' ) ) );
		do_action( 'litespeed_purge_all' );
	} elseif ( 'done' === $o['do'] ) {
		$errors = array_map( 'sanitize_text_field', array_slice( (array) $o['errors'], 0, 20 ) );
		update_option( GGS_LAW_PC, array( 'at' => time(), 'errors' => $errors ), false );
		// A "Sync now" pressed while this run was going stays waiting.
		if ( (int) get_option( GGS_LAW_PC_ASK, 0 ) <= (int) $o['asked'] ) {
			delete_option( GGS_LAW_PC_ASK );
		}
	} else {
		return ggs_law_pc_error( 'Unknown step.' );
	}
	return array( 'ok' => true, 'added' => $job['added'], 'changed' => $job['changed'], 'errors' => $job['errors'] );
}

/* ---------------------------------------------------------------- on the Acts & Rules page */

add_action( 'admin_post_ggs_law_pc_key', function () {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'ggs_law_pc_key' ) ) {
		wp_die( 'Not allowed.' );
	}
	$new = wp_generate_password( 48, false, false );
	update_option( GGS_LAW_PC_KEY, $new, false );
	set_transient( 'ggs_law_pc_shown_' . get_current_user_id(), $new, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=ggs-law#office-pc' ) );
	exit;
} );

function ggs_law_pc_status_html() {
	if ( ! ggs_law_pc_on() ) {
		return '';
	}
	$pc = get_option( GGS_LAW_PC, array() );
	$o  = '<p><b>Income tax (sent by the office PC):</b> ';
	$o .= empty( $pc['at'] ) ? 'nothing received yet.' : 'last received ' . esc_html( wp_date( 'd-m-Y g:i A', $pc['at'], new DateTimeZone( 'Asia/Kolkata' ) ) ) . '.';
	if ( get_option( GGS_LAW_PC_ASK ) ) {
		$o .= ' A sync is waiting for the office PC (it looks every 10 minutes).';
	} elseif ( ! empty( $pc['at'] ) && time() - $pc['at'] > 36 * HOUR_IN_SECONDS ) {
		$o .= ' <b style="color:#b32d2e">More than a day old: is the office PC on?</b>';
	}
	$o .= '</p>';
	if ( ! empty( $pc['errors'] ) ) {
		$o .= '<div class="notice notice-warning inline"><p>' . implode( '<br>', array_map( 'esc_html', $pc['errors'] ) ) . '</p></div>';
	}
	return $o;
}

function ggs_law_pc_settings_html() {
	$shown = get_transient( 'ggs_law_pc_shown_' . get_current_user_id() );
	delete_transient( 'ggs_law_pc_shown_' . get_current_user_id() );
	echo '<h2 id="office-pc">Office PC key (for Income tax)</h2>';
	if ( $shown ) {
		echo '<div class="notice notice-warning inline"><p><b>Shown only now. Copy it and paste it into the setup window on the office PC. Do not send it to anyone.</b></p><p><code style="font-size:14px;user-select:all">' . esc_html( $shown ) . '</code></p></div>';
	} else {
		echo '<p>' . ( ggs_law_pc_on() ? 'A key is set (hidden). Making a new one stops the old one working.' : 'No key yet.' ) . '</p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ggs_law_pc_key">';
	wp_nonce_field( 'ggs_law_pc_key' );
	echo '<button class="button">Make a new key</button></form>';
}
