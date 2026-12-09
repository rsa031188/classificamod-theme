<?php
/**
 * Plugin Name: ClassificaMod Reviews
 * Description: Persistent moderated seller reviews with deduplication and evidence-based eligibility.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: classificamod-reviews
 */
if ( ! defined( 'ABSPATH' ) ) { exit; } if ( defined( 'CLASSIFICAMOD_REVIEWS_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_REVIEWS_BOOTSTRAPPED', true ); define( 'CLASSIFICAMOD_REVIEWS_VERSION', '1.0.0' );
final class ClassificaMod_Reviews {
	public function __construct(){add_action('rest_api_init',array($this,'routes'));add_action('admin_menu',array($this,'admin_menu')); }
	public static function activate(){global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$table=$wpdb->prefix.'cm_reviews';dbDelta("CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,listing_id bigint(20) unsigned NOT NULL,seller_id bigint(20) unsigned NOT NULL,buyer_id bigint(20) unsigned NOT NULL,rating tinyint(3) unsigned NOT NULL,body text NOT NULL,status varchar(20) NOT NULL DEFAULT 'pending',verified_purchase tinyint(1) unsigned NOT NULL DEFAULT 0,created_at datetime NOT NULL,updated_at datetime NOT NULL,
		PRIMARY KEY (id),UNIQUE KEY listing_buyer (listing_id,buyer_id),KEY seller_status (seller_id,status),KEY listing_status (listing_id,status)
	) {$wpdb->get_charset_collate()};");
		dbDelta("CREATE TABLE {$wpdb->prefix}cm_review_reports (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,review_id bigint(20) unsigned NOT NULL,reporter_id bigint(20) unsigned NOT NULL,reason varchar(255) NOT NULL DEFAULT '',created_at datetime NOT NULL,
		PRIMARY KEY (id),UNIQUE KEY review_reporter (review_id,reporter_id),KEY review_status (review_id,created_at)
	) {$wpdb->get_charset_collate()};");update_option('classificamod_reviews_db_version',CLASSIFICAMOD_REVIEWS_VERSION);}
	public static function deactivate(){flush_rewrite_rules();}
	public function routes(){
		register_rest_route('classificamod-reviews/v1','/reviews',array(
			array('methods'=>'POST','permission_callback'=>function(){return is_user_logged_in();},'callback'=>array($this,'create')),
			array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>array($this,'list'))));
		register_rest_route('classificamod-reviews/v1','/reviews/(?P<id>\d+)/report',array('methods'=>'POST','permission_callback'=>function(){return is_user_logged_in();},'callback'=>array($this,'report')));
		register_rest_route('classificamod-reviews/v1','/reviews/(?P<id>\d+)/moderate',array('methods'=>'POST','permission_callback'=>function(){return current_user_can('manage_options');},'callback'=>array($this,'moderate')));
	}
	public function create($request){
		$listing_id=absint($request->get_param('listing_id'));$listing=get_post($listing_id);$rating=absint($request->get_param('rating'));$body=trim(wp_strip_all_tags((string)$request->get_param('body')));
		if(!$listing||'listing'!==$listing->post_type||'publish'!==$listing->post_status||(int)$listing->post_author===get_current_user_id())return new WP_Error('invalid_listing','You cannot review this listing.',array('status'=>403));
		if($rating<1||$rating>5||strlen($body)<10||strlen($body)>3000)return new WP_Error('invalid_review','Rating must be 1 to 5 and body must contain 10 to 3000 characters.',array('status'=>400));
		$eligible=(bool)apply_filters('classificamod_reviews_eligible',$this->bilateral_messaging_eligible($listing_id,get_current_user_id(),(int)$listing->post_author),get_current_user_id(),$listing_id,(int)$listing->post_author);
		if(!$eligible)return new WP_Error('review_not_eligible','This user has no confirmed eligibility for this listing.',array('status'=>403));
		global $wpdb;$table=$wpdb->prefix.'cm_reviews';$exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE listing_id=%d AND buyer_id=%d",$listing_id,get_current_user_id()));
		if($exists)return new WP_Error('duplicate_review','A review already exists for this listing and user.',array('status'=>409));
		$verified=(bool)apply_filters('classificamod_reviews_verified_purchase',false,get_current_user_id(),$listing_id,(int)$listing->post_author);$now=current_time('mysql',true);
		$ok=$wpdb->insert($table,array('listing_id'=>$listing_id,'seller_id'=>(int)$listing->post_author,'buyer_id'=>get_current_user_id(),'rating'=>$rating,'body'=>$body,'status'=>'pending','verified_purchase'=>$verified?1:0,'created_at'=>$now,'updated_at'=>$now),array('%d','%d','%d','%d','%s','%s','%d','%s','%s'));
		if(false==$ok)return new WP_Error('review_failed','Review could not be stored.',array('status'=>500));return rest_ensure_response(array('id'=>(int)$wpdb->insert_id,'status'=>'pending'));
	}
	private function bilateral_messaging_eligible($listing_id,$buyer_id,$seller_id){
		global $wpdb;$ct=$wpdb->prefix.'cm_conversations';$mt=$wpdb->prefix.'cm_messages';$conversation=$wpdb->get_row($wpdb->prepare("SELECT id FROM $ct WHERE listing_id=%d AND buyer_id=%d AND seller_id=%d",$listing_id,$buyer_id,$seller_id));
		if(!$conversation)return false;$senders=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT sender_id FROM $mt WHERE conversation_id=%d LIMIT 2",$conversation->id));return count($senders)>=2&&in_array((int)$buyer_id,array_map('intval',$senders),true)&&in_array((int)$seller_id,array_map('intval',$senders),true);
	}
	public function list($request){
		$seller_id=absint($request->get_param('seller_id'));if(!$seller_id)return new WP_Error('invalid_seller','seller_id is required.',array('status'=>400));
		global $wpdb;$table=$wpdb->prefix.'cm_reviews';$page=max(1,absint($request->get_param('page')?:1));$per=min(50,max(1,absint($request->get_param('per_page')?:12)));$offset=($page-1)*$per;
		$where=$wpdb->prepare("WHERE seller_id=%d AND status='approved'", $seller_id);$rows=$wpdb->get_results($wpdb->prepare("SELECT id,listing_id,rating,body,verified_purchase,created_at FROM $table $where ORDER BY created_at DESC LIMIT %d OFFSET %d",$per,$offset),ARRAY_A);
		$total=(int)$wpdb->get_var("SELECT COUNT(*) FROM $table $where");$avg=$wpdb->get_var("SELECT AVG(rating) FROM $table $where");
		return rest_ensure_response(array('items'=>$rows,'average'=> $avg===null?null:round((float)$avg,2),'total'=>$total,'pages'=>ceil($total/$per)));
	}
	public function report($request){
		$id=absint($request['id']);$reason=trim(wp_strip_all_tags((string)$request->get_param('reason')));
		if(!$id||strlen($reason)<3||strlen($reason)>255)return new WP_Error('invalid_report','Review and report reason are required.',array('status'=>400));
		global $wpdb;$table=$wpdb->prefix.'cm_reviews';$row=$wpdb->get_row($wpdb->prepare("SELECT id FROM $table WHERE id=%d",$id));if(!$row)return new WP_Error('invalid_review','Review not found.',array('status'=>404));
		$inserted=$wpdb->insert($wpdb->prefix.'cm_review_reports',array('review_id'=>$id,'reporter_id'=>get_current_user_id(),'reason'=>$reason,'created_at'=>current_time('mysql',true)),array('%d','%d','%s','%s'));
		if(false==$inserted){$exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cm_review_reports WHERE review_id=%d AND reporter_id=%d",$id,get_current_user_id()));if($exists)return rest_ensure_response(array('reported'=>true,'idempotent'=>true));return new WP_Error('report_failed','Report could not be stored.',array('status'=>500));}
		return rest_ensure_response(array('reported'=>true,'idempotent'=>false));
	}
	public function moderate($request){
		$status=sanitize_key((string)$request->get_param('status'));if(!in_array($status,array('approved','rejected','reported'),true))return new WP_Error('invalid_status','Invalid moderation status.',array('status'=>400));global $wpdb;$table=$wpdb->prefix.'cm_reviews';$wpdb->update($table,array('status'=>$status,'updated_at'=>current_time('mysql',true)),array('id'=>absint($request['id'])),array('%s','%s'),array('%d'));return rest_ensure_response(array('status'=>$status));
	}
	public function admin_menu(){add_comments_page('Avaliações CM','Avaliações CM','manage_options','cm-reviews',array($this,'page')); }
	public function page(){if(!current_user_can('manage_options'))return;global $wpdb;$rows=$wpdb->get_results("SELECT id,seller_id,rating,status,created_at FROM {$wpdb->prefix}cm_reviews ORDER BY created_at DESC LIMIT 100");echo '<div class="wrap"><h1>ClassificaMod Reviews</h1><table class="widefat"><thead><tr><th>ID</th><th>Vendedor</th><th>Nota</th><th>Status</th><th>Data</th></tr></thead><tbody>';foreach($rows as $r){echo '<tr><td>'.esc_html($r->id).'</td><td>'.esc_html($r->seller_id).'</td><td>'.esc_html($r->rating).'</td><td>'.esc_html($r->status).'</td><td>'.esc_html($r->created_at).'</td></tr>'; }echo '</tbody></table></div>'; }
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Reviews', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Reviews', 'deactivate' ) );
new ClassificaMod_Reviews();
