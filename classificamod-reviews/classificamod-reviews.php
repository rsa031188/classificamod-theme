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
	public function __construct(){add_action('rest_api_init',array($this,'routes'));add_action('admin_menu',array($this,'admin_menu'));add_action('init',array($this,'handle_form'));add_action('wp_enqueue_scripts',array($this,'enqueue_styles'));add_shortcode('cm_reviews',array($this,'shortcode'));add_filter('classificamod_reviews_summary',array($this,'summary'),10,2); }
	public function enqueue_styles(){wp_enqueue_style('classificamod-reviews',plugins_url('assets/css/reviews.css',__FILE__),array(),CLASSIFICAMOD_REVIEWS_VERSION);}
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
		global $wpdb;$table=$wpdb->prefix.'cm_reviews';$row=$wpdb->get_row($wpdb->prepare("SELECT id,status,buyer_id,seller_id FROM $table WHERE id=%d",$id));if(!$row||'approved'!==$row->status)return new WP_Error('invalid_review','Only a public approved review can be reported.',array('status'=>404));if(in_array(get_current_user_id(),array((int)$row->buyer_id,(int)$row->seller_id),true))return new WP_Error('self_report','Participants cannot report their own review.',array('status'=>403));
		$inserted=$wpdb->insert($wpdb->prefix.'cm_review_reports',array('review_id'=>$id,'reporter_id'=>get_current_user_id(),'reason'=>$reason,'created_at'=>current_time('mysql',true)),array('%d','%d','%s','%s'));
		if(false==$inserted){$exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cm_review_reports WHERE review_id=%d AND reporter_id=%d",$id,get_current_user_id()));if($exists)return rest_ensure_response(array('reported'=>true,'idempotent'=>true));return new WP_Error('report_failed','Report could not be stored.',array('status'=>500));}
		return rest_ensure_response(array('reported'=>true,'idempotent'=>false));
	}
	public function moderate($request){
		$status=sanitize_key((string)$request->get_param('status'));if(!in_array($status,array('approved','rejected','reported'),true))return new WP_Error('invalid_status','Invalid moderation status.',array('status'=>400));global $wpdb;$table=$wpdb->prefix.'cm_reviews';$id=absint($request['id']);$exists=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE id=%d",$id));if(!$exists)return new WP_Error('review_not_found','Review not found.',array('status'=>404));$updated=$wpdb->update($table,array('status'=>$status,'updated_at'=>current_time('mysql',true)),array('id'=>$id),array('%s','%s'),array('%d'));if(false===$updated)return new WP_Error('review_update_failed','Review could not be updated.',array('status'=>500));return rest_ensure_response(array('status'=>$status));
	}
	public function summary($summary,$seller_id){global $wpdb;$table=$wpdb->prefix.'cm_reviews';$row=$wpdb->get_row($wpdb->prepare("SELECT AVG(rating) AS average,COUNT(*) AS total FROM $table WHERE seller_id=%d AND status='approved'",absint($seller_id)),ARRAY_A);return array('average'=>$row&&$row['total']?(float)$row['average']:null,'total'=>$row?(int)$row['total']:0);}
	public function handle_form(){
		if(empty($_POST['cm_review_action'])||!is_user_logged_in()||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['cm_review_nonce']??'')),'cm_review_action'))return;
		$action=sanitize_key(wp_unslash($_POST['cm_review_action']));
		if('create'===$action){$request=new WP_REST_Request('POST','/classificamod-reviews/v1/reviews');foreach(array('listing_id','rating','body') as $key)$request->set_param($key,wp_unslash($_POST[$key]??''));$response=$this->create($request);}
		elseif('report'===$action){$id=absint($_POST['review_id']??0);$request=new WP_REST_Request('POST','/classificamod-reviews/v1/reviews/'.$id.'/report');$request->set_param('id',$id);$request->set_param('reason',wp_unslash($_POST['reason']??''));$response=$this->report($request);}
		elseif('moderate'===$action&&current_user_can('manage_options')){$id=absint($_POST['review_id']??0);$request=new WP_REST_Request('POST','/classificamod-reviews/v1/reviews/'.$id.'/moderate');$request->set_param('id',$id);$request->set_param('status',sanitize_key(wp_unslash($_POST['status']??'')));$response=$this->moderate($request);}
		else{return;}
		$message=is_wp_error($response)?$response->get_error_message():__('Review workflow updated.','classificamod-reviews');set_transient('cm_reviews_notice_'.get_current_user_id(),$message,MINUTE_IN_SECONDS);wp_safe_redirect(wp_get_referer()?:home_url('/'));exit;
	}
	public function shortcode($atts=array()){
		$atts=shortcode_atts(array('seller_id'=>0,'listing_id'=>0),$atts,'cm_reviews');
		$listing_id=absint($atts['listing_id'])?: (is_singular('listing')?absint(get_queried_object_id()):0);
		$listing=$listing_id?get_post($listing_id):null;
		$seller_id=absint($atts['seller_id'])?:($listing&&'listing'===$listing->post_type?(int)$listing->post_author:0);
		if(!$seller_id)return '<p>'.esc_html__('Reviews are available on a seller or listing page.','classificamod-reviews').'</p>';
		$request=new WP_REST_Request('GET','/classificamod-reviews/v1/reviews');$request->set_param('seller_id',$seller_id);$response=$this->list($request);$data=$response->get_data();
		$notice=get_transient('cm_reviews_notice_'.get_current_user_id());if(is_user_logged_in()&&false!==$notice)delete_transient('cm_reviews_notice_'.get_current_user_id());
		ob_start();if($notice)echo '<p role="status">'.esc_html($notice).'</p>';
		$summary=$this->summary(array(),$seller_id);echo '<section class="cm-reviews"><h2>'.esc_html__('Seller reviews','classificamod-reviews').'</h2><p>'.esc_html($summary['total']?sprintf(__('%1$s out of 5 from %2$d approved reviews','classificamod-reviews'),number_format_i18n($summary['average'],2),$summary['total']):__('No approved reviews yet.','classificamod-reviews')).'</p>';
		$has_review=false;
		if($listing&&'listing'===$listing->post_type&&is_user_logged_in()){global $wpdb;$has_review=(bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}cm_reviews WHERE listing_id=%d AND buyer_id=%d",$listing_id,get_current_user_id()));}
		if($listing&&'listing'===$listing->post_type&&'publish'===$listing->post_status&&is_user_logged_in()&&(int)$listing->post_author!==get_current_user_id()&&!$has_review){
			?><form method="post" class="cm-review-form"><input type="hidden" name="cm_review_action" value="create"><input type="hidden" name="listing_id" value="<?php echo esc_attr($listing_id); ?>"><?php wp_nonce_field('cm_review_action','cm_review_nonce'); ?><label><?php esc_html_e('Rating','classificamod-reviews'); ?><select name="rating" required><?php for($rating=5;$rating>=1;$rating--): ?><option value="<?php echo esc_attr($rating); ?>"><?php echo esc_html($rating); ?></option><?php endfor; ?></select></label><label><?php esc_html_e('Review','classificamod-reviews'); ?><textarea name="body" minlength="10" maxlength="3000" required></textarea></label><button type="submit"><?php esc_html_e('Submit review','classificamod-reviews'); ?></button></form><?php
		}
		global $wpdb;$own_review_ids=is_user_logged_in()?$wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}cm_reviews WHERE seller_id=%d AND buyer_id=%d",$seller_id,get_current_user_id())):array();$own_review_ids=array_map('intval',(array)$own_review_ids);
		echo '<ol class="cm-review-list">';
		foreach($data['items'] as $review){echo '<li><strong>'.esc_html(sprintf(__('%d out of 5','classificamod-reviews'),(int)$review['rating'])).'</strong><p>'.esc_html($review['body']).'</p><time>'.esc_html($review['created_at']).'</time>';if(is_user_logged_in()&&(int)get_current_user_id()!==(int)$seller_id&&!in_array((int)$review['id'],$own_review_ids,true)){?><form method="post"><input type="hidden" name="cm_review_action" value="report"><input type="hidden" name="review_id" value="<?php echo esc_attr($review['id']); ?>"><?php wp_nonce_field('cm_review_action','cm_review_nonce'); ?><label><?php esc_html_e('Report reason','classificamod-reviews'); ?><input name="reason" minlength="3" maxlength="255" required></label><button type="submit"><?php esc_html_e('Report','classificamod-reviews'); ?></button></form><?php }echo '</li>';}
		echo '</ol></section>';return ob_get_clean();
	}
	public function admin_menu(){add_comments_page('Avaliações CM','Avaliações CM','manage_options','cm-reviews',array($this,'page')); }
	public function page(){if(!current_user_can('manage_options'))return;global $wpdb;$rows=$wpdb->get_results("SELECT r.id,r.seller_id,r.buyer_id,r.rating,r.body,r.status,r.created_at,(SELECT COUNT(*) FROM {$wpdb->prefix}cm_review_reports rr WHERE rr.review_id=r.id) AS report_count FROM {$wpdb->prefix}cm_reviews r ORDER BY r.created_at DESC LIMIT 100");$notice=get_transient('cm_reviews_notice_'.get_current_user_id());if(false!==$notice)delete_transient('cm_reviews_notice_'.get_current_user_id());echo '<div class="wrap"><h1>ClassificaMod Reviews</h1>';if($notice)echo '<div class="notice notice-info"><p>'.esc_html($notice).'</p></div>';echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Seller</th><th>Buyer</th><th>Rating</th><th>Review</th><th>Reports</th><th>Status</th><th>Action</th></tr></thead><tbody>';foreach($rows as $r){echo '<tr><td>'.esc_html($r->id).'</td><td>'.esc_html($r->seller_id).'</td><td>'.esc_html($r->buyer_id).'</td><td>'.esc_html($r->rating).'</td><td>'.nl2br(esc_html($r->body)).'</td><td>'.esc_html($r->report_count).'</td><td>'.esc_html($r->status).'</td><td><form method="post"><input type="hidden" name="cm_review_action" value="moderate"><input type="hidden" name="review_id" value="'.esc_attr($r->id).'">';wp_nonce_field('cm_review_action','cm_review_nonce');echo '<select name="status"><option value="approved">'.esc_html__('Approve','classificamod-reviews').'</option><option value="rejected">'.esc_html__('Reject','classificamod-reviews').'</option><option value="reported">'.esc_html__('Mark reported','classificamod-reviews').'</option></select><button class="button" type="submit">'.esc_html__('Save','classificamod-reviews').'</button></form></td></tr>';}echo '</tbody></table></div>'; }
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Reviews', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Reviews', 'deactivate' ) );
new ClassificaMod_Reviews();
