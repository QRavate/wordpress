<?php
/**
 * GTIN checks, done before sending anything: QRavate refuses an invalid GTIN anyway.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * GTIN-8, GTIN-12 (UPC), GTIN-13 (EAN) and GTIN-14, with their check digit.
 */
final class Gtin {

	/**
	 * GTIN-14 of a value typed in a product, or null when it is not a valid GTIN.
	 *
	 * @param mixed $value Value of the product's GTIN field.
	 * @return string|null
	 */
	public static function normalize( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$digits = preg_replace( '/[\s.\-]/', '', (string) $value );
		if ( ! preg_match( '/^\d+$/', $digits ) || ! in_array( strlen( $digits ), array( 8, 12, 13, 14 ), true ) ) {
			return null;
		}
		$gtin = str_pad( $digits, 14, '0', STR_PAD_LEFT );
		return self::check_digit( substr( $gtin, 0, 13 ) ) === (int) $gtin[13] ? $gtin : null;
	}

	/**
	 * Check digit of the first 13 digits of a GTIN-14 (GS1 modulo 10).
	 *
	 * @param string $body Thirteen digits.
	 * @return int
	 */
	public static function check_digit( $body ) {
		$sum = 0;
		for ( $i = 0; $i < 13; $i++ ) {
			$sum += (int) $body[ $i ] * ( 0 === $i % 2 ? 3 : 1 );
		}
		return ( 10 - $sum % 10 ) % 10;
	}
}
