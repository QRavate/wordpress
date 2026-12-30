<?php
/**
 * On the store: the e-label link (and, if chosen, the QR code) of the product. Read from the product's data: no call
 * to QRavate when a visitor loads a page.
 *
 * @package QRavate
 */

namespace QRavate\Frontend;

use QRavate\Product_Meta;

defined( 'ABSPATH' ) || exit;

/**
 * Classic themes (hooks) and block themes (block "QRavate product information").
 */
final class Display {

	/**
	 * Hooks for classic themes, according to the settings.
	 */
	public static function init() {
		$settings = self::settings();
		if ( 'none' === $settings['display'] ) {
			return;
		}
		if ( 'summary' === $settings['position'] ) {
			add_action( 'woocommerce_single_product_summary', array( self::class, 'output' ), 25 );
		} else {
			add_action( 'woocommerce_product_meta_end', array( self::class, 'output' ) );
		}
	}

	/**
	 * Display settings (WooCommerce integration settings).
	 *
	 * @return array{display:string, position:string}
	 */
	private static function settings() {
		$saved = get_option( 'woocommerce_qravate_settings', array() );
		return array(
			'display'  => isset( $saved['display'] ) ? $saved['display'] : 'elabel',
			'position' => isset( $saved['position'] ) ? $saved['position'] : 'meta',
		);
	}

	/**
	 * Block for block themes (single product template), and the style of the product information. Dynamic: rendered by PHP.
	 */
	public static function register_block() {
		wp_register_style( 'qravate', QRAVATE_URL . 'assets/frontend.css', array(), QRAVATE_VERSION );
		// Small enough for WordPress to print it in the page instead of loading a file.
		wp_style_add_data( 'qravate', 'path', QRAVATE_DIR . 'assets/frontend.css' );
		register_block_type( QRAVATE_DIR . 'blocks/product-info' );
	}

	/**
	 * Output on a classic theme's product page.
	 */
	public static function output() {
		global $product;
		if ( $product instanceof \WC_Product ) {
			echo self::render( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render().
		}
	}

	/**
	 * Markup for a product: its own information, or one line per variation for a variable product.
	 *
	 * @param \WC_Product $product  Product.
	 * @param string|null $display  Display mode, or null for the setting.
	 * @return string
	 */
	public static function render( $product, $display = null ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$display = $display ? $display : self::settings()['display'];
		if ( 'none' === $display ) {
			return '';
		}
		$items = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
		$html  = '';
		foreach ( $items as $item ) {
			$html .= self::item( $item, $display, $product->is_type( 'variable' ) );
		}
		if ( '' === $html ) {
			return '';
		}
		// Only on the pages that show the information.
		wp_enqueue_style( 'qravate' );
		return '<div class="qravate-product-info">' . $html . '</div>';
	}

	/**
	 * One product or variation.
	 *
	 * @param \WC_Product $item       Product or variation.
	 * @param string      $display    Display mode.
	 * @param bool        $with_name  Whether to name the variation.
	 * @return string
	 */
	private static function item( $item, $display, $with_name ) {
		if ( 'active' !== Product_Meta::status( $item ) ) {
			return '';
		}
		$elabel = (string) $item->get_meta( Product_Meta::ELABEL );
		$svg    = (string) $item->get_meta( Product_Meta::SVG );
		$parts  = '';
		if ( 'qr_elabel' === $display && '' !== $svg ) {
			$parts .= sprintf(
				'<img class="qravate-qr" src="%s" alt="%s" width="120" height="120" loading="lazy">',
				esc_attr( 'data:image/svg+xml;base64,' . base64_encode( $svg ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- image data URI.
				esc_attr__( 'QR code of the product', 'qravate' )
			);
		}
		if ( '' !== $elabel ) {
			if ( $with_name ) {
				/* translators: %s: variation name, e.g. "Red wine – 2022". */
				$label = sprintf( __( 'Ingredients and nutrition (e-label): %s', 'qravate' ), wp_strip_all_tags( $item->get_name() ) );
			} else {
				$label = __( 'Ingredients and nutrition (e-label)', 'qravate' );
			}
			$parts .= sprintf( '<a class="qravate-elabel" href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $elabel ), esc_html( $label ) );
		}
		return '' === $parts ? '' : '<p class="qravate-item">' . $parts . '</p>';
	}
}
