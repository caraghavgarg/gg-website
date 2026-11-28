<?php
/**
 * Office location: links to the firm's Google Maps listing and tells search
 * engines where the office is (structured data on the home and contact pages).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GGS_GEO = array( 29.969483875, 76.873521307 );

/** Google Maps link for the listing: 'view' or 'directions'. */
function ggs_map_url( $kind = 'view' ) {
	$q  = ggs_setting( 'map_query' );
	$id = ggs_setting( 'map_place_id' );
	if ( 'directions' === $kind ) {
		return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $q ) . ( $id ? '&destination_place_id=' . rawurlencode( $id ) : '' );
	}
	return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q ) . ( $id ? '&query_place_id=' . rawurlencode( $id ) : '' );
}

/** Point the map at the firm's Google listing once (it used to show only the street address). */
add_action( 'admin_init', function () {
	if ( (int) get_option( 'ggs_map_listing' ) >= 1 || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	update_option( 'ggs_map_listing', 1 );
	$s = get_option( 'ggs_settings', array() );
	if ( ! is_array( $s ) ) {
		return;
	}
	if ( empty( $s['map_query'] ) || 'Kothi No. 35, Sector 7, Urban Estate, Kurukshetra, Haryana 136118' === $s['map_query'] ) {
		$s['map_query'] = 'Garg Garg & Associates, Kothi No. 35, Sector 7, Urban Estate, Kurukshetra, Haryana 136118';
	}
	if ( empty( $s['map_place_id'] ) ) {
		$s['map_place_id'] = 'ChIJuTHyqydHDjkRjVgw9blZOcU';
	}
	update_option( 'ggs_settings', $s );
} );

/** Structured data: the office as an accounting firm with its address and map position. */
add_action( 'wp_head', function () {
	if ( ! ( is_front_page() || is_page( 'contact' ) ) ) {
		return;
	}
	$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\n/', (string) ggs_setting( 'address' ) ) ) ) );
	$data  = array(
		'@context'  => 'https://schema.org',
		'@type'     => 'AccountingService',
		'name'      => ggs_setting( 'firm_name' ),
		'url'       => home_url( '/' ),
		'telephone' => ggs_setting( 'phone' ),
		'email'     => ggs_setting( 'email' ),
		'address'   => array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => implode( ', ', array_slice( $lines, 0, 2 ) ),
			'addressLocality' => 'Kurukshetra',
			'addressRegion'   => 'Haryana',
			'postalCode'      => '136118',
			'addressCountry'  => 'IN',
		),
		'geo'       => array( '@type' => 'GeoCoordinates', 'latitude' => GGS_GEO[0], 'longitude' => GGS_GEO[1] ),
		'hasMap'    => ggs_map_url(),
	);
	echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n"; // phpcs:ignore
} );

/** Map embed pinned to the office's exact position (a name search only finds the town). */
function ggs_map_embed_url() {
	// Red pin exactly on the office, centred on load.
	return 'https://www.google.com/maps?q=' . GGS_GEO[0] . ',' . GGS_GEO[1] . '+(' . rawurlencode( 'Garg Garg & Associates' ) . ')&z=17&hl=en&output=embed';
}
