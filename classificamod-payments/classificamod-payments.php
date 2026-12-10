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
	private const DB_VERSION = '1.1.0';
	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_filter( 'classificamod_payments_is_confirmed', array( $this, 'is_confirmed' ), 10, 4 );
		add_action( 'init', array( $this, 'handle_checkout' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_shortcode( 'cm_payment_checkout', array( $this, 'checkout' ) );
		add_shortcode( 'cm_payment_history', array( $this, 'history' ) );
	}
	public function enqueue_styles() { wp_enqueue_style( 'classificamod-payments', plugins_url( 'assets/css/payments.css', __FILE__ ), array(), CLASSIFICAMOD_PAYMENTS_VERSION ); }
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
		$events_table = $wpdb->prefix . 'cm_payment_events';
		dbDelta( "CREATE TABLE $events_table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			payment_id bigint(20) unsigned NOT NULL,
			reference varchar(191) NOT NULL,
			gateway_event_id varchar(191) NOT NULL,
			status varchar(20) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY gateway_event (gateway_event_id),
			KEY payment_id (payment_id)
		) {$wpdb->get_charset_collate()};" );
		$backfilled = $wpdb->query( "INSERT IGNORE INTO $events_table (payment_id,reference,gateway_event_id,status,created_at) SELECT id,reference,gateway_event_id,status,updated_at FROM $table WHERE gateway_event_id IS NOT NULL AND gateway_event_id<>''" );
		if ( false === $backfilled ) {
			error_log( 'ClassificaMod Payments: webhook event migration failed; it will be retried on the next request.' );
			return;
		}
		update_option( 'classificamod_payments_db_version', self::DB_VERSION );
	}
	public function maybe_upgrade() {
		if ( self::DB_VERSION !== get_option( 'classificamod_payments_db_version' ) ) { self::activate(); }
	}
	public static function deactivate() { flush_rewrite_rules(); }
	public function routes() {
		register_rest_route( 'classificamod-payments/v1', '/transactions', array(
			array( 'methods' => 'POST', 'permission_callback' => function () { return is_user_logged_in(); }, 'callback' => array( $this, 'create_transaction' ) ),
			array( 'methods' => 'GET', 'permission_callback' => function () { return is_user_logged_in(); }, 'callback' => array( $this, 'list_transactions' ) ),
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
		$listing_id = absint( $request->get_param( 'listing_id' ) );
		if ( $listing_id && ( 'listing' !== get_post_type( $listing_id ) || 'publish' !== get_post_status( $listing_id ) || (int) get_post_field( 'post_author', $listing_id ) !== $user ) ) {
			return new WP_Error( 'invalid_listing', 'Only a published listing owned by the current user can be linked.', array( 'status' => 403 ) );
		}
		if ( ! $plan || ! $plan['catalog_valid'] || (int) $plan['duration_days'] < 1 || null === $plan['price'] || (float) $plan['price'] <= 0 ) {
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
			'user_id' => $user, 'listing_id' => $listing_id,
			'reference' => $reference, 'plan_id' => $plan_id, 'provider' => 'ledger', 'amount' => $amount,
			'currency' => $currency, 'gateway_event_id' => null, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
		), array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
		if ( false === $inserted ) return new WP_Error( 'payment_write_failed', 'Payment record could not be created.', array( 'status' => 500 ) );
		return rest_ensure_response( array( 'id' => (int) $wpdb->insert_id, 'reference' => $reference, 'status' => 'pending', 'gateway' => null ) );
	}

	public function list_transactions( $request ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cm_payments';
		if ( current_user_can( 'manage_options' ) ) {
			$rows = $wpdb->get_results( "SELECT id,user_id,listing_id,reference,plan_id,provider,amount,currency,status,created_at,updated_at FROM $table ORDER BY created_at DESC LIMIT 100", ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,user_id,listing_id,reference,plan_id,provider,amount,currency,status,created_at,updated_at FROM $table WHERE user_id=%d ORDER BY created_at DESC LIMIT 100", get_current_user_id() ), ARRAY_A );
		}
		foreach ( $rows as &$row ) {
			$plan = get_post( (int) $row['plan_id'] );
			$row['plan_name'] = $plan && 'account_plan' === $plan->post_type ? $plan->post_title : '';
		}
		unset( $row );
		return rest_ensure_response( array( 'items' => $rows ) );
	}

	public function handle_checkout() {
		if ( empty( $_POST['cm_payment_action'] ) ) { return; }
		if ( ! is_user_logged_in() || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cm_payment_nonce'] ?? '' ) ), 'cm_payment_checkout' ) ) { return; }
		$request = new WP_REST_Request( 'POST', '/classificamod-payments/v1/transactions' );
		$request->set_param( 'plan_id', absint( $_POST['plan_id'] ?? 0 ) );
		$request->set_param( 'listing_id', absint( $_POST['listing_id'] ?? 0 ) );
		$response = $this->create_transaction( $request );
		if ( is_wp_error( $response ) ) {
			set_transient( 'cm_payment_notice_' . get_current_user_id(), $response->get_error_message(), MINUTE_IN_SECONDS );
		} else {
			$data = $response->get_data();
			set_transient( 'cm_payment_notice_' . get_current_user_id(), sprintf( __( 'Transaction %1$s was created as pending. No gateway collected payment; benefits stay inactive until a trusted provider confirms it.', 'classificamod-payments' ), $data['reference'] ), MINUTE_IN_SECONDS );
		}
		$redirect = wp_get_referer() ?: home_url( '/' );
		wp_safe_redirect( remove_query_arg( array( 'cm_payment_reference' ), $redirect ) );
		exit;
	}

	public function checkout() {
		if ( ! is_user_logged_in() ) { return '<p>' . esc_html__( 'Entre na sua conta para iniciar uma transação.', 'classificamod-payments' ) . '</p>'; }
		if ( ! class_exists( 'ClassificaMod_Accounts_Plan_Contract' ) ) { return '<p>' . esc_html__( 'O catálogo de planos do Accounts não está disponível.', 'classificamod-payments' ) . '</p>'; }
		$message = get_transient( 'cm_payment_notice_' . get_current_user_id() );
		if ( false !== $message ) { delete_transient( 'cm_payment_notice_' . get_current_user_id() ); }
		$plans = ClassificaMod_Accounts_Plan_Contract::get_catalog();
		ob_start();
		if ( $message ) { echo '<p class="cm-payment-notice" role="status">' . esc_html( $message ) . '</p>'; }
		echo '<div class="cm-payment-checkout">';
		foreach ( $plans as $plan ) {
			if ( ! $plan['catalog_valid'] || (int) $plan['duration_days'] < 1 || null === $plan['price'] || (float) $plan['price'] <= 0 ) { continue; }
			echo '<article class="cm-payment-plan"><h3>' . esc_html( $plan['name'] ) . '</h3><p>' . esc_html( number_format_i18n( (float) $plan['price'], 2 ) . ' ' . get_option( 'classificamod_payments_currency', 'BRL' ) ) . '</p><p>' . esc_html( sprintf( __( '%d days', 'classificamod-payments' ), (int) $plan['duration_days'] ) ) . '</p>';
			?><form method="post"><input type="hidden" name="cm_payment_action" value="create"><input type="hidden" name="plan_id" value="<?php echo esc_attr( $plan['id'] ); ?>"><?php wp_nonce_field( 'cm_payment_checkout', 'cm_payment_nonce' ); ?><button type="submit"><?php esc_html_e( 'Create pending transaction', 'classificamod-payments' ); ?></button></form></article><?php
		}
		echo '</div><p>' . esc_html__( 'This creates an internal pending ledger entry only. Connect a real payment provider before accepting funds or confirming payment.', 'classificamod-payments' ) . '</p>';
		echo $this->history();
		return ob_get_clean();
	}

	public function history() {
		if ( ! is_user_logged_in() ) { return ''; }
		$response = $this->list_transactions( new WP_REST_Request( 'GET', '/classificamod-payments/v1/transactions' ) );
		$data = $response->get_data();
		ob_start();
		?>
		<table class="widefat cm-payment-history"><thead><tr><th><?php esc_html_e( 'Reference', 'classificamod-payments' ); ?></th><th><?php esc_html_e( 'Plan', 'classificamod-payments' ); ?></th><th><?php esc_html_e( 'Amount', 'classificamod-payments' ); ?></th><th><?php esc_html_e( 'Status', 'classificamod-payments' ); ?></th><th><?php esc_html_e( 'Created', 'classificamod-payments' ); ?></th></tr></thead><tbody>
		<?php foreach ( $data['items'] as $item ) : ?><tr><td><?php echo esc_html( $item['reference'] ); ?></td><td><?php echo esc_html( $item['plan_name'] ); ?></td><td><?php echo esc_html( $item['amount'] . ' ' . $item['currency'] ); ?></td><td><?php echo esc_html( $item['status'] ); ?></td><td><?php echo esc_html( $item['created_at'] ); ?></td></tr><?php endforeach; ?>
		</tbody></table>
		<?php
		return ob_get_clean();
	}

	public function webhook( $request ) {
		$secret = (string) get_option( 'classificamod_payments_webhook_secret', '' );
		if ( '' === $secret ) return new WP_Error( 'gateway_disabled', 'No webhook secret configured.', array( 'status' => 503 ) );
		$signature = (string) $request->get_header( 'x-classificamod-signature' );
		$body = (string) $request->get_body();
		if ( ! preg_match( '/^[a-f0-9]{64}$/i', $signature ) || ! hash_equals( hash_hmac( 'sha256', $body, $secret ), strtolower( $signature ) ) ) {
			return new WP_Error( 'invalid_signature', 'Invalid webhook signature.', array( 'status' => 401 ) );
		}
		$payload = json_decode( $body, true );
		$reference = is_array( $payload ) && isset( $payload['reference'] ) ? sanitize_text_field( $payload['reference'] ) : '';
		$status = is_array( $payload ) && isset( $payload['status'] ) ? sanitize_key( $payload['status'] ) : '';
		$event_id = is_array( $payload ) && isset( $payload['event_id'] ) ? sanitize_text_field( $payload['event_id'] ) : '';
		$amount_value = is_array( $payload ) && isset( $payload['amount'] ) ? (string) $payload['amount'] : '';
		$amount = preg_match( '/^\d+(?:\.\d{1,2})?$/D', $amount_value ) ? number_format( (float) $amount_value, 2, '.', '' ) : '';
		$currency = is_array( $payload ) && isset( $payload['currency'] ) ? strtoupper( sanitize_key( (string) $payload['currency'] ) ) : '';
		if ( '' === $reference || strlen( $reference ) > 191 || '' === $event_id || strlen( $event_id ) > 191 || '' === $amount || ! preg_match( '/^[A-Z]{3}$/', $currency ) || ! in_array( $status, array( 'confirmed', 'failed', 'refunded', 'cancelled' ), true ) ) {
			return new WP_Error( 'invalid_payload', 'Webhook payload is invalid.', array( 'status' => 400 ) );
		}
		global $wpdb;
		$table = $wpdb->prefix . 'cm_payments';
		$events_table = $wpdb->prefix . 'cm_payment_events';
		$event_row = $wpdb->get_row( $wpdb->prepare( "SELECT reference,status,payment_id FROM $events_table WHERE gateway_event_id=%s", $event_id ) );
		if ( $event_row ) {
			if ( (string) $event_row->reference !== $reference ) { return new WP_Error( 'event_reference_mismatch', 'Gateway event is already linked to another transaction.', array( 'status' => 409 ) ); }
			$current_status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM $table WHERE id=%d", $event_row->payment_id ) );
			if ( null === $current_status ) { return new WP_Error( 'unknown_transaction', 'Transaction not found.', array( 'status' => 404 ) ); }
			if ( 'confirmed' === $event_row->status && 'confirmed' === $current_status ) {
				$activation = $this->activate_entitlement( $reference );
				if ( is_wp_error( $activation ) ) { return $activation; }
			}
			if ( 'refunded' === $event_row->status && 'refunded' === $current_status ) {
				$deactivation = $this->deactivate_entitlement( $reference );
				if ( is_wp_error( $deactivation ) ) { return $deactivation; }
			}
			return rest_ensure_response( array( 'reference' => $event_row->reference, 'status' => $current_status, 'idempotent' => true ) );
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id,user_id,listing_id,plan_id,status,amount,currency FROM $table WHERE reference = %s", $reference ) );
		if ( ! $row ) return new WP_Error( 'unknown_transaction', 'Transaction not found.', array( 'status' => 404 ) );
		if ( number_format( (float) $row->amount, 2, '.', '' ) !== $amount || (string) $row->currency !== $currency ) {
			return new WP_Error( 'payment_mismatch', 'Webhook amount or currency does not match the transaction.', array( 'status' => 409 ) );
		}
		$allowed_transition = 'pending' === $row->status && in_array( $status, array( 'confirmed', 'failed', 'cancelled' ), true )
			|| 'confirmed' === $row->status && 'refunded' === $status;
		if ( ! $allowed_transition ) { return new WP_Error( 'terminal_status', 'Transaction status transition is not allowed.', array( 'status' => 409 ) ); }
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'payment_transaction_failed', 'Webhook transaction could not be started.', array( 'status' => 500 ) );
		}
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE $table SET gateway_event_id=%s,status=%s,updated_at=%s WHERE id=%d AND status=%s", $event_id, $status, current_time( 'mysql', true ), $row->id, $row->status ) );
		if ( 1 !== $updated ) {
			$wpdb->query( 'ROLLBACK' );
			return false === $updated
				? new WP_Error( 'payment_update_failed', 'Transaction status could not be updated.', array( 'status' => 500 ) )
				: new WP_Error( 'terminal_status', 'Transaction status changed while processing the webhook.', array( 'status' => 409 ) );
		}
		$event_inserted = $wpdb->insert( $events_table, array(
			'payment_id' => (int) $row->id, 'reference' => $reference, 'gateway_event_id' => $event_id,
			'status' => $status, 'created_at' => current_time( 'mysql', true ),
		), array( '%d', '%s', '%s', '%s', '%s' ) );
		if ( false === $event_inserted ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'payment_event_write_failed', 'Webhook event could not be recorded.', array( 'status' => 500 ) );
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'payment_transaction_failed', 'Webhook transaction could not be committed.', array( 'status' => 500 ) );
		}
		if ( 'confirmed' === $status ) { $activation = $this->activate_entitlement( $reference ); if ( is_wp_error( $activation ) ) { return $activation; } }
		if ( 'refunded' === $status ) { $deactivation = $this->deactivate_entitlement( $reference ); if ( is_wp_error( $deactivation ) ) { return $deactivation; } }
		do_action( 'classificamod_payment_status_changed', $reference, $status, (int) $row->user_id, (int) $row->listing_id, (int) $row->plan_id );
		return rest_ensure_response( array( 'reference' => $reference, 'status' => $status, 'idempotent' => false ) );
	}

	private function activate_entitlement( $reference ) {
		if ( ! class_exists( 'ClassificaMod_Accounts_Plan_Contract' ) ) { return new WP_Error( 'accounts_unavailable', 'Accounts plan contract is unavailable.', array( 'status' => 503 ) ); }
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT user_id,plan_id,status FROM {$wpdb->prefix}cm_payments WHERE reference=%s", sanitize_text_field( $reference ) ) );
		if ( ! $row || 'confirmed' !== $row->status ) { return new WP_Error( 'payment_not_confirmed', 'A confirmed ledger transaction is required.', array( 'status' => 409 ) ); }
		$activated = ClassificaMod_Accounts_Plan_Contract::activate_paid_plan( (int) $row->user_id, (int) $row->plan_id, $reference );
		if ( is_wp_error( $activated ) ) { return new WP_Error( 'entitlement_activation_failed', $activated->get_error_message(), array( 'status' => 409 ) ); }
		if ( ! $activated ) { return new WP_Error( 'entitlement_activation_failed', 'The confirmed transaction could not activate the account plan.', array( 'status' => 409 ) ); }
		return true;
	}

	private function deactivate_entitlement( $reference ) {
		if ( ! class_exists( 'ClassificaMod_Accounts_Plan_Contract' ) ) { return new WP_Error( 'accounts_unavailable', 'Accounts plan contract is unavailable.', array( 'status' => 503 ) ); }
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$wpdb->prefix}cm_payments WHERE reference=%s", sanitize_text_field( $reference ) ) );
		if ( ! $row ) { return new WP_Error( 'payment_not_found', 'Refunded transaction was not found.', array( 'status' => 404 ) ); }
		$user_id = (int) $row->user_id;
		$current_reference = get_user_meta( $user_id, 'cm_account_entitlement_payment_reference', true );
		if ( (string) $current_reference !== (string) $reference ) { return true; }
		$deactivated = ClassificaMod_Accounts_Plan_Contract::deactivate_paid_entitlement( $user_id, $reference );
		return $deactivated ? true : new WP_Error( 'entitlement_deactivation_failed', 'The refunded plan entitlement could not be deactivated.', array( 'status' => 409 ) );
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
			$currency = strtoupper( sanitize_key( wp_unslash( $_POST['currency'] ?? 'BRL' ) ) );
			if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Informe uma moeda ISO de três letras.', 'classificamod-payments' ) . '</p></div>';
			} else {
				update_option( 'classificamod_payments_currency', $currency );
				$secret = sanitize_text_field( wp_unslash( $_POST['webhook_secret'] ?? '' ) );
				if ( '' !== $secret ) { update_option( 'classificamod_payments_webhook_secret', $secret ); }
				if ( ! empty( $_POST['clear_webhook_secret'] ) ) { delete_option( 'classificamod_payments_webhook_secret' ); }
				echo '<div class="notice notice-success"><p>' . esc_html__( 'Configuração salva. Nenhum gateway externo foi ativado.', 'classificamod-payments' ) . '</p></div>';
			}
		}
		echo '<div class="wrap"><h1>ClassificaMod Payments</h1><form method="post">';
		wp_nonce_field( 'cm_payments_save' );
		echo '<table class="form-table"><tr><th><label for="cm-payment-currency">' . esc_html__( 'Server currency', 'classificamod-payments' ) . '</label></th><td><input id="cm-payment-currency" type="text" name="currency" maxlength="3" class="regular-text" value="' . esc_attr( get_option( 'classificamod_payments_currency', 'BRL' ) ) . '"></td></tr><tr><th><label for="cm-payment-secret">' . esc_html__( 'Webhook secret', 'classificamod-payments' ) . '</label></th><td><input id="cm-payment-secret" type="password" name="webhook_secret" class="regular-text" value="" autocomplete="new-password" placeholder="' . esc_attr( get_option( 'classificamod_payments_webhook_secret' ) ? __( 'Configured; enter a new value to replace', 'classificamod-payments' ) : __( 'Not configured', 'classificamod-payments' ) ) . '"><label><input type="checkbox" name="clear_webhook_secret" value="1"> ' . esc_html__( 'Clear configured secret', 'classificamod-payments' ) . '</label></td></tr></table>';
		echo '<p>' . esc_html__( 'A signature proves only the configured webhook source. Connect and validate a real provider before accepting funds. No Stripe, PayPal, or Mollie gateway is simulated.', 'classificamod-payments' ) . '</p>';
		submit_button( __( 'Save settings', 'classificamod-payments' ), 'primary', 'cm_payments_save' ); echo '</form>';
		$request = new WP_REST_Request( 'GET', '/classificamod-payments/v1/transactions' );
		$data = $this->list_transactions( $request )->get_data();
		echo '<h2>' . esc_html__( 'Recent transactions', 'classificamod-payments' ) . '</h2><table class="widefat striped"><thead><tr><th>ID</th><th>' . esc_html__( 'User', 'classificamod-payments' ) . '</th><th>' . esc_html__( 'Reference', 'classificamod-payments' ) . '</th><th>' . esc_html__( 'Plan', 'classificamod-payments' ) . '</th><th>' . esc_html__( 'Amount', 'classificamod-payments' ) . '</th><th>' . esc_html__( 'Status', 'classificamod-payments' ) . '</th><th>' . esc_html__( 'Updated', 'classificamod-payments' ) . '</th></tr></thead><tbody>';
		foreach ( $data['items'] as $item ) { echo '<tr><td>' . esc_html( $item['id'] ) . '</td><td>' . esc_html( $item['user_id'] ) . '</td><td>' . esc_html( $item['reference'] ) . '</td><td>' . esc_html( $item['plan_name'] ) . '</td><td>' . esc_html( $item['amount'] . ' ' . $item['currency'] ) . '</td><td>' . esc_html( $item['status'] ) . '</td><td>' . esc_html( $item['updated_at'] ) . '</td></tr>'; }
		echo '</tbody></table></div>';
	}
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Payments', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Payments', 'deactivate' ) );
new ClassificaMod_Payments();
