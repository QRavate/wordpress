<?php
/**
 * Plugin bootstrap.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the parts of the plugin. Catalogue sync needs WooCommerce; without it, the plugin only explains so.
 */
final class Plugin {

	/**
	 * Runs on plugins_loaded.
	 */
	public static function boot() {
		load_plugin_textdomain( 'qravate', false, dirname( plugin_basename( QRAVATE_FILE ) ) . '/languages' );
		Admin\Actions::init();
		add_action( 'init', array( Frontend\Display::class, 'register_block' ) );
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'woocommerce_missing' ) );
			return;
		}
		add_filter( 'woocommerce_integrations', array( self::class, 'add_integration' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( QRAVATE_FILE ), array( self::class, 'action_links' ) );
		Sync::init();
		Admin\Settings::init();
		Admin\Product_Ui::init();
		Frontend\Display::init();
	}

	/**
	 * Registers the settings under WooCommerce › Settings › Integration.
	 *
	 * @param string[] $integrations Integration classes.
	 * @return string[]
	 */
	public static function add_integration( $integrations ) {
		$integrations[] = Admin\Settings::class;
		return $integrations;
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( Admin\Actions::settings_url() ), esc_html__( 'Settings', 'qravate' ) ) );
		return $links;
	}

	/**
	 * Notice when WooCommerce is not active.
	 */
	public static function woocommerce_missing() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'QRavate syncs your WooCommerce catalogue: activate WooCommerce (9.2 or later) to use it.', 'qravate' )
		);
	}

	/**
	 * Deactivation: background actions stop; the connection is kept for a reactivation.
	 */
	public static function deactivate() {
		Sync::unschedule_all();
	}
}
