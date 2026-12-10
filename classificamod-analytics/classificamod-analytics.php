<?php
/**
 * Plugin Name: ClassificaMod Analytics
 * Description: Privacy-conscious listing event collection and reporting.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: classificamod-analytics
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'CLASSIFICAMOD_ANALYTICS_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_ANALYTICS_BOOTSTRAPPED', true );
define( 'CLASSIFICAMOD_ANALYTICS_VERSION', '1.0.0' );

final class ClassificaMod_Analytics {
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'classificamod_analytics_retention', array( __CLASS__, 'purge_retention' ) );
		add_action( 'wp', array( $this, 'track_listing_view' ) );
		add_action( 'classificamod_analytics_event', array( $this, 'track_action' ), 10, 3 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_shortcode( 'cm_analytics', array( $this, 'shortcode' ) );
	}
	public function enqueue_styles() { wp_enqueue_style( 'classificamod-analytics', plugins_url( 'assets/css/analytics.css', __FILE__ ), array(), CLASSIFICAMOD_ANALYTICS_VERSION ); }

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = $wpdb->prefix . 'cm_analytics_events';
		dbDelta( "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,event varchar(30) NOT NULL,listing_id bigint(20) unsigned NOT NULL,user_id bigint(20) unsigned NOT NULL DEFAULT 0,event_key varchar(191) NOT NULL,created_at datetime NOT NULL,
			PRIMARY KEY (id),UNIQUE KEY event_key (event_key),KEY event_listing_time (event,listing_id,created_at),KEY listing_time (listing_id,created_at),KEY created_at (created_at)
		) {$wpdb->get_charset_collate()};" );
		update_option( 'classificamod_analytics_db_version', CLASSIFICAMOD_ANALYTICS_VERSION );
		if ( ! wp_next_scheduled( 'classificamod_analytics_retention' ) ) { wp_schedule_event( time(), 'daily', 'classificamod_analytics_retention' ); }
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'classificamod_analytics_retention' );
		flush_rewrite_rules();
	}

	public static function purge_retention() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}cm_analytics_events WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 365 * DAY_IN_SECONDS ) ) );
	}

	public function routes() {
		register_rest_route( 'classificamod-analytics/v1', '/events', array(
			'methods' => 'POST',
			'permission_callback' => function () { return is_user_logged_in(); },
			'callback' => array( $this, 'collect' ),
		) );
		register_rest_route( 'classificamod-analytics/v1', '/reports', array(
			'methods' => 'GET',
			'permission_callback' => array( $this, 'report_permission' ),
			'callback' => array( $this, 'report' ),
		) );
	}

	public function report_permission( $request ) {
		if ( ! is_user_logged_in() ) { return false; }
		if ( current_user_can( 'manage_options' ) ) { return true; }
		$listing_id = absint( $request->get_param( 'listing_id' ) );
		if ( ! $listing_id ) { return true; }
		return 'listing' === get_post_type( $listing_id )
			&& 'publish' === get_post_status( $listing_id )
			&& (int) get_post_field( 'post_author', $listing_id ) === get_current_user_id();
	}

	public function collect( $request ) {
		$event = sanitize_key( (string) $request->get_param( 'event' ) );
		$listing_id = absint( $request->get_param( 'listing_id' ) );
		if ( ! in_array( $event, array( 'view', 'favorite', 'contact', 'boost' ), true ) || 'listing' !== get_post_type( $listing_id ) || 'publish' !== get_post_status( $listing_id ) ) {
			return new WP_Error( 'invalid_event', 'Event or listing is invalid.', array( 'status' => 400 ) );
		}
		$result = $this->store_event( $event, $listing_id, get_current_user_id(), sanitize_text_field( (string) $request->get_param( 'event_key' ) ) );
		if ( is_wp_error( $result ) ) { return $result; }
		return rest_ensure_response( array( 'stored' => true, 'idempotent' => $result['idempotent'] ) );
	}

	private function store_event( $event, $listing_id, $user_id, $event_key = '' ) {
		$rate_key = 'cm_analytics_' . absint( $user_id );
		$count = (int) get_transient( $rate_key );
		if ( $count >= 60 ) { return new WP_Error( 'rate_limited', 'Too many analytics events.', array( 'status' => 429 ) ); }
		set_transient( $rate_key, $count + 1, MINUTE_IN_SECONDS );
		if ( '' === $event_key ) { $event_key = hash( 'sha256', absint( $user_id ) . '|' . absint( $listing_id ) . '|' . $event . '|' . floor( time() / 300 ) ); }
		$event_key = substr( $event_key, 0, 191 );
		global $wpdb;
		$table = $wpdb->prefix . 'cm_analytics_events';
		$inserted = $wpdb->insert( $table, array(
			'event' => $event,
			'listing_id' => absint( $listing_id ),
			'user_id' => absint( $user_id ),
			'event_key' => $event_key,
			'created_at' => current_time( 'mysql', true ),
		), array( '%s', '%d', '%d', '%s', '%s' ) );
		if ( false === $inserted ) {
			$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE event_key=%s", $event_key ) );
			if ( $exists ) { return array( 'idempotent' => true ); }
			return new WP_Error( 'analytics_write_failed', 'Event could not be stored.', array( 'status' => 500 ) );
		}
		return array( 'idempotent' => false );
	}

	public function track_listing_view() {
		if ( ! is_user_logged_in() || ! is_singular( 'listing' ) ) { return; }
		$listing_id = absint( get_queried_object_id() );
		if ( 'publish' === get_post_status( $listing_id ) ) { $this->store_event( 'view', $listing_id, get_current_user_id() ); }
	}

	public function track_action( $event, $listing_id, $user_id ) {
		$event = sanitize_key( (string) $event );
		$listing_id = absint( $listing_id );
		$user_id = absint( $user_id );
		if ( ! in_array( $event, array( 'favorite', 'contact', 'boost' ), true ) || ! $user_id || 'listing' !== get_post_type( $listing_id ) || 'publish' !== get_post_status( $listing_id ) ) { return; }
		$this->store_event( $event, $listing_id, $user_id );
	}

	private function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) { return null; }
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		$errors = DateTimeImmutable::getLastErrors();
		return $date && ( ! is_array( $errors ) || ( ! $errors['warning_count'] && ! $errors['error_count'] ) ) && $date->format( 'Y-m-d' ) === $value ? $value : null;
	}

	public function report( $request ) {
		$listing_id = absint( $request->get_param( 'listing_id' ) );
		$from = $this->valid_date( $request->get_param( 'from' ) );
		$to = $this->valid_date( $request->get_param( 'to' ) );
		if ( ( $request->get_param( 'from' ) && ! $from ) || ( $request->get_param( 'to' ) && ! $to ) ) {
			return new WP_Error( 'invalid_date', 'Dates must use YYYY-MM-DD.', array( 'status' => 400 ) );
		}
		if ( $from && $to && $from > $to ) { return new WP_Error( 'invalid_date_range', 'The start date must not be after the end date.', array( 'status' => 400 ) ); }
		global $wpdb;
		$table = $wpdb->prefix . 'cm_analytics_events';
		$clauses = array();
		$values = array();
		if ( $listing_id ) { $clauses[] = 'listing_id=%d'; $values[] = $listing_id; }
		elseif ( ! current_user_can( 'manage_options' ) ) {
			$clauses[] = "listing_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status=%s AND post_author=%d)";
			array_push( $values, 'listing', 'publish', get_current_user_id() );
		}
		if ( $from ) { $clauses[] = 'created_at >= %s'; $values[] = $from . ' 00:00:00'; }
		if ( $to ) { $clauses[] = 'created_at <= %s'; $values[] = $to . ' 23:59:59'; }
		$where = $clauses ? ' WHERE ' . implode( ' AND ', $clauses ) : '';
		$sql = "SELECT event,COUNT(*) AS total FROM $table$where GROUP BY event ORDER BY total DESC";
		$rows = $values ? $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A );
		return rest_ensure_response( array( 'items' => $rows, 'retention_days' => 365, 'from' => $from, 'to' => $to ) );
	}

	public function shortcode() {
		if ( ! is_user_logged_in() ) { return '<p>' . esc_html__( 'Entre na sua conta para consultar os dados dos seus anúncios publicados.', 'classificamod-analytics' ) . '</p>'; }
		$listings = get_posts( array( 'post_type' => 'listing', 'post_status' => 'publish', 'author' => get_current_user_id(), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		$listing_id = absint( $_GET['cm_analytics_listing'] ?? 0 );
		$from = $this->valid_date( sanitize_text_field( wp_unslash( $_GET['cm_analytics_from'] ?? '' ) ) );
		$to = $this->valid_date( sanitize_text_field( wp_unslash( $_GET['cm_analytics_to'] ?? '' ) ) );
		if ( $listing_id && ! $this->report_permission( $this->report_request( $listing_id ) ) ) { return '<p>' . esc_html__( 'Anúncio não autorizado.', 'classificamod-analytics' ) . '</p>'; }
		$request = $this->report_request( $listing_id );
		$request->set_param( 'from', $from );
		$request->set_param( 'to', $to );
		$response = $this->report( $request );
		$data = is_wp_error( $response ) ? array( 'items' => array() ) : $response->get_data();
		ob_start();
		?>
		<form method="get" class="cm-analytics-filter">
			<label><?php esc_html_e( 'Anúncio', 'classificamod-analytics' ); ?><select name="cm_analytics_listing"><option value="0"><?php esc_html_e( 'Todos os meus anúncios', 'classificamod-analytics' ); ?></option><?php foreach ( $listings as $listing ) : ?><option value="<?php echo esc_attr( $listing->ID ); ?>" <?php selected( $listing_id, $listing->ID ); ?>><?php echo esc_html( $listing->post_title ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'De', 'classificamod-analytics' ); ?><input type="date" name="cm_analytics_from" value="<?php echo esc_attr( $from ); ?>"></label>
			<label><?php esc_html_e( 'Até', 'classificamod-analytics' ); ?><input type="date" name="cm_analytics_to" value="<?php echo esc_attr( $to ); ?>"></label>
			<button type="submit"><?php esc_html_e( 'Filtrar', 'classificamod-analytics' ); ?></button>
		</form>
		<table class="widefat cm-analytics-table"><thead><tr><th><?php esc_html_e( 'Evento', 'classificamod-analytics' ); ?></th><th><?php esc_html_e( 'Total', 'classificamod-analytics' ); ?></th></tr></thead><tbody>
		<?php foreach ( (array) $data['items'] as $row ) : ?><tr><td><?php echo esc_html( $row['event'] ); ?></td><td><?php echo esc_html( $row['total'] ); ?></td></tr><?php endforeach; ?>
		</tbody></table>
		<?php
		return ob_get_clean();
	}

	private function report_request( $listing_id ) {
		$request = new WP_REST_Request( 'GET', '/classificamod-analytics/v1/reports' );
		$request->set_param( 'listing_id', absint( $listing_id ) );
		return $request;
	}

	public function admin_menu() { add_management_page( 'ClassificaMod Analytics', 'CM Analytics', 'manage_options', 'cm-analytics', array( $this, 'page' ) ); }

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$request = $this->report_request( absint( $_GET['listing_id'] ?? 0 ) );
		$response = $this->report( $request );
		$data = $response->get_data();
		echo '<div class="wrap"><h1>ClassificaMod Analytics</h1><p>' . esc_html__( 'Eventos agregados de anúncios publicados, sem IP bruto ou conteúdo privado. Retenção operacional de 365 dias.', 'classificamod-analytics' ) . '</p><table class="widefat"><thead><tr><th>' . esc_html__( 'Evento', 'classificamod-analytics' ) . '</th><th>' . esc_html__( 'Total', 'classificamod-analytics' ) . '</th></tr></thead><tbody>';
		foreach ( (array) $data['items'] as $row ) { echo '<tr><td>' . esc_html( $row['event'] ) . '</td><td>' . esc_html( $row['total'] ) . '</td></tr>'; }
		echo '</tbody></table></div>';
	}
}

register_activation_hook( __FILE__, array( 'ClassificaMod_Analytics', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Analytics', 'deactivate' ) );
new ClassificaMod_Analytics();
