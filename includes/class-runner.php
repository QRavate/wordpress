<?php
/**
 * Runs the plugin's own background actions right after a product is saved.
 *
 * Action Scheduler starts at most one background run per minute, and opening an admin screen uses it: a product saved
 * just after would wait for the next request to the site, which can take long on a store with few visits. This asks the
 * site to run QRavate's actions as soon as the current request ends, as WordPress does for WP-Cron. Action Scheduler
 * remains the queue: whatever is not run here is run by it later.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Non-blocking request of the site to itself, signed and valid for a minute.
 */
final class Runner {

	const ACTION = 'qravate_run';

	/** Actions per run, and seconds before leaving the rest to Action Scheduler (large imports). */
	const MAX_ACTIONS = 20;
	const MAX_SECONDS = 20;

	/**
	 * Whether a run was already asked for by this request.
	 *
	 * @var bool
	 */
	private static $asked = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Asks for a run at the end of this request, once however many products it saves.
	 */
	public static function ask() {
		// WP-Cron and WP-CLI already work in the background.
		if ( self::$asked || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		self::$asked = true;
		add_action( 'shutdown', array( self::class, 'dispatch' ), 100 );
	}

	/**
	 * Sends the request, without waiting for its answer.
	 */
	public static function dispatch() {
		$time = time();
		wp_remote_post(
			admin_url( 'admin-ajax.php' ),
			array(
				'timeout'   => 0.01,
				'blocking'  => false,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
				'body'      => array(
					'action' => self::ACTION,
					'time'   => $time,
					'token'  => self::token( $time ),
				),
			)
		);
	}

	/**
	 * Receives the request and runs the pending actions.
	 */
	public static function handle() {
		// Signed by this site: no user, hence no nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$time  = isset( $_POST['time'] ) ? absint( $_POST['time'] ) : 0;
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		// phpcs:enable
		if ( abs( time() - $time ) > MINUTE_IN_SECONDS || ! hash_equals( self::token( $time ), $token ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		// The caller does not wait: keep running once it is gone.
		ignore_user_abort( true );
		self::$asked = true;
		self::run();
		wp_die( '', '', array( 'response' => 200 ) );
	}

	/**
	 * Runs the products to send, then the QR images to fetch.
	 */
	private static function run() {
		if ( ! class_exists( 'ActionScheduler' ) || ! function_exists( 'as_get_scheduled_actions' ) ) {
			return;
		}
		$deadline = time() + self::MAX_SECONDS;
		$left     = self::MAX_ACTIONS;
		foreach ( array( Sync::ACTION_PRODUCT, Sync::ACTION_IMAGE ) as $hook ) {
			$ids = $left < 1 ? array() : as_get_scheduled_actions(
				array(
					'hook'     => $hook,
					'group'    => Sync::GROUP,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => $left,
					'orderby'  => 'date',
					'order'    => 'ASC',
				),
				'ids'
			);
			foreach ( $ids as $id ) {
				if ( time() >= $deadline ) {
					return;
				}
				\ActionScheduler::runner()->process_action( $id, 'QRavate' );
				--$left;
			}
		}
	}

	/**
	 * Signature of a request.
	 *
	 * @param int $time Time of the request.
	 * @return string
	 */
	private static function token( $time ) {
		return wp_hash( self::ACTION . '|' . $time, 'nonce' );
	}
}
