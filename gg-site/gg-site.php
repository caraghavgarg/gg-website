<?php
/**
 * Plugin Name:       GG Site
 * Description:       Content types, calculators, due-date calendar, Acts & Rules hub, enquiry form and one-click setup for the GG Associates website. Use with the GG Theme.
 * Version:           2.14.0
 * Author:            Garg Garg & Associates
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       gg-site
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GGS_VER', '2.14.0' );
define( 'GGS_DIR', plugin_dir_path( __FILE__ ) );
define( 'GGS_URL', plugin_dir_url( __FILE__ ) );

require_once GGS_DIR . 'includes/content-types.php';
require_once GGS_DIR . 'includes/shortcodes.php';
require_once GGS_DIR . 'includes/enquiry.php';
require_once GGS_DIR . 'includes/settings.php';
require_once GGS_DIR . 'includes/setup.php';
require_once GGS_DIR . 'includes/hardening.php';
require_once GGS_DIR . 'includes/updater.php';
require_once GGS_DIR . 'includes/structures.php';
require_once GGS_DIR . 'includes/services-pages.php';
require_once GGS_DIR . 'includes/backup.php';
require_once GGS_DIR . 'includes/location.php';
require_once GGS_DIR . 'includes/registrations.php';
require_once GGS_DIR . 'includes/registrations-sync.php';
require_once GGS_DIR . 'includes/law.php';
require_once GGS_DIR . 'includes/law-view.php';
require_once GGS_DIR . 'includes/law-push.php';
require_once GGS_DIR . 'includes/law-app.php';

register_activation_hook( __FILE__, function () {
	ggs_register_content_types();
	flush_rewrite_rules();
} );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

/** Calculators script: loaded only on pages that use a calculator. */
add_action( 'wp_enqueue_scripts', function () {
	wp_register_script( 'gg-calculators', GGS_URL . 'assets/gg-calculators.js', array(), GGS_VER, true );
} );

/** Hub data (Acts & Rules, forms, links) shipped with the plugin. */
function ggs_hub_data() {
	static $data = null;
	if ( null === $data ) {
		$raw  = file_get_contents( GGS_DIR . 'data/hub.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = array( 'order' => array(), 'pages' => array() );
		}
	}
	return $data;
}

/**
 * Pages that show a form carry a security code that expires within a day, so they
 * must never be served from the page cache (LiteSpeed or any other).
 */
function ggs_no_page_cache() {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	do_action( 'litespeed_control_set_nocache', 'gg-site form with security code' );
	if ( ! headers_sent() ) {
		nocache_headers();
	}
}
