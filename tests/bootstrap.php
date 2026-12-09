<?php
/**
 * Unit tests: the classes that do not depend on WordPress, with the few WordPress functions they use.
 *
 * @package QRavate
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}
}

require_once dirname( __DIR__ ) . '/includes/class-autoloader.php';
QRavate\Autoloader::register();
