<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_core_create_listing_with_limit( $user_id, $limit, $post_data ) {
    $post_data['post_title'] = sanitize_text_field( (string) ( $post_data['post_title'] ?? '' ) );
    $post_data['post_content'] = wp_kses_post( (string) ( $post_data['post_content'] ?? '' ) );
    $length_error = ClassificaMod_Listing_Limits::validate_submission( $post_data['post_title'] ?? '', $post_data['post_content'] ?? '' );
    if ( is_wp_error( $length_error ) ) {
        return $length_error;
    }
    global $wpdb;
    $user_id = absint( $user_id );
    $lock_name = 'cm_listing_limit_' . $user_id;
    $locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) );
    if ( '1' !== (string) $locked ) {
        return new WP_Error( 'listing_limit_lock_failed', __( 'Não foi possível verificar o limite de anúncios. Tente novamente.', 'classificamod-core' ), array( 'status' => 503 ) );
    }
    try {
        $existing = new WP_Query( array( 'post_type' => 'listing', 'author' => $user_id, 'post_status' => array( 'publish', 'pending', 'draft' ), 'posts_per_page' => 1, 'fields' => 'ids' ) );
        $count = (int) $existing->found_posts;
        wp_reset_postdata();
        if ( $limit > 0 && $count >= $limit ) {
            return new WP_Error( 'listing_limit', __( 'Você atingiu o limite de anúncios do seu plano.', 'classificamod-core' ), array( 'status' => 403 ) );
        }
        return wp_insert_post( $post_data, true );
    } finally {
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
    }
}
class ClassificaMod_REST {
    public function __construct() { add_action( 'rest_api_init', array( $this, 'routes' ) ); }
    public function routes() {
        register_rest_route( 'classificamod/v1', '/listings', array(
            array( 'methods' => WP_REST_Server::READABLE, 'callback' => array( $this, 'list' ), 'permission_callback' => '__return_true' ),
            array( 'methods' => WP_REST_Server::CREATABLE, 'callback' => array( $this, 'create' ), 'permission_callback' => function () { return is_user_logged_in(); } ),
        ) );
        register_rest_route( 'classificamod/v1', '/listings/(?P<id>\d+)', array(
            array( 'methods' => WP_REST_Server::READABLE, 'callback' => array( $this, 'get' ), 'permission_callback' => '__return_true' ),
            array( 'methods' => WP_REST_Server::EDITABLE, 'callback' => array( $this, 'update' ), 'permission_callback' => array( $this, 'can_edit' ) ),
        ) );
    }
    private function query_args( $request ) {
        $args = array( 'post_type' => 'listing', 'post_status' => 'publish', 'posts_per_page' => min( 100, max( 1, (int) ( $request->get_param( 'per_page' ) ?: 12 ) ) ), 's' => sanitize_text_field( $request->get_param( 'search' ) ?: '' ) );
        $tax_query = array( 'relation' => 'AND' );
        foreach ( array( 'category' => 'listing_category', 'type' => 'listing_type', 'condition' => 'listing_condition', 'state' => 'listing_state', 'location' => 'listing_location' ) as $param => $taxonomy ) {
            $value = $request->get_param( $param );
            if ( $value ) { $tax_query[] = array( 'taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => is_array( $value ) ? array_map( 'sanitize_title', $value ) : sanitize_title( $value ) ); }
        }
        if ( count( $tax_query ) > 1 ) { $args['tax_query'] = $tax_query; }
        $meta_query = array();
        if ( $request->get_param( 'min_price' ) !== null && is_numeric( $request->get_param( 'min_price' ) ) ) { $meta_query[] = array( 'key' => '_listing_price', 'value' => (float) $request->get_param( 'min_price' ), 'type' => 'NUMERIC', 'compare' => '>=' ); }
        if ( $request->get_param( 'max_price' ) !== null && is_numeric( $request->get_param( 'max_price' ) ) ) { $meta_query[] = array( 'key' => '_listing_price', 'value' => (float) $request->get_param( 'max_price' ), 'type' => 'NUMERIC', 'compare' => '<=' ); }
        if ( $meta_query ) { $args['meta_query'] = $meta_query; }
        $sort = sanitize_key( $request->get_param( 'sort' ) ?: 'recent' );
        if ( 'price_asc' === $sort || 'price_desc' === $sort ) { $args['meta_key'] = '_listing_price'; $args['orderby'] = 'meta_value_num'; $args['order'] = 'price_asc' === $sort ? 'ASC' : 'DESC'; }
        return $args;
    }
    public function list( $request ) { $q = new WP_Query( $this->query_args( $request ) ); $data = array(); foreach ( $q->posts as $post ) { $data[] = $this->serialize( $post ); } return rest_ensure_response( array( 'items' => $data, 'total' => (int) $q->found_posts, 'pages' => (int) $q->max_num_pages ) ); }
    private function serialize( $post ) { return array( 'id' => $post->ID, 'title' => get_the_title( $post ), 'url' => get_permalink( $post ), 'excerpt' => wp_trim_words( wp_strip_all_tags( $post->post_content ), 25 ), 'price' => get_post_meta( $post->ID, '_listing_price', true ), 'city' => get_post_meta( $post->ID, '_listing_city', true ), 'uuid' => get_post_meta( $post->ID, '_listing_uuid', true ), 'thumbnail' => get_the_post_thumbnail_url( $post, 'medium' ), 'gallery' => array_map( 'wp_get_attachment_url', (array) get_post_meta( $post->ID, '_listing_gallery', true ) ) ); }
    public function get( $request ) {
        $post = get_post( (int) $request['id'] );
        if ( ! $post || 'listing' !== $post->post_type || 'publish' !== $post->post_status ) { return new WP_Error( 'not_found', __( 'Anúncio não encontrado', 'classificamod-core' ), array( 'status' => 404 ) ); }
        $public_meta = array();
        foreach ( array( '_listing_previous_price', '_listing_price_negotiable', '_listing_free', '_listing_price_on_request', '_listing_neighborhood', '_listing_postcode', '_listing_phone', '_listing_whatsapp', '_listing_contact_email', '_listing_website', '_listing_gallery' ) as $key ) {
            $value = get_post_meta( $post->ID, $key, true );
            if ( '' !== $value && array() !== $value ) { $public_meta[ $key ] = $value; }
        }
        return rest_ensure_response( array_merge( $this->serialize( $post ), array( 'content' => apply_filters( 'the_content', $post->post_content ), 'meta' => $public_meta ) ) );
    }
    public function can_edit( $request ) { $post = get_post( absint( $request['id'] ) ); return is_user_logged_in() && $post && 'listing' === $post->post_type && (int) $post->post_author === get_current_user_id() && current_user_can( 'edit_post', $post->ID ); }
    public function update( $request ) {
        $post = get_post( absint( $request['id'] ) );
        if ( ! $post || 'listing' !== $post->post_type || (int) $post->post_author !== get_current_user_id() || ! current_user_can( 'edit_post', $post->ID ) ) {
            return new WP_Error( 'listing_edit_forbidden', __( 'Você não pode editar este anúncio.', 'classificamod-core' ), array( 'status' => 403 ) );
        }
        $title = sanitize_text_field( (string) $request->get_param( 'title' ) );
        $content = wp_kses_post( (string) $request->get_param( 'content' ) );
        if ( ClassificaMod_Listing_Limits::character_count( $title ) < 4 || ClassificaMod_Listing_Limits::character_count( $content ) < 20 ) {
            return new WP_Error( 'invalid_listing', __( 'Informe um título com pelo menos 4 caracteres e uma descrição com pelo menos 20 caracteres.', 'classificamod-core' ), array( 'status' => 400 ) );
        }
        $length_error = ClassificaMod_Listing_Limits::validate_submission( $title, $content, $post );
        if ( is_wp_error( $length_error ) ) {
            return $length_error;
        }
        $price = $request->get_param( 'price' );
        if ( null !== $price && ( ! is_numeric( $price ) || (float) $price < 0 ) ) {
            return new WP_Error( 'invalid_price', __( 'Informe um preço válido.', 'classificamod-core' ), array( 'status' => 400 ) );
        }
        $updated = wp_update_post( array( 'ID' => $post->ID, 'post_title' => $title, 'post_content' => $content, 'post_status' => 'pending' ), true );
        if ( is_wp_error( $updated ) ) { return $updated; }
        if ( null !== $price ) {
            update_post_meta( $post->ID, '_listing_price', number_format( (float) $price, 2, '.', '' ) );
        }
        return rest_ensure_response( array( 'id' => (int) $post->ID, 'status' => 'pending' ) );
    }
    public function create( $request ) {
        $title = sanitize_text_field( $request['title'] ?? '' );
        $content = wp_strip_all_tags( (string) ( $request['content'] ?? '' ) );
        if ( ClassificaMod_Listing_Limits::character_count( $title ) < 4 || ClassificaMod_Listing_Limits::character_count( $content ) < 20 ) {
            return new WP_Error( 'invalid_listing', __( 'Informe um título com pelo menos 4 caracteres e uma descrição com pelo menos 20 caracteres.', 'classificamod-core' ), array( 'status' => 400 ) );
        }
        $length_error = ClassificaMod_Listing_Limits::validate_submission( $title, $content );
        if ( is_wp_error( $length_error ) ) {
            return $length_error;
        }
        $user_id = get_current_user_id();
        $limit = function_exists( 'classificamod_plan_limit' ) ? (int) classificamod_plan_limit( $user_id ) : 10;
        $p = classificamod_core_create_listing_with_limit( $user_id, $limit, array( 'post_type' => 'listing', 'post_title' => $title, 'post_content' => wp_kses_post( $request['content'] ?? '' ), 'post_status' => 'pending', 'post_author' => $user_id ) );
        if ( is_wp_error( $p ) ) { return $p; }
        if ( isset( $request['price'] ) && is_numeric( $request['price'] ) ) { update_post_meta( $p, '_listing_price', max( 0, (float) $request['price'] ) ); }
        return new WP_REST_Response( array( 'id' => $p, 'status' => 'pending' ), 201 );
    }
}
