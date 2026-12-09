<?php
/**
 * What the plugin keeps on each product: QRavate's answer for its GTIN. Written with save_meta_data(), which does not
 * fire the product update hooks (no sync loop).
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Per-product status, QR code and links.
 */
final class Product_Meta {

	const GTIN    = '_qravate_gtin';
	const STATUS  = '_qravate_status';
	const QR      = '_qravate_qr';
	const ELABEL  = '_qravate_elabel_url';
	const MANAGE  = '_qravate_manage_url';
	const ERROR   = '_qravate_error';
	const SYNCED  = '_qravate_synced_at';
	const SVG     = '_qravate_svg';
	const SVG_FOR = '_qravate_svg_code';

	/** Local status: the GTIN field holds something that is not a valid GTIN (never sent). */
	const INVALID_GTIN = 'invalid_gtin';

	/**
	 * Saves QRavate's representation of the product (ShopProduct in the API).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param array       $remote  Product as returned by QRavate.
	 * @return bool Whether the product needs its QR image (active, and no image for this code yet).
	 */
	public static function apply( $product, array $remote ) {
		$qr = isset( $remote['qr'] ) && is_array( $remote['qr'] ) ? $remote['qr'] : null;
		$product->update_meta_data( self::GTIN, (string) $remote['gtin'] );
		$product->update_meta_data( self::STATUS, (string) $remote['status'] );
		$product->update_meta_data( self::QR, $qr ? array_intersect_key( $qr, array_flip( array( 'id', 'code', 'gs1_link' ) ) ) : array() );
		$product->update_meta_data( self::ELABEL, isset( $remote['elabel_url'] ) ? esc_url_raw( (string) $remote['elabel_url'] ) : '' );
		$product->update_meta_data( self::MANAGE, isset( $remote['manage_url'] ) ? esc_url_raw( (string) $remote['manage_url'] ) : '' );
		$product->update_meta_data( self::SYNCED, time() );
		$product->delete_meta_data( self::ERROR );
		$product->save_meta_data();
		return 'active' === $remote['status'] && $qr && $product->get_meta( self::SVG_FOR ) !== $qr['code'];
	}

	/**
	 * Records an error for this product (invalid GTIN, product refused by QRavate).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param string      $status  Status to show.
	 * @param string      $message Message in the admin's language.
	 */
	public static function fail( $product, $status, $message ) {
		$product->update_meta_data( self::STATUS, $status );
		$product->update_meta_data( self::ERROR, $message );
		$product->update_meta_data( self::SYNCED, time() );
		$product->save_meta_data();
	}

	/**
	 * Saves the QR code image (SVG with the design chosen in QRavate).
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param string      $code    Short code of the QR it belongs to.
	 * @param string      $svg     SVG markup.
	 */
	public static function save_image( $product, $code, $svg ) {
		$product->update_meta_data( self::SVG, $svg );
		$product->update_meta_data( self::SVG_FOR, $code );
		$product->save_meta_data();
	}

	/**
	 * Status of the product, or '' if it was never synced.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string
	 */
	public static function status( $product ) {
		return (string) $product->get_meta( self::STATUS );
	}

	/**
	 * Label of a status, in the admin's language.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function label( $status ) {
		$labels = array(
			'active'           => __( 'QR code active', 'qravate' ),
			'paused'           => __( 'Paused in QRavate', 'qravate' ),
			'inactive'         => __( 'Inactive (plan)', 'qravate' ),
			'deleted'          => __( 'Deleted in QRavate', 'qravate' ),
			'blocked'          => __( 'Blocked', 'qravate' ),
			'quota_reached'    => __( 'Waiting: plan limit reached', 'qravate' ),
			'queued'           => __( 'Waiting: QR code being created', 'qravate' ),
			'error'            => __( 'Error', 'qravate' ),
			self::INVALID_GTIN => __( 'Invalid GTIN', 'qravate' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : __( 'Not synced', 'qravate' );
	}

	/**
	 * Deletes everything the plugin saved on products (uninstall).
	 */
	public static function delete_all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup at uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_qravate_' ) . '%' ) );
	}
}
