<?php
/**
 * Plugin Name: ClassificaMod Messaging
 * Description: Persistent listing conversations with participant-only access.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: classificamod-messaging
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'CLASSIFICAMOD_MESSAGING_BOOTSTRAPPED' ) ) { return; } define( 'CLASSIFICAMOD_MESSAGING_BOOTSTRAPPED', true ); define( 'CLASSIFICAMOD_MESSAGING_VERSION', '1.0.0' );
final class ClassificaMod_Messaging {
	public function __construct(){ add_action('rest_api_init',array($this,'routes'));add_action('init',array($this,'handle_form'));add_action('wp_enqueue_scripts',array($this,'enqueue_styles'));add_shortcode('cm_messaging',array($this,'shortcode')); }
	public function enqueue_styles(){wp_enqueue_style('classificamod-messaging',plugins_url('assets/css/messaging.css',__FILE__),array(),CLASSIFICAMOD_MESSAGING_VERSION);}
	public static function activate(){
		global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
		dbDelta("CREATE TABLE {$wpdb->prefix}cm_conversations (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT, listing_id bigint(20) unsigned NOT NULL, buyer_id bigint(20) unsigned NOT NULL, seller_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'open', created_at datetime NOT NULL, updated_at datetime NOT NULL,
			PRIMARY KEY (id), UNIQUE KEY listing_participants (listing_id,buyer_id,seller_id), KEY seller_status (seller_id,status), KEY buyer_status (buyer_id,status)
		) {$wpdb->get_charset_collate()};");
		dbDelta("CREATE TABLE {$wpdb->prefix}cm_messages (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT, conversation_id bigint(20) unsigned NOT NULL, sender_id bigint(20) unsigned NOT NULL,
			body text NOT NULL, created_at datetime NOT NULL, read_at datetime DEFAULT NULL,
			PRIMARY KEY (id), KEY conversation_created (conversation_id,created_at), KEY sender_created (sender_id,created_at)
		) {$wpdb->get_charset_collate()};");
		update_option('classificamod_messaging_db_version',CLASSIFICAMOD_MESSAGING_VERSION);
	}
	public static function deactivate(){flush_rewrite_rules();}
	private function participant($conversation,$user){
		return $conversation && in_array((int)$user,array((int)$conversation->buyer_id,(int)$conversation->seller_id),true);
	}
	public function routes(){
		register_rest_route('classificamod-messaging/v1','/conversations', array(
			array(
				'methods' => 'GET',
				'permission_callback' => function(){ return is_user_logged_in(); },
				'callback' => array($this,'inbox'),
			),
			array(
				'methods' => 'POST',
				'permission_callback' => function(){ return is_user_logged_in(); },
				'callback' => array($this,'open'),
			),
		));
		register_rest_route('classificamod-messaging/v1','/conversations/(?P<id>\d+)/messages', array(
			array('methods'=>'GET','permission_callback'=>function(){return is_user_logged_in();},'callback'=>array($this,'poll')),
			array('methods'=>'POST','permission_callback'=>function(){return is_user_logged_in();},'callback'=>array($this,'send')),
		));
		register_rest_route('classificamod-messaging/v1','/conversations/(?P<id>\d+)/read', array(
			'methods'=>'POST',
			'permission_callback'=>function(){return is_user_logged_in();},
			'callback'=>array($this,'mark_read'),
		));
	}
	public function inbox($request){
		$user=get_current_user_id();global $wpdb;$ct=$wpdb->prefix.'cm_conversations';
		$rows=$wpdb->get_results($wpdb->prepare("SELECT id,listing_id,buyer_id,seller_id,status,created_at,updated_at FROM $ct WHERE buyer_id=%d OR seller_id=%d ORDER BY updated_at DESC LIMIT 100",$user,$user));
		$data=array();
		foreach($rows as $row){$data[]=array('id'=>(int)$row->id,'listing_id'=>(int)$row->listing_id,'listing_status'=>get_post_status($row->listing_id),'listing_title'=>get_the_title($row->listing_id),'role'=>(int)$row->buyer_id===$user?'buyer':'seller','updated_at'=>$row->updated_at);}
		return rest_ensure_response(array('items'=>$data));
	}
	public function open($request){
		$listing_id=absint($request->get_param('listing_id')); $listing=get_post($listing_id);
		if(!$listing||'listing'!==$listing->post_type||'publish'!==$listing->post_status|| (int)$listing->post_author===get_current_user_id()) return new WP_Error('invalid_listing','Listing unavailable or self-conversation is not allowed.',array('status'=>403));
		global $wpdb; $ct=$wpdb->prefix.'cm_conversations';
		$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $ct WHERE listing_id=%d AND buyer_id=%d AND seller_id=%d",$listing_id,get_current_user_id(),(int)$listing->post_author));
		if(!$row){
			$now=current_time('mysql',true);
			$ok=$wpdb->insert($ct,array('listing_id'=>$listing_id,'buyer_id'=>get_current_user_id(),'seller_id'=>(int)$listing->post_author,'status'=>'open','created_at'=>$now,'updated_at'=>$now),array('%d','%d','%d','%s','%s','%s'));
			if(false===$ok){
				$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $ct WHERE listing_id=%d AND buyer_id=%d AND seller_id=%d",$listing_id,get_current_user_id(),(int)$listing->post_author));
				if(!$row)return new WP_Error('conversation_failed','Conversation could not be created.',array('status'=>500));
			}else{
				$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $ct WHERE id=%d",$wpdb->insert_id));
				do_action('classificamod_analytics_event','contact',$listing_id,get_current_user_id());
			}
		}
		return rest_ensure_response(array('id'=>(int)$row->id,'listing_id'=>(int)$row->listing_id));
	}
	private function conversation($id){global $wpdb;$ct=$wpdb->prefix.'cm_conversations';return $wpdb->get_row($wpdb->prepare("SELECT * FROM $ct WHERE id=%d",absint($id))); }
	public function poll($request){
		$row=$this->conversation($request['id']);if(!$this->participant($row,get_current_user_id()))return new WP_Error('forbidden','Conversation access denied.',array('status'=>403));
		global $wpdb;$mt=$wpdb->prefix.'cm_messages';$rows=$wpdb->get_results($wpdb->prepare("SELECT id,sender_id,body,created_at,read_at FROM $mt WHERE conversation_id=%d ORDER BY id DESC LIMIT 50",absint($request['id'])));
		return rest_ensure_response(array_reverse(array_map(function($m){$m->body=wp_kses_post($m->body);return $m;},$rows)));
	}
	public function send($request){
		$row=$this->conversation($request['id']);if(!$this->participant($row,get_current_user_id()))return new WP_Error('forbidden','Conversation access denied.',array('status'=>403));
		$body=trim(wp_strip_all_tags((string)$request->get_param('body')));
		if(strlen($body)<1||strlen($body)>3000)return new WP_Error('invalid_message','Message must contain 1 to 3000 characters.',array('status'=>400));
		global $wpdb;$mt=$wpdb->prefix.'cm_messages';$recent=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $mt WHERE sender_id=%d AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)",get_current_user_id()));
		if($recent>=10)return new WP_Error('rate_limited','Too many messages; try again shortly.',array('status'=>429));
		$now=current_time('mysql',true);$ok=$wpdb->insert($mt,array('conversation_id'=>absint($request['id']),'sender_id'=>get_current_user_id(),'body'=>$body,'created_at'=>$now),array('%d','%d','%s','%s'));
		if(false==$ok)return new WP_Error('message_failed','Message could not be stored.',array('status'=>500));
		$wpdb->update($wpdb->prefix.'cm_conversations',array('updated_at'=>$now),array('id'=>absint($request['id'])),array('%s'),array('%d'));
		return rest_ensure_response(array('id'=>(int)$wpdb->insert_id,'created_at'=>$now));
	}
	public function mark_read($request){
		$row=$this->conversation($request['id']);if(!$this->participant($row,get_current_user_id()))return new WP_Error('forbidden','Conversation access denied.',array('status'=>403));
		global $wpdb;$now=current_time('mysql',true);$updated=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}cm_messages SET read_at=%s WHERE conversation_id=%d AND sender_id<>%d AND read_at IS NULL",$now,absint($request['id']),get_current_user_id()));
		return rest_ensure_response(array('updated'=>(int)$updated));
	}

	public function handle_form(){
		if(empty($_POST['cm_messaging_action']))return;
		if(!is_user_logged_in()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cm_messaging_nonce']??'')),'cm_messaging_action'))return;
		$action=sanitize_key(wp_unslash($_POST['cm_messaging_action']));
		$id=absint($_POST['conversation_id']??0);
		if('open'===$action){
			$request=new WP_REST_Request('POST','/classificamod-messaging/v1/conversations');$request->set_param('listing_id',absint($_POST['listing_id']??0));$response=$this->open($request);
			$message=is_wp_error($response)?$response->get_error_message():__('Conversation opened.','classificamod-messaging');
			if(!is_wp_error($response))$id=(int)$response->get_data()['id'];
		}elseif('send'===$action){
			$request=new WP_REST_Request('POST','/classificamod-messaging/v1/conversations/'.$id.'/messages');$request->set_param('id',$id);$request->set_param('body',wp_unslash($_POST['body']??''));$response=$this->send($request);$message=is_wp_error($response)?$response->get_error_message():__('Message sent.','classificamod-messaging');
		}elseif('read'===$action){
			$request=new WP_REST_Request('POST','/classificamod-messaging/v1/conversations/'.$id.'/read');$request->set_param('id',$id);$response=$this->mark_read($request);$message=is_wp_error($response)?$response->get_error_message():__('Messages marked as read.','classificamod-messaging');
		}else{return;}
		set_transient('cm_messaging_notice_'.get_current_user_id(),$message,MINUTE_IN_SECONDS);
		$redirect=wp_get_referer()?:home_url('/');
		if($id)$redirect=add_query_arg('cm_conversation',$id,$redirect);
		wp_safe_redirect($redirect);exit;
	}

	public function shortcode(){
		if(!is_user_logged_in())return '<p>'.esc_html__('Sign in to view or start conversations.','classificamod-messaging').'</p>';
		$notice=get_transient('cm_messaging_notice_'.get_current_user_id());if(false!==$notice)delete_transient('cm_messaging_notice_'.get_current_user_id());
		$inbox=$this->inbox(new WP_REST_Request('GET','/classificamod-messaging/v1/conversations'))->get_data();
		$id=absint($_GET['cm_conversation']??0);
		ob_start();
		if($notice)echo '<p role="status">'.esc_html($notice).'</p>';
		if(is_singular('listing')){
			$listing_id=get_queried_object_id();$listing=get_post($listing_id);
			if($listing&&'publish'===$listing->post_status&&(int)$listing->post_author!==get_current_user_id()){
				?><form method="post" class="cm-message-start"><input type="hidden" name="cm_messaging_action" value="open"><input type="hidden" name="listing_id" value="<?php echo esc_attr($listing_id); ?>"><?php wp_nonce_field('cm_messaging_action','cm_messaging_nonce'); ?><button type="submit"><?php esc_html_e('Message the seller','classificamod-messaging'); ?></button></form><?php
			}
		}
		echo '<section class="cm-messaging"><h2>'.esc_html__('Conversations','classificamod-messaging').'</h2><ul>';
		foreach($inbox['items'] as $conversation){$url=add_query_arg('cm_conversation',(int)$conversation['id']);echo '<li><a href="'.esc_url($url).'">'.esc_html($conversation['listing_title']?:__('Unavailable listing','classificamod-messaging')).'</a> · '.esc_html($conversation['role']).' · '.esc_html($conversation['updated_at']).'</li>';}
		echo '</ul>';
		if($id){
			$request=new WP_REST_Request('GET','/classificamod-messaging/v1/conversations/'.$id.'/messages');$request->set_param('id',$id);$messages=$this->poll($request);
			if(is_wp_error($messages)){echo '<p>'.esc_html__('Conversation access denied.','classificamod-messaging').'</p>';}
			else{
				echo '<ol class="cm-messaging-thread">';
				foreach($messages->get_data() as $message){$sender=(int)$message->sender_id===get_current_user_id()?__('You','classificamod-messaging'):__('Other participant','classificamod-messaging');echo '<li><strong>'.esc_html($sender).'</strong><p>'.esc_html($message->body).'</p><time>'.esc_html($message->created_at).'</time></li>';}
				echo '</ol>';
				?><form method="post" class="cm-message-send"><input type="hidden" name="cm_messaging_action" value="send"><input type="hidden" name="conversation_id" value="<?php echo esc_attr($id); ?>"><?php wp_nonce_field('cm_messaging_action','cm_messaging_nonce'); ?><label><?php esc_html_e('Message','classificamod-messaging'); ?><textarea name="body" minlength="1" maxlength="3000" required></textarea></label><button type="submit"><?php esc_html_e('Send','classificamod-messaging'); ?></button></form><form method="post"><input type="hidden" name="cm_messaging_action" value="read"><input type="hidden" name="conversation_id" value="<?php echo esc_attr($id); ?>"><?php wp_nonce_field('cm_messaging_action','cm_messaging_nonce'); ?><button type="submit"><?php esc_html_e('Mark as read','classificamod-messaging'); ?></button></form><?php
			}
		}
		echo '</section>';
		return ob_get_clean();
	}
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Messaging', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Messaging', 'deactivate' ) );
new ClassificaMod_Messaging();
