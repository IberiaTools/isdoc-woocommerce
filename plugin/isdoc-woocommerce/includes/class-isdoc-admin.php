<?php
/**
 * ISDOC WooCommerce — Admin Settings & Order Action Handler.
 *
 * Strictly zero global admin upsell notices. Every privileged action verifies
 * current_user_can( 'manage_woocommerce' ) and check_admin_referer().
 */

defined( 'ABSPATH' ) || exit;

class ISDOC_WC_Admin {

	private ISDOC_WC_XML_Generator $generator;
	private ISDOC_WC_Polar $polar;

	public function __construct( ISDOC_WC_XML_Generator $generator, ISDOC_WC_Polar $polar ) {
		$this->generator = $generator;
		$this->polar     = $polar;
	}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_isdoc_wc_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_isdoc_wc_download_xml', array( $this, 'handle_download_xml' ) );

		// WooCommerce Order Actions dropdown (HPOS & legacy compatible).
		add_filter( 'woocommerce_order_actions', array( $this, 'add_order_action' ) );
		add_action( 'woocommerce_order_action_isdoc_wc_download_xml', array( $this, 'trigger_order_action_download' ) );

		// WooCommerce Order List row action icon (HPOS & legacy compatible).
		add_filter( 'woocommerce_admin_order_actions', array( $this, 'add_order_list_action' ), 20, 2 );

