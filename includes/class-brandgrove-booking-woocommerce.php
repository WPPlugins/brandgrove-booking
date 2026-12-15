<?php
/**
 * Optional WooCommerce integration: a "Book now" button on the products you choose.
 * No payments happen here: the button opens your BrandGrove booking form.
 *
 * @package BrandGrove_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce "Book now" button.
 */
class BrandGrove_Booking_WooCommerce {

	const META = '_brandgrove_booking_button';

	/**
	 * Hook up (the hooks only fire when WooCommerce is active).
	 */
	public static function init() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_button' ), 35 );
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'label'   => '',
			'target'  => 'hosted',
			'page_id' => 0,
		);
	}

	/**
	 * Saved settings merged with defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$s = get_option( 'brandgrove_booking_woo', array() );
		return wp_parse_args( is_array( $s ) ? $s : array(), self::defaults() );
	}

	/**
	 * Sanitize the WooCommerce settings.
	 *
	 * @param mixed $value Submitted value.
	 * @return array
	 */
	public static function sanitize_settings( $value ) {
		$value = is_array( $value ) ? $value : array();
		$out   = self::defaults();
		if ( isset( $value['label'] ) ) {
			$out['label'] = substr( sanitize_text_field( (string) $value['label'] ), 0, 40 );
		}
		if ( isset( $value['target'] ) && in_array( $value['target'], array( 'hosted', 'page' ), true ) ) {
			$out['target'] = $value['target'];
		}
		if ( isset( $value['page_id'] ) ) {
			$page_id        = absint( $value['page_id'] );
			$out['page_id'] = ( $page_id && 'page' === get_post_type( $page_id ) ) ? $page_id : 0;
		}
		return $out;
	}

	/**
	 * Button text.
	 *
	 * @return string
	 */
	public static function label() {
		$s = self::settings();
		return '' !== $s['label'] ? $s['label'] : __( 'Book now', 'brandgrove-booking' );
	}

	/**
	 * Where the button goes: a page on this site with the booking block, or the hosted BrandGrove booking page.
	 *
	 * @return string URL or ''.
	 */
	public static function target_url() {
		$s = self::settings();
		if ( 'page' === $s['target'] && $s['page_id'] && 'publish' === get_post_status( $s['page_id'] ) ) {
			return (string) get_permalink( $s['page_id'] );
		}
		return brandgrove_booking_page_url( brandgrove_booking_saved_key() );
	}

	/**
	 * Settings section on Settings → BrandGrove Booking (inside the options.php form).
	 */
	public static function render_settings() {
		$s = self::settings();
		echo '<h2>' . esc_html__( 'WooCommerce', 'brandgrove-booking' ) . '</h2>';
		echo '<p>' . esc_html__( 'Tick "Show BrandGrove Book now button" on any product (Product data → General) to show a booking button on that product page.', 'brandgrove-booking' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="brandgrove_booking_woo_label">' . esc_html__( 'Button text', 'brandgrove-booking' ) . '</label></th><td><input type="text" class="regular-text" maxlength="40" id="brandgrove_booking_woo_label" name="brandgrove_booking_woo[label]" value="' . esc_attr( $s['label'] ) . '" placeholder="' . esc_attr__( 'Book now', 'brandgrove-booking' ) . '"></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Button opens', 'brandgrove-booking' ) . '</th><td><fieldset>';
		echo '<label><input type="radio" name="brandgrove_booking_woo[target]" value="hosted"' . checked( $s['target'], 'hosted', false ) . '> ' . esc_html__( 'Your BrandGrove booking page (new tab)', 'brandgrove-booking' ) . '</label><br>';
		echo '<label><input type="radio" name="brandgrove_booking_woo[target]" value="page"' . checked( $s['target'], 'page', false ) . '> ' . esc_html__( 'A page on this site with the booking block:', 'brandgrove-booking' ) . '</label> ';
		wp_dropdown_pages(
			array(
				'name'              => 'brandgrove_booking_woo[page_id]',
				'selected'          => (int) $s['page_id'],
				'show_option_none'  => esc_html__( '— Choose a page —', 'brandgrove-booking' ),
				'option_none_value' => '0',
			)
		);
		echo '</fieldset></td></tr></tbody></table>';
	}

	/**
	 * Product data → General: the per-product checkbox.
	 */
	public static function product_field() {
		if ( ! function_exists( 'woocommerce_wp_checkbox' ) ) {
			return;
		}
		woocommerce_wp_checkbox(
			array(
				'id'          => self::META,
				'label'       => __( 'Show BrandGrove Book now button', 'brandgrove-booking' ),
				'description' => __( 'Adds a booking button to this product page. Payments for bookings are not taken through WooCommerce.', 'brandgrove-booking' ),
			)
		);
	}

	/**
	 * Save the checkbox. WooCommerce has already checked its own product-edit nonce before this hook runs.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save_product( $product ) {
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by WooCommerce (woocommerce_meta_nonce) before woocommerce_admin_process_product_object.
		$on = isset( $_POST[ self::META ] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST[ self::META ] ) );
		$product->update_meta_data( self::META, $on ? 'yes' : 'no' );
	}

	/**
	 * The button on single product pages.
	 */
	public static function render_button() {
		global $product;
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_meta' ) || 'yes' !== $product->get_meta( self::META ) ) {
			return;
		}
		$url = self::target_url();
		if ( ! $url ) {
			return;
		}
		$s   = self::settings();
		$new = 'page' !== $s['target'];
		echo '<p class="brandgrove-booking-book-now"><a class="button alt wp-element-button" href="' . esc_url( $url ) . '"' . ( $new ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( self::label() ) . '</a></p>';
	}
}
