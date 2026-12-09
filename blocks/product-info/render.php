<?php
/**
 * Server rendering of the "QRavate product information" block.
 *
 * @package QRavate
 *
 * @var array     $attributes Block attributes.
 * @var \WP_Block $block      Block instance.
 */

defined( 'ABSPATH' ) || exit;

$qravate_product_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : get_the_ID();
$qravate_product    = function_exists( 'wc_get_product' ) && $qravate_product_id ? wc_get_product( $qravate_product_id ) : null;
if ( $qravate_product ) {
	$qravate_html = QRavate\Frontend\Display::render( $qravate_product, isset( $attributes['display'] ) ? $attributes['display'] : 'elabel' );
	if ( '' !== $qravate_html ) {
		printf( '<div %s>%s</div>', get_block_wrapper_attributes(), $qravate_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by WordPress and Display::render().
	}
}
