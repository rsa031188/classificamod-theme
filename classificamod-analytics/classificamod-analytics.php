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
	public function __construct(){add_action('rest_api_init',array($this,'routes'));add_action('admin_menu',array($this,'admin_menu'));add_action('classificamod_analytics_retention',array(__CLASS__,'purge_retention')); }
	public static function activate(){global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$table=$wpdb->prefix.'cm_analytics_events';dbDelta("CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,event varchar(30) NOT NULL,listing_id bigint(20) unsigned NOT NULL,user_id bigint(20) unsigned NOT NULL DEFAULT 0,event_key varchar(191) NOT NULL,created_at datetime NOT NULL,
		PRIMARY KEY (id),UNIQUE KEY event_key (event_key),KEY event_listing_time (event,listing_id,created_at),KEY listing_time (listing_id,created_at),KEY created_at (created_at)
	) {$wpdb->get_charset_collate()};");update_option('classificamod_analytics_db_version',CLASSIFICAMOD_ANALYTICS_VERSION);if(!wp_next_scheduled('classificamod_analytics_retention'))wp_schedule_event(time(),'daily','classificamod_analytics_retention');}
	public static function deactivate(){wp_clear_scheduled_hook('classificamod_analytics_retention');flush_rewrite_rules();}
	public static function purge_retention(){global $wpdb;$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cm_analytics_events WHERE created_at < %s",gmdate('Y-m-d H:i:s',time()-365*DAY_IN_SECONDS))); }
	public function routes(){
		register_rest_route('classificamod-analytics/v1','/events',array(		'methods'=>'POST','permission_callback'=>function(){return is_user_logged_in();},'callback'=>array($this,'collect')));
		register_rest_route('classificamod-analytics/v1','/reports',array('methods'=>'GET','permission_callback'=>array($this,'report_permission'),'callback'=>array($this,'report')));
	}
	public function report_permission($request){
		if(!is_user_logged_in())return false;if(current_user_can('manage_options'))return true;$listing_id=absint($request->get_param('listing_id'));return $listing_id>0&&(int)get_post_field('post_author',$listing_id)==get_current_user_id();
	}
	public function collect($request){
		$event=sanitize_key((string)$request->get_param('event'));$listing_id=absint($request->get_param('listing_id'));
		if(!in_array($event,array('view','favorite','contact','boost'),true)||'listing'!==get_post_type($listing_id)||'publish'!==get_post_status($listing_id))return new WP_Error('invalid_event','Event or listing is invalid.',array('status'=>400));
		$key='cm_analytics_'.get_current_user_id();$count=(int)get_transient($key);if($count>=60)return new WP_Error('rate_limited','Too many analytics events.',array('status'=>429));set_transient($key,$count+1,MINUTE_IN_SECONDS);
		$event_key=sanitize_text_field((string)$request->get_param('event_key'));if(''==$event_key)$event_key=hash('sha256',get_current_user_id().'|'.$listing_id.'|'.$event.'|'.floor(time()/300));
		global $wpdb;$table=$wpdb->prefix.'cm_analytics_events';$ok=$wpdb->insert($table,array('event'=>$event,'listing_id'=>$listing_id,'user_id'=>get_current_user_id(),'event_key'=>$event_key,'created_at'=>current_time('mysql',true)),array('%s','%d','%d','%s','%s'));
		if(false==$ok&&1!==(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE event_key=%s",$event_key)))return new WP_Error('analytics_write_failed','Event could not be stored.',array('status'=>500));
		if(false==$ok)return rest_ensure_response(array('stored'=>true,'idempotent'=>true));
		return rest_ensure_response(array('stored'=>true,'idempotent'=>false));
	}
	public function report($request){
		$listing_id=absint($request->get_param('listing_id'));global $wpdb;$table=$wpdb->prefix.'cm_analytics_events';
		$where=$listing_id?' WHERE listing_id='.absint($listing_id):'';$rows=$wpdb->get_results("SELECT event,COUNT(*) AS total FROM $table$where GROUP BY event ORDER BY total DESC",ARRAY_A);
		return rest_ensure_response(array('items'=>$rows,'retention_days'=>365));
	}
	public function admin_menu(){add_management_page('ClassificaMod Analytics','CM Analytics','manage_options','cm-analytics',array($this,'page')); }
	public function page(){if(!current_user_can('manage_options'))return;$r=$this->report(new WP_REST_Request());$data=$r->get_data();echo '<div class="wrap"><h1>ClassificaMod Analytics</h1><p>Eventos agregados, sem IP bruto ou conteúdo privado. Retenção operacional de 365 dias.</p><table class="widefat"><thead><tr><th>Evento</th><th>Total</th></tr></thead><tbody>';foreach((array)$data['items'] as $row){echo '<tr><td>'.esc_html($row['event']).'</td><td>'.esc_html($row['total']).'</td></tr>'; }echo '</tbody></table></div>'; }
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Analytics', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Analytics', 'deactivate' ) );
new ClassificaMod_Analytics();
