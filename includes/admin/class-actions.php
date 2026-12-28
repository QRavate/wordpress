<?php
/**
 * Admin actions (admin-post.php): connect, OAuth return, disconnect, copy of the site, QR download; and notices.
 * Kept apart from the settings class, which needs WooCommerce to be loaded.
 *
 * @package QRavate
 */

namespace QRavate\Admin;

use QRavate\Connection;
use QRavate\Oauth;
use QRavate\Plugin;
use QRavate\Product_Meta;
use QRavate\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * Admin requests and notices.
 */
final class Actions {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_qravate_connect', array( self::class, 'connect' ) );
		add_action( 'admin_post_' . Oauth::CALLBACK, array( self::class, 'oauth_return' ) );
		add_action( 'admin_post_qravate_disconnect', array( self::class, 'disconnect' ) );
		add_action( 'admin_post_qravate_site', array( self::class, 'site_decision' ) );
		add_action( 'admin_post_qravate_download', array( self::class, 'download' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
	}

	/**
	 * Settings page address.
	 *
	 * @param array $args Query arguments to add.
	 * @return string
	 */
	public static function settings_url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=wc-settings&tab=integration&section=qravate' ) );
	}

	/**
	 * Checks the capability and the nonce of an action.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'qravate' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to the settings with a message.
	 *
	 * @param string $message Message code (see notices()).
	 */
	private static function back( $message ) {
		// The admin can live on another host than the site (siteurl ≠ home): allow it, or WordPress would send the
		// admin to the dashboard instead of the settings.
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) {
				$hosts[] = wp_parse_url( admin_url(), PHP_URL_HOST );
				return $hosts;
			}
		);
		wp_safe_redirect( self::settings_url( array( 'qravate_msg' => $message ) ) );
		exit;
	}

	/**
	 * "Connect to QRavate": sends the admin to QRavate's authorization page.
	 */
	public static function connect() {
		self::guard( 'qravate_connect' );
		$url = Oauth::authorize_url();
		if ( is_wp_error( $url ) ) {
			set_transient( 'qravate_error_' . get_current_user_id(), $url->get_error_message(), 300 );
			self::back( 'error' );
		}
		// External address: QRavate's own site, not a user-supplied one.
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- QRavate's authorization page.
		exit;
	}

	/**
	 * Return from QRavate.
	 */
	public static function oauth_return() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'qravate' ), 403 );
		}
		$result = Oauth::handle_callback();
		if ( is_wp_error( $result ) ) {
			set_transient( 'qravate_error_' . get_current_user_id(), $result->get_error_message(), 300 );
			self::back( 'error' );
		}
		Sync::refresh_account();
		Sync::schedule_read();
		self::back( 'connected' );
	}

	/**
	 * Disconnects the store (QRavate revokes the token; catalogue and QR codes stay there).
	 */
	public static function disconnect() {
		self::guard( 'qravate_disconnect' );
		Oauth::disconnect();
		Sync::unschedule_all();
		self::back( 'disconnected' );
	}

	/**
	 * Decision after a change of site address: same store (migration) or copy (staging).
	 */
	public static function site_decision() {
		self::guard( 'qravate_site' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by guard() above.
		$choice = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : '';
		if ( 'same' === $choice ) {
			Connection::adopt_current_site();
			Sync::schedule_read();
			self::back( 'site_adopted' );
		}
		// A copy forgets the connection here only: revoking it would disconnect the real store.
		Connection::forget();
		Sync::unschedule_all();
		self::back( 'site_forgotten' );
	}

	/**
	 * Downloads a product's QR code (SVG, with the design chosen in QRavate).
	 */
	public static function download() {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'qravate' ), 403 );
		}
		check_admin_referer( 'qravate_download' );
		$product = isset( $_GET['product'] ) ? wc_get_product( absint( $_GET['product'] ) ) : null;
		if ( ! $product || ! $product->get_meta( Product_Meta::SVG ) ) {
			Sync::fetch_image( $product ? $product->get_id() : 0 );
			$product = $product ? wc_get_product( $product->get_id() ) : null;
		}
		$svg = $product ? (string) $product->get_meta( Product_Meta::SVG ) : '';
		if ( '' === $svg ) {
			wp_die( esc_html__( 'The QR code of this product is not available yet.', 'qravate' ), 404 );
		}
		nocache_headers();
		header( 'Content-Type: image/svg+xml' );
		header( 'Content-Disposition: attachment; filename="qr-' . sanitize_file_name( (string) $product->get_meta( Product_Meta::GTIN ) ) . '.svg"' );
		echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG file download generated by QRavate, sent as an attachment.
		exit;
	}

	/**
	 * Notices: result of an action, copy of the site, revoked connection, plan limit.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display of a message after a redirect.
		$msg      = isset( $_GET['qravate_msg'] ) ? sanitize_key( wp_unslash( $_GET['qravate_msg'] ) ) : '';
		$messages = array(
			'connected'      => array( 'success', __( 'Your store is connected to QRavate.', 'qravate' ) ),
			'disconnected'   => array( 'success', __( 'Your store is disconnected. Your catalogue and QR codes stay in QRavate, and printed QR codes keep working.', 'qravate' ) ),
			'site_adopted'   => array( 'success', __( 'Sync resumes at this address.', 'qravate' ) ),
			'site_forgotten' => array( 'success', __( 'This copy of the site is no longer connected. The original store is not affected.', 'qravate' ) ),
		);
		if ( 'error' === $msg ) {
			$key   = 'qravate_error_' . get_current_user_id();
			$error = get_transient( $key );
			delete_transient( $key );
			if ( $error ) {
				printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $error ) );
			}
		} elseif ( isset( $messages[ $msg ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $messages[ $msg ][0] ), esc_html( $messages[ $msg ][1] ) );
		}
		// Lasting states: only on the Plugins, WooCommerce settings and Products screens, not across the whole admin.
		if ( ! Plugin::is_screen( array( 'plugins', 'woocommerce_page_wc-settings', 'edit-product', 'product' ) ) ) {
			return;
		}
		$state = Connection::state();
		if ( Connection::SITE_MOVED === $state ) {
			self::site_moved_notice();
		} elseif ( Connection::REVOKED === $state ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'QRavate: your store was disconnected from its workspace. Sync is stopped.', 'qravate' ),
				esc_url( self::settings_url() ),
				esc_html__( 'Connect again', 'qravate' )
			);
		}
	}

	/**
	 * The site's address changed since the connection: asks whether this is the same store or a copy.
	 */
	private static function site_moved_notice() {
		$data = Connection::data();
		?>
		<div class="notice notice-warning">
			<p><strong><?php esc_html_e( 'QRavate: the address of this site changed, sync is paused.', 'qravate' ); ?></strong></p>
			<p>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: 1: address the store was connected from, 2: current address. */
						esc_html__( 'The store was connected from %1$s; this site is %2$s. If this is a copy (staging, test), disconnect it here: the original store keeps syncing.', 'qravate' ),
						'<code>' . esc_html( isset( $data['site'] ) ? $data['site'] : '' ) . '</code>',
						'<code>' . esc_html( home_url() ) . '</code>'
					),
					array( 'code' => array() )
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="qravate_site">
				<?php wp_nonce_field( 'qravate_site' ); ?>
				<button class="button button-primary" name="choice" value="same"><?php esc_html_e( 'Same store, new address: resume sync', 'qravate' ); ?></button>
				<button class="button" name="choice" value="copy"><?php esc_html_e( 'This is a copy: disconnect it here', 'qravate' ); ?></button>
			</form>
		</div>
		<?php
	}
}
