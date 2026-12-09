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
		add_filter( 'classificamod_payments_is_confirmed', array( $this, 'is_confirmed' ), 10, 4 );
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
			plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
			provider varchar(40) NOT NULL DEFAULT 'ledger',
			amount decimal(12,2) NOT NULL,
			currency char(3) NOT NULL,
			gateway_event_id varchar(191) DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY reference (reference),
			UNIQUE KEY gateway_event (gateway_event_id),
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
		$plan_id = absint( $request->get_param( 'plan_id' ) );
		if ( ! class_exists( 'ClassificaMod_Accounts_Plan_Contract' ) ) {
			return new WP_Error( 'accounts_unavailable', 'Accounts plan contract is unavailable.', array( 'status' => 503 ) );
		}
		$plan = ClassificaMod_Accounts_Plan_Contract::get_plan( $plan_id );
		if ( ! $plan || ! $plan['catalog_valid'] || null === $plan['price'] || (float) $plan['price'] <= 0 ) {
			return new WP_Error( 'invalid_plan', 'A published paid plan is required.', array( 'status' => 400 ) );
		}
		$amount = number_format( (float) $plan['price'], 2, '.', '' );
		$currency = strtoupper( sanitize_key( (string) get_option( 'classificamod_payments_currency', 'BRL' ) ) );
		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			return new WP_Error( 'invalid_currency', 'Server payment currency is invalid.', array( 'status' => 500 ) );
		}
		global $wpdb;
		$reference = 'cm-' . wp_generate_uuid4();
		$now = current_time( 'mysql', true );
		$inserted = $wpdb->insert( $wpdb->prefix . 'cm_payments', array(
			'user_id' => $user, 'listing_id' => absint( $request->get_param( 'listing_id' ) ),
			'reference' => $reference, 'plan_id' => $plan_id, 'provider' => 'ledger', 'amount' => $amount,
			'currency' => $currency, 'gateway_event_id' => null, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
		), array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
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
		$event_id = isset( $payload['event_id'] ) ? sanitize_text_field( $payload['event_id'] ) : '';
		$amount = isset( $payload['amount'] ) ? number_format( (float) $payload['amount'], 2, '.', '' ) : '';
		$currency = isset( $payload['currency'] ) ? strtoupper( sanitize_key( (string) $payload['currency'] ) ) : '';
		if ( '' === $reference || '' === $event_id || '' === $amount || '' === $currency || ! in_array( $status, array( 'confirmed', 'failed', 'refunded', 'cancelled' ), true ) ) {
			return new WP_Error( 'invalid_payload', 'Webhook payload is invalid.', array( 'status' => 400 ) );
		}
		global $wpdb;
		$table = $wpdb->prefix . 'cm_payments';
		$event_row = $wpdb->get_row( $wpdb->prepare( "SELECT reference,status FROM $table WHERE gateway_event_id=%s", $event_id ) );
		if ( $event_row ) {
			return rest_ensure_response( array( 'reference' => $event_row->reference, 'status' => $event_row->status, 'idempotent' => (string) $event_row->reference === $reference ) );
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id,status,amount,currency,gateway_event_id FROM $table WHERE reference = %s", $reference ) );
		if ( ! $row ) return new WP_Error( 'unknown_transaction', 'Transaction not found.', array( 'status' => 404 ) );
		if ( number_format( (float) $row->amount, 2, '.', '' ) !== $amount || (string) $row->currency !== $currency ) {
			return new WP_Error( 'payment_mismatch', 'Webhook amount or currency does not match the transaction.', array( 'status' => 409 ) );
		}
		if ( '' !== (string) $row->gateway_event_id ) {
			return rest_ensure_response( array( 'reference' => $reference, 'status' => $row->status, 'idempotent' => (string) $row->gateway_event_id === $event_id ) );
		}
		if ( in_array( $row->status, array( 'confirmed', 'refunded', 'cancelled', 'failed' ), true ) ) {
			return new WP_Error( 'terminal_status', 'Terminal transaction cannot transition.', array( 'status' => 409 ) );
		}
		$wpdb->update( $table, array( 'gateway_event_id' => $event_id, 'status' => $status, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $row->id ), array( '%s', '%s', '%s' ), array( '%d' ) );
		return rest_ensure_response( array( 'reference' => $reference, 'status' => $status, 'idempotent' => false ) );
	}
	public function is_confirmed( $confirmed, $user_id, $listing_id, $reference = '' ) {
		if ( $confirmed ) return true;
		if ( '' === $reference ) return false;
		global $wpdb;
		$table = $wpdb->prefix . 'cm_payments';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT status FROM $table WHERE reference=%s AND user_id=%d AND listing_id=%d", sanitize_text_field( $reference ), absint( $user_id ), absint( $listing_id ) ) );
		return (bool) $row && 'confirmed' === $row->status;
	}
	public function admin_menu() { add_options_page( 'ClassificaMod Payments', 'CM Payments', 'manage_options', 'cm-payments', array( $this, 'admin_page' ) ); }
	public function admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		if ( isset( $_POST['cm_payments_save'] ) && check_admin_referer( 'cm_payments_save' ) ) {
			update_option( 'classificamod_payments_webhook_secret', sanitize_text_field( wp_unslash( $_POST['webhook_secret'] ?? '' ) ) );
			update_option( 'classificamod_payments_currency', strtoupper( sanitize_key( wp_unslash( $_POST['currency'] ?? 'BRL' ) ) ) );
			echo '<div class="updated"><p>Configuração salva. Nenhum gateway externo foi ativado.</p></div>';
		}
		echo '<div class="wrap"><h1>ClassificaMod Payments</h1><form method="post">';
		wp_nonce_field( 'cm_payments_save' ); echo '<table class="form-table"><tr><th>Moeda servidor</th><td><input type="text" name="currency" maxlength="3" class="regular-text" value="' . esc_attr( get_option( 'classificamod_payments_currency', 'BRL' ) ) . '"></td></tr><tr><th>Webhook secret</th><td><input type="password" name="webhook_secret" class="regular-text" value="' . esc_attr( get_option( 'classificamod_payments_webhook_secret', '' ) ) . '"></td></tr></table>';
		echo '<p><strong>Gateways externos:</strong> desativados até credenciais e SDK serem configurados. Stripe, PayPal e Mollie não são simulados.</p>';
		submit_button( 'Salvar', 'primary', 'cm_payments_save' ); echo '</form></div>';
	}
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Payments', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Payments', 'deactivate' ) );
new ClassificaMod_Payments();
