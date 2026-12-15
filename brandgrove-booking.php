<?php
/**
 * Plugin Name:       BrandGrove Booking
 * Plugin URI:        https://book.brandgrove.net/
 * Description:       Let visitors book appointments with your business right on your WordPress site. Connect your BrandGrove account, then add the "BrandGrove Booking" block, the [brandgrove_booking] shortcode, or a "Book now" button on WooCommerce products.
 * Version:           1.0.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            4 Paws Charitable Company LLC
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       brandgrove-booking
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package BrandGrove_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BRANDGROVE_BOOKING_VERSION', '1.0.2' );
define( 'BRANDGROVE_BOOKING_FILE', __FILE__ );
define( 'BRANDGROVE_BOOKING_DIR', __DIR__ );
define( 'BRANDGROVE_BOOKING_DEFAULT_HOST', 'https://book.brandgrove.net' );

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/class-brandgrove-booking-api.php';
require_once __DIR__ . '/includes/class-brandgrove-booking-admin.php';
require_once __DIR__ . '/includes/class-brandgrove-booking-woocommerce.php';

add_shortcode( 'brandgrove_booking', 'brandgrove_booking_shortcode' );
add_action( 'init', 'brandgrove_booking_register_block' );

BrandGrove_Booking_Admin::init();
BrandGrove_Booking_WooCommerce::init();

register_deactivation_hook( __FILE__, 'brandgrove_booking_deactivate' );

/**
 * Deactivation keeps the connection and settings (so reactivating just works) and only clears cached data.
 * Deleting the plugin runs uninstall.php, which disconnects the site and removes everything.
 */
function brandgrove_booking_deactivate() {
	delete_transient( 'brandgrove_booking_status' );
	if ( get_current_user_id() ) {
		delete_transient( 'brandgrove_booking_connect_' . get_current_user_id() );
	}
}

/* WooCommerce: this plugin never reads or writes orders, so it is compatible with HPOS and the cart/checkout blocks. */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BRANDGROVE_BOOKING_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BRANDGROVE_BOOKING_FILE, true );
		}
	}
);
