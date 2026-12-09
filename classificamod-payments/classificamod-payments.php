<?php
/**
 * Plugin Name: ClassificaMod Payments
 * Description: Ledger and optional gateway contracts for ClassificaMod transactions.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: classificamod-payments
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'CLASSIFICAMOD_PAYMENTS_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_PAYMENTS_BOOTSTRAPPED', true );
define( 'CLASSIFICAMOD_PAYMENTS_VERSION', '1.0.0' );
final class ClassificaMod_Payments {
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		register_activation_hook( __FILE__, array( __CLASS__, 'activate' ) );
		register_deactivation_hook( __FILE__, array( __CLASS__, 'deactivate' ) );
	}
	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = $wpdb->prefix . 'cm_payments';
		dbDelta( "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			listing_id bigint(20) unsigned NOT NULL DEFAULT 0,
			reference varchar(191) NOT NULL,
			provider varchar(40) NOT NULL DEFAULT 'ledger',
			amount decimal(12,2) NOT NULL,
			currency char(3) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY reference (reference),
			KEY user_status (user_id,status),
			KEY listing_status (listing_id,status)
		) {$wpdb->get_charset_collate()};" );
		update_option( 'classificamod_payments_db_version', CLASSIFICAMOD_PAYMENTS_VERSION );
	}
	public static function deactivate() { flush_rewrite_rules(); }
	public function routes() {
		register_rest_route( 'classificamod-payments/v1', '/transactions', array(
			'methods' => 'POST',
			'permission_callback' => function () { return is_user_logged_in(); },
			'callback' => array( $this, 'create_transaction' ),
		) );
		register_rest_route( 'classificamod-payments/v1', '/webhook', array(
			'methods' => 'POST',
			'permission_callback' => '__return_true',
			'callback' => array( $this, 'webhook' ),
		) );
	}
	public function create_transaction( $request ) {
		$user = get_current_user_id();
		$amount = (float) $request->get_param( 'amount' );
		$currency = strtoupper( sanitize_text_field( (string) $request->get_param( 'currency' ) ) );
		if ( $amount <= 0 || ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			return new WP_Error( 'invalid_payment', 'Amount or currency is invalid.', array( 'status' => 400 ) );
		}
		global $wpdb;
		$reference = 'cm-' . wp_generate_uuid4();
		$now = current_time( 'mysql', true );
		$inserted = $wpdb->insert( $wpdb->prefix . 'cm_payments', array(
			'user_id' => $user, 'listing_id' => absint( $request->get_param( 'listing_id' ) ),
			'reference' => $reference, 'provider' => 'ledger', 'amount' => number_format( $amount, 2, '.', '' ),
			'currency' => $currency, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
		), array( '%d', '%d', '%s', '%s', '%f', '%s', '%s', '%s', '%s' ) );
		if ( false === $inserted ) return new WP_Error( 'payment_write_failed', 'Payment record could not be created.', array( 'status' => 500 ) );
		return rest_ensure_response( array( 'id' => (int) $wpdb->insert_id, 'reference' => $reference, 'status' => 'pending', 'gateway' => null ) );
	}
	public function webhook( $request ) {
		$secret = (string) get_option( 'classificamod_payments_webhook_secret', '' );
		if ( '' === $secret ) return new WP_Error( 'gateway_disabled', 'No webhook secret configured.', array( 'status' => 503 ) );
		$signature = (string) $request->get_header( 'x-classificamod-signature' );
		$body = (string) $request->get_body();
		if ( ! hash_equals( hash_hmac( 'sha256', $body, $secret ), $signature ) ) {
			return new WP_Error( 'invalid_signature', 'Invalid webhook signature.', array( 'status' => 401 ) );
		}
		$payload = json_decode( $body, true );
		$reference = isset( $payload['reference'] ) ? sanitize_text_field( $payload['reference'] ) : '';
		$status = isset( $payload['status'] ) ? sanitize_key( $payload['status'] ) : '';
		if ( '' === $reference || ! in_array( $status, array( 'confirmed', 'failed', 'refunded', 'cancelled' ), true ) ) {
			return new WP_Error( 'invalid_payload', 'Webhook payload is invalid.', array( 'status' => 400 ) );
		}
		global $wpdb;
		$table = $wpdb->prefix . 'cm_payments';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM $table WHERE reference = %s", $reference ) );
		if ( ! $row ) return new WP_Error( 'unknown_transaction', 'Transaction not found.', array( 'status' => 404 ) );
		if ( 'confirmed' !== $row->status ) $wpdb->update( $table, array( 'status' => $status, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $row->id ), array( '%s', '%s' ), array( '%d' ) );
		return rest_ensure_response( array( 'reference' => $reference, 'status' => $status, 'idempotent' => $row->status === $status ) );
	}
	public function admin_menu() { add_options_page( 'ClassificaMod Payments', 'CM Payments', 'manage_options', 'cm-payments', array( $this, 'admin_page' ) ); }
	public function admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		if ( isset( $_POST['cm_payments_save'] ) && check_admin_referer( 'cm_payments_save' ) ) {
			update_option( 'classificamod_payments_webhook_secret', sanitize_text_field( wp_unslash( $_POST['webhook_secret'] ?? '' ) ) );
			echo '<div class="updated"><p>Configuração salva. Nenhum gateway externo foi ativado.</p></div>';
		}
		echo '<div class="wrap"><h1>ClassificaMod Payments</h1><form method="post">';
		wp_nonce_field( 'cm_payments_save' ); echo '<table class="form-table"><tr><th>Webhook secret</th><td><input type="password" name="webhook_secret" class="regular-text" value="' . esc_attr( get_option( 'classificamod_payments_webhook_secret', '' ) ) . '"></td></tr></table>';
		echo '<p><strong>Gateways externos:</strong> desativados até credenciais e SDK serem configurados. Stripe, PayPal e Mollie não são simulados.</p>';
		submit_button( 'Salvar', 'primary', 'cm_payments_save' ); echo '</form></div>';
	}
}
new ClassificaMod_Payments();
