<?php
/**
 * Reads the store's catalogue: published products and variations that have a GTIN (WooCommerce's
 * "GTIN, UPC, EAN, or ISBN" field, WooCommerce 9.2 and later).
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Products to sync, page by page, and their representation for QRavate.
 */
final class Catalog {

	const GTIN_META = '_global_unique_id';

	/**
	 * Product IDs with a GTIN, by ascending ID, after a given ID.
	 *
	 * @param int $after Last ID of the previous page (0 to start).
	 * @param int $limit Page size.
	 * @return int[]
	 */
	public static function ids_after( $after, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keyset pagination over postmeta, not cacheable.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> ''
				 WHERE p.post_type IN ('product', 'product_variation') AND p.post_status = 'publish' AND p.ID > %d
				 ORDER BY p.ID ASC LIMIT %d",
				self::GTIN_META,
				$after,
				$limit
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Number of products and variations with a GTIN (progress of the first sync).
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- progress counter.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> ''
				 WHERE p.post_type IN ('product', 'product_variation') AND p.post_status = 'publish'",
				self::GTIN_META
			)
		);
	}

	/**
	 * GTIN field of a product, as typed.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return string
	 */
	public static function raw_gtin( $product ) {
		return method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : (string) $product->get_meta( self::GTIN_META );
	}

	/**
	 * Whether a product is sold on its own: not a variable product's parent, published, and (for a variation) with a
	 * published parent.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	public static function is_syncable( $product ) {
		if ( ! $product || $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) || 'publish' !== $product->get_status() ) {
			return false;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			return $parent && 'publish' === $parent->get_status();
		}
		return true;
	}

	/**
	 * Product as QRavate expects it (ShopProductInput), or null without a valid GTIN.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array|null
	 */
	public static function item( $product ) {
		$gtin = Gtin::normalize( self::raw_gtin( $product ) );
		if ( ! $gtin ) {
			return null;
		}
		$image_id = $product->get_image_id();
		if ( ! $image_id && $product->get_parent_id() ) {
			$parent   = wc_get_product( $product->get_parent_id() );
			$image_id = $parent ? $parent->get_image_id() : 0;
		}
		$item  = array(
			'gtin'        => $gtin,
			'name'        => wp_strip_all_tags( $product->get_name() ),
			'product_url' => $product->get_permalink(),
		);
		$image = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
		// QRavate only accepts an image over HTTPS; without it the product is still synced.
		if ( $image && 0 === strpos( $image, 'https://' ) ) {
			$item['image_url'] = $image;
		}
		return $item;
	}
}
