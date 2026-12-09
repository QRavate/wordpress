<?php
/**
 * PKCE (RFC 7636): the connection needs no secret stored in the store.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Code verifier, challenge and state of one authorization.
 */
final class Pkce {

	/**
	 * Random URL-safe string (43 characters for 32 bytes).
	 *
	 * @param int $bytes Number of random bytes.
	 * @return string
	 */
	public static function random( $bytes = 32 ) {
		return self::base64url( random_bytes( $bytes ) );
	}

	/**
	 * S256 challenge of a verifier.
	 *
	 * @param string $verifier Code verifier.
	 * @return string
	 */
	public static function challenge( $verifier ) {
		return self::base64url( hash( 'sha256', $verifier, true ) );
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $data Binary data.
	 * @return string
	 */
	private static function base64url( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- RFC 7636 encoding, not obfuscation.
	}
}
