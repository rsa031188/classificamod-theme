<?php
/**
 * Plugin Name: ClassificaMod Analytics
 * Description: Privacy-conscious listing event collection and reporting.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: classificamod-analytics
 */
if ( ! defined( 'ABSPATH' ) ) { exit; } if ( defined( 'CLASSIFICAMOD_ANALYTICS_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_ANALYTICS_BOOTSTRAPPED', true ); define( 'CLASSIFICAMOD_ANALYTICS_VERSION', '1.0.0' );
final class ClassificaMod_Analytics {
	public function __construct(){add_action('rest_api_init',array($this,'routes'));add_action('admin_menu',array($this,'admin_menu'));register_activation_hook(__FILE__,array(__CLASS__,'activate'));register_deactivation_hook(__FILE__,array(__CLASS__,'deactivate')); }
	public static function activate(){global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$table=$wpdb->prefix.'cm_analytics_events';dbDelta("CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,event varchar(30) NOT NULL,listing_id bigint(20) unsigned NOT NULL,user_id bigint(20) unsigned NOT NULL DEFAULT 0,created_at datetime NOT NULL,
		PRIMARY KEY (id),KEY event_listing_time (event,listing_id,created_at),KEY listing_time (listing_id,created_at),KEY created_at (created_at)
	) {$wpdb->get_charset_collate()};");update_option('classificamod_analytics_db_version',CLASSIFICAMOD_ANALYTICS_VERSION);}
	public static function deactivate(){flush_rewrite_rules();}
	public function routes(){
		register_rest_route('classificamod-analytics/v1','/events',array('methods'=>'POST','permission_callback'=>'__return_true','callback'=>array($this,'collect')));
		register_rest_route('classificamod-analytics/v1','/reports',array('methods'=>'GET','permission_callback'=>function(){return current_user_can('manage_options');},'callback'=>array($this,'report')));
	}
	public function collect($request){
		$event=sanitize_key((string)$request->get_param('event'));$listing_id=absint($request->get_param('listing_id'));
		if(!in_array($event,array('view','favorite','contact','boost'),true)||'listing'!==get_post_type($listing_id)||'publish'!==get_post_status($listing_id))return new WP_Error('invalid_event','Event or listing is invalid.',array('status'=>400));
		global $wpdb;$table=$wpdb->prefix.'cm_analytics_events';$ok=$wpdb->insert($table,array('event'=>$event,'listing_id'=>$listing_id,'user_id'=>get_current_user_id(),'created_at'=>current_time('mysql',true)),array('%s','%d','%d','%s'));
		if(false==$ok)return new WP_Error('analytics_write_failed','Event could not be stored.',array('status'=>500));return rest_ensure_response(array('stored'=>true));
	}
	public function report($request){
		$listing_id=absint($request->get_param('listing_id'));global $wpdb;$table=$wpdb->prefix.'cm_analytics_events';
		$where=$listing_id?' WHERE listing_id='.absint($listing_id):'';$rows=$wpdb->get_results("SELECT event,COUNT(*) AS total FROM $table$where GROUP BY event ORDER BY total DESC",ARRAY_A);
		return rest_ensure_response(array('items'=>$rows,'retention_days'=>365));
	}
	public function admin_menu(){add_management_page('ClassificaMod Analytics','CM Analytics','manage_options','cm-analytics',array($this,'page')); }
	public function page(){if(!current_user_can('manage_options'))return;$r=$this->report(new WP_REST_Request());$data=$r->get_data();echo '<div class="wrap"><h1>ClassificaMod Analytics</h1><p>Eventos agregados, sem IP bruto ou conteúdo privado. Retenção operacional de 365 dias.</p><table class="widefat"><thead><tr><th>Evento</th><th>Total</th></tr></thead><tbody>';foreach((array)$data['items'] as $row){echo '<tr><td>'.esc_html($row['event']).'</td><td>'.esc_html($row['total']).'</td></tr>'; }echo '</tbody></table></div>'; }
}
new ClassificaMod_Analytics();
