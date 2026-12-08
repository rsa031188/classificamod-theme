<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_setup() {
    load_theme_textdomain( 'classificamod', get_template_directory() . '/languages' );
    add_theme_support( 'title-tag' ); add_theme_support( 'post-thumbnails' ); add_theme_support( 'custom-logo', array('height'=>80,'width'=>260,'flex-height'=>true,'flex-width'=>true) );
    add_theme_support( 'html5', array('search-form','comment-form','comment-list','gallery','caption','style','script') ); add_theme_support( 'align-wide' ); add_theme_support( 'editor-styles' ); add_theme_support( 'block-templates' );
    register_nav_menus( array('primary'=>__( 'Menu principal','classificamod' ),'footer'=>__( 'Menu do rodapé','classificamod' )) );
    add_image_size( 'classificamod-card', 640, 480, true );
    add_image_size( 'classificamod-gallery', 1280, 960, true );
    add_image_size( 'classificamod-avatar', 192, 192, true );
}
add_action( 'after_setup_theme', 'classificamod_setup' );
function classificamod_widgets() { register_sidebar(array('name'=>__('Barra lateral','classificamod'),'id'=>'sidebar-1','before_widget'=>'<section class="cm-sidebar widget">','after_widget'=>'</section>','before_title'=>'<h2>','after_title'=>'</h2>')); }
add_action('widgets_init','classificamod_widgets');
function classificamod_activation() { flush_rewrite_rules(); }
add_action('after_switch_theme','classificamod_activation');
