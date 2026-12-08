<?php
if(!defined('ABSPATH'))exit;
class ClassificaMod_Account_Premium {
    public function __construct(){add_filter('classificamod_account_is_premium',array($this,'is_premium'),10,2);add_action('classificamod_after_registration',array($this,'sync_core_user'));}
    public function sync_core_user($id){if(!get_user_meta($id,'cm_account_status',true))update_user_meta($id,'cm_account_status','active');}
    public function is_premium($premium,$id){$expires=get_user_meta($id,'cm_premium_expires_at',true);$plan=get_user_meta($id,'cm_account_plan',true);return (bool)$plan&&(!$expires||strtotime($expires)>=current_time('timestamp'));}
    public static function has($feature,$id=0){$id=$id?:get_current_user_id();if(!apply_filters('classificamod_account_is_premium',false,$id))return false;return (bool)apply_filters('classificamod_premium_feature_'.$feature,true,$id);}
}
function classificamod_account_is_premium($id=0){$id=$id?:get_current_user_id();return apply_filters('classificamod_account_is_premium',false,$id);}
