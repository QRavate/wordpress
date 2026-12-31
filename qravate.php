<?php
/**
 * Plugin Name:       QRavate – Wine E-labels & QR Codes for GS1 Digital Link
 * Plugin URI:        https://www.qravate.com/integrations/woocommerce
 * Description:       A GS1 Digital Link QR code for every WooCommerce product with a GTIN, created from your catalogue, and wine e-labels on your product pages.
 * Version:           0.1.4
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            QRavate
 * Author URI:        https://www.qravate.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       qravate
 * WC requires at least: 9.2
 * WC tested up to:   11.4
 *
 * @package QRavate
 */

defined( 'ABSPATH' ) || exit;

define( 'QRAVATE_VERSION', '0.1.4' );
define( 'QRAVATE_FILE', __FILE__ );
define( 'QRAVATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'QRAVATE_URL', plugin_dir_url( __FILE__ ) );

// Address of QRavate. Only overridden in development (wp-config.php), never by a setting.
if ( ! defined( 'QRAVATE_BASE_URL' ) ) {
	define( 'QRAVATE_BASE_URL', 'https://www.qravate.com' );
}

require_once QRAVATE_DIR . 'includes/class-autoloader.php';
QRavate\Autoloader::register();

// Declared before WooCommerce initialises: compatible with order storage (HPOS) and the cart and checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', QRAVATE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', QRAVATE_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( QRavate\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( QRavate\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( QRavate\Plugin::class, 'boot' ) );
