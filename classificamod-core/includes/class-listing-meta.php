<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
class ClassificaMod_Listing_Meta {
    private $fields=array('_listing_price'=>'number','_listing_previous_price'=>'number','_listing_price_negotiable'=>'boolean','_listing_free'=>'boolean','_listing_price_on_request'=>'boolean','_listing_state'=>'string','_listing_city'=>'string','_listing_neighborhood'=>'string','_listing_postcode'=>'string','_listing_latitude'=>'number','_listing_longitude'=>'number','_listing_phone'=>'string','_listing_whatsapp'=>'string','_listing_contact_email'=>'email','_listing_website'=>'url','_listing_expires_at'=>'string','_listing_approval_status'=>'string','_listing_featured'=>'boolean','_listing_views'=>'integer','_listing_favorites'=>'integer','_listing_uuid'=>'string','_listing_gallery'=>'array');
    public function __construct(){add_action('init',array($this,'register'));add_action('save_post_listing',array($this,'ensure_uuid'),10,3);}
    public function register(){foreach($this->fields as $key=>$type){register_post_meta('listing',$key,array('single'=>true,'show_in_rest'=>true,'sanitize_callback'=>array($this,'sanitize'),'auth_callback'=>function(){return current_user_can('edit_posts');}));}}
    public function sanitize($value){if(is_array($value))return array_map('absint',$value);if(is_bool($value))return (bool)$value;if(is_numeric($value))return (float)$value;return sanitize_text_field($value);}
    public function ensure_uuid($post_id,$post,$update){if(wp_is_post_revision($post_id)||'listing'!==$post->post_type)return;if(!get_post_meta($post_id,'_listing_uuid',true))update_post_meta($post_id,'_listing_uuid',wp_generate_uuid4());if(!get_post_meta($post_id,'_listing_approval_status',true))update_post_meta($post_id,'_listing_approval_status','pending');}
}
