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
		add_filter( 'the_title', array( $this, 'label_title' ), 20, 2 );
	}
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
	}
	public static function deactivate() { flush_rewrite_rules(); }
	public function routes() {
		register_rest_route( 'classificamod-boost/v1', '/campaigns', array(
			'methods' => 'POST', 'permission_callback' => function () { return is_user_logged_in(); }, 'callback' => array( $this, 'create' ),
		) );
		register_rest_route( 'classificamod-boost/v1', '/sponsor/(?P<id>\d+)', array(
			'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => array( $this, 'status' ),
		) );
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
		update_post_meta( $listing_id, '_cm_boost_sponsored', 1 ); update_post_meta( $listing_id, '_cm_boost_sponsored_until', $ends );
		return rest_ensure_response( array( 'id' => (int) $wpdb->insert_id, 'status' => 'active', 'ends_at' => $ends ) );
	}
	public function status( $request ) {
		$listing_id = absint( $request['id'] ); $until = get_post_meta( $listing_id, '_cm_boost_sponsored_until', true );
		$active = 'listing' === get_post_type( $listing_id ) && 'publish' === get_post_status( $listing_id ) && $until && strtotime( $until ) > time();
		return rest_ensure_response( array( 'listing_id' => $listing_id, 'sponsored' => $active ) );
	}
	public function label_title( $title, $post_id ) {
		if ( is_singular() || is_admin() ) return $title;
		$until = get_post_meta( $post_id, '_cm_boost_sponsored_until', true );
		if ( 'listing' === get_post_type( $post_id ) && $until && strtotime( $until ) > time() ) return esc_html__( '[Patrocinado] ', 'classificamod-boost' ) . $title;
		return $title;
	}
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Boost', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Boost', 'deactivate' ) );
new ClassificaMod_Boost();
