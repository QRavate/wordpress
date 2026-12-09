<?php
/**
 * The store's connection to QRavate, kept in one option (not autoloaded). Tokens are encrypted (Vault).
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * State of the connection: connected, paused because the site moved, or revoked.
 */
final class Connection {

	const OPTION = 'qravate_connection';

	/** Connected and syncing. */
	const CONNECTED = 'connected';
	/** The site address changed since the connection (copy or migration): sync paused until the admin decides. */
	const SITE_MOVED = 'site_moved';
	/** Disconnected on QRavate's side (token revoked, store disconnected from the workspace). */
	const REVOKED = 'revoked';

	/**
	 * Raw stored data.
	 *
	 * @return array
	 */
	public static function data() {
		$data = get_option( self::OPTION, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Merges values into the stored data.
	 *
	 * @param array $values Values to save.
	 */
	public static function update( array $values ) {
		update_option( self::OPTION, array_merge( self::data(), $values ), false );
	}

	/**
	 * Current state: one of the constants, or '' when the store was never connected.
	 *
	 * @return string
	 */
	public static function state() {
		$data = self::data();
		if ( empty( $data['refresh'] ) ) {
			return '';
		}
		$state = isset( $data['state'] ) ? $data['state'] : self::CONNECTED;
		if ( self::CONNECTED === $state && ! Site_Identity::same( isset( $data['site'] ) ? $data['site'] : '', home_url() ) ) {
			return self::SITE_MOVED;
		}
		return $state;
	}

	/**
	 * Whether the store can sync now.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return self::CONNECTED === self::state();
	}

	/**
	 * Saves new tokens.
	 *
	 * @param array $tokens Token endpoint response (access_token, refresh_token, expires_in).
	 */
	public static function save_tokens( array $tokens ) {
		$vault  = Vault::site();
		$values = array(
			'access'     => $vault->seal( (string) $tokens['access_token'] ),
			'expires_at' => time() + ( isset( $tokens['expires_in'] ) ? (int) $tokens['expires_in'] : 3600 ),
		);
		if ( ! empty( $tokens['refresh_token'] ) ) {
			$values['refresh'] = $vault->seal( (string) $tokens['refresh_token'] );
		}
		self::update( $values );
	}

	/**
	 * Decrypted token ('access' or 'refresh'), or null.
	 *
	 * @param string $kind Token kind.
	 * @return string|null
	 */
	public static function token( $kind ) {
		$data = self::data();
		return empty( $data[ $kind ] ) ? null : Vault::site()->open( $data[ $kind ] );
	}

	/**
	 * Same store at a new address (migration): sync resumes here.
	 */
	public static function adopt_current_site() {
		self::update(
			array(
				'site'  => Site_Identity::fingerprint( home_url() ),
				'state' => self::CONNECTED,
			)
		);
	}

	/**
	 * Forgets the connection in this site only, without telling QRavate (a copy must not disconnect the real store).
	 * The OAuth client registration is kept for the next connection.
	 */
	public static function forget() {
		$data = self::data();
		update_option(
			self::OPTION,
			array_intersect_key( $data, array_flip( array( 'client_id', 'redirect_uri' ) ) ),
			false
		);
	}
}
