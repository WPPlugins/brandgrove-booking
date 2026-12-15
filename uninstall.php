<?php
/**
 * Deleting the plugin: disconnect from BrandGrove (revokes this site's secret) and remove all plugin data.
 * Your BrandGrove business, services and bookings are not affected.
 *
 * @package BrandGrove_Booking
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'BRANDGROVE_BOOKING_DIR' ) ) {
	define( 'BRANDGROVE_BOOKING_DIR', __DIR__ );
}
if ( ! defined( 'BRANDGROVE_BOOKING_VERSION' ) ) {
	define( 'BRANDGROVE_BOOKING_VERSION', '1.0.0' );
}
if ( ! defined( 'BRANDGROVE_BOOKING_DEFAULT_HOST' ) ) {
	define( 'BRANDGROVE_BOOKING_DEFAULT_HOST', 'https://book.brandgrove.net' );
}
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/class-brandgrove-booking-api.php';

/**
 * Remove this plugin's data from the current site.
 */
function brandgrove_booking_uninstall_site() {
	BrandGrove_Booking_API::forget( true );
	delete_option( 'brandgrove_booking_host' );
	delete_option( 'brandgrove_booking_woo' );
	delete_transient( 'brandgrove_booking_status' );
	delete_post_meta_by_key( '_brandgrove_booking_button' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $brandgrove_booking_blog_id ) {
		switch_to_blog( $brandgrove_booking_blog_id );
		brandgrove_booking_uninstall_site();
		restore_current_blog();
	}
} else {
	brandgrove_booking_uninstall_site();
}
