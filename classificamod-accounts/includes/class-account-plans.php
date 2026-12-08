<?php
if(!defined('ABSPATH'))exit;
class ClassificaMod_Account_Plans {
    public function __construct(){add_action('init',array($this,'register'));add_action('admin_init',array($this,'settings'));}
    public function register(){register_post_type('account_plan',array('labels'=>array('name'=>__('Planos de conta','classificamod-accounts'),'singular_name'=>__('Plano de conta','classificamod-accounts')),'public'=>false,'show_ui'=>true,'show_in_rest'=>true,'menu_icon'=>'dashicons-awards','supports'=>array('title','editor','thumbnail'),'capability_type'=>array('account_plan','account_plans'),'map_meta_cap'=>true,'rewrite'=>false));register_taxonomy('account_plan_type','account_plan',array('labels'=>array('name'=>__('Tipos de plano','classificamod-accounts')),'hierarchical'=>true,'show_ui'=>true,'show_in_rest'=>true,'show_admin_column'=>true));foreach(array('_cm_plan_price','_cm_plan_days','_cm_plan_listing_limit','_cm_plan_featured_limit','_cm_plan_image_limit','_cm_plan_features') as $key)register_post_meta('account_plan',$key,array('single'=>true,'show_in_rest'=>true,'sanitize_callback'=>'sanitize_text_field'));}
    public function settings(){register_setting('classificamod_accounts','classificamod_accounts_settings',array('sanitize_callback'=>function($v){return array_map('sanitize_text_field',(array)$v);}));}
}
