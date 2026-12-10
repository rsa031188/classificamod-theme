<?php
/**
 * Plugin Name: ClassificaMod Boost
 * Description: Sponsored listing campaigns with entitlement and payment confirmation checks.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: classificamod-boost
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'CLASSIFICAMOD_BOOST_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_BOOST_BOOTSTRAPPED', true ); define( 'CLASSIFICAMOD_BOOST_VERSION', '1.0.0' );
final class ClassificaMod_Boost {
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'init', array( $this, 'handle_form' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_shortcode( 'cm_boost_campaigns', array( $this, 'shortcode' ) );
		add_filter( 'the_title', array( $this, 'label_title' ), 20, 2 );
		add_filter( 'classificamod_boost_sponsored', array( $this, 'filter_sponsored' ), 10, 2 );
		add_action( 'classificamod_boost_expire_campaigns', array( $this, 'expire_campaigns' ) );
		add_action( 'classificamod_payment_status_changed', array( $this, 'handle_payment_status' ), 10, 5 );
	}
	public function enqueue_styles() { wp_enqueue_style( 'classificamod-boost', plugins_url( 'assets/css/boost.css', __FILE__ ), array(), CLASSIFICAMOD_BOOST_VERSION ); }
	public static function activate() {
		global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = $wpdb->prefix . 'cm_boost_campaigns';
		dbDelta( "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			listing_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			payment_reference varchar(191) NOT NULL DEFAULT '',
			starts_at datetime NOT NULL,
			ends_at datetime NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			KEY listing_status (listing_id,status),
			KEY user_status (user_id,status),
			KEY active_window (status,starts_at,ends_at)
		) {$wpdb->get_charset_collate()};" );
		update_option( 'classificamod_boost_db_version', CLASSIFICAMOD_BOOST_VERSION );
		if ( ! wp_next_scheduled( 'classificamod_boost_expire_campaigns' ) ) { wp_schedule_event( time(), 'daily', 'classificamod_boost_expire_campaigns' ); }
	}
	public static function deactivate() { wp_clear_scheduled_hook( 'classificamod_boost_expire_campaigns' ); flush_rewrite_rules(); }
	public function routes() {
		register_rest_route( 'classificamod-boost/v1', '/campaigns', array(
			array( 'methods' => 'POST', 'permission_callback' => function () { return is_user_logged_in(); }, 'callback' => array( $this, 'create' ) ),
			array( 'methods' => 'GET', 'permission_callback' => function () { return is_user_logged_in(); }, 'callback' => array( $this, 'list_campaigns' ) ),
		) );
		register_rest_route( 'classificamod-boost/v1', '/campaigns/(?P<id>\d+)/cancel', array(
			'methods' => 'POST', 'permission_callback' => array( $this, 'can_manage_campaign' ), 'callback' => array( $this, 'cancel' ),
		) );
		register_rest_route( 'classificamod-boost/v1', '/sponsor/(?P<id>\d+)', array(
			'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => array( $this, 'status' ),
		) );
	}

	public function can_manage_campaign( $request ) {
		if ( ! is_user_logged_in() ) { return false; }
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$wpdb->prefix}cm_boost_campaigns WHERE id=%d", absint( $request['id'] ) ) );
		return $row && ( current_user_can( 'manage_options' ) || (int) $row->user_id === get_current_user_id() );
	}

	public function list_campaigns( $request ) {
		$this->expire_campaigns();
		global $wpdb;
		$table = $wpdb->prefix . 'cm_boost_campaigns';
		$rows = current_user_can( 'manage_options' )
			? $wpdb->get_results( "SELECT id,user_id,listing_id,status,starts_at,ends_at,created_at FROM $table ORDER BY created_at DESC LIMIT 100", ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( "SELECT id,user_id,listing_id,status,starts_at,ends_at,created_at FROM $table WHERE user_id=%d ORDER BY created_at DESC LIMIT 100", get_current_user_id() ), ARRAY_A );
		foreach ( $rows as &$row ) { $row['listing_title'] = get_the_title( (int) $row['listing_id'] ); }
		unset( $row );
		return rest_ensure_response( array( 'items' => $rows ) );
	}

	public function cancel( $request ) {
		global $wpdb;
		$table = $wpdb->prefix . 'cm_boost_campaigns';
		$id = absint( $request['id'] );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT listing_id,status FROM $table WHERE id=%d", $id ) );
		if ( ! $row ) { return new WP_Error( 'campaign_not_found', 'Campaign not found.', array( 'status' => 404 ) ); }
		if ( 'active' !== $row->status ) { return new WP_Error( 'campaign_not_active', 'Only active campaigns can be cancelled.', array( 'status' => 409 ) ); }
		$updated = $wpdb->update( $table, array( 'status' => 'cancelled' ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		if ( false === $updated ) { return new WP_Error( 'campaign_update_failed', 'Campaign could not be cancelled.', array( 'status' => 500 ) ); }
		$this->sync_listing_sponsorship( (int) $row->listing_id );
		return rest_ensure_response( array( 'id' => $id, 'status' => 'cancelled' ) );
	}
	private function entitlement_allows() {
		if ( ! class_exists( 'ClassificaMod_Accounts_Plan_Contract' ) ) return false;
		$entitlement = ClassificaMod_Accounts_Plan_Contract::get_entitlement( get_current_user_id() );
		return ! empty( $entitlement['active'] ) && in_array( 'boost', (array) ( $entitlement['benefits']['features'] ?? array() ), true );
	}
	private function payment_confirmed( $listing_id, $reference ) {
		/**
		 * Optional integration contract. It must return true only for a server-confirmed payment.
		 */
		return '' !== $reference && (bool) apply_filters( 'classificamod_payments_is_confirmed', false, get_current_user_id(), absint( $listing_id ), sanitize_text_field( $reference ) );
	}
	public function create( $request ) {
		$listing_id = absint( $request->get_param( 'listing_id' ) );
		$payment_reference = sanitize_text_field( (string) $request->get_param( 'payment_reference' ) );
		$listing = get_post( $listing_id );
		$days = absint( $request->get_param( 'days' ) );
		if ( ! $listing || 'listing' !== $listing->post_type || 'publish' !== $listing->post_status || (int) $listing->post_author !== get_current_user_id() ) {
			return new WP_Error( 'invalid_listing', 'Only a published listing owned by the current user can be boosted.', array( 'status' => 403 ) );
		}
		if ( $days < 1 || $days > 90 ) return new WP_Error( 'invalid_duration', 'Duration must be between 1 and 90 days.', array( 'status' => 400 ) );
		if ( ! $this->entitlement_allows() && ! $this->payment_confirmed( $listing_id, $payment_reference ) ) {
			return new WP_Error( 'boost_not_confirmed', 'Boost requires the boost feature entitlement or a confirmed payment linked to this listing.', array( 'status' => 403 ) );
		}
		global $wpdb; $table = $wpdb->prefix . 'cm_boost_campaigns';
		$now = current_time( 'mysql', true ); $ends = gmdate( 'Y-m-d H:i:s', time() + ( $days * DAY_IN_SECONDS ) );
		$ok = $wpdb->insert( $table, array( 'user_id' => get_current_user_id(), 'listing_id' => $listing_id, 'status' => 'active', 'payment_reference' => $payment_reference, 'starts_at' => $now, 'ends_at' => $ends, 'created_at' => $now ), array( '%d','%d','%s','%s','%s','%s','%s' ) );
		if ( false === $ok ) return new WP_Error( 'boost_write_failed', 'Campaign could not be created.', array( 'status' => 500 ) );
		$this->sync_listing_sponsorship( $listing_id );
		do_action( 'classificamod_analytics_event', 'boost', $listing_id, get_current_user_id() );
		return rest_ensure_response( array( 'id' => (int) $wpdb->insert_id, 'status' => 'active', 'ends_at' => $ends ) );
	}

	private function sponsored_until( $listing_id ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		return $wpdb->get_var( $wpdb->prepare( "SELECT MAX(ends_at) FROM {$wpdb->prefix}cm_boost_campaigns WHERE listing_id=%d AND status='active' AND starts_at<=%s AND ends_at>%s", absint( $listing_id ), $now, $now ) );
	}

	public function expire_campaigns() {
		global $wpdb;
		$table = $wpdb->prefix . 'cm_boost_campaigns';
		$now = current_time( 'mysql', true );
		$listing_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT listing_id FROM $table WHERE status='active' AND ends_at<=%s", $now ) );
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET status='expired' WHERE status='active' AND ends_at<=%s", $now ) );
		foreach ( $listing_ids as $listing_id ) { $this->sync_listing_sponsorship( (int) $listing_id ); }
	}

	public function handle_payment_status( $reference, $status ) {
		if ( 'refunded' !== $status ) { return; }
		global $wpdb;
		$table = $wpdb->prefix . 'cm_boost_campaigns';
		$listing_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT listing_id FROM $table WHERE payment_reference=%s AND status='active'", sanitize_text_field( $reference ) ) );
		$wpdb->update( $table, array( 'status' => 'cancelled' ), array( 'payment_reference' => sanitize_text_field( $reference ), 'status' => 'active' ), array( '%s' ), array( '%s', '%s' ) );
		foreach ( $listing_ids as $listing_id ) { $this->sync_listing_sponsorship( (int) $listing_id ); }
	}

	public function filter_sponsored( $sponsored, $listing_id ) {
		if ( $sponsored || 'listing' !== get_post_type( $listing_id ) || 'publish' !== get_post_status( $listing_id ) ) { return (bool) $sponsored; }
		return (bool) $this->sponsored_until( $listing_id );
	}

	private function sync_listing_sponsorship( $listing_id ) {
		$until = $this->sponsored_until( $listing_id );
		if ( $until ) {
			update_post_meta( $listing_id, '_cm_boost_sponsored', 1 );
			update_post_meta( $listing_id, '_cm_boost_sponsored_until', $until );
		} else {
			delete_post_meta( $listing_id, '_cm_boost_sponsored' );
			delete_post_meta( $listing_id, '_cm_boost_sponsored_until' );
		}
	}

	public function handle_form() {
		if ( empty( $_POST['cm_boost_action'] ) ) { return; }
		if ( ! is_user_logged_in() || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cm_boost_nonce'] ?? '' ) ), 'cm_boost_campaign' ) ) { return; }
		$action = sanitize_key( wp_unslash( $_POST['cm_boost_action'] ) );
		if ( 'create' === $action ) {
			$request = new WP_REST_Request( 'POST', '/classificamod-boost/v1/campaigns' );
			$request->set_param( 'listing_id', absint( $_POST['listing_id'] ?? 0 ) );
			$request->set_param( 'days', absint( $_POST['days'] ?? 0 ) );
			$request->set_param( 'payment_reference', sanitize_text_field( wp_unslash( $_POST['payment_reference'] ?? '' ) ) );
			$response = $this->create( $request );
			$message = is_wp_error( $response ) ? $response->get_error_message() : __( 'Campaign started and will remain active until its end date.', 'classificamod-boost' );
		} elseif ( 'cancel' === $action ) {
			$id = absint( $_POST['campaign_id'] ?? 0 );
			$request = new WP_REST_Request( 'POST', '/classificamod-boost/v1/campaigns/' . $id . '/cancel' );
			$request->set_param( 'id', $id );
			if ( ! $this->can_manage_campaign( $request ) ) { $message = __( 'You cannot manage this campaign.', 'classificamod-boost' ); }
			else {
				$result = $this->cancel( $request );
				$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'Campaign cancelled.', 'classificamod-boost' );
			}
		} else { return; }
		set_transient( 'cm_boost_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
		wp_safe_redirect( wp_get_referer() ?: home_url( '/' ) );
		exit;
	}

	public function shortcode() {
		if ( ! is_user_logged_in() ) { return '<p>' . esc_html__( 'Sign in to manage sponsored campaigns.', 'classificamod-boost' ) . '</p>'; }
		$listings = get_posts( array( 'post_type' => 'listing', 'post_status' => 'publish', 'author' => get_current_user_id(), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		$response = $this->list_campaigns( new WP_REST_Request( 'GET', '/classificamod-boost/v1/campaigns' ) );
		$notice = get_transient( 'cm_boost_notice_' . get_current_user_id() );
		if ( false !== $notice ) { delete_transient( 'cm_boost_notice_' . get_current_user_id() ); }
		ob_start();
		if ( $notice ) { echo '<p role="status">' . esc_html( $notice ) . '</p>'; }
		if ( $listings ) :
			?>
			<form method="post" class="cm-boost-campaign-form">
				<input type="hidden" name="cm_boost_action" value="create"><?php wp_nonce_field( 'cm_boost_campaign', 'cm_boost_nonce' ); ?>
				<label><?php esc_html_e( 'Listing', 'classificamod-boost' ); ?><select name="listing_id" required><?php foreach ( $listings as $listing ) : ?><option value="<?php echo esc_attr( $listing->ID ); ?>"><?php echo esc_html( $listing->post_title ); ?></option><?php endforeach; ?></select></label>
				<label><?php esc_html_e( 'Days', 'classificamod-boost' ); ?><input type="number" name="days" min="1" max="90" value="7" required></label>
				<label><?php esc_html_e( 'Confirmed payment reference (if not included in your plan)', 'classificamod-boost' ); ?><input type="text" name="payment_reference" maxlength="191"></label>
				<button type="submit"><?php esc_html_e( 'Start campaign', 'classificamod-boost' ); ?></button>
			</form>
			<p><?php esc_html_e( 'The plan must include the boost feature or the Payments ledger must contain a server-confirmed transaction linked to this listing. No payment is collected here.', 'classificamod-boost' ); ?></p>
			<?php
		endif;
		$data = $response->get_data();
		echo '<table class="widefat cm-boost-campaigns"><thead><tr><th>' . esc_html__( 'Listing', 'classificamod-boost' ) . '</th><th>' . esc_html__( 'Status', 'classificamod-boost' ) . '</th><th>' . esc_html__( 'Ends', 'classificamod-boost' ) . '</th><th>' . esc_html__( 'Action', 'classificamod-boost' ) . '</th></tr></thead><tbody>';
		foreach ( $data['items'] as $campaign ) {
			echo '<tr><td>' . esc_html( $campaign['listing_title'] ) . '</td><td>' . esc_html( $campaign['status'] ) . '</td><td>' . esc_html( $campaign['ends_at'] ) . '</td><td>';
			if ( 'active' === $campaign['status'] ) { echo '<form method="post"><input type="hidden" name="cm_boost_action" value="cancel"><input type="hidden" name="campaign_id" value="' . esc_attr( $campaign['id'] ) . '">'; wp_nonce_field( 'cm_boost_campaign', 'cm_boost_nonce' ); echo '<button type="submit">' . esc_html__( 'Cancel', 'classificamod-boost' ) . '</button></form>'; }
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		return ob_get_clean();
	}

	public function status( $request ) {
		$listing_id = absint( $request['id'] );
		$until = $this->sponsored_until( $listing_id );
		$active = 'listing' === get_post_type( $listing_id ) && 'publish' === get_post_status( $listing_id ) && (bool) $until;
		return rest_ensure_response( array( 'listing_id' => $listing_id, 'sponsored' => $active, 'ends_at' => $active ? $until : null ) );
	}
	public function label_title( $title, $post_id ) {
		if ( is_singular() || is_admin() ) return $title;
		if ( 'listing' === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id ) && $this->sponsored_until( $post_id ) ) return esc_html__( '[Sponsored] ', 'classificamod-boost' ) . $title;
		return $title;
	}

	public function admin_menu() { add_management_page( 'ClassificaMod Boost', 'CM Boost', 'manage_options', 'cm-boost', array( $this, 'admin_page' ) ); }
	public function admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$data = $this->list_campaigns( new WP_REST_Request( 'GET', '/classificamod-boost/v1/campaigns' ) )->get_data();
		echo '<div class="wrap"><h1>ClassificaMod Boost</h1><p>' . esc_html__( 'Campaigns can be cancelled by their owner or an administrator. Payment confirmation remains the responsibility of a trusted provider.', 'classificamod-boost' ) . '</p><table class="widefat striped"><thead><tr><th>ID</th><th>User</th><th>Listing</th><th>Status</th><th>Start</th><th>End</th><th>Action</th></tr></thead><tbody>';
		foreach ( $data['items'] as $campaign ) {
			echo '<tr><td>' . esc_html( $campaign['id'] ) . '</td><td>' . esc_html( $campaign['user_id'] ) . '</td><td>' . esc_html( $campaign['listing_title'] ) . '</td><td>' . esc_html( $campaign['status'] ) . '</td><td>' . esc_html( $campaign['starts_at'] ) . '</td><td>' . esc_html( $campaign['ends_at'] ) . '</td><td>';
			if ( 'active' === $campaign['status'] ) { echo '<form method="post"><input type="hidden" name="cm_boost_action" value="cancel"><input type="hidden" name="campaign_id" value="' . esc_attr( $campaign['id'] ) . '">'; wp_nonce_field( 'cm_boost_campaign', 'cm_boost_nonce' ); echo '<button class="button" type="submit">' . esc_html__( 'Cancel', 'classificamod-boost' ) . '</button></form>'; }
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
function classificamod_boost_sponsored_listing_ids( $limit = 6 ) {
	global $wpdb;
	$limit = min( 100, max( 1, absint( $limit ) ) );
	$now = current_time( 'mysql', true );
	return array_map( 'absint', $wpdb->get_col( $wpdb->prepare(
		"SELECT c.listing_id FROM {$wpdb->prefix}cm_boost_campaigns c INNER JOIN {$wpdb->posts} p ON p.ID=c.listing_id WHERE c.status='active' AND c.starts_at<=%s AND c.ends_at>%s AND p.post_type='listing' AND p.post_status='publish' GROUP BY c.listing_id ORDER BY MAX(c.created_at) DESC LIMIT %d",
		$now,
		$now,
		$limit
	) ) );
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Boost', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Boost', 'deactivate' ) );
new ClassificaMod_Boost();
