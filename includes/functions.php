<?php
/**
 * Shared helpers: settings, the booking snippet, the shortcode and the block.
 *
 * @package BrandGrove_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public embed keys look like bgpk_ followed by 24 lowercase letters/digits. They are not secrets.
 *
 * @param mixed $key Candidate key.
 * @return bool
 */
function brandgrove_booking_valid_key( $key ) {
	return is_string( $key ) && 1 === preg_match( '/^bgpk_[a-z0-9]{24}$/', $key );
}

/**
 * Optional download-time default (brandgrove-booking-config.php, added only to zips downloaded from a BrandGrove dashboard).
 *
 * @return string
 */
function brandgrove_booking_prefill_key() {
	static $done = false;
	if ( ! $done ) {
		$done   = true;
		$config = BRANDGROVE_BOOKING_DIR . '/brandgrove-booking-config.php';
		if ( is_readable( $config ) ) {
			require_once $config;
		}
	}
	if ( defined( 'BRANDGROVE_BOOKING_PREFILL_KEY' ) && brandgrove_booking_valid_key( BRANDGROVE_BOOKING_PREFILL_KEY ) ) {
		return BRANDGROVE_BOOKING_PREFILL_KEY;
	}
	return '';
}

/**
 * The embed key in use: the connected (or manually saved) key, else the download pre-fill.
 *
 * @return string
 */
function brandgrove_booking_saved_key() {
	$key = (string) get_option( 'brandgrove_booking_key', '' );
	return brandgrove_booking_valid_key( $key ) ? $key : brandgrove_booking_prefill_key();
}

/**
 * The BrandGrove booking host. Always https, except when a developer defines BRANDGROVE_BOOKING_HOST
 * in wp-config.php (for example http://127.0.0.1:4310 for a local test server).
 *
 * @return string
 */
function brandgrove_booking_host() {
	if ( defined( 'BRANDGROVE_BOOKING_HOST' ) ) {
		$dev = esc_url_raw( untrailingslashit( (string) BRANDGROVE_BOOKING_HOST ), array( 'https', 'http' ) );
		if ( $dev ) {
			return $dev;
		}
	}
	$host = esc_url_raw( untrailingslashit( (string) get_option( 'brandgrove_booking_host', BRANDGROVE_BOOKING_DEFAULT_HOST ) ), array( 'https' ) );
	return $host ? $host : BRANDGROVE_BOOKING_DEFAULT_HOST;
}

/**
 * The hosted booking page for a key (used for no-JS visitors and the WooCommerce button).
 *
 * @param string $key Embed key.
 * @return string
 */
function brandgrove_booking_page_url( $key ) {
	return brandgrove_booking_valid_key( $key ) ? brandgrove_booking_host() . '/b/' . $key : '';
}

/**
 * Enqueue the embed loader (async) and pass this widget's config with wp_add_inline_script.
 *
 * The remote loader at {host}/embed.js replaces itself with the booking frame, so each widget
 * is queued with a CSS target for the placeholder printed by brandgrove_booking_render().
 *
 * @param string $target_id HTML id of the placeholder element.
 * @param string $key       Valid embed key.
 * @param int    $height    Optional starting height in pixels (200-4000); 0 means default.
 */
