<?php
/**
 * Calls to the QRavate integrations API (/api/integrations/v1), with the store's token.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Small JSON client over the WordPress HTTP API.
 */
final class Api_Client {

	const PREFIX = '/api/integrations/v1';

	/**
	 * Address of QRavate for calls from this server. Equal to QRAVATE_BASE_URL, except in a development setup where the
	 * server reaches QRavate at another address than the browser (QRAVATE_API_URL in wp-config.php).
	 *
	 * @return string
	 */
	public static function server_url() {
		return untrailingslashit( defined( 'QRAVATE_API_URL' ) ? QRAVATE_API_URL : QRAVATE_BASE_URL );
	}

	/**
	 * Address of QRavate in the browser (authorization, links to the workspace).
	 *
	 * @return string
	 */
	public static function app_url() {
		return untrailingslashit( QRAVATE_BASE_URL );
	}

	/**
	 * Headers sent with every call: language of the admin (QRavate answers in it), and versions for support.
	 *
	 * @return array
	 */
	public static function base_headers() {
		$wc = defined( 'WC_VERSION' ) ? WC_VERSION : '-';
		return array(
			'Accept'          => 'application/json',
			'Accept-Language' => str_replace( '_', '-', get_user_locale() ),
			'User-Agent'      => sprintf( 'QRavate-WordPress/%s; WordPress/%s; WooCommerce/%s', QRAVATE_VERSION, get_bloginfo( 'version' ), $wc ),
		);
	}

	/**
	 * Authenticated call. On an expired token, refreshes it once and retries.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under /api/integrations/v1.
	 * @param array|null $body   JSON body.
	 * @param array      $query  Query parameters.
	 * @return array{status:int, body:array}|\WP_Error
	 */
	public static function request( $method, $path, $body = null, array $query = array() ) {
		if ( ! Connection::is_active() ) {
			return new \WP_Error( 'qravate_not_connected', __( 'The store is not connected to QRavate.', 'qravate' ) );
		}
		$response = self::send( $method, $path, $body, $query, Oauth::access_token() );
		if ( ! is_wp_error( $response ) && 401 === $response['status'] && 'invalid_token' === self::error_code( $response ) ) {
			$response = self::send( $method, $path, $body, $query, Oauth::access_token( true ) );
		}
		if ( ! is_wp_error( $response ) && 401 === $response['status'] ) {
			// Revoked on QRavate's side: the store was disconnected from the workspace.
			Connection::update( array( 'state' => Connection::REVOKED ) );
		}
		return $response;
	}

	/**
	 * One HTTP call.
	 *
	 * @param string      $method HTTP method.
	 * @param string      $path   Path under the API prefix.
	 * @param array|null  $body   JSON body.
	 * @param array       $query  Query parameters.
	 * @param string|null $token  Access token.
	 * @return array{status:int, body:array}|\WP_Error
	 */
	private static function send( $method, $path, $body, array $query, $token ) {
		if ( ! $token ) {
			return new \WP_Error( 'qravate_no_token', __( 'The connection to QRavate has expired. Connect the store again.', 'qravate' ) );
		}
		$url     = add_query_arg( array_map( 'rawurlencode', $query ), self::server_url() . self::PREFIX . $path );
		$headers = self::base_headers() + array( 'Authorization' => 'Bearer ' . $token );
		$args    = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => $headers,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => is_array( $decoded ) ? $decoded : array(),
		);
	}

	/**
	 * Error code of a response (error.code), or ''.
	 *
	 * @param array $response Response of request().
	 * @return string
	 */
	public static function error_code( array $response ) {
		return isset( $response['body']['error']['code'] ) ? (string) $response['body']['error']['code'] : '';
	}

	/**
	 * Error message of a response, in the admin's language (QRavate translates it), or a generic one.
	 *
	 * @param array|\WP_Error $response Response of request().
	 * @return string
	 */
	public static function error_message( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		if ( isset( $response['body']['error']['message'] ) ) {
			return (string) $response['body']['error']['message'];
		}
		/* translators: %d: HTTP status code. */
		return sprintf( __( 'QRavate answered with an unexpected error (%d).', 'qravate' ), $response['status'] );
	}
}
