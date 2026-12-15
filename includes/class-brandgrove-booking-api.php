<?php
/**
 * Talks to BrandGrove's WordPress integration API (server to server).
 *
 * The connection is set up by the site owner on BrandGrove (one-time code + PKCE). After that every
 * request is signed with this site's own secret:
 *   x-bg-link-site:      site id
 *   x-bg-link-timestamp: unix seconds
 *   x-bg-link-signature: hex HMAC-SHA256( secret, "{timestamp}\nPOST\n{path}\n{sha256hex(body)}" )
 * No visitor or customer data is ever sent from WordPress.
 *
 * @package BrandGrove_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * BrandGrove API client.
 */
class BrandGrove_Booking_API {

	const PREFIX = '/api/integrations/wordpress/';

	/**
	 * True while this class saves the embed key from BrandGrove (the settings sanitizer lets that through).
	 *
	 * @var bool
	 */
	public static $saving_key = false;

	/**
	 * Stored connection details (site id, business id and name). Not secret.
	 *
	 * @return array
	 */
	public static function connection() {
		$c = get_option( 'brandgrove_booking_connection', array() );
		return is_array( $c ) ? $c : array();
	}

	/**
	 * Whether this site is connected to a BrandGrove business.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$c = self::connection();
		return ! empty( $c['site_id'] ) && '' !== (string) get_option( 'brandgrove_booking_site_secret', '' );
	}

	/**
	 * URL-safe base64 without padding.
	 *
	 * @param string $bytes Raw bytes.
	 * @return string
	 */
	public static function b64url( $bytes ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE (RFC 7636) needs base64url, not obfuscation.
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}

	/**
	 * A fresh PKCE verifier and its S256 challenge.
	 *
	 * @return array{verifier:string,challenge:string}
	 */
	public static function pkce() {
		$verifier = self::b64url( random_bytes( 32 ) );
		return array(
			'verifier'  => $verifier,
			'challenge' => self::b64url( hash( 'sha256', $verifier, true ) ),
		);
	}

	/**
	 * The request signature (same scheme as the BrandGrove server's signed-link.mjs).
	 *
	 * @param string $secret    Site secret.
	 * @param int    $timestamp Unix seconds.
	 * @param string $path      Request path.
	 * @param string $body      Raw JSON body.
	 * @return string
	 */
	public static function signature( $secret, $timestamp, $path, $body ) {
		return hash_hmac( 'sha256', $timestamp . "\nPOST\n" . $path . "\n" . hash( 'sha256', $body ), $secret );
	}

	/**
	 * POST to the BrandGrove API.
	 *
	 * @param string $action  token | summary | disconnect.
	 * @param array  $payload JSON body.
	 * @param bool   $signed  Sign with the site secret.
	 * @param array  $args    Extra wp_remote_post args (for example 'blocking' => false).
	 * @return array|WP_Error Decoded JSON body on HTTP 200.
	 */
	public static function request( $action, $payload = array(), $signed = true, $args = array() ) {
		$url     = brandgrove_booking_host() . self::PREFIX . $action;
		$path    = (string) wp_parse_url( $url, PHP_URL_PATH );
		$body    = empty( $payload ) ? '{}' : (string) wp_json_encode( $payload );
		$headers = array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		);
		if ( $signed ) {
			$c      = self::connection();
			$secret = (string) get_option( 'brandgrove_booking_site_secret', '' );
			if ( empty( $c['site_id'] ) || '' === $secret ) {
				return new WP_Error( 'brandgrove_not_connected', __( 'This site is not connected to BrandGrove.', 'brandgrove-booking' ) );
			}
			$ts                             = time();
			$headers['X-BG-Link-Site']      = (string) $c['site_id'];
			$headers['X-BG-Link-Timestamp'] = (string) $ts;
			$headers['X-BG-Link-Signature'] = self::signature( $secret, $ts, $path, $body );
		}
		$response = wp_remote_post(
			$url,
			array_merge(
				array(
					'timeout'     => 15,
					'redirection' => 0,
					'headers'     => $headers,
					'body'        => $body,
					'user-agent'  => 'BrandGrove-Booking/' . BRANDGROVE_BOOKING_VERSION . '; ' . home_url( '/' ),
				),
				$args
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( isset( $args['blocking'] ) && false === $args['blocking'] ) {
			return array();
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) ) {
			$message = is_array( $data ) && isset( $data['error'] ) ? sanitize_text_field( (string) $data['error'] ) : __( 'BrandGrove did not answer as expected. Try again in a minute.', 'brandgrove-booking' );
			return new WP_Error( 'brandgrove_http_' . $code, $message, array( 'status' => $code ) );
		}
		return $data;
	}

