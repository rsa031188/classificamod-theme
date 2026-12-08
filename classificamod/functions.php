<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$cm_files = array(
    'inc/setup.php','inc/sanitization.php','inc/enqueue.php','inc/template-tags.php','inc/template-functions.php',
    'inc/customizer.php','inc/options-panel.php','inc/modules.php','inc/walkers.php',
);
foreach ( $cm_files as $cm_file ) { require_once get_template_directory() . '/' . $cm_file; }

function classificamod_login_logo_url() {
    $logo_id = (int) get_theme_mod( 'classificamod_login_logo' );
    if ( $logo_id ) {
        return wp_get_attachment_image_url( $logo_id, 'large' ) ?: '';
    }
    $custom_logo = (int) get_theme_mod( 'custom_logo' );
    return $custom_logo ? ( wp_get_attachment_image_url( $custom_logo, 'medium' ) ?: '' ) : '';
}

function classificamod_login_logo_markup() {
    $logo = classificamod_login_logo_url();
    $background_id = (int) get_theme_mod( 'classificamod_login_background' );
    $background = $background_id ? wp_get_attachment_image_url( $background_id, 'full' ) : '';
    $color = sanitize_hex_color( get_theme_mod( 'classificamod_login_color', '#7522ae' ) ) ?: '#7522ae';
    echo '<style>';
    echo 'body.login{min-height:100vh;background:' . esc_attr( $color ) . ';}';
    if ( $background ) {
        echo 'body.login{background:#1a1723 url("' . esc_url( $background ) . '") center/cover fixed no-repeat;}';
    } else {
        echo 'body.login{background:linear-gradient(145deg,' . esc_attr( $color ) . ' 0%,#1a1723 100%);}';
    }
    echo '.login #login{width:min(420px,calc(100% - 32px));padding:28px 0}.login form{border-radius:18px;box-shadow:0 22px 60px rgba(0,0,0,.22)}';
    echo '.login form .button-primary{background:' . esc_attr( $color ) . ';border-color:' . esc_attr( $color ) . ';border-radius:999px;min-height:42px}';
    echo '.login #backtoblog a,.login #nav a,.login label{color:#452153}.login #backtoblog a,.login #nav a{text-shadow:0 1px 8px rgba(0,0,0,.4)}';
    if ( $logo ) {
        echo '.login h1 a{background-image:url("' . esc_url( $logo ) . '")!important;width:220px!important;height:72px!important;background-size:contain!important;background-position:center!important}';
    }
    echo '</style>';
}
add_action( 'login_enqueue_scripts', 'classificamod_login_logo_markup' );
add_filter( 'login_headerurl', 'home_url' );

/* O plugin Core é a fonte de verdade dos dados. O registro legado só é carregado
 * quando o plugin não está instalado, preservando compatibilidade com instalações antigas. */
if ( ! class_exists( 'ClassificaMod_Core' ) ) {
    foreach ( array(
        'post-types/class-ad-cpt.php','post-types/class-plan-cpt.php','post-types/class-review-cpt.php',
        'taxonomies/class-ad-category.php','taxonomies/class-ad-condition.php','taxonomies/class-ad-location.php','taxonomies/class-ad-type.php',
    ) as $cm_legacy_file ) { require_once get_template_directory() . '/' . $cm_legacy_file; }
}
require_once get_template_directory() . '/modules/loader.php';