		// Order edit screen meta box (supports both HPOS wc-orders & legacy shop_order).
		add_action( 'add_meta_boxes', array( $this, 'register_order_metabox' ) );
	}

	public function register_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'ISDOC Invoices', 'isdoc-woocommerce' ),
			__( 'ISDOC Invoices', 'isdoc-woocommerce' ),
			'manage_woocommerce',
			'isdoc-woocommerce',
			array( $this, 'render_settings_page' )
		);
	}

	public function get_settings(): array {
		$defaults = array(
			'company_name' => '',
			'ico'          => '',
			'dic'          => '',
			'street'       => '',
			'city'         => '',
			'postcode'     => '',
			'country'      => 'CZ',
			'iban'         => '',
			'bank_account' => '',
			'bank_code'    => '',
			'bic'          => '',
		);
		$saved    = get_option( 'isdoc_wc_settings', array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( $defaults, $saved );
	}

	private function redirect_settings( string $type, string $message ): void {
		$url = add_query_arg(
			array(
				'page'               => 'isdoc-woocommerce',
				'isdoc_notice_type'  => $type,
				'isdoc_notice'       => rawurlencode( $message ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	public function handle_save_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized access.', 'isdoc-woocommerce' ), 403 );
		}
		check_admin_referer( 'isdoc_wc_save_settings' );

		$settings = array(
			'company_name' => isset( $_POST['company_name'] ) ? sanitize_text_field( wp_unslash( $_POST['company_name'] ) ) : '',
			'ico'          => isset( $_POST['ico'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( wp_unslash( $_POST['ico'] ) ) ) : '',
			'dic'          => isset( $_POST['dic'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['dic'] ) ) ) : '',
			'street'       => isset( $_POST['street'] ) ? sanitize_text_field( wp_unslash( $_POST['street'] ) ) : '',
			'city'         => isset( $_POST['city'] ) ? sanitize_text_field( wp_unslash( $_POST['city'] ) ) : '',
			'postcode'     => isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : '',
			'country'      => isset( $_POST['country'] ) ? strtoupper( substr( sanitize_text_field( wp_unslash( $_POST['country'] ) ), 0, 2 ) ) : 'CZ',
			'iban'         => isset( $_POST['iban'] ) ? strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( wp_unslash( $_POST['iban'] ) ) ) ) : '',
			'bank_account' => isset( $_POST['bank_account'] ) ? sanitize_text_field( wp_unslash( $_POST['bank_account'] ) ) : '',
			'bank_code'    => isset( $_POST['bank_code'] ) ? preg_replace( '/\D+/', '', sanitize_text_field( wp_unslash( $_POST['bank_code'] ) ) ) : '',
			'bic'          => isset( $_POST['bic'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['bic'] ) ) ) : '',
		);

		update_option( 'isdoc_wc_settings', $settings );

		$license_key = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';
		update_option( ISDOC_WC_Polar::OPTION_KEY, $license_key );

		if ( '' !== $license_key ) {
			$verdict = $this->polar->validate_license( $license_key, true );
			if ( ! empty( $verdict['active'] ) ) {
				$this->redirect_settings( 'success', __( 'Settings saved and Polar.sh Pro license verified.', 'isdoc-woocommerce' ) );
			}
			$this->redirect_settings( 'warning', __( 'Settings saved. License key could not be verified as active; Free tier remains active.', 'isdoc-woocommerce' ) );
		}

		$this->polar->clear_cache();
		$this->redirect_settings( 'success', __( 'Supplier settings saved locally. Zero external connections active.', 'isdoc-woocommerce' ) );
	}

	public function add_order_action( array $actions ): array {
		$actions['isdoc_wc_download_xml'] = __( 'Download ISDOC XML', 'isdoc-woocommerce' );
		return $actions;
	}

	/**
	 * Handle WooCommerce Order Actions dropdown selection by redirecting to verified download endpoint.
	 */
	public function trigger_order_action_download( WC_Order $order ): void {
		$url = $this->get_download_url( (int) $order->get_id() );
		wp_safe_redirect( $url );
		exit;
	}

	public function add_order_list_action( array $actions, WC_Order $order ): array {
		$actions['isdoc_wc_download'] = array(
			'url'    => $this->get_download_url( (int) $order->get_id() ),
			'name'   => __( 'Download ISDOC XML', 'isdoc-woocommerce' ),
			'action' => 'isdoc_wc_download',
		);
		return $actions;
	}

	public function register_order_metabox(): void {
		$screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' )
			&& function_exists( 'wc_get_page_screen_id' )
			? wc_get_page_screen_id( 'shop-order' )
			: 'shop_order';

		add_meta_box(
			'isdoc-wc-order-box',
			__( 'ISDOC 6.0.2 E-Invoice', 'isdoc-woocommerce' ),
			array( $this, 'render_order_metabox' ),
			$screen,
			'side',
			'high'
		);
	}

	public function render_order_metabox( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID ?? 0 );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$url = $this->get_download_url( (int) $order->get_id() );
		echo '<p>' . esc_html__( 'Export this order as a valid Czech ISDOC 6.0.2 XML invoice.', 'isdoc-woocommerce' ) . '</p>';
		echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Download ISDOC XML', 'isdoc-woocommerce' ) . '</a>';
	}

	public function get_download_url( int $order_id ): string {
		$base = add_query_arg(
			array(
				'action'   => 'isdoc_wc_download_xml',
				'order_id' => $order_id,
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $base, 'isdoc_wc_download_xml_' . $order_id );
	}

	public function handle_download_xml(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized access.', 'isdoc-woocommerce' ), 403 );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		check_admin_referer( 'isdoc_wc_download_xml_' . $order_id );

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof WC_Order ) {
			wp_die( esc_html__( 'WooCommerce order not found.', 'isdoc-woocommerce' ), 404 );
		}

		$settings = $this->get_settings();
		$xml      = $this->generator->generate_from_order( $order, $settings, 1 );

		$safe_id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $order->get_order_number() );
		if ( '' === $safe_id ) {
			$safe_id = (string) $order_id;
		}

		if ( ! headers_sent() ) {
			header( 'Content-Type: application/xml; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="invoice-' . $safe_id . '.isdoc"' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Cache-Control: no-store, no-cache, must-revalidate' );
		}

		// XML string is strictly generated and escaped via ENT_XML1 | ENT_QUOTES.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $xml;
		exit;
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Unauthorized access.', 'isdoc-woocommerce' ), 403 );
		}

		$settings    = $this->get_settings();
		$license_key = $this->polar->get_saved_license_key();
		$status      = $this->polar->get_status();

		$notice_type = isset( $_GET['isdoc_notice_type'] ) ? sanitize_key( wp_unslash( $_GET['isdoc_notice_type'] ) ) : '';
		$notice_msg  = isset( $_GET['isdoc_notice'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['isdoc_notice'] ) ) ) : '';
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'ISDOC WooCommerce — Czech ISDOC 6.0.2 Invoicing', 'isdoc-woocommerce' ); ?></h1>

			<?php if ( '' !== $notice_msg ) : ?>
				<div class="notice notice-<?php echo esc_attr( in_array( $notice_type, array( 'success', 'warning', 'error', 'info' ), true ) ? $notice_type : 'info' ); ?> is-dismissible">
					<p><?php echo esc_html( $notice_msg ); ?></p>
				</div>
			<?php endif; ?>

			<p><?php echo esc_html__( 'Configure your supplier details for valid Czech ISDOC 6.0.2 XML exports. Use the "Download ISDOC XML" action inside any WooCommerce order.', 'isdoc-woocommerce' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'isdoc_wc_save_settings' ); ?>
				<input type="hidden" name="action" value="isdoc_wc_save_settings" />

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="isdoc_company_name"><?php echo esc_html__( 'Company / Supplier Name', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="company_name" id="isdoc_company_name" type="text" class="regular-text" value="<?php echo esc_attr( $settings['company_name'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_ico"><?php echo esc_html__( 'IČO (Company ID)', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="ico" id="isdoc_ico" type="text" class="regular-text" value="<?php echo esc_attr( $settings['ico'] ); ?>" placeholder="12345678" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_dic"><?php echo esc_html__( 'DIČ (VAT ID)', 'isdoc-woocommerce' ); ?></label></th>
							<td>
								<input name="dic" id="isdoc_dic" type="text" class="regular-text" value="<?php echo esc_attr( $settings['dic'] ); ?>" placeholder="CZ12345678" />
								<p class="description"><?php echo esc_html__( 'Leave blank if you are not a VAT payer (neplátce DPH).', 'isdoc-woocommerce' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_street"><?php echo esc_html__( 'Street & Number', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="street" id="isdoc_street" type="text" class="regular-text" value="<?php echo esc_attr( $settings['street'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_city"><?php echo esc_html__( 'City', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="city" id="isdoc_city" type="text" class="regular-text" value="<?php echo esc_attr( $settings['city'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_postcode"><?php echo esc_html__( 'ZIP / Postal Code', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="postcode" id="isdoc_postcode" type="text" class="regular-text" value="<?php echo esc_attr( $settings['postcode'] ); ?>" placeholder="11000" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_country"><?php echo esc_html__( 'Country Code (ISO 3166-1)', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="country" id="isdoc_country" type="text" class="small-text" maxlength="2" value="<?php echo esc_attr( $settings['country'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_iban"><?php echo esc_html__( 'Bank IBAN', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="iban" id="isdoc_iban" type="text" class="regular-text" value="<?php echo esc_attr( $settings['iban'] ); ?>" placeholder="CZ6508000000192000145399" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_bank_account"><?php echo esc_html__( 'Bank Account Number', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="bank_account" id="isdoc_bank_account" type="text" class="regular-text" value="<?php echo esc_attr( $settings['bank_account'] ); ?>" placeholder="19-2000145399" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_bank_code"><?php echo esc_html__( 'Bank Code', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="bank_code" id="isdoc_bank_code" type="text" class="small-text" value="<?php echo esc_attr( $settings['bank_code'] ); ?>" placeholder="0800" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="isdoc_bic"><?php echo esc_html__( 'SWIFT / BIC', 'isdoc-woocommerce' ); ?></label></th>
							<td><input name="bic" id="isdoc_bic" type="text" class="regular-text" value="<?php echo esc_attr( $settings['bic'] ); ?>" placeholder="GIBACZPX" /></td>
						</tr>
					</tbody>
				</table>

				<hr />
				<h2><?php echo esc_html__( 'Optional Pro License (Polar.sh)', 'isdoc-woocommerce' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="isdoc_license_key"><?php echo esc_html__( 'Polar.sh Pro License Key', 'isdoc-woocommerce' ); ?></label></th>
							<td>
								<input name="license_key" id="isdoc_license_key" type="text" class="regular-text" value="<?php echo esc_attr( $license_key ); ?>" placeholder="ISDOC-PRO-..." />
								<p class="description">
									<?php
									echo esc_html__(
										'Explicit Opt-In Notice: Saving a license key sends only the license key and plugin organization ID to https://api.polar.sh (cached for 24 hours). Leave blank to stay 100% offline on the Free tier.',
										'isdoc-woocommerce'
									);
									?>
								</p>
								<p>
									<strong><?php echo esc_html__( 'Active Plan:', 'isdoc-woocommerce' ); ?></strong>
									<?php echo esc_html( strtoupper( (string) ( $status['plan'] ?? 'free' ) ) . ' (' . (string) ( $status['status'] ?? 'none' ) . ')' ); ?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>

				<?php submit_button( __( 'Save ISDOC Settings', 'isdoc-woocommerce' ) ); ?>
			</form>

			<hr />
			<h2><?php echo esc_html__( 'Pro Roadmap Features ($19/mo via Polar.sh)', 'isdoc-woocommerce' ); ?></h2>
			<ul>
				<li><?php echo esc_html__( 'Batch ZIP export for Czech accountants (Pohoda / Money S3 / Abra Flexi)', 'isdoc-woocommerce' ); ?> — <?php echo esc_html( $this->polar->supports_batch_zip() ? __( 'Unlocked', 'isdoc-woocommerce' ) : __( 'Pro', 'isdoc-woocommerce' ) ); ?></li>
				<li><?php echo esc_html__( 'Credit Notes (Opravný daňový doklad / Dobropis, DocumentType=2)', 'isdoc-woocommerce' ); ?> — <?php echo esc_html( $this->polar->supports_credit_notes() ? __( 'Unlocked', 'isdoc-woocommerce' ) : __( 'Pro', 'isdoc-woocommerce' ) ); ?></li>
				<li><?php echo esc_html__( 'ARES IČO autofill lookup helper for B2B checkout', 'isdoc-woocommerce' ); ?> — <?php echo esc_html( $this->polar->supports_ares_lookup() ? __( 'Unlocked', 'isdoc-woocommerce' ) : __( 'Pro', 'isdoc-woocommerce' ) ); ?></li>
			</ul>
		</div>
		<?php
	}
}
