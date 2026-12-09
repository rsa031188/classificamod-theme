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
	public function __construct(){ add_action('rest_api_init',array($this,'routes')); }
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
		if(!$row){$now=current_time('mysql',true);$ok=$wpdb->insert($ct,array('listing_id'=>$listing_id,'buyer_id'=>get_current_user_id(),'seller_id'=>(int)$listing->post_author,'status'=>'open','created_at'=>$now,'updated_at'=>$now),array('%d','%d','%d','%s','%s','%s'));if(false==$ok)return new WP_Error('conversation_failed','Conversation could not be created.',array('status'=>500));$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $ct WHERE id=%d",$wpdb->insert_id));}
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
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Messaging', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Messaging', 'deactivate' ) );
new ClassificaMod_Messaging();
