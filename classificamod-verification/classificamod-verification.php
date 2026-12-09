<?php
/**
 * Plugin Name: ClassificaMod Verification
 * Description: Real identity and trust workflow with administrative moderation.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: classificamod-verification
 */
if ( ! defined( 'ABSPATH' ) ) { exit; } if ( defined( 'CLASSIFICAMOD_VERIFICATION_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_VERIFICATION_BOOTSTRAPPED', true ); define( 'CLASSIFICAMOD_VERIFICATION_VERSION', '1.0.0' );
final class ClassificaMod_Verification {
	public function __construct(){add_action('rest_api_init',array($this,'routes'));add_action('admin_menu',array($this,'admin_menu')); }
	public static function activate(){global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$table=$wpdb->prefix.'cm_verifications';dbDelta("CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,user_id bigint(20) unsigned NOT NULL,status varchar(20) NOT NULL DEFAULT 'pending',evidence text NULL,review_note text NULL,reviewer_id bigint(20) unsigned NOT NULL DEFAULT 0,created_at datetime NOT NULL,updated_at datetime NOT NULL,
		PRIMARY KEY (id),UNIQUE KEY user_id (user_id),KEY status_created (status,created_at)
	) {$wpdb->get_charset_collate()};");update_option('classificamod_verification_db_version',CLASSIFICAMOD_VERIFICATION_VERSION);}
	public static function deactivate(){flush_rewrite_rules();}
	public function routes(){
		register_rest_route('classificamod-verification/v1','/applications',array(
			array('methods'=>'POST','permission_callback'=>function(){return is_user_logged_in();},'callback'=>array($this,'submit')),
			array('methods'=>'GET','permission_callback'=>function(){return is_user_logged_in();},'callback'=>array($this,'mine'))));
		register_rest_route('classificamod-verification/v1','/applications/(?P<id>\d+)/review',array('methods'=>'POST','permission_callback'=>function(){return current_user_can('manage_options');},'callback'=>array($this,'review')));
		register_rest_route('classificamod-verification/v1','/badge/(?P<user_id>\d+)',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>array($this,'badge')));
	}
	public function submit($request){
		$evidence=trim(wp_strip_all_tags((string)$request->get_param('evidence')));
		if(strlen($evidence)<20||strlen($evidence)>5000)return new WP_Error('invalid_evidence','Submit 20 to 5000 characters of verifiable evidence.',array('status'=>400));
		global $wpdb;$table=$wpdb->prefix.'cm_verifications';$now=current_time('mysql',true);$existing=$wpdb->get_row($wpdb->prepare("SELECT id,status FROM $table WHERE user_id=%d",get_current_user_id()));
		if($existing&&in_array($existing->status,array('pending','approved'),true))return new WP_Error('application_exists','An application is already pending or approved.',array('status'=>409));
		$data=array('user_id'=>get_current_user_id(),'status'=>'pending','evidence'=>$evidence,'review_note'=>'','reviewer_id'=>0,'created_at'=>$now,'updated_at'=>$now);
		$ok=$existing?$wpdb->update($table,array('status'=>'pending','evidence'=>$evidence,'updated_at'=>$now),array('id'=>$existing->id),array('%s','%s','%s'),array('%d')):$wpdb->insert($table,$data,array('%d','%s','%s','%s','%d','%s','%s'));
		if(false==$ok)return new WP_Error('verification_failed','Application could not be saved.',array('status'=>500));return rest_ensure_response(array('status'=>'pending'));
	}
	public function mine(){global $wpdb;$row=$wpdb->get_row($wpdb->prepare("SELECT id,status,created_at,updated_at FROM {$wpdb->prefix}cm_verifications WHERE user_id=%d",get_current_user_id()));return rest_ensure_response($row?$row:array('status'=>'none')); }
	public function review($request){
		$status=sanitize_key((string)$request->get_param('status'));$note=trim(wp_strip_all_tags((string)$request->get_param('note')));
		if(!in_array($status,array('approved','rejected','needs_review'),true))return new WP_Error('invalid_status','Invalid moderation status.',array('status'=>400));
		global $wpdb;$table=$wpdb->prefix.'cm_verifications';$application=$wpdb->get_row($wpdb->prepare("SELECT user_id FROM $table WHERE id=%d",absint($request['id'])));if(!$application)return new WP_Error('not_found','Application not found.',array('status'=>404));
		$ok=$wpdb->update($table,array('status'=>$status,'review_note'=>$note,'reviewer_id'=>get_current_user_id(),'updated_at'=>current_time('mysql',true)),array('id'=>absint($request['id'])),array('%s','%s','%d','%s'),array('%d'));
		if(false!==$ok){if('approved'===$status)update_user_meta((int)$application->user_id,'_cm_verification_approved',1);else delete_user_meta((int)$application->user_id,'_cm_verification_approved');}
		if(false==$ok)return new WP_Error('verification_update_failed','Application could not be updated.',array('status'=>500));return rest_ensure_response(array('status'=>$status));
	}
	public function badge($request){
		global $wpdb;$row=$wpdb->get_row($wpdb->prepare("SELECT status FROM {$wpdb->prefix}cm_verifications WHERE user_id=%d",absint($request['user_id'])));return rest_ensure_response(array('verified'=>(bool)$row&&'approved'===$row->status,'status'=>$row?$row->status:'none'));
	}
	public function admin_menu(){add_users_page('Verificações','Verificações','manage_options','cm-verification',array($this,'page')); }
	public function page(){if(!current_user_can('manage_options'))return;global $wpdb;$rows=$wpdb->get_results("SELECT id,user_id,status,created_at,updated_at FROM {$wpdb->prefix}cm_verifications ORDER BY created_at DESC LIMIT 100");echo '<div class="wrap"><h1>Verificações</h1><p>Pagamentos não concedem selo. Documentos devem ser enviados por canal privado externo ou armazenados fora do diretório público.</p><table class="widefat"><thead><tr><th>ID</th><th>User</th><th>Status</th><th>Atualizado</th></tr></thead><tbody>';foreach($rows as $r){echo '<tr><td>'.esc_html($r->id).'</td><td>'.esc_html($r->user_id).'</td><td>'.esc_html($r->status).'</td><td>'.esc_html($r->updated_at).'</td></tr>'; }echo '</tbody></table></div>'; }
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Verification', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Verification', 'deactivate' ) );
new ClassificaMod_Verification();
