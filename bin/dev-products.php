<?php
/**
 * Test catalogue of the development store (wp eval-file). Not shipped (bin/ is excluded from the plugin zip).
 *
 * @package QRavate
 */

$qravate_simple = array(
	array( 'Côtes du Rhône rouge 2022', '12', '3760123456784' ),
	array( 'Rosé de Provence 2024', '11', '4006381333931' ),
	array( 'Crémant blanc (GTIN invalide)', '15', '3760123456785' ),
	array( 'Coffret dégustation (sans GTIN)', '40', '' ),
);
foreach ( $qravate_simple as $qravate_row ) {
	$qravate_product = new WC_Product_Simple();
	$qravate_product->set_name( $qravate_row[0] );
	$qravate_product->set_regular_price( $qravate_row[1] );
	$qravate_product->set_global_unique_id( $qravate_row[2] );
	$qravate_product->set_status( 'publish' );
	$qravate_product->save();
}

$qravate_attribute = new WC_Product_Attribute();
$qravate_attribute->set_name( 'Millésime' );
$qravate_attribute->set_options( array( '2021', '2022' ) );
$qravate_attribute->set_visible( true );
$qravate_attribute->set_variation( true );
$qravate_parent = new WC_Product_Variable();
$qravate_parent->set_name( 'Saint-Joseph' );
$qravate_parent->set_attributes( array( $qravate_attribute ) );
$qravate_parent->set_status( 'publish' );
$qravate_parent_id = $qravate_parent->save();
$qravate_vintages  = array(
	'2021' => array( '22', '5901234123457' ),
	'2022' => array( '24', '9780201379624' ),
);
foreach ( $qravate_vintages as $qravate_vintage => $qravate_row ) {
	$qravate_variation = new WC_Product_Variation();
	$qravate_variation->set_parent_id( $qravate_parent_id );
	$qravate_variation->set_attributes( array( sanitize_title( 'Millésime' ) => (string) $qravate_vintage ) );
	$qravate_variation->set_regular_price( $qravate_row[0] );
	$qravate_variation->set_global_unique_id( $qravate_row[1] );
	$qravate_variation->set_status( 'publish' );
	$qravate_variation->save();
}
WC_Product_Variable::sync( $qravate_parent_id );
echo "Test catalogue created.\n";
