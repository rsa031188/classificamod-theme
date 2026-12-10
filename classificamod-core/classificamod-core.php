<?php
/**
 * Plugin Name: ClassificaMod Core
 * Description: Núcleo independente de classificados: anúncios, taxonomias, campos, REST API e regras de negócio.
 * Version: 1.3.6
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: ClassificaMod
 * Text Domain: classificamod-core
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'CLASSIFICAMOD_CORE_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_CORE_BOOTSTRAPPED', true );
define( 'CLASSIFICAMOD_CORE_VERSION', '1.3.6' );
define( 'CLASSIFICAMOD_CORE_FILE', __FILE__ );
define( 'CLASSIFICAMOD_CORE_DIR', plugin_dir_path( __FILE__ ) );
function classificamod_core_enqueue_styles() {
    wp_enqueue_style( 'classificamod-core-listings', plugins_url( 'assets/css/listings.css', __FILE__ ), array(), CLASSIFICAMOD_CORE_VERSION );
    wp_enqueue_style( 'classificamod-core-forms', plugins_url( 'assets/css/forms.css', __FILE__ ), array( 'classificamod-core-listings' ), CLASSIFICAMOD_CORE_VERSION );
}
add_action( 'wp_enqueue_scripts', 'classificamod_core_enqueue_styles', 20 );
function classificamod_core_refresh_listing_rewrite_rules() {
    $rewrite_version = '1';
    if ( $rewrite_version === (string) get_option( 'classificamod_core_listing_rewrite_version', '' ) ) { return; }
    flush_rewrite_rules( false );
    update_option( 'classificamod_core_listing_rewrite_version', $rewrite_version );
}
add_action( 'init', 'classificamod_core_refresh_listing_rewrite_rules', 99 );
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-listing-post-type.php';
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-listing-limits.php';
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-listing-taxonomies.php';
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-listing-meta.php';
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-dynamic-fields.php';
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-admin.php';
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-rest.php';
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-shortcodes.php';
require_once CLASSIFICAMOD_CORE_DIR . 'includes/class-accounts.php';
register_activation_hook( __FILE__, array( 'ClassificaMod_Core', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Core', 'deactivate' ) );
final class ClassificaMod_Core {
    public static function boot() { new ClassificaMod_Listing_Post_Type(); new ClassificaMod_Listing_Limits(); new ClassificaMod_Listing_Taxonomies(); new ClassificaMod_Listing_Meta(); new ClassificaMod_Dynamic_Fields(); new ClassificaMod_Admin(); new ClassificaMod_REST(); new ClassificaMod_Shortcodes(); if ( ! class_exists( 'ClassificaMod_Accounts_Plugin' ) ) { new ClassificaMod_Accounts(); } self::grant_admin_capabilities(); }
    public static function activate() { self::boot(); self::grant_admin_capabilities(); self::create_pages(); update_option( 'classificamod_core_db_version', CLASSIFICAMOD_CORE_VERSION ); }
    public static function grant_admin_capabilities() { $role = get_role( 'administrator' ); if ( ! $role ) { return; } foreach ( array( 'manage_classificamod','edit_listing','read_listing','delete_listing','edit_listings','edit_others_listings','publish_listings','read_private_listings','delete_listings','delete_private_listings','delete_published_listings','delete_others_listings','edit_private_listings','edit_published_listings','edit_listing_plan','read_listing_plan','delete_listing_plan','edit_listing_plans','publish_listing_plans','edit_listing_review','read_listing_review','delete_listing_review','edit_listing_reviews','publish_listing_reviews' ) as $capability ) { $role->add_cap( $capability ); } }
    private static function create_pages() { $pages = array( 'entrar' => array( 'Entrar', '[listing_login]' ), 'cadastro' => array( 'Criar conta', '[listing_register]' ), 'minha-conta' => array( 'Minha conta', '[listing_account]' ), 'anunciar' => array( 'Publicar anúncio', '[listing_submit_form]' ) ); foreach ( $pages as $slug => $page ) { if ( ! get_page_by_path( $slug ) ) { wp_insert_post( array( 'post_title' => $page[0], 'post_name' => $slug, 'post_content' => $page[1], 'post_status' => 'publish', 'post_type' => 'page' ) ); } } }
    public static function deactivate() { flush_rewrite_rules(); }
}
add_action( 'plugins_loaded', array( 'ClassificaMod_Core', 'boot' ) );
