<?php
/**
 * Settings under WooCommerce › Settings › Integration › QRavate: the connection, the first sync and the display.
 *
 * @package QRavate
 */

namespace QRavate\Admin;

use QRavate\Api_Client;
use QRavate\Catalog;
use QRavate\Connection;
use QRavate\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce integration.
 */
class Settings extends \WC_Integration {

	/**
	 * Hooks that do not depend on the integration being instantiated.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
	}

	/**
	 * Integration setup.
	 */
	public function __construct() {
		$this->id                 = 'qravate';
		$this->method_title       = __( 'QRavate', 'qravate' );
		$this->method_description = __( 'A GS1 Digital Link QR code for every product with a GTIN, and the wine e-label on your product pages.', 'qravate' );
		$this->init_form_fields();
		$this->init_settings();
		add_action( 'woocommerce_update_options_integration_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Display settings.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'display'  => array(
				'title'       => __( 'On the product page', 'qravate' ),
				'type'        => 'select',
				'default'     => 'elabel',
				'options'     => array(
					'elabel'    => __( 'Link to the e-label, when the product has one', 'qravate' ),
					'qr_elabel' => __( 'QR code and link to the e-label', 'qravate' ),
					'none'      => __( 'Nothing (use the QRavate block in your theme instead)', 'qravate' ),
				),
				'description' => __( 'With a block theme too, the information shows on its own. To choose where it appears, add the “QRavate product information” block to the single product template.', 'qravate' ),
			),
			'position' => array(
				'title'   => __( 'Position (classic themes)', 'qravate' ),
				'type'    => 'select',
				'default' => 'meta',
				'options' => array(
					'meta'    => __( 'After the SKU and categories', 'qravate' ),
					'summary' => __( 'After the short description', 'qravate' ),
				),
			),
		);
	}

	/**
	 * Settings page: connection card, then the display fields.
	 */
	public function admin_options() {
		echo '<h2>' . esc_html( $this->get_method_title() ) . '</h2>';
		echo wp_kses_post( wpautop( $this->get_method_description() ) );
		self::connection_card();
		echo '<h3>' . esc_html__( 'Display', 'qravate' ) . '</h3>';
		echo '<table class="form-table">' . $this->generate_settings_html( $this->get_form_fields(), false ) . '</table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by WooCommerce's settings API.
	}

	/**
	 * Connection state and actions.
	 */
	private static function connection_card() {
		$state = Connection::state();
		$data  = Connection::data();
		echo '<div class="qravate-card">';
		if ( Connection::CONNECTED !== $state ) {
			if ( Connection::SITE_MOVED === $state ) {
				echo '<p>' . esc_html__( 'Sync is paused: see the notice above.', 'qravate' ) . '</p></div>';
				return;
			}
			echo '<p>' . esc_html__( 'Connect your store to your QRavate account: you sign in to QRavate (or create a free account) and choose the workspace. No key to copy.', 'qravate' ) . '</p>';
			echo '<p>' . esc_html__( 'What is sent to QRavate: for each product or variation with a GTIN, its GTIN, name, main image address and product page address; when connecting, the address of your site and of its admin page; with every call, the language of your admin and the versions of the plugin, WordPress and WooCommerce. No customer, order, visitor or payment data is ever sent.', 'qravate' ) . '</p>';
			self::post_button( 'qravate_connect', Connection::REVOKED === $state ? __( 'Connect again', 'qravate' ) : __( 'Connect to QRavate', 'qravate' ), 'button-primary' );
			echo '</div>';
			return;
		}
		// Read by a background task, the plan's name is in the site's language: read again in this user's.
		$locale = get_user_locale();
		if ( ! empty( $data['account'] ) && ( ! isset( $data['account_locale'] ) || $locale !== $data['account_locale'] ) && Sync::refresh_account() ) {
			$data = Connection::data();
		}
		$account = isset( $data['account'] ) && is_array( $data['account'] ) ? $data['account'] : array();
		$total   = Catalog::count();
		echo '<p class="qravate-status"><span class="qravate-dot is-active"></span>';
		printf(
			/* translators: 1: workspace name, 2: plan name. */
			esc_html__( 'Connected to the workspace %1$s (%2$s plan).', 'qravate' ),
			'<strong>' . esc_html( isset( $account['workspace']['name'] ) ? $account['workspace']['name'] : '—' ) . '</strong>',
			esc_html( isset( $account['workspace']['plan'] ) ? $account['workspace']['plan'] : '—' )
		);
		echo '</p>';
		if ( isset( $account['products'] ) ) {
			$products = $account['products'];
			echo '<p>';
			printf(
				/* translators: 1: products with a QR code, 2: plan limit, 3: products waiting. */
				esc_html__( 'Products with a GS1 QR code: %1$s of %2$s in your plan. Waiting: %3$s.', 'qravate' ),
				esc_html( number_format_i18n( (int) $products['used'] ) ),
				esc_html( number_format_i18n( (int) $products['limit'] ) ),
				esc_html( number_format_i18n( (int) $products['waiting'] ) )
			);
			echo '</p>';
		}
		// Plan limit reached, during a sync (QRavate's message) or later (activation of the waiting products).
		$products = isset( $account['products'] ) ? $account['products'] : null;
		$full     = $products && (int) $products['waiting'] > 0 && (int) $products['used'] >= (int) $products['limit'];
		if ( ! empty( $data['quota'] ) || $full ) {
			// QRavate's message, unless it was stored in another language than this user's.
			$translated = isset( $data['quota']['locale'] ) && $locale === $data['quota']['locale'];
			$message    = ! empty( $data['quota']['message'] ) && ( $translated || ! $products )
				? $data['quota']['message']
				/* translators: %s: number of products waiting for a QR code. */
				: sprintf( _n( 'Your plan’s limit is reached: %s product is waiting for its QR code.', 'Your plan’s limit is reached: %s products are waiting for their QR code.', (int) $products['waiting'], 'qravate' ), number_format_i18n( (int) $products['waiting'] ) );
			printf(
				'<p class="qravate-quota">%s <a href="%s" target="_blank" rel="noopener">%s</a></p>',
				esc_html( $message ),
				esc_url( isset( $account['pricing_url'] ) ? $account['pricing_url'] : Api_Client::app_url() . '/pricing' ),
				esc_html__( 'See the plans', 'qravate' )
			);
		}
		echo '<div class="qravate-sync" data-total="' . esc_attr( (string) $total ) . '" data-autostart="' . esc_attr( empty( $data['first_sync_at'] ) ? '1' : '0' ) . '">';
		printf(
			'<p>%s</p>',
			esc_html(
				sprintf(
					/* translators: %s: number of products and variations with a GTIN. */
					_n( '%s product or variation with a GTIN in your store.', '%s products and variations with a GTIN in your store.', $total, 'qravate' ),
					number_format_i18n( $total )
				)
			)
		);
		printf(
			'<p><button type="button" class="button button-primary qravate-sync-start">%s</button></p><progress class="qravate-progress" max="%d" value="0" hidden></progress><p class="qravate-sync-result" aria-live="polite"></p>',
			esc_html( empty( $data['first_sync_at'] ) ? __( 'Sync my catalogue', 'qravate' ) : __( 'Sync the whole catalogue again', 'qravate' ) ),
			(int) max( 1, $total )
		);
		echo '</div>';
		printf(
			'<p><a class="button" href="%s" target="_blank" rel="noopener">%s</a></p>',
			esc_url( isset( $account['manage_url'] ) ? $account['manage_url'] : Api_Client::app_url() . '/app/integrations' ),
			esc_html__( 'Manage links and e-labels in QRavate', 'qravate' )
		);
		self::post_button( 'qravate_disconnect', __( 'Disconnect the store', 'qravate' ), 'button-link-delete' );
		echo '</div>';
	}

	/**
	 * Small form posting to admin-post.php (outside the settings form).
	 *
	 * @param string $action Action and nonce name.
	 * @param string $label  Button label.
	 * @param string $css_class Button class.
	 */
	private static function post_button( $action, $label, $css_class ) {
		printf(
			'<button type="submit" form="%1$s" class="button %2$s">%3$s</button>',
			esc_attr( $action ),
			esc_attr( $css_class ),
			esc_html( $label )
		);
		// The form itself is printed in the footer: WooCommerce wraps the settings in its own form.
		add_action(
			'admin_footer',
			static function () use ( $action ) {
				printf( '<form id="%1$s" method="post" action="%2$s"><input type="hidden" name="action" value="%1$s">', esc_attr( $action ), esc_url( admin_url( 'admin-post.php' ) ) );
				wp_nonce_field( $action );
				echo '</form>';
			}
		);
	}

	/**
	 * Script and style of the settings page.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page detection only.
		if ( 'woocommerce_page_wc-settings' !== $hook || ! isset( $_GET['section'] ) || 'qravate' !== $_GET['section'] ) {
			return;
		}
		wp_enqueue_style( 'qravate-admin', QRAVATE_URL . 'assets/admin.css', array(), QRAVATE_VERSION );
		wp_enqueue_script( 'qravate-admin', QRAVATE_URL . 'assets/admin.js', array(), QRAVATE_VERSION, true );
		wp_localize_script(
			'qravate-admin',
			'qravateSync',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'qravate_sync' ),
				'text'    => array(
					/* translators: 1: products processed, 2: products with a GTIN. */
					'running' => __( 'Syncing… %1$d of %2$d', 'qravate' ),
					/* translators: 1: products with a QR code, 2: products waiting, 3: errors. */
					'done'    => __( 'Done: %1$d with a QR code, %2$d waiting, %3$d with an error.', 'qravate' ),
					/* translators: %s: error message. */
					'failed'  => __( 'The sync stopped: %s You can start it again, it resumes where it stopped.', 'qravate' ),
				),
			)
		);
	}
}
