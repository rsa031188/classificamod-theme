<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_enqueue() {
    $v = wp_get_theme()->get( 'Version' );
    wp_enqueue_style( 'classificamod-style', get_stylesheet_uri(), array(), $v );
    if ( ! defined( 'CLASSIFICAMOD_CORE_BOOTSTRAPPED' ) ) {
        wp_enqueue_style( 'classificamod-legacy-listings', get_template_directory_uri() . '/assets/css/legacy-listings.css', array( 'classificamod-style' ), $v );
    }
    if ( ! defined( 'CLASSIFICAMOD_SEARCH_BOOTSTRAPPED' ) ) {
        wp_enqueue_style( 'classificamod-legacy-search', get_template_directory_uri() . '/assets/css/legacy-search.css', array( 'classificamod-style' ), $v );
    }
    wp_enqueue_script( 'classificamod-app', get_template_directory_uri() . '/assets/js/app.js', array(), $v, true );
    wp_script_add_data( 'classificamod-app', 'strategy', 'defer' );
    wp_localize_script( 'classificamod-app', 'classificamodData', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'classificamod_nonce' ) ) );
}
add_action('wp_enqueue_scripts','classificamod_enqueue');
function classificamod_body_class($classes){ if(get_theme_mod('classificamod_dark_mode',false)) $classes[]='cm-auto-dark'; return $classes; }
add_filter('body_class','classificamod_body_class');