function brandgrove_booking_enqueue_embed( $target_id, $key, $height = 0 ) {
	$handle = 'brandgrove-booking-embed';

	if ( ! wp_script_is( $handle, 'registered' ) ) {
		wp_register_script(
			$handle,
			plugins_url( 'assets/embed-loader.js', BRANDGROVE_BOOKING_FILE ),
			array(),
			BRANDGROVE_BOOKING_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
	}

	wp_enqueue_script( $handle );

	static $src_printed = false;
	if ( ! $src_printed ) {
		$src_printed = true;
		wp_add_inline_script(
			$handle,
			'window.brandgroveBookingEmbed={src:' . wp_json_encode( brandgrove_booking_host() . '/embed.js', JSON_UNESCAPED_SLASHES ) . ',queue:[],text:' . wp_json_encode(
				array(
					'failed' => __( 'The booking form didn\'t load.', 'brandgrove-booking' ),
					'link'   => __( 'Open the booking page', 'brandgrove-booking' ),
				)
			) . '};',
			'before'
		);
	}

	$height = absint( $height );
	$item   = array(
		'target' => '#' . $target_id,
		'key'    => $key,
		'url'    => brandgrove_booking_page_url( $key ), // Shown as "Open the booking page" if the form never loads.
	);
	if ( $height >= 200 && $height <= 4000 ) {
		$item['height'] = $height;
	}

	wp_add_inline_script(
		$handle,
		'window.brandgroveBookingEmbed.queue.push(' . wp_json_encode( $item, JSON_UNESCAPED_SLASHES ) . ');',
		'before'
	);
}

/**
 * The booking widget snippet, or a short notice for editors when no usable key exists. Visitors see nothing in that case.
 *
 * A key given in the shortcode or block is used when it is valid. An invalid one (a typo, a stale key) is ignored and the
 * saved key, from the BrandGrove connection or Settings, is used instead, so a connected site never loses its form.
 *
 * @param string $key    Optional embed key; defaults to the saved one.
 * @param int    $height Optional starting height in pixels (200-4000).
 * @return string HTML.
 */
function brandgrove_booking_render( $key = '', $height = 0 ) {
	$key       = (string) $key;
	$bad_given = '' !== $key && ! brandgrove_booking_valid_key( $key );
	if ( ! brandgrove_booking_valid_key( $key ) ) {
		$key = brandgrove_booking_saved_key();
	}
	if ( ! brandgrove_booking_valid_key( $key ) ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		if ( BrandGrove_Booking_API::is_connected() ) {
			$notice = __( 'BrandGrove Booking: this site is connected to BrandGrove, but there is no booking key yet. Press Refresh status under Settings → BrandGrove Booking.', 'brandgrove-booking' );
		} elseif ( $bad_given ) {
			$notice = __( 'BrandGrove Booking: the key in this shortcode or block does not look right. Connect your BrandGrove account under Settings → BrandGrove Booking, or correct the key.', 'brandgrove-booking' );
		} else {
			$notice = __( 'BrandGrove Booking: connect your BrandGrove account under Settings → BrandGrove Booking.', 'brandgrove-booking' );
		}
		return '<p class="brandgrove-booking-missing">' . esc_html( $notice ) . '</p>';
	}
	$height    = absint( $height );
	$target_id = wp_unique_id( 'brandgrove-booking-' );
	brandgrove_booking_enqueue_embed( $target_id, $key, $height );

	$html = '<div id="' . esc_attr( $target_id ) . '" class="brandgrove-booking" data-bg-key="' . esc_attr( $key ) . '"';
	if ( $height >= 200 && $height <= 4000 ) {
		$html .= ' data-bg-height="' . esc_attr( (string) $height ) . '"';
	}
	$html .= '><noscript><a href="' . esc_url( brandgrove_booking_page_url( $key ) ) . '">' . esc_html__( 'Book an appointment', 'brandgrove-booking' ) . '</a></noscript></div>';
	return $html;
}

/**
 * [brandgrove_booking] or [brandgrove_booking key="bgpk_…" height="700"].
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function brandgrove_booking_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'key'    => '',
			'height' => 0,
		),
		$atts,
		'brandgrove_booking'
	);
	return brandgrove_booking_render( sanitize_text_field( (string) $atts['key'] ), absint( $atts['height'] ) );
}

/**
 * Gutenberg block: server-rendered, so the block and the shortcode print the same snippet.
 */
function brandgrove_booking_register_block() {
	register_block_type(
		BRANDGROVE_BOOKING_DIR . '/block',
		array(
			'render_callback' => 'brandgrove_booking_render_block',
		)
	);
	if ( function_exists( 'wp_set_script_translations' ) ) {
		wp_set_script_translations( 'brandgrove-booking-editor-script', 'brandgrove-booking', BRANDGROVE_BOOKING_DIR . '/languages' );
	}
}

/**
 * Block render callback.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function brandgrove_booking_render_block( $attributes ) {
	$key    = isset( $attributes['key'] ) ? sanitize_text_field( (string) $attributes['key'] ) : '';
	$height = isset( $attributes['height'] ) ? absint( $attributes['height'] ) : 0;
	return brandgrove_booking_render( $key, $height );
}
