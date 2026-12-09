<?php
/**
 * Uninstall: disconnects the store (only from the site it was connected from: a copy must not disconnect the real store),
 * then deletes what the plugin saved. The catalogue and QR codes stay in QRavate; printed QR codes keep working.
 *
 * @package QRavate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/qravate.php';

if ( QRavate\Connection::is_active() ) {
	QRavate\Oauth::disconnect();
}
QRavate\Sync::unschedule_all();
QRavate\Product_Meta::delete_all();
delete_option( QRavate\Connection::OPTION );
delete_option( QRavate\Oauth::LOCK_OPTION );
delete_option( 'woocommerce_qravate_settings' );
