<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function classificamod_ad_character_count( $value ) {
    $text = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5, get_option( 'blog_charset' ) ?: 'UTF-8' );
    if ( function_exists( 'mb_strlen' ) ) { return mb_strlen( $text, 'UTF-8' ); }
    $count = preg_match_all( '/./us', $text, $matches );
    return false === $count ? strlen( $text ) : $count;
}

function classificamod_ad_validate_lengths( $title, $content, $existing = null ) {
    if ( ( ! is_scalar( $title ) && null !== $title ) || ( ! is_scalar( $content ) && null !== $content ) ) {
        return new WP_Error( 'invalid_ad_content', __( 'O título e a descrição devem ser texto.', 'classificamod' ), array( 'status' => 400 ) );
    }
    $title = sanitize_text_field( (string) $title );
    $content = wp_kses_post( (string) $content );
    if ( classificamod_ad_character_count( $title ) > 60 && ( ! $existing || $title !== $existing->post_title ) ) {
        return new WP_Error( 'ad_title_too_long', __( 'O título pode ter no máximo 60 caracteres.', 'classificamod' ), array( 'status' => 400 ) );
    }
    if ( classificamod_ad_character_count( $content ) > 1000 && ( ! $existing || $content !== $existing->post_content ) ) {
        return new WP_Error( 'ad_description_too_long', __( 'A descrição pode ter no máximo 1000 caracteres.', 'classificamod' ), array( 'status' => 400 ) );
    }
    return null;
}

function classificamod_ad_validate_rest_request( $prepared_post, $request ) {
    if ( is_wp_error( $prepared_post ) ) { return $prepared_post; }
    $post_id = ! empty( $prepared_post->ID ) ? absint( $prepared_post->ID ) : absint( $request->get_param( 'id' ) );
    $existing = $post_id ? get_post( $post_id ) : null;
    $title = $request->has_param( 'title' ) ? $request->get_param( 'title' ) : ( $existing ? $existing->post_title : '' );
    $content = $request->has_param( 'content' ) ? $request->get_param( 'content' ) : ( $existing ? $existing->post_content : '' );
    return classificamod_ad_validate_lengths( $title, $content, $existing ) ?: $prepared_post;
}

function classificamod_ad_validate_admin_write( $data, $postarr, $unsanitized_postarr, $update ) {
    if ( ! is_admin() || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || 'ad' !== ( $data['post_type'] ?? '' ) ) { return $data; }
    $existing = ! empty( $postarr['ID'] ) ? get_post( absint( $postarr['ID'] ) ) : null;
    $error = classificamod_ad_validate_lengths( $data['post_title'] ?? '', $data['post_content'] ?? '', $existing );
    if ( is_wp_error( $error ) ) {
        wp_die( esc_html( $error->get_error_message() ), esc_html__( 'Anúncio inválido', 'classificamod' ), array( 'response' => 400 ) );
    }
    return $data;
}

function classificamod_ad_cpt() {
    register_post_type( 'ad', array( 'labels' => array( 'name' => __( 'Anúncios', 'classificamod' ), 'singular_name' => __( 'Anúncio', 'classificamod' ), 'add_new_item' => __( 'Adicionar anúncio', 'classificamod' ) ), 'public' => true, 'show_in_rest' => true, 'menu_icon' => 'dashicons-megaphone', 'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'custom-fields', 'comments' ), 'capability_type' => array( 'ad', 'ads' ), 'map_meta_cap' => true, 'rewrite' => array( 'slug' => 'anuncio' ), 'has_archive' => true ) );
}
add_action( 'init', 'classificamod_ad_cpt' );
add_filter( 'rest_pre_insert_ad', 'classificamod_ad_validate_rest_request', 10, 2 );
add_filter( 'wp_insert_post_data', 'classificamod_ad_validate_admin_write', 10, 4 );
