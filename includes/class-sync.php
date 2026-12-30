<?php
/**
 * Sync of the catalogue with QRavate.
 * - First sync: batches of 50, driven from the admin page (AJAX), so it does not depend on WP-Cron (rare on
 *   low-traffic sites).
 * - Afterwards: each product saved in WooCommerce is sent on its own, in the background (Action Scheduler).
 * - Every day, and shortly after a first sync with waiting products: the statuses are read back from QRavate.
 * QRavate is the reference: deleting a product here changes nothing there, and the printed QR code keeps working.
 *
 * @package QRavate
 */

namespace QRavate;

defined( 'ABSPATH' ) || exit;

/**
 * Catalogue sync.
 */
final class Sync {

	const BATCH          = 50;
	const GROUP          = 'qravate';
	const ACTION_PRODUCT = 'qravate_sync_product';
	const ACTION_IMAGE   = 'qravate_fetch_image';
	const ACTION_READ    = 'qravate_reconcile';

	/**
	 * Hooks.
	 */
	public static function init() {
		foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_new_product_variation', 'woocommerce_update_product_variation' ) as $hook ) {
			add_action( $hook, array( self::class, 'product_saved' ), 20, 1 );
		}
		add_action( self::ACTION_PRODUCT, array( self::class, 'sync_product' ) );
		add_action( self::ACTION_IMAGE, array( self::class, 'fetch_image' ) );
		add_action( self::ACTION_READ, array( self::class, 'reconcile' ) );
		add_action( 'wp_ajax_qravate_sync_batch', array( self::class, 'ajax_batch' ) );
	}

	/**
	 * A product was created or updated in WooCommerce: send it in the background as soon as this request ends, once even
	 * if saved several times. Only a pending action counts: a save made while the product is being sent needs another one.
	 *
	 * @param int $product_id Product or variation ID.
	 */
	public static function product_saved( $product_id ) {
		if ( ! Connection::is_active() || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		$args    = array( (int) $product_id );
		$pending = as_get_scheduled_actions(
			array(
				'hook'     => self::ACTION_PRODUCT,
				'args'     => $args,
				'group'    => self::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			),
			'ids'
		);
		if ( ! $pending ) {
			as_enqueue_async_action( self::ACTION_PRODUCT, $args, self::GROUP );
		}
		Runner::ask();
	}

	/**
	 * Sends one product (background action).
	 *
	 * @param int $product_id Product or variation ID.
	 * @throws \RuntimeException On a network or server error, so that Action Scheduler retries.
	 */
	public static function sync_product( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! Connection::is_active() || ! $product || ! Catalog::is_syncable( $product ) || '' === trim( Catalog::raw_gtin( $product ) ) ) {
			return;
		}
		$item = Catalog::item( $product );
		if ( ! $item ) {
			Product_Meta::fail( $product, Product_Meta::INVALID_GTIN, __( 'The GTIN field does not hold a valid GTIN: check its length and check digit.', 'qravate' ) );
			return;
		}
		$response = Api_Client::request( 'PUT', '/products/' . $item['gtin'], $item );
		// Store disconnected meanwhile (token revoked or expired): nothing to retry, the admin is told in the settings.
		if ( is_wp_error( $response ) && in_array( $response->get_error_code(), array( 'qravate_not_connected', 'qravate_no_token' ), true ) ) {
			return;
		}
		if ( is_wp_error( $response ) || ! isset( $response['body']['data']['gtin'] ) ) {
			if ( ! is_wp_error( $response ) && $response['status'] >= 400 && $response['status'] < 500 && 401 !== $response['status'] && 429 !== $response['status'] ) {
				Product_Meta::fail( $product, 'error', Api_Client::error_message( $response ) );
				return;
			}
			// Network error, rate limit or server error: Action Scheduler retries later.
			throw new \RuntimeException( esc_html( Api_Client::error_message( $response ) ) );
		}
		self::store( $product, $response['body']['data'] );
		self::remember_quota( $response['body'] );
	}

	/**
	 * One batch of the first sync (AJAX from the settings page). Returns the progress.
	 */
	public static function ajax_batch() {
		check_ajax_referer( 'qravate_sync', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'qravate' ) ), 403 );
		}
		// First call of a run: resumes where an interrupted run stopped, unless a full run is asked.
		if ( isset( $_POST['after'] ) ) {
			$after = absint( $_POST['after'] );
		} else {
			$data  = Connection::data();
			$after = empty( $_POST['restart'] ) && isset( $data['sync_after'] ) ? (int) $data['sync_after'] : 0;
		}
		$result = self::batch( $after );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 502 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Sends the products that follow a given ID (one batch).
	 *
	 * @param int $after Last product ID of the previous batch.
	 * @return array|\WP_Error Progress: next ID, done, counts.
	 */
	public static function batch( $after ) {
		$ids    = Catalog::ids_after( $after, self::BATCH );
		$items  = array();
		$owners = array();
		$counts = array(
			'sent'          => 0,
			'active'        => 0,
			'waiting'       => 0,
			'errors'        => 0,
			'quota_reached' => false,
		);
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! Catalog::is_syncable( $product ) ) {
				continue;
			}
			$item = Catalog::item( $product );
			if ( ! $item ) {
				Product_Meta::fail( $product, Product_Meta::INVALID_GTIN, __( 'The GTIN field does not hold a valid GTIN: check its length and check digit.', 'qravate' ) );
				++$counts['errors'];
				continue;
			}
			// Several products can share a GTIN: QRavate keeps one, all of them get its QR code.
			$owners[ $item['gtin'] ][] = $product;
			$items[ $item['gtin'] ]    = $item;
		}
		if ( $items ) {
			$response = Api_Client::request( 'POST', '/products:batch', array( 'products' => array_values( $items ) ) );
			if ( is_wp_error( $response ) || 200 !== $response['status'] ) {
				return new \WP_Error( 'qravate_batch', Api_Client::error_message( $response ) );
			}
			foreach ( $response['body']['data'] as $row ) {
				foreach ( isset( $owners[ $row['gtin'] ] ) ? $owners[ $row['gtin'] ] : array() as $product ) {
					if ( 'error' === $row['status'] ) {
						Product_Meta::fail( $product, 'error', isset( $row['error']['message'] ) ? $row['error']['message'] : '' );
						continue;
					}
					self::store( $product, $row['product'] );
				}
				if ( 'error' === $row['status'] ) {
					++$counts['errors'];
				} elseif ( 'quota_reached' === $row['status'] || 'queued' === $row['status'] ) {
					++$counts['waiting'];
				} else {
					++$counts['active'];
				}
			}
			$counts['sent']          = count( $items );
			$counts['quota_reached'] = isset( $response['body']['quota'] );
			self::remember_quota( $response['body'] );
		}
		$done = count( $ids ) < self::BATCH;
		Connection::update( array( 'sync_after' => $done ? 0 : end( $ids ) ) );
		if ( $done ) {
			Connection::update( array( 'first_sync_at' => time() ) );
			self::refresh_account();
			// QR codes created after the answer (queued): read them back in a few minutes.
			self::schedule_read( 10 * MINUTE_IN_SECONDS );
		}
		return array(
			'after' => $ids ? end( $ids ) : $after,
			'done'  => $done,
		) + $counts;
	}

	/**
	 * Reads the statuses back from QRavate, page by page (daily, and after a first sync).
	 */
	public static function reconcile() {
		if ( ! Connection::is_active() ) {
			return;
		}
		$cursor  = '';
		$waiting = 0;
		do {
			$query = array( 'limit' => 100 );
			if ( '' !== $cursor ) {
				$query['cursor'] = $cursor;
			}
			$response = Api_Client::request( 'GET', '/products', null, $query );
			if ( is_wp_error( $response ) || 200 !== $response['status'] ) {
				return;
			}
			foreach ( $response['body']['data'] as $remote ) {
				if ( in_array( $remote['status'], array( 'queued', 'quota_reached' ), true ) ) {
					++$waiting;
				}
				foreach ( self::products_with_gtin( $remote['gtin'] ) as $product ) {
					self::store( $product, $remote );
				}
			}
			$cursor = isset( $response['body']['next_cursor'] ) ? (string) $response['body']['next_cursor'] : '';
		} while ( '' !== $cursor );
		$values = array( 'read_at' => time() );
		if ( 0 === $waiting ) {
			// Nothing waits any more: the plan-limit notice goes away.
			$values['quota'] = null;
		}
		Connection::update( $values );
		self::refresh_account();
	}

	/**
	 * Fetches and saves the QR image of an active product (background action).
	 *
	 * @param int $product_id Product or variation ID.
	 */
	public static function fetch_image( $product_id ) {
		$product = wc_get_product( $product_id );
		$gtin    = $product ? (string) $product->get_meta( Product_Meta::GTIN ) : '';
		if ( ! $product || '' === $gtin || ! Connection::is_active() ) {
			return;
		}
		$response = Api_Client::request( 'GET', '/products/' . $gtin );
		if ( is_wp_error( $response ) || 200 !== $response['status'] ) {
			return;
		}
		$data = $response['body']['data'];
		if ( ! empty( $data['images']['svg'] ) && ! empty( $data['qr']['code'] ) ) {
			Product_Meta::save_image( $product, $data['qr']['code'], $data['images']['svg'] );
		}
	}

	/**
	 * Account summary shown in the settings (workspace, plan, quota), from GET /connection.
	 *
	 * @return array|null
	 */
	public static function refresh_account() {
		$response = Api_Client::request( 'GET', '/connection' );
		if ( is_wp_error( $response ) || 200 !== $response['status'] ) {
			return null;
		}
		Connection::update(
			array(
				'account'        => $response['body']['data'],
				'account_locale' => get_user_locale(),
			)
		);
		return $response['body']['data'];
	}

	/**
	 * Schedules the daily read-back, and an earlier one if asked.
	 *
	 * @param int $delay Seconds before a one-off read-back (0: daily only).
	 */
	public static function schedule_read( $delay = 0 ) {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::ACTION_READ, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, self::ACTION_READ, array(), self::GROUP );
		}
		if ( $delay ) {
			as_schedule_single_action( time() + $delay, self::ACTION_READ, array( 'soon' => true ), self::GROUP );
		}
	}

	/**
	 * Removes every scheduled action of the plugin (disconnection, deactivation).
	 */
	public static function unschedule_all() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}

	/**
	 * Saves QRavate's answer on a product, and asks for its QR image when needed.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param array       $remote  Product as returned by QRavate.
	 */
	private static function store( $product, array $remote ) {
		if ( Product_Meta::apply( $product, $remote ) && function_exists( 'as_enqueue_async_action' ) ) {
			$args = array( $product->get_id() );
			if ( ! as_has_scheduled_action( self::ACTION_IMAGE, $args, self::GROUP ) ) {
				as_enqueue_async_action( self::ACTION_IMAGE, $args, self::GROUP );
			}
			Runner::ask();
		}
	}

	/**
	 * Keeps the plan-limit notice (shown in the admin) when QRavate returns one.
	 *
	 * @param array $body Response body.
	 */
	private static function remember_quota( array $body ) {
		if ( isset( $body['quota'] ) && is_array( $body['quota'] ) ) {
			Connection::update( array( 'quota' => $body['quota'] + array( 'locale' => get_user_locale() ) ) );
		}
	}

	/**
	 * Products and variations synced with a given GTIN.
	 *
	 * @param string $gtin GTIN-14.
	 * @return \WC_Product[]
	 */
	private static function products_with_gtin( $gtin ) {
		$ids = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 20,
				'meta_key'       => Product_Meta::GTIN, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one product lookup per GTIN.
				'meta_value'     => $gtin, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- idem.
			)
		);
		return array_filter( array_map( 'wc_get_product', $ids ) );
	}
}
