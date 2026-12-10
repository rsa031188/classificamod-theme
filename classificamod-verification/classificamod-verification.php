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
	public function __construct(){add_action('rest_api_init',array($this,'routes'));add_action('admin_menu',array($this,'admin_menu'));add_action('init',array($this,'handle_form'));add_action('wp_enqueue_scripts',array($this,'enqueue_styles'));add_shortcode('cm_verification',array($this,'shortcode')); }
	public function enqueue_styles(){wp_enqueue_style('classificamod-verification',plugins_url('assets/css/verification.css',__FILE__),array(),CLASSIFICAMOD_VERIFICATION_VERSION);}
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
		$ok=$existing?$wpdb->update($table,array('status'=>'pending','evidence'=>$evidence,'review_note'=>'','reviewer_id'=>0,'updated_at'=>$now),array('id'=>$existing->id),array('%s','%s','%s','%d','%s'),array('%d')):$wpdb->insert($table,$data,array('%d','%s','%s','%s','%d','%s','%s'));
		if(false===$ok)return new WP_Error('verification_failed','Application could not be saved.',array('status'=>500));return rest_ensure_response(array('status'=>'pending'));
	}
	public function mine(){global $wpdb;$row=$wpdb->get_row($wpdb->prepare("SELECT id,status,created_at,updated_at FROM {$wpdb->prefix}cm_verifications WHERE user_id=%d",get_current_user_id()));return rest_ensure_response($row?$row:array('status'=>'none')); }
	public function review($request){
		$status=sanitize_key((string)$request->get_param('status'));$note=trim(wp_strip_all_tags((string)$request->get_param('note')));
		if(!in_array($status,array('approved','rejected','needs_review'),true)||strlen($note)>5000)return new WP_Error('invalid_status','Invalid moderation status or note.',array('status'=>400));
		global $wpdb;$table=$wpdb->prefix.'cm_verifications';$application=$wpdb->get_row($wpdb->prepare("SELECT user_id FROM $table WHERE id=%d",absint($request['id'])));if(!$application)return new WP_Error('not_found','Application not found.',array('status'=>404));
		$ok=$wpdb->update($table,array('status'=>$status,'review_note'=>$note,'reviewer_id'=>get_current_user_id(),'updated_at'=>current_time('mysql',true)),array('id'=>absint($request['id'])),array('%s','%s','%d','%s'),array('%d'));
		if(false!==$ok){if('approved'===$status)update_user_meta((int)$application->user_id,'_cm_verification_approved',1);else delete_user_meta((int)$application->user_id,'_cm_verification_approved');}
		if(false===$ok)return new WP_Error('verification_update_failed','Application could not be updated.',array('status'=>500));return rest_ensure_response(array('status'=>$status));
	}
	public function badge($request){
		global $wpdb;$row=$wpdb->get_row($wpdb->prepare("SELECT status FROM {$wpdb->prefix}cm_verifications WHERE user_id=%d",absint($request['user_id'])));$verified=(bool)$row&&'approved'===$row->status;return rest_ensure_response(array('verified'=>$verified,'status'=>$verified?'approved':'none'));
	}
	public function admin_menu(){add_users_page('Verificações','Verificações','manage_options','cm-verification',array($this,'page')); }
	public function handle_form(){
		if(empty($_POST['cm_verification_action'])||!is_user_logged_in()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cm_verification_nonce']??'')),'cm_verification_action'))return;
		$action=sanitize_key(wp_unslash($_POST['cm_verification_action']));
		if('submit'===$action){$request=new WP_REST_Request('POST','/classificamod-verification/v1/applications');$request->set_param('evidence',wp_unslash($_POST['evidence']??''));$response=$this->submit($request);}
		elseif('review'===$action&&current_user_can('manage_options')){$id=absint($_POST['application_id']??0);$request=new WP_REST_Request('POST','/classificamod-verification/v1/applications/'.$id.'/review');$request->set_param('id',$id);$request->set_param('status',sanitize_key(wp_unslash($_POST['status']??'')));$request->set_param('note',wp_unslash($_POST['note']??''));$response=$this->review($request);}
		else{return;}
		$message=is_wp_error($response)?$response->get_error_message():__('Application updated.','classificamod-verification');
		set_transient('cm_verification_notice_'.get_current_user_id(),$message,MINUTE_IN_SECONDS);
		wp_safe_redirect(wp_get_referer()?:home_url('/'));exit;
	}
	public function shortcode(){
		if(!is_user_logged_in())return '<p>'.esc_html__('Sign in to request account verification.','classificamod-verification').'</p>';
		$notice=get_transient('cm_verification_notice_'.get_current_user_id());if(false!==$notice)delete_transient('cm_verification_notice_'.get_current_user_id());
		$status=(array)$this->mine(new WP_REST_Request('GET','/classificamod-verification/v1/applications'))->get_data();
		ob_start();if($notice)echo '<p role="status">'.esc_html($notice).'</p>';
		echo '<section class="cm-verification"><h2>'.esc_html__('Account verification','classificamod-verification').'</h2><p>'.esc_html(sprintf(__('Current status: %s','classificamod-verification'),$status['status'])).'</p>';
		if(!in_array($status['status'],array('pending','approved'),true)){?><form method="post"><input type="hidden" name="cm_verification_action" value="submit"><?php wp_nonce_field('cm_verification_action','cm_verification_nonce'); ?><label><?php esc_html_e('Describe the evidence the review team should verify. Do not include passwords or sensitive identity document numbers.','classificamod-verification'); ?><textarea name="evidence" minlength="20" maxlength="5000" required></textarea></label><button type="submit"><?php esc_html_e('Submit for review','classificamod-verification'); ?></button></form><?php }
		echo '<p>'.esc_html__('This workflow accepts text evidence only. Document upload and identity-provider checks are not configured.','classificamod-verification').'</p></section>';
		return ob_get_clean();
	}
	public function page(){
		if(!current_user_can('manage_options'))return;global $wpdb;$rows=$wpdb->get_results("SELECT id,user_id,status,evidence,review_note,created_at,updated_at FROM {$wpdb->prefix}cm_verifications ORDER BY created_at DESC LIMIT 100");
		$notice=get_transient('cm_verification_notice_'.get_current_user_id());if(false!==$notice)delete_transient('cm_verification_notice_'.get_current_user_id());
		echo '<div class="wrap"><h1>Verificações</h1><p>'.esc_html__('Pagamentos não concedem selo. Este painel apresenta evidência textual privada aos administradores. Documentos devem ser enviados por canal privado externo; upload não está implementado.','classificamod-verification').'</p>';if($notice)echo '<div class="notice notice-info"><p>'.esc_html($notice).'</p></div>';
		echo '<table class="widefat striped"><thead><tr><th>ID</th><th>User</th><th>Status</th><th>Evidence</th><th>Review note</th><th>Updated</th><th>Action</th></tr></thead><tbody>';
		foreach($rows as $r){echo '<tr><td>'.esc_html($r->id).'</td><td>'.esc_html($r->user_id).'</td><td>'.esc_html($r->status).'</td><td>'.nl2br(esc_html($r->evidence)).'</td><td>'.esc_html($r->review_note).'</td><td>'.esc_html($r->updated_at).'</td><td><form method="post"><input type="hidden" name="cm_verification_action" value="review"><input type="hidden" name="application_id" value="'.esc_attr($r->id).'">';wp_nonce_field('cm_verification_action','cm_verification_nonce');echo '<select name="status"><option value="needs_review">'.esc_html__('Needs review','classificamod-verification').'</option><option value="approved">'.esc_html__('Approve','classificamod-verification').'</option><option value="rejected">'.esc_html__('Reject','classificamod-verification').'</option></select><input name="note" maxlength="5000" value="'.esc_attr($r->review_note).'" placeholder="'.esc_attr__('Private review note','classificamod-verification').'"><button class="button" type="submit">'.esc_html__('Save','classificamod-verification').'</button></form></td></tr>';}
		echo '</tbody></table></div>';
	}
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Verification', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Verification', 'deactivate' ) );
new ClassificaMod_Verification();
