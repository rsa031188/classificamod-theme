<?php
/**
 * Plugin Name: ClassificaMod Accounts
 * Description: Controle profissional de contas, vendedores, perfis, planos e recursos premium para ClassificaMod.
 * Version: 1.1.6
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: ClassificaMod
 * Text Domain: classificamod-accounts
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'CLASSIFICAMOD_ACCOUNTS_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_ACCOUNTS_BOOTSTRAPPED', true );
define( 'CLASSIFICAMOD_ACCOUNTS_VERSION', '1.1.6' );
define( 'CLASSIFICAMOD_ACCOUNTS_DIR', plugin_dir_path( __FILE__ ) );
function classificamod_accounts_enqueue_styles() { wp_enqueue_style( 'classificamod-accounts', plugins_url( 'assets/css/accounts.css', __FILE__ ), array(), CLASSIFICAMOD_ACCOUNTS_VERSION ); }
add_action( 'wp_enqueue_scripts', 'classificamod_accounts_enqueue_styles', 21 );
require_once CLASSIFICAMOD_ACCOUNTS_DIR . 'includes/class-account-meta.php';
require_once CLASSIFICAMOD_ACCOUNTS_DIR . 'includes/class-account-plans.php';
require_once CLASSIFICAMOD_ACCOUNTS_DIR . 'includes/class-account-plan-contract.php';
require_once CLASSIFICAMOD_ACCOUNTS_DIR . 'includes/class-account-forms.php';
require_once CLASSIFICAMOD_ACCOUNTS_DIR . 'includes/class-account-admin.php';
require_once CLASSIFICAMOD_ACCOUNTS_DIR . 'includes/class-account-premium.php';
register_activation_hook( __FILE__, array( 'ClassificaMod_Accounts_Plugin', 'activate' ) );
final class ClassificaMod_Accounts_Plugin {
    public static function boot(){self::roles();new ClassificaMod_Account_Meta();new ClassificaMod_Account_Plans();new ClassificaMod_Account_Forms();new ClassificaMod_Account_Admin();new ClassificaMod_Account_Premium();}
    public static function activate(){self::boot();self::roles();flush_rewrite_rules();}
    public static function roles(){add_role('cm_vendor',__('Vendedor','classificamod-accounts'),array('read'=>true,'upload_files'=>true,'edit_listings'=>true,'edit_published_listings'=>true));add_role('cm_premium_vendor',__('Vendedor premium','classificamod-accounts'),array('read'=>true,'upload_files'=>true,'edit_listings'=>true,'edit_published_listings'=>true));foreach(array('cm_vendor','cm_premium_vendor') as $role_name){$role=get_role($role_name);if($role){$role->add_cap('edit_listings');$role->add_cap('edit_published_listings');}}$admin=get_role('administrator');if($admin){foreach(array('manage_classificamod_accounts','manage_account_plans','edit_account_plans','publish_account_plans','delete_account_plans') as $cap)$admin->add_cap($cap);}}
}
add_action('plugins_loaded',array('ClassificaMod_Accounts_Plugin','boot'),30);
