<?php
/**
 * Products in the admin: a "QRavate" column in the list, a box on the product page, a line on each variation.
 *
 * @package QRavate
 */

namespace QRavate\Admin;

use QRavate\Catalog;
use QRavate\Connection;
use QRavate\Product_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Status, download and links of each product's QR code.
 */
final class Product_Ui {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'manage_edit-product_columns', array( self::class, 'add_column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_product', array( self::class, 'add_box' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( self::class, 'variation' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * Adds the column after the SKU.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'sku' === $key ) {
				$out['qravate'] = __( 'GS1 QR', 'qravate' );
			}
		}
		if ( ! isset( $out['qravate'] ) ) {
			$out['qravate'] = __( 'GS1 QR', 'qravate' );
		}
		return $out;
	}

	/**
	 * Column content: status dot and label. For a variable product, the count of variations with a QR code.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Product ID.
	 */
	public static function column( $column, $post_id ) {
		if ( 'qravate' !== $column ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}
		if ( $product->is_type( 'variable' ) ) {
			$active = 0;
			$synced = 0;
			foreach ( $product->get_children() as $child_id ) {
				$child   = wc_get_product( $child_id );
				$status  = $child ? Product_Meta::status( $child ) : '';
				$synced += '' !== $status ? 1 : 0;
				$active += 'active' === $status ? 1 : 0;
			}
			if ( $synced ) {
				/* translators: 1: variations with an active QR code, 2: variations synced. */
				echo esc_html( sprintf( __( '%1$d / %2$d variations', 'qravate' ), $active, $synced ) );
			} else {
				echo '<span aria-hidden="true">–</span>';
			}
			return;
		}
		$status = Product_Meta::status( $product );
		if ( '' === $status ) {
			echo '' === trim( Catalog::raw_gtin( $product ) ) ? '<span class="na">' . esc_html__( 'No GTIN', 'qravate' ) . '</span>' : '<span aria-hidden="true">–</span>';
			return;
		}
		printf( '<span class="qravate-dot %s"></span>%s', esc_attr( self::dot_class( $status ) ), esc_html( Product_Meta::label( $status ) ) );
	}

	/**
	 * Box on the product page.
	 */
	public static function add_box() {
		add_meta_box( 'qravate', __( 'QRavate', 'qravate' ), array( self::class, 'box' ), 'product', 'side' );
	}

	/**
	 * Box content.
	 *
	 * @param \WP_Post $post Product post.
	 */
	public static function box( $post ) {
		$product = wc_get_product( $post->ID );
		echo '<div class="qravate-product-box">';
		if ( ! $product ) {
			echo '</div>';
			return;
		}
		if ( $product->is_type( 'variable' ) ) {
			echo '<p>' . esc_html__( 'Each variation with a GTIN gets its own QR code: see the Variations tab.', 'qravate' ) . '</p></div>';
			return;
		}
		self::summary( $product );
		echo '</div>';
	}

	/**
	 * One line per variation, in the Variations tab.
	 *
	 * @param int      $loop           Variation index.
	 * @param array    $variation_data Variation data.
	 * @param \WP_Post $variation      Variation post.
	 */
	public static function variation( $loop, $variation_data, $variation ) {
		$product = wc_get_product( $variation->ID );
		if ( $product && '' !== Product_Meta::status( $product ) ) {
			echo '<div class="qravate-product-box form-row form-row-full">';
			self::summary( $product, false );
			echo '</div>';
		}
	}

	/**
	 * Status, QR image, download and links of one product or variation.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param bool        $image   Whether to show the QR image.
	 */
	private static function summary( $product, $image = true ) {
		$status = Product_Meta::status( $product );
		if ( '' === $status ) {
			if ( '' === trim( Catalog::raw_gtin( $product ) ) ) {
				echo '<p>' . esc_html__( 'Fill in the “GTIN, UPC, EAN, or ISBN” field (Inventory tab) to get a GS1 QR code.', 'qravate' ) . '</p>';
			} elseif ( Connection::is_active() ) {
				echo '<p>' . esc_html__( 'Sent to QRavate when you update the product.', 'qravate' ) . '</p>';
			} else {
				printf( '<p><a href="%s">%s</a></p>', esc_url( Actions::settings_url() ), esc_html__( 'Connect the store to QRavate', 'qravate' ) );
			}
			return;
		}
		printf( '<p><span class="qravate-dot %s"></span><strong>%s</strong></p>', esc_attr( self::dot_class( $status ) ), esc_html( Product_Meta::label( $status ) ) );
		$error = (string) $product->get_meta( Product_Meta::ERROR );
		if ( '' !== $error ) {
			echo '<p class="description">' . esc_html( $error ) . '</p>';
		}
		$svg = (string) $product->get_meta( Product_Meta::SVG );
		if ( $image && '' !== $svg ) {
			printf( '<img src="%s" alt="%s">', esc_attr( 'data:image/svg+xml;base64,' . base64_encode( $svg ) ), esc_attr__( 'GS1 QR code of the product', 'qravate' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- image data URI.
		}
		$qr = $product->get_meta( Product_Meta::QR );
		if ( is_array( $qr ) && ! empty( $qr['gs1_link'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( $qr['gs1_link'] ) );
		}
		$links = array();
		if ( 'active' === $status ) {
			$links[] = sprintf(
				'<a class="button" href="%s">%s</a>',
				esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'action'  => 'qravate_download',
								'product' => $product->get_id(),
							),
							admin_url( 'admin-post.php' )
						),
						'qravate_download'
					)
				),
				esc_html__( 'Download (SVG)', 'qravate' )
			);
		}
		$elabel = (string) $product->get_meta( Product_Meta::ELABEL );
		if ( '' !== $elabel ) {
			$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $elabel ), esc_html__( 'E-label', 'qravate' ) );
		}
		$manage = (string) $product->get_meta( Product_Meta::MANAGE );
		if ( '' !== $manage ) {
			$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $manage ), esc_html__( 'Manage in QRavate', 'qravate' ) );
		}
		if ( $links ) {
			echo '<p class="qravate-links">' . implode( ' ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each link escaped above.
		}
	}

	/**
	 * Colour of the status dot.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private static function dot_class( $status ) {
		if ( 'active' === $status ) {
			return 'is-active';
		}
		return in_array( $status, array( 'queued', 'quota_reached' ), true ) ? 'is-waiting' : 'is-error';
	}

	/**
	 * Style on the product screens.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( $screen && 'product' === $screen->post_type && in_array( $hook, array( 'edit.php', 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_style( 'qravate-admin', QRAVATE_URL . 'assets/admin.css', array(), QRAVATE_VERSION );
		}
	}
}
