<?php
/**
 * Settings → BrandGrove Booking: connect or create a BrandGrove account, plan status, and settings.
 *
 * @package BrandGrove_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens and the connect flow.
 */
class BrandGrove_Booking_Admin {

	const PAGE       = 'brandgrove-booking';
	const CAPABILITY = 'manage_options';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_brandgrove_booking_connect', array( __CLASS__, 'start_connect' ) );
		add_action( 'admin_post_brandgrove_booking_callback', array( __CLASS__, 'finish_connect' ) );
		add_action( 'admin_post_brandgrove_booking_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_brandgrove_booking_refresh', array( __CLASS__, 'refresh' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BRANDGROVE_BOOKING_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings page URL, with an optional notice code.
	 *
	 * @param string $notice Notice code.
	 * @return string
	 */
	public static function page_url( $notice = '' ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		return $notice ? add_query_arg( 'bg_notice', $notice, $url ) : $url;
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'brandgrove-booking' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings → BrandGrove Booking.
	 */
	public static function menu() {
		add_options_page( __( 'BrandGrove Booking', 'brandgrove-booking' ), __( 'BrandGrove Booking', 'brandgrove-booking' ), self::CAPABILITY, self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	/**
	 * Options saved through options.php (WordPress adds the nonce and checks the capability).
	 */
	public static function register_settings() {
		register_setting(
			'brandgrove_booking',
			'brandgrove_booking_key',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_key' ),
				'default'           => '',
			)
		);
		register_setting(
			'brandgrove_booking',
			'brandgrove_booking_host',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_host' ),
				'default'           => BRANDGROVE_BOOKING_DEFAULT_HOST,
			)
		);
		register_setting(
			'brandgrove_booking',
			'brandgrove_booking_woo',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'BrandGrove_Booking_WooCommerce', 'sanitize_settings' ),
				'default'           => BrandGrove_Booking_WooCommerce::defaults(),
			)
		);
	}

	/**
	 * Embed key field. While connected, the key comes from BrandGrove and the field is read-only.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_key( $value ) {
		$current = (string) get_option( 'brandgrove_booking_key', '' );
		if ( BrandGrove_Booking_API::$saving_key && brandgrove_booking_valid_key( $value ) ) {
			return $value;
		}
		if ( BrandGrove_Booking_API::is_connected() ) {
			return $current;
		}
		// Check what was typed before sanitize_text_field(): that strips tags, so "<script>alert(1)</script>" became an
		// empty string, passed as "cleared" and showed "Settings saved." (P6).
		$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' !== $raw && ! brandgrove_booking_valid_key( $raw ) ) {
			self::add_bad_key_error();
			return $current;
		}
		return sanitize_text_field( $raw );
	}

	/**
	 * One "bad embed key" error per save. WordPress can run the sanitize callback twice for one save (update_option()
	 * sanitizes, then hands the value to add_option() when the option does not exist yet, which sanitizes again), so the
	 * message was shown twice (P6).
	 */
	private static function add_bad_key_error() {
		foreach ( get_settings_errors( 'brandgrove_booking_key' ) as $error ) {
			if ( isset( $error['code'] ) && 'bad-key' === $error['code'] ) {
				return;
			}
		}
		add_settings_error( 'brandgrove_booking_key', 'bad-key', __( 'That embed key does not look right. It starts with bgpk_ followed by 24 letters or numbers.', 'brandgrove-booking' ) );
	}

	/**
	 * Booking host: https only.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function sanitize_host( $value ) {
		$clean = esc_url_raw( untrailingslashit( (string) $value ), array( 'https' ) );
		return $clean ? $clean : BRANDGROVE_BOOKING_DEFAULT_HOST;
	}

	/**
	 * Stop unless the current user may manage this plugin.
	 */
	private static function require_capability() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage BrandGrove Booking.', 'brandgrove-booking' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Allow wp_safe_redirect() to the BrandGrove host.
	 *
	 * @param array $hosts Allowed hosts.
	 * @return array
	 */
	public static function allow_host( $hosts ) {
		$hosts[] = (string) wp_parse_url( brandgrove_booking_host(), PHP_URL_HOST );
		return $hosts;
	}

	/**
	 * Connect button (POST, nonce): send the owner to BrandGrove to sign in (or sign up) and approve this site.
	 */
	public static function start_connect() {
		self::require_capability();
		check_admin_referer( 'brandgrove_booking_connect' );
		$pkce  = BrandGrove_Booking_API::pkce();
		$state = wp_generate_password( 32, false, false );
		set_transient(
			'brandgrove_booking_connect_' . get_current_user_id(),
			array(
				'state'    => $state,
				'verifier' => $pkce['verifier'],
			),
			15 * MINUTE_IN_SECONDS
		);
		$return = add_query_arg(
			array(
				'action'   => 'brandgrove_booking_callback',
				'_wpnonce' => wp_create_nonce( 'brandgrove_booking_callback' ),
			),
			admin_url( 'admin-post.php' )
		);
		$url    = add_query_arg(
			array(
				'site'      => rawurlencode( home_url() ),
				'return'    => rawurlencode( $return ),
				'state'     => rawurlencode( $state ),
				'challenge' => rawurlencode( $pkce['challenge'] ),
				'name'      => rawurlencode( wp_strip_all_tags( get_bloginfo( 'name' ) ) ),
			),
			brandgrove_booking_host() . '/connect/wordpress'
		);
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_host' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * BrandGrove sends the owner back here with ?code=&state= (or ?error=access_denied).
	 * Checked three ways: WordPress nonce, capability, and the one-time state saved for this user.
	 */
	public static function finish_connect() {
		self::require_capability();
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'brandgrove_booking_callback' ) ) {
			wp_die( esc_html__( 'This connect link has expired. Please start again from Settings → BrandGrove Booking.', 'brandgrove-booking' ), '', array( 'response' => 403 ) );
		}
		$key     = 'brandgrove_booking_connect_' . get_current_user_id();
		$pending = get_transient( $key );
		delete_transient( $key );
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		if ( ! is_array( $pending ) || empty( $pending['state'] ) || ! hash_equals( (string) $pending['state'], $state ) ) {
			wp_safe_redirect( self::page_url( 'state' ) );
			exit;
		}
		if ( isset( $_GET['error'] ) ) {
			wp_safe_redirect( self::page_url( 'cancelled' ) );
			exit;
		}
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		if ( ! preg_match( '/^wpc_[A-Za-z0-9_-]{43}$/', $code ) ) {
			wp_safe_redirect( self::page_url( 'failed' ) );
			exit;
		}
		$result = BrandGrove_Booking_API::exchange( $code, (string) $pending['verifier'] );
		if ( is_wp_error( $result ) ) {
			set_transient( 'brandgrove_booking_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( self::page_url( 'failed' ) );
			exit;
		}
		wp_safe_redirect( self::page_url( 'connected' ) );
		exit;
	}

	/**
	 * Disconnect button (POST, nonce).
	 */
	public static function disconnect() {
		self::require_capability();
		check_admin_referer( 'brandgrove_booking_disconnect' );
		BrandGrove_Booking_API::forget( true );
		wp_safe_redirect( self::page_url( 'disconnected' ) );
		exit;
	}

	/**
	 * Refresh status button (POST, nonce).
	 */
	public static function refresh() {
		self::require_capability();
		check_admin_referer( 'brandgrove_booking_refresh' );
		$r = BrandGrove_Booking_API::status( true );
		if ( is_wp_error( $r ) ) {
			set_transient( 'brandgrove_booking_error_' . get_current_user_id(), $r->get_error_message(), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( self::page_url( 'failed' ) );
			exit;
		}
		wp_safe_redirect( self::page_url( 'refreshed' ) );
		exit;
	}

	/**
	 * A small POST form to admin-post.php with a nonce.
	 *
	 * @param string $action  admin-post action.
	 * @param string $label   Button text.
	 * @param string $classes Button classes.
	 */
	private static function action_button( $action, $label, $classes = 'button' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( $action );
		echo '<button type="submit" class="' . esc_attr( $classes ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Format a BrandGrove timestamp (milliseconds) in the site's date format.
	 *
	 * @param mixed $ms Milliseconds since 1970.
	 * @return string
	 */
	private static function date( $ms ) {
		return $ms ? wp_date( get_option( 'date_format' ), (int) floor( (float) $ms / 1000 ) ) : '';
	}

	/**
	 * Plain-language plan status.
	 *
	 * @param array|null $billing Billing summary.
	 * @return string
	 */
	public static function plan_label( $billing ) {
		if ( ! is_array( $billing ) ) {
			return __( 'Unknown', 'brandgrove-booking' );
		}
		if ( ! empty( $billing['exempt'] ) ) {
			return __( 'Complimentary (no charge)', 'brandgrove-booking' );
		}
		$status = isset( $billing['status'] ) ? (string) $billing['status'] : 'none';
		switch ( $status ) {
			case 'trialing':
				$ends = isset( $billing['trial']['endsAt'] ) ? self::date( $billing['trial']['endsAt'] ) : '';
				/* translators: %s: date the free trial ends */
				return $ends ? sprintf( __( 'Free trial, ends %s', 'brandgrove-booking' ), $ends ) : __( 'Free trial', 'brandgrove-booking' );
			case 'active':
				return ! empty( $billing['cancelAtPeriodEnd'] ) ? __( 'Active, cancels at the end of this period', 'brandgrove-booking' ) : __( 'Active', 'brandgrove-booking' );
			case 'past_due':
			case 'unpaid':
				$grace = isset( $billing['pastDue']['graceUntil'] ) ? self::date( $billing['pastDue']['graceUntil'] ) : '';
				/* translators: %s: date booking pauses if the payment is not fixed */
				return $grace ? sprintf( __( 'Payment problem: fix it by %s to keep booking on', 'brandgrove-booking' ), $grace ) : __( 'Payment problem: update your card on BrandGrove', 'brandgrove-booking' );
			case 'canceled':
			case 'paused':
				return __( 'Plan ended: booking is switched off', 'brandgrove-booking' );
			default:
				return __( 'No plan yet: choose one on BrandGrove (7-day free trial)', 'brandgrove-booking' );
		}
	}

	/**
	 * Notice after a redirect.
	 */
	private static function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag set by our own redirects.
		$notice = isset( $_GET['bg_notice'] ) ? sanitize_key( wp_unslash( $_GET['bg_notice'] ) ) : '';
		$map    = array(
			'connected'    => array( 'success', __( 'Connected to BrandGrove. Your booking form is ready to add to any page.', 'brandgrove-booking' ) ),
			'disconnected' => array( 'success', __( 'Disconnected from BrandGrove. Booking forms on this site are hidden until you connect again.', 'brandgrove-booking' ) ),
			'refreshed'    => array( 'success', __( 'Status updated.', 'brandgrove-booking' ) ),
			'cancelled'    => array( 'warning', __( 'Connecting was cancelled on BrandGrove. Nothing was changed.', 'brandgrove-booking' ) ),
			'state'        => array( 'error', __( 'That connect attempt expired or was started in another browser. Please press Connect again.', 'brandgrove-booking' ) ),
			'failed'       => array( 'error', __( 'Could not finish connecting to BrandGrove.', 'brandgrove-booking' ) ),
		);
		if ( ! isset( $map[ $notice ] ) ) {
			return;
		}
		$detail = '';
		if ( 'failed' === $notice ) {
			$detail = (string) get_transient( 'brandgrove_booking_error_' . get_current_user_id() );
			delete_transient( 'brandgrove_booking_error_' . get_current_user_id() );
		}
		echo '<div class="notice notice-' . esc_attr( $map[ $notice ][0] ) . ' is-dismissible"><p>' . esc_html( $map[ $notice ][1] ) . ( $detail ? ' ' . esc_html( $detail ) : '' ) . '</p></div>';
	}

	/**
	 * The connection box: connect button, or business, plan status and billing links.
	 */
	private static function render_connection() {
		echo '<h2>' . esc_html__( 'Your BrandGrove account', 'brandgrove-booking' ) . '</h2>';
		if ( ! BrandGrove_Booking_API::is_connected() ) {
			echo '<p>' . esc_html__( 'Connect this site to your BrandGrove business. You will sign in on BrandGrove (or create a free account there), choose your business, and come straight back here.', 'brandgrove-booking' ) . '</p>';
			echo '<p>' . esc_html__( 'Plans and payments are handled on BrandGrove, never inside WordPress. New accounts start with a 7-day free trial.', 'brandgrove-booking' ) . '</p>';
			self::action_button( 'brandgrove_booking_connect', __( 'Connect to BrandGrove', 'brandgrove-booking' ), 'button button-primary' );
			return;
		}
		$c      = BrandGrove_Booking_API::connection();
		$status = BrandGrove_Booking_API::status();
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Business', 'brandgrove-booking' ) . '</th><td>' . esc_html( isset( $c['business_name'] ) ? $c['business_name'] : '' ) . '</td></tr>';
		if ( is_wp_error( $status ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Status', 'brandgrove-booking' ) . '</th><td><span class="notice-error" style="color:#b32d2e">' . esc_html( $status->get_error_message() ) . '</span><p class="description">' . esc_html__( 'If this keeps happening, press Reconnect.', 'brandgrove-booking' ) . '</p></td></tr>';
			echo '</tbody></table>';
		} else {
			$billing = isset( $status['billing'] ) ? $status['billing'] : null;
			echo '<tr><th scope="row">' . esc_html__( 'Plan', 'brandgrove-booking' ) . '</th><td>' . esc_html( self::plan_label( $billing ) );
			if ( is_array( $billing ) && ! empty( $billing['testMode'] ) ) {
				echo ' <em>' . esc_html__( '(test mode)', 'brandgrove-booking' ) . '</em>';
			}
			echo '</td></tr>';
			$live = ! empty( $status['bookable'] );
			echo '<tr><th scope="row">' . esc_html__( 'Online booking', 'brandgrove-booking' ) . '</th><td>' . ( $live ? esc_html__( 'On: visitors can book', 'brandgrove-booking' ) : esc_html__( 'Not taking bookings yet: finish setup and choose a plan on BrandGrove', 'brandgrove-booking' ) ) . '</td></tr>';
			if ( isset( $status['siteAllowed'] ) && ! $status['siteAllowed'] ) {
				echo '<tr><th scope="row">' . esc_html__( 'This website', 'brandgrove-booking' ) . '</th><td>' . esc_html__( 'Not on your allowed websites in BrandGrove, so the form may not appear here. Press Reconnect to add it.', 'brandgrove-booking' ) . '</td></tr>';
			}
			$links = isset( $status['links'] ) && is_array( $status['links'] ) ? $status['links'] : array();
			echo '</tbody></table><p>';
			if ( ! empty( $links['billing'] ) ) {
				echo '<a class="button button-primary" target="_blank" rel="noopener noreferrer" href="' . esc_url( $links['billing'] ) . '">' . esc_html__( 'Manage plan & billing on BrandGrove', 'brandgrove-booking' ) . '</a> ';
			}
			if ( ! empty( $links['dashboard'] ) ) {
				echo '<a class="button" target="_blank" rel="noopener noreferrer" href="' . esc_url( $links['dashboard'] ) . '">' . esc_html__( 'Services, hours & bookings', 'brandgrove-booking' ) . '</a>';
			}
			echo '</p>';
		}
		echo '<p>';
		self::action_button( 'brandgrove_booking_refresh', __( 'Refresh status', 'brandgrove-booking' ) );
		self::action_button( 'brandgrove_booking_connect', __( 'Reconnect', 'brandgrove-booking' ) );
		self::action_button( 'brandgrove_booking_disconnect', __( 'Disconnect', 'brandgrove-booking' ), 'button button-link-delete' );
		echo '</p>';
	}

	/**
	 * Settings → BrandGrove Booking.
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$connected = BrandGrove_Booking_API::is_connected();
		echo '<div class="wrap"><h1>' . esc_html__( 'BrandGrove Booking', 'brandgrove-booking' ) . '</h1>';
		self::render_notice();
		// No settings_errors() call here: this page is under Settings (options-general.php), and WordPress already prints
		// the settings errors from wp-admin/admin-header.php -> options-head.php. Calling it again showed the bad-key
		// message twice (P6).
		self::render_connection();

		echo '<h2>' . esc_html__( 'Add booking to your site', 'brandgrove-booking' ) . '</h2>';
		echo '<p>' . esc_html__( 'In the block editor, add the "BrandGrove Booking" block. In classic pages or widgets, use this shortcode:', 'brandgrove-booking' ) . ' <code>[brandgrove_booking]</code></p>';

		echo '<form action="options.php" method="post">';
		settings_fields( 'brandgrove_booking' );
		if ( BrandGrove_Booking_WooCommerce::active() ) {
			BrandGrove_Booking_WooCommerce::render_settings();
		}
		echo '<h2>' . esc_html__( 'Advanced', 'brandgrove-booking' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="brandgrove_booking_key">' . esc_html__( 'Embed key', 'brandgrove-booking' ) . '</label></th><td>';
		echo '<input name="brandgrove_booking_key" id="brandgrove_booking_key" type="text" class="regular-text code" value="' . esc_attr( brandgrove_booking_saved_key() ) . '" placeholder="bgpk_…" autocomplete="off"' . ( $connected ? ' readonly' : '' ) . '>';
		echo '<p class="description">' . ( $connected ? esc_html__( 'Set by your BrandGrove connection.', 'brandgrove-booking' ) : esc_html__( 'Only needed if you are not connecting: paste the public key from Website booking in BrandGrove.', 'brandgrove-booking' ) ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="brandgrove_booking_host">' . esc_html__( 'Booking host', 'brandgrove-booking' ) . '</label></th><td>';
		echo '<input name="brandgrove_booking_host" id="brandgrove_booking_host" type="url" class="regular-text code" value="' . esc_attr( brandgrove_booking_host() ) . '"' . ( defined( 'BRANDGROVE_BOOKING_HOST' ) ? ' readonly' : '' ) . '>';
		echo '<p class="description">' . esc_html__( 'Leave as is unless BrandGrove support asks you to change it.', 'brandgrove-booking' ) . '</p></td></tr>';
		echo '</tbody></table>';
		submit_button();
		echo '</form>';
		self::render_help_links();
		echo '</div>';
	}

	/**
	 * Small Terms, Privacy policy and Support links at the bottom of the settings page (P19), like the Wix and Shopify apps.
	 */
	private static function render_help_links() {
		$sep  = ' <span aria-hidden="true">&middot;</span> ';
		$out  = '<p class="description brandgrove-booking-help-links" style="margin-top:24px">';
		$out .= '<a href="https://book.brandgrove.net/terms" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms', 'brandgrove-booking' ) . '</a>' . $sep;
		$out .= '<a href="https://book.brandgrove.net/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy policy', 'brandgrove-booking' ) . '</a>' . $sep;
		$out .= '<a href="mailto:support@brandgrove.net">' . esc_html__( 'Support', 'brandgrove-booking' ) . '</a>: <a href="mailto:support@brandgrove.net">support&#64;brandgrove.net</a>';
		$out .= '</p>';
		echo wp_kses(
			$out,
			array(
				'p'    => array(
					'class' => true,
					'style' => true,
				),
				'a'    => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
				'span' => array(
					'aria-hidden' => true,
				),
			)
		);
	}
}
