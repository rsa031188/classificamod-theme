<?php
/**
 * Plugin Name: ClassificaMod Admin Sidebar
 * Description: Oculta a navegação lateral do wp-admin para usuários sem manage_options.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: ClassificaMod
 * Text Domain: classificamod-admin-sidebar
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( defined( 'CLASSIFICAMOD_ADMIN_SIDEBAR_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_ADMIN_SIDEBAR_BOOTSTRAPPED', true );
define( 'CLASSIFICAMOD_ADMIN_SIDEBAR_VERSION', '1.0.0' );

function classificamod_admin_sidebar_enqueue_styles() {
    if ( current_user_can( 'manage_options' ) ) {
        return;
    }

    wp_enqueue_style(
        'classificamod-admin-sidebar',
        plugins_url( 'assets/css/admin-sidebar.css', __FILE__ ),
        array(),
        CLASSIFICAMOD_ADMIN_SIDEBAR_VERSION
    );
}
add_action( 'admin_enqueue_scripts', 'classificamod_admin_sidebar_enqueue_styles' );

function classificamod_admin_sidebar_disable_frontend_toolbar_for_new_users( $user_id ) {
    update_user_meta( $user_id, 'show_admin_bar_front', 'false' );
}
add_action( 'user_register', 'classificamod_admin_sidebar_disable_frontend_toolbar_for_new_users' );
