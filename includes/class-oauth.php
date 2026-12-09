<?php
/**
 * Connection to QRavate with OAuth 2.1: dynamic client registration, PKCE, scope products:sync.
 * No key to copy: the admin signs in to QRavate and chooses the workspace.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Authorization, token exchange and refresh.
 */
final class Oauth {

	const SCOPE         = 'products:sync';
	const CALLBACK      = 'qravate_oauth';
	const STATE_TTL     = 900;
	const LOCK_OPTION   = 'qravate_refresh_lock';
	const LOCK_DURATION = 30;

	/**
	 * Return address of the authorization, in this site's admin.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=' . self::CALLBACK );
	}

	/**
	 * OAuth client of this site, registered once (and again if the site's address changed).
	 *
	 * @return string|\WP_Error Client identifier.
	 */
	public static function client_id() {
		$data     = Connection::data();
		$redirect = self::redirect_uri();
		if ( ! empty( $data['client_id'] ) && isset( $data['redirect_uri'] ) && $data['redirect_uri'] === $redirect ) {
			return $data['client_id'];
		}
		if ( ! self::secure_admin( $redirect ) ) {
			return new \WP_Error( 'qravate_https', __( 'Your site’s admin must use HTTPS to connect to QRavate (an address starting with https://). Enable HTTPS with your host, then try again.', 'qravate' ) );
		}
		$response = wp_remote_post(
			Api_Client::server_url() . '/oauth/register',
			array(
				'timeout' => 20,
				'headers' => Api_Client::base_headers() + array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'client_name'                => 'QRavate for WooCommerce',
						'client_uri'                 => home_url(),
						'redirect_uris'              => array( $redirect ),
						'grant_types'                => array( 'authorization_code', 'refresh_token' ),
						'response_types'             => array( 'code' ),
						'token_endpoint_auth_method' => 'none',
					)
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['client_id'] ) ) {
			return new \WP_Error( 'qravate_register', __( 'QRavate could not register this store. Try again in a few minutes.', 'qravate' ) );
		}
		Connection::update(
			array(
				'client_id'    => $body['client_id'],
				'redirect_uri' => $redirect,
			)
		);
		return $body['client_id'];
	}

	/**
	 * OAuth 2.1 only allows a return address over HTTPS, or over HTTP on the machine itself (development).
	 *
	 * @param string $url Return address.
	 * @return bool
	 */
	public static function secure_admin( $url ) {
		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		return isset( $parts['scheme'] ) && ( 'https' === $parts['scheme'] || in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) );
	}

	/**
	 * Address of QRavate's authorization page, for the current admin.
	 *
	 * @return string|\WP_Error
	 */
	public static function authorize_url() {
		$client_id = self::client_id();
		if ( is_wp_error( $client_id ) ) {
			return $client_id;
		}
		$state    = Pkce::random( 16 );
		$verifier = Pkce::random();
		set_transient(
			'qravate_oauth_' . $state,
			array(
				'verifier' => $verifier,
				'user'     => get_current_user_id(),
			),
			self::STATE_TTL
		);
		return add_query_arg(
			array(
				'response_type'         => 'code',
				'client_id'             => rawurlencode( $client_id ),
				'redirect_uri'          => rawurlencode( self::redirect_uri() ),
				'scope'                 => rawurlencode( self::SCOPE ),
				'state'                 => $state,
				'code_challenge'        => Pkce::challenge( $verifier ),
				'code_challenge_method' => 'S256',
				'platform'              => 'woocommerce',
				'ui_locales'            => rawurlencode( str_replace( '_', '-', get_user_locale() ) ),
			),
			Api_Client::app_url() . '/oauth/authorize'
		);
	}

	/**
	 * Return from QRavate (admin-post.php?action=qravate_oauth): checks the state, exchanges the code, saves the tokens.
	 *
	 * @return true|\WP_Error
	 */
	public static function handle_callback() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth return: the one-time state plays the nonce's role.
		$state = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : '';
		$saved = $state ? get_transient( 'qravate_oauth_' . $state ) : false;
		if ( ! is_array( $saved ) || get_current_user_id() !== (int) $saved['user'] ) {
			return new \WP_Error( 'qravate_state', __( 'This connection request has expired. Start again from the QRavate settings.', 'qravate' ) );
		}
		delete_transient( 'qravate_oauth_' . $state );
		if ( isset( $_GET['error'] ) ) {
			return new \WP_Error( 'qravate_denied', __( 'The connection was cancelled in QRavate.', 'qravate' ) );
		}
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' === $code ) {
			return new \WP_Error( 'qravate_code', __( 'QRavate did not return an authorization code.', 'qravate' ) );
		}
		$tokens = self::token_request(
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'redirect_uri'  => self::redirect_uri(),
				'client_id'     => Connection::data()['client_id'],
				'code_verifier' => $saved['verifier'],
			)
		);
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}
		Connection::update(
			array(
				'state'        => Connection::CONNECTED,
				'site'         => Site_Identity::fingerprint( home_url() ),
				'connected_at' => time(),
				'user'         => get_current_user_id(),
			)
		);
		Connection::save_tokens( $tokens );
		return true;
	}

	/**
	 * Valid access token, refreshed when it expires within a minute (or when forced).
	 *
	 * @param bool $force Refresh even if the token still looks valid (QRavate refused it).
	 * @return string|null
	 */
	public static function access_token( $force = false ) {
		$data = Connection::data();
		if ( ! $force && ! empty( $data['access'] ) && isset( $data['expires_at'] ) && $data['expires_at'] > time() + 60 ) {
			return Connection::token( 'access' );
		}
		return self::refresh( isset( $data['access'] ) ? $data['access'] : '' );
	}

	/**
	 * Refreshes the tokens under a lock: QRavate rotates the refresh token, and two refreshes at once (cron and an admin
	 * page) would disconnect the store.
	 *
	 * @param string $seen Sealed access token the caller had: if it changed meanwhile, another request refreshed it.
	 * @return string|null
	 */
	private static function refresh( $seen ) {
		if ( ! add_option( self::LOCK_OPTION, time() + self::LOCK_DURATION, '', false ) ) {
			if ( (int) get_option( self::LOCK_OPTION ) < time() ) {
				delete_option( self::LOCK_OPTION );
				return self::refresh( $seen );
			}
			// Another request is refreshing: wait for its result.
			for ( $i = 0; $i < 10; $i++ ) {
				usleep( 500000 );
				wp_cache_delete( Connection::OPTION, 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				$data = Connection::data();
				if ( isset( $data['access'] ) && $data['access'] !== $seen ) {
					return Connection::token( 'access' );
				}
			}
			return null;
		}
		try {
			$refresh = Connection::token( 'refresh' );
			if ( ! $refresh ) {
				Connection::update( array( 'state' => Connection::REVOKED ) );
				return null;
			}
			$tokens = self::token_request(
				array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $refresh,
					'client_id'     => Connection::data()['client_id'],
				)
			);
			if ( is_wp_error( $tokens ) ) {
				if ( 'qravate_invalid_grant' === $tokens->get_error_code() ) {
					Connection::update( array( 'state' => Connection::REVOKED ) );
				}
				return null;
			}
			Connection::save_tokens( $tokens );
			return $tokens['access_token'];
		} finally {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Call to the token endpoint.
	 *
	 * @param array $form Form fields.
	 * @return array|\WP_Error Token response.
	 */
	private static function token_request( array $form ) {
		$response = wp_remote_post(
			Api_Client::server_url() . '/oauth/token',
			array(
				'timeout' => 20,
				'headers' => Api_Client::base_headers(),
				'body'    => $form,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			$invalid = isset( $body['error'] ) && 'invalid_grant' === $body['error'];
			return new \WP_Error( $invalid ? 'qravate_invalid_grant' : 'qravate_token', __( 'QRavate refused the connection. Connect the store again.', 'qravate' ) );
		}
		return $body;
	}

	/**
	 * Disconnects the store on both sides (QRavate revokes the token; the catalogue and QR codes stay in QRavate).
	 * Only from the connected site: a copy forgets the connection without revoking it (Connection::forget()).
	 */
	public static function disconnect() {
		if ( Connection::is_active() ) {
			Api_Client::request( 'DELETE', '/connection' );
		}
		Connection::forget();
	}
}