	/**
	 * Swap the one-time code from BrandGrove for this site's id and secret, and save them.
	 *
	 * @param string $code     One-time code.
	 * @param string $verifier PKCE verifier.
	 * @return array|WP_Error Summary.
	 */
	public static function exchange( $code, $verifier ) {
		$data = self::request(
			'token',
			array(
				'code'     => $code,
				'verifier' => $verifier,
				'siteUrl'  => home_url(),
			),
			false
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$site_id = isset( $data['siteId'] ) ? (string) $data['siteId'] : '';
		$secret  = isset( $data['siteSecret'] ) ? (string) $data['siteSecret'] : '';
		if ( ! preg_match( '/^wps_[a-f0-9]{24}$/', $site_id ) || ! preg_match( '/^[a-f0-9]{64}$/', $secret ) ) {
			return new WP_Error( 'brandgrove_bad_token', __( 'BrandGrove sent an unexpected answer. Please try connecting again.', 'brandgrove-booking' ) );
		}
		update_option( 'brandgrove_booking_site_secret', $secret, false );
		unset( $data['siteSecret'] );
		self::save_summary( $data );
		return $data;
	}

	/**
	 * Store the parts of a summary the plugin uses, and cache the full status for the settings page.
	 *
	 * @param array $data Summary from BrandGrove.
	 */
	public static function save_summary( $data ) {
		$c = self::connection();
		update_option(
			'brandgrove_booking_connection',
			array(
				'site_id'       => isset( $data['siteId'] ) ? sanitize_text_field( (string) $data['siteId'] ) : ( isset( $c['site_id'] ) ? $c['site_id'] : '' ),
				'business_id'   => isset( $data['businessId'] ) ? sanitize_text_field( (string) $data['businessId'] ) : '',
				'business_name' => isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '',
				'connected_at'  => isset( $c['connected_at'] ) ? (int) $c['connected_at'] : time(),
			),
			false
		);
		if ( isset( $data['embedKey'] ) && brandgrove_booking_valid_key( $data['embedKey'] ) ) {
			self::$saving_key = true;
			update_option( 'brandgrove_booking_key', $data['embedKey'] );
			self::$saving_key = false;
		}
		set_transient( 'brandgrove_booking_status', $data, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * Current plan and setup status (cached for 10 minutes unless $fresh).
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array|WP_Error
	 */
	public static function status( $fresh = false ) {
		if ( ! self::is_connected() ) {
			return new WP_Error( 'brandgrove_not_connected', __( 'This site is not connected to BrandGrove.', 'brandgrove-booking' ) );
		}
		$cached = get_transient( 'brandgrove_booking_status' );
		if ( ! $fresh && is_array( $cached ) ) {
			return $cached;
		}
		$data = self::request( 'summary' );
		if ( is_wp_error( $data ) ) {
			// Keep the connection: a wrong server clock or a short outage must not disconnect the site. The settings page offers Reconnect.
			return $data;
		}
		self::save_summary( $data );
		return $data;
	}

	/**
	 * Disconnect: tell BrandGrove to revoke this site's secret (best effort), then forget the connection.
	 *
	 * @param bool $notify Call BrandGrove first.
	 */
	public static function forget( $notify = true ) {
		if ( $notify && self::is_connected() ) {
			self::request( 'disconnect', array(), true, array( 'timeout' => 5 ) );
		}
		delete_option( 'brandgrove_booking_connection' );
		delete_option( 'brandgrove_booking_site_secret' );
		delete_option( 'brandgrove_booking_key' );
		delete_transient( 'brandgrove_booking_status' );
	}
}
