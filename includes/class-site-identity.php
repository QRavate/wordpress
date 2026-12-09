<?php
/**
 * Detects a copy of the site (staging, clone, migration): the copy shares the database, hence the connection.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Address of the site the store was connected from, compared with the current one.
 */
final class Site_Identity {

	/**
	 * Comparable form of a site address: host and path, without scheme, "www." or trailing slash.
	 *
	 * @param string $url Site address (home_url()).
	 * @return string
	 */
	public static function fingerprint( $url ) {
		$parts = wp_parse_url( strtolower( trim( (string) $url ) ) );
		$host  = isset( $parts['host'] ) ? preg_replace( '/^www\./', '', $parts['host'] ) : '';
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path  = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';
		return $host . $port . $path;
	}

	/**
	 * Whether two addresses are the same site.
	 *
	 * @param string $connected Fingerprint saved when the store was connected.
	 * @param string $current   Current site address.
	 * @return bool
	 */
	public static function same( $connected, $current ) {
		return '' !== $connected && self::fingerprint( $current ) === $connected;
	}
}
