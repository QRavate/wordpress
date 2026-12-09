<?php
/**
 * Encryption of the tokens kept in the database: a copied database or backup does not leak a usable token.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Secretbox (libsodium, or the sodium_compat shipped with WordPress), with a key derived from the site's salts.
 */
final class Vault {

	/**
	 * Key material (32 bytes).
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Vault with a given secret: the site's salts in production, any string in tests.
	 *
	 * @param string $secret Secret the key is derived from.
	 */
	public function __construct( $secret ) {
		$this->key = hash( 'sha256', 'qravate-tokens|' . $secret, true );
	}

	/**
	 * Vault of this site.
	 *
	 * @return self
	 */
	public static function site() {
		return new self( wp_salt( 'auth' ) . wp_salt( 'secure_auth' ) );
	}

	/**
	 * Encrypted value, printable.
	 *
	 * @param string $plain Value to protect.
	 * @return string
	 */
	public function seal( $plain ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, $this->key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- storage of binary ciphertext.
	}

	/**
	 * Decrypted value, or null when it cannot be read (other key: salts changed, other site).
	 *
	 * @param string $sealed Value returned by seal().
	 * @return string|null
	 */
	public function open( $sealed ) {
		$raw = base64_decode( (string) $sealed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- storage of binary ciphertext.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $this->key );
		return false === $plain ? null : $plain;
	}
}
