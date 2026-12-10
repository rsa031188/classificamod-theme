<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class ClassificaMod_Listing_Limits {
    const TITLE_MAX_LENGTH = 60;
    const DESCRIPTION_MAX_LENGTH = 1000;

    public function __construct() {
        add_filter( 'rest_pre_insert_listing', array( $this, 'validate_rest_request' ), 10, 2 );
        add_filter( 'wp_insert_post_data', array( $this, 'validate_admin_write' ), 10, 4 );
    }

    public static function character_count( $value ) {
        $text = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES | ENT_HTML5, get_option( 'blog_charset' ) ?: 'UTF-8' );
        if ( function_exists( 'mb_strlen' ) ) {
            return mb_strlen( $text, 'UTF-8' );
        }
        $count = preg_match_all( '/./us', $text, $matches );
        return false === $count ? strlen( $text ) : $count;
    }

    public static function validate_submission( $title, $content, $existing = null ) {
        if ( ( ! is_scalar( $title ) && null !== $title ) || ( ! is_scalar( $content ) && null !== $content ) ) {
            return new WP_Error( 'invalid_listing_content', __( 'O título e a descrição devem ser texto.', 'classificamod-core' ), array( 'status' => 400 ) );
        }
        $title = sanitize_text_field( (string) $title );
        $content = wp_kses_post( (string) $content );

        if ( self::character_count( $title ) > self::TITLE_MAX_LENGTH && ( ! $existing || $title !== $existing->post_title ) ) {
            return new WP_Error( 'listing_title_too_long', __( 'O título pode ter no máximo 60 caracteres.', 'classificamod-core' ), array( 'status' => 400 ) );
        }
        if ( self::character_count( $content ) > self::DESCRIPTION_MAX_LENGTH && ( ! $existing || $content !== $existing->post_content ) ) {
            return new WP_Error( 'listing_description_too_long', __( 'A descrição pode ter no máximo 1000 caracteres.', 'classificamod-core' ), array( 'status' => 400 ) );
        }
        return null;
    }

    public function validate_rest_request( $prepared_post, $request ) {
        if ( is_wp_error( $prepared_post ) ) { return $prepared_post; }
        $post_id = ! empty( $prepared_post->ID ) ? absint( $prepared_post->ID ) : absint( $request->get_param( 'id' ) );
        $existing = $post_id ? get_post( $post_id ) : null;
        $title = $request->has_param( 'title' ) ? $request->get_param( 'title' ) : ( $existing ? $existing->post_title : '' );
        $content = $request->has_param( 'content' ) ? $request->get_param( 'content' ) : ( $existing ? $existing->post_content : '' );
        return self::validate_submission( $title, $content, $existing ) ?: $prepared_post;
    }

    public function validate_admin_write( $data, $postarr, $unsanitized_postarr, $update ) {
        if ( ! is_admin() || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) { return $data; }
        $post_type = $data['post_type'] ?? '';
        if ( 'listing' !== $post_type ) { return $data; }

        $existing = ! empty( $postarr['ID'] ) ? get_post( absint( $postarr['ID'] ) ) : null;
        $error = self::validate_submission( $data['post_title'] ?? '', $data['post_content'] ?? '', $existing );
        if ( is_wp_error( $error ) ) {
            wp_die( esc_html( $error->get_error_message() ), esc_html__( 'Anúncio inválido', 'classificamod-core' ), array( 'response' => 400 ) );
        }
        return $data;
    }
}
