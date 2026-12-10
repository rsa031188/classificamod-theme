<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class ClassificaMod_Shortcodes {
    public function __construct() {
        add_shortcode( 'listing_grid', array( $this, 'grid' ) );
        add_shortcode( 'listing_latest', array( $this, 'grid' ) );
        add_shortcode( 'listing_featured', array( $this, 'featured' ) );
        add_shortcode( 'listing_search', array( $this, 'search' ) );
        add_shortcode( 'listing_submit_form', array( $this, 'form' ) );
        add_shortcode( 'listing_favorites', array( $this, 'favorites' ) );
        add_action( 'init', array( $this, 'process_favorite' ) );
    }

    public function process_favorite() {
        if ( empty( $_POST['cm_favorite_action'] ) ) { return; }
        $listing_id = absint( $_POST['cm_favorite_listing'] ?? 0 );
        $nonce = sanitize_text_field( wp_unslash( $_POST['cm_favorite_nonce'] ?? '' ) );
        if ( ! is_user_logged_in() || ! $listing_id || ! wp_verify_nonce( $nonce, 'cm_favorite_' . $listing_id ) ) { return; }
        if ( 'listing' !== get_post_type( $listing_id ) || 'publish' !== get_post_status( $listing_id ) ) { return; }
        $favorites = array_values( array_unique( array_filter( array_map( 'absint', (array) get_user_meta( get_current_user_id(), '_cm_favorite_listings', true ) ) ) ) );
        $action = sanitize_key( wp_unslash( $_POST['cm_favorite_action'] ) );
        if ( 'add' === $action && ! in_array( $listing_id, $favorites, true ) ) { $favorites[] = $listing_id; }
        if ( 'remove' === $action ) { $favorites = array_values( array_diff( $favorites, array( $listing_id ) ) ); }
        if ( in_array( $action, array( 'add', 'remove' ), true ) ) {
            update_user_meta( get_current_user_id(), '_cm_favorite_listings', $favorites );
            if ( 'add' === $action ) { do_action( 'classificamod_analytics_event', 'favorite', $listing_id, get_current_user_id() ); }
            $redirect = wp_get_referer() ?: get_permalink( $listing_id );
            wp_safe_redirect( $redirect );
            exit;
        }
    }

    public static function favorite_button( $listing_id ) {
        $listing_id = absint( $listing_id );
        if ( ! $listing_id || 'listing' !== get_post_type( $listing_id ) || 'publish' !== get_post_status( $listing_id ) ) { return ''; }
        if ( ! is_user_logged_in() ) {
            return '<a class="cm-favorite-login" href="' . esc_url( wp_login_url( get_permalink( $listing_id ) ) ) . '">' . esc_html__( 'Entre para favoritar', 'classificamod-core' ) . '</a>';
        }
        $favorites = array_map( 'absint', (array) get_user_meta( get_current_user_id(), '_cm_favorite_listings', true ) );
        $is_favorite = in_array( $listing_id, $favorites, true );
        ob_start();
        ?><form class="cm-favorite-form" method="post"><input type="hidden" name="cm_favorite_listing" value="<?php echo esc_attr( $listing_id ); ?>"><input type="hidden" name="cm_favorite_action" value="<?php echo $is_favorite ? 'remove' : 'add'; ?>"><?php wp_nonce_field( 'cm_favorite_' . $listing_id, 'cm_favorite_nonce' ); ?><button type="submit"><?php echo $is_favorite ? esc_html__( 'Remover dos favoritos', 'classificamod-core' ) : esc_html__( 'Favoritar', 'classificamod-core' ); ?></button></form><?php
        return ob_get_clean();
    }

    public function grid( $atts ) {
        $a = shortcode_atts( array( 'limit' => 12, 'category' => '', 'layout' => 'grid' ), $atts );
        $args = array( 'post_type' => 'listing', 'post_status' => 'publish', 'posts_per_page' => absint( $a['limit'] ) );
        if ( $a['category'] ) { $args['tax_query'] = array( array( 'taxonomy' => 'listing_category', 'field' => 'slug', 'terms' => sanitize_title( $a['category'] ) ) ); }
        $q = new WP_Query( $args );
        ob_start();
        echo '<div class="ad-grid classificamod-listing-grid">';
        while ( $q->have_posts() ) { $q->the_post(); get_template_part( 'template-parts/content/content', 'ad-card' ); }
        if ( ! $q->have_posts() && ! $q->post_count ) { echo '<p>' . esc_html__( 'Nenhum anúncio encontrado.', 'classificamod-core' ) . '</p>'; }
        wp_reset_postdata();
        echo '</div>';
        return ob_get_clean();
    }

    public function featured( $atts ) { $a = shortcode_atts( array( 'limit' => 6 ), $atts ); return $this->grid( array( 'limit' => $a['limit'] ) ); }

    public function search() {
        if ( shortcode_exists( 'cm_search' ) ) { return do_shortcode( '[cm_search]' ); }
        return '<form class="cm-search" method="get" action="' . esc_url( home_url( '/' ) ) . '"><label class="screen-reader-text" for="cm-search-query">' . esc_html__( 'Buscar anúncios', 'classificamod-core' ) . '</label><input id="cm-search-query" name="s" placeholder="' . esc_attr__( 'Buscar anúncios', 'classificamod-core' ) . '" value="' . esc_attr( get_search_query() ) . '"><input type="hidden" name="post_type" value="listing"><button type="submit">' . esc_html__( 'Buscar', 'classificamod-core' ) . '</button></form>';
    }

    public function form() {
        if ( ! is_user_logged_in() ) { return '<div class="cm-account-notice"><a href="' . esc_url( home_url( '/entrar/' ) ) . '">' . esc_html__( 'Entre na sua conta', 'classificamod-core' ) . '</a> ' . esc_html__( 'para publicar um anúncio.', 'classificamod-core' ) . '</div>'; }
        $notice = '';
        if ( isset( $_POST['classificamod_submit_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['classificamod_submit_nonce'] ) ), 'classificamod_submit' ) ) {
            $result = $this->save_frontend_listing();
            if ( is_wp_error( $result ) ) { $notice = '<div class="cm-account-notice cm-account-notice--error" role="alert">' . esc_html( $result->get_error_message() ) . '</div>'; }
            else { $notice = '<div class="cm-account-notice" role="status">' . esc_html__( 'Anúncio enviado para moderação. Você poderá acompanhar o status na sua conta.', 'classificamod-core' ) . '</div>'; }
        }
        $editing_id = absint( $_GET['edit_listing'] ?? 0 );
        $editing = $editing_id ? get_post( $editing_id ) : null;
        if ( $editing_id && ( ! $editing || 'listing' !== $editing->post_type || (int) $editing->post_author !== get_current_user_id() || ! current_user_can( 'edit_post', $editing_id ) || ! in_array( $editing->post_status, array( 'publish', 'pending', 'draft' ), true ) ) ) {
            return $notice . '<div class="cm-account-notice cm-account-notice--error" role="alert">' . esc_html__( 'Você não pode editar este anúncio.', 'classificamod-core' ) . '</div>';
        }
        $categories = get_terms( array( 'taxonomy' => 'listing_category', 'hide_empty' => false ) );
        $conditions = get_terms( array( 'taxonomy' => 'listing_condition', 'hide_empty' => false ) );
        $types = get_terms( array( 'taxonomy' => 'listing_type', 'hide_empty' => false ) );
        $states = get_terms( array( 'taxonomy' => 'listing_state', 'hide_empty' => false, 'orderby' => 'name' ) );
        ob_start(); echo $notice; ?>
        <form class="cm-account-form cm-listing-form" method="post" enctype="multipart/form-data">
            <?php if ( $editing ) : ?><input type="hidden" name="listing_id" value="<?php echo esc_attr( $editing_id ); ?>"><?php endif; ?>
            <p><label for="cm-listing-title"><?php esc_html_e( 'Título do anúncio', 'classificamod-core' ); ?><input id="cm-listing-title" name="listing_title" value="<?php echo esc_attr( $editing ? $editing->post_title : '' ); ?>" required <?php if ( ! $editing || ClassificaMod_Listing_Limits::character_count( $editing->post_title ) <= ClassificaMod_Listing_Limits::TITLE_MAX_LENGTH ) : ?>maxlength="60"<?php endif; ?> placeholder="Ex.: Bicicleta urbana em ótimo estado"></label><small><?php esc_html_e( 'Máximo de 60 caracteres.', 'classificamod-core' ); ?><?php if ( $editing && ClassificaMod_Listing_Limits::character_count( $editing->post_title ) > ClassificaMod_Listing_Limits::TITLE_MAX_LENGTH ) : ?> <?php esc_html_e( 'Este valor existente excede o limite; reduza-o para alterá-lo.', 'classificamod-core' ); ?><?php endif; ?></small></p>
            <div class="cm-form-grid"><p><label for="cm-listing-type"><?php esc_html_e( 'O que você está anunciando?', 'classificamod-core' ); ?><select id="cm-listing-type" name="listing_type" required><option value=""><?php esc_html_e( 'Produto ou serviço', 'classificamod-core' ); ?></option><?php foreach ( $types as $term ) : ?><option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option><?php endforeach; ?></select></label></p><p><label for="cm-listing-category"><?php esc_html_e( 'Categoria', 'classificamod-core' ); ?><select id="cm-listing-category" name="listing_category" required><option value=""><?php esc_html_e( 'Selecione', 'classificamod-core' ); ?></option><?php foreach ( $categories as $term ) : ?><option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option><?php endforeach; ?></select></label></p><p><label for="cm-listing-condition"><?php esc_html_e( 'Condição', 'classificamod-core' ); ?><select id="cm-listing-condition" name="listing_condition"><option value=""><?php esc_html_e( 'Não informado', 'classificamod-core' ); ?></option><?php foreach ( $conditions as $term ) : ?><option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option><?php endforeach; ?></select></label></p></div>
            <p><label for="cm-listing-content"><?php esc_html_e( 'Descrição', 'classificamod-core' ); ?><textarea id="cm-listing-content" name="listing_content" rows="7" required <?php if ( ! $editing || ClassificaMod_Listing_Limits::character_count( $editing->post_content ) <= ClassificaMod_Listing_Limits::DESCRIPTION_MAX_LENGTH ) : ?>maxlength="1000"<?php endif; ?> placeholder="Descreva o produto, serviço ou imóvel com detalhes."><?php echo esc_textarea( $editing ? $editing->post_content : '' ); ?></textarea></label><small><?php esc_html_e( 'Máximo de 1000 caracteres.', 'classificamod-core' ); ?><?php if ( $editing && ClassificaMod_Listing_Limits::character_count( $editing->post_content ) > ClassificaMod_Listing_Limits::DESCRIPTION_MAX_LENGTH ) : ?> <?php esc_html_e( 'Esta descrição existente excede o limite; reduza-a para alterá-la.', 'classificamod-core' ); ?><?php endif; ?></small></p>
            <div class="cm-form-grid"><p><label for="cm-listing-price"><?php esc_html_e( 'Preço (R$)', 'classificamod-core' ); ?><input id="cm-listing-price" type="number" name="listing_price" min="0" step="0.01" value="<?php echo esc_attr( $editing ? get_post_meta( $editing_id, '_listing_price', true ) : '' ); ?>" placeholder="0,00"></label></p><p class="cm-checkbox"><label><input type="checkbox" name="listing_negotiable" value="1" <?php checked( $editing && get_post_meta( $editing_id, '_listing_price_negotiable', true ) ); ?>> <?php esc_html_e( 'Aceito negociar', 'classificamod-core' ); ?></label></p></div>
            <div class="cm-form-grid"><p><label for="cm-listing-neighborhood"><?php esc_html_e( 'Bairro', 'classificamod-core' ); ?><input id="cm-listing-neighborhood" name="listing_neighborhood" autocomplete="address-line2"></label></p><p><label for="cm-listing-postcode"><?php esc_html_e( 'CEP', 'classificamod-core' ); ?><input id="cm-listing-postcode" name="listing_postcode" inputmode="numeric" autocomplete="postal-code"></label></p></div>
            <div class="cm-form-grid"><p><label for="cm-listing-city"><?php esc_html_e( 'Cidade', 'classificamod-core' ); ?><input id="cm-listing-city" name="listing_city" required autocomplete="address-level2"></label></p><p><label for="cm-listing-state"><?php esc_html_e( 'Estado', 'classificamod-core' ); ?><select id="cm-listing-state" name="listing_state"><option value=""><?php esc_html_e( 'Selecione', 'classificamod-core' ); ?></option><?php foreach ( $states as $term ) : ?><option value="<?php echo esc_attr( $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option><?php endforeach; ?></select></label></p></div>
            <div class="cm-form-grid"><p><label for="cm-listing-email"><?php esc_html_e( 'E-mail para contato', 'classificamod-core' ); ?><input id="cm-listing-email" type="email" name="listing_contact_email" autocomplete="email"></label></p><p><label for="cm-listing-website"><?php esc_html_e( 'Site ou link externo', 'classificamod-core' ); ?><input id="cm-listing-website" type="url" name="listing_website" placeholder="https://"></label></p></div>
            <div class="cm-form-grid"><p><label for="cm-listing-phone"><?php esc_html_e( 'Telefone para contato', 'classificamod-core' ); ?><input id="cm-listing-phone" type="tel" name="listing_phone" required autocomplete="tel"></label></p><p><label for="cm-listing-whatsapp"><?php esc_html_e( 'WhatsApp (opcional)', 'classificamod-core' ); ?><input id="cm-listing-whatsapp" type="tel" name="listing_whatsapp"></label></p></div>
            <p><label for="cm-listing-images"><?php esc_html_e( 'Fotos do anúncio', 'classificamod-core' ); ?><input id="cm-listing-images" type="file" name="listing_images[]" accept="image/jpeg,image/png,image/webp" multiple><small><?php esc_html_e( 'Adicione até 5 fotos. A primeira será a capa.', 'classificamod-core' ); ?></small></label></p>
            <?php wp_nonce_field( 'classificamod_submit', 'classificamod_submit_nonce' ); ?><button type="submit"><?php echo $editing ? esc_html__( 'Salvar alterações para aprovação', 'classificamod-core' ) : esc_html__( 'Enviar para aprovação', 'classificamod-core' ); ?></button>
        </form>
        <?php return ob_get_clean();
    }

    private function save_frontend_listing() {
        if ( ! is_user_logged_in() ) {
            return new WP_Error( 'authentication_required', __( 'Faça login para publicar um anúncio.', 'classificamod-core' ) );
        }
        $throttle_key = 'cm_listing_submit_' . get_current_user_id();
        if ( get_transient( $throttle_key ) ) {
            return new WP_Error( 'listing_throttled', __( 'Aguarde alguns minutos antes de enviar outro anúncio.', 'classificamod-core' ) );
        }
        $title = sanitize_text_field( wp_unslash( $_POST['listing_title'] ?? '' ) );
        $content = wp_kses_post( wp_unslash( $_POST['listing_content'] ?? '' ) );
        $edit_id = absint( $_POST['listing_id'] ?? 0 );
        $existing_post = $edit_id ? get_post( $edit_id ) : null;
        if ( $edit_id && ( ! $existing_post || 'listing' !== $existing_post->post_type || (int) $existing_post->post_author !== get_current_user_id() || ! current_user_can( 'edit_post', $edit_id ) || ! in_array( $existing_post->post_status, array( 'publish', 'pending', 'draft' ), true ) ) ) {
            return new WP_Error( 'listing_edit_forbidden', __( 'Você não pode editar este anúncio.', 'classificamod-core' ) );
        }
        $length_error = ClassificaMod_Listing_Limits::validate_submission( $title, $content, $existing_post );
        if ( is_wp_error( $length_error ) ) { return $length_error; }
        if ( ClassificaMod_Listing_Limits::character_count( $title ) < 4 || ClassificaMod_Listing_Limits::character_count( $content ) < 20 ) { return new WP_Error( 'invalid_listing', __( 'Informe um título com pelo menos 4 caracteres e uma descrição com pelo menos 20 caracteres.', 'classificamod-core' ) ); }
        $raw_price = sanitize_text_field( wp_unslash( $_POST['listing_price'] ?? '' ) );
        $price = '' === $raw_price ? 0 : str_replace( ',', '.', $raw_price );
        if ( ! is_numeric( $price ) || (float) $price < 0 ) { return new WP_Error( 'invalid_listing_price', __( 'Informe um preço válido.', 'classificamod-core' ) ); }
        if ( $edit_id ) {
            $id = wp_update_post( array( 'ID' => $edit_id, 'post_title' => $title, 'post_content' => $content, 'post_status' => 'pending' ), true );
        } else {
            $user_id = get_current_user_id();
            $limit = function_exists( 'classificamod_plan_limit' ) ? (int) classificamod_plan_limit( $user_id ) : 10;
            $id = classificamod_core_create_listing_with_limit( $user_id, $limit, array( 'post_type' => 'listing', 'post_title' => $title, 'post_content' => $content, 'post_status' => 'pending', 'post_author' => $user_id ) );
        }
        if ( is_wp_error( $id ) ) { return $id; }
        if ( ! $edit_id ) { set_transient( $throttle_key, 1, 60 ); }
        update_post_meta( $id, '_listing_price', number_format( (float) $price, 2, '.', '' ) );
        update_post_meta( $id, '_listing_price_negotiable', ! empty( $_POST['listing_negotiable'] ) );
        foreach ( array( 'city' => 'listing_city', 'neighborhood' => 'listing_neighborhood', 'postcode' => 'listing_postcode', 'phone' => 'listing_phone', 'whatsapp' => 'listing_whatsapp' ) as $meta => $field ) { update_post_meta( $id, '_listing_' . $meta, sanitize_text_field( wp_unslash( $_POST[ $field ] ?? '' ) ) ); }
        if ( ! empty( $_POST['listing_contact_email'] ) ) { update_post_meta( $id, '_listing_contact_email', sanitize_email( wp_unslash( $_POST['listing_contact_email'] ) ) ); }
        if ( ! empty( $_POST['listing_website'] ) ) { update_post_meta( $id, '_listing_website', esc_url_raw( wp_unslash( $_POST['listing_website'] ) ) ); }
        foreach ( array( 'listing_type' => 'listing_type', 'listing_category' => 'listing_category', 'listing_condition' => 'listing_condition', 'listing_state' => 'listing_state' ) as $field => $taxonomy ) { if ( ! empty( $_POST[ $field ] ) ) { wp_set_post_terms( $id, array( absint( $_POST[ $field ] ) ), $taxonomy ); } }
        $this->attach_images( $id );
        return $id;
    }

    private function attach_images( $post_id ) {
        if ( empty( $_FILES['listing_images']['name'] ) || ! function_exists( 'media_handle_upload' ) ) { require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php'; }
        $files = isset( $_FILES['listing_images'] ) ? $_FILES['listing_images'] : array(); $gallery = array();
        if ( empty( $files['name'] ) || ! is_array( $files['name'] ) ) { return; }
        foreach ( array_slice( $files['name'], 0, 5, true ) as $index => $name ) {
            if ( empty( $name ) || ! empty( $files['error'][ $index ] ) ) { continue; }
            if ( (int) $files['size'][ $index ] > 5 * 1024 * 1024 ) { continue; }
            $file_type = wp_check_filetype_and_ext( $files['tmp_name'][ $index ], $files['name'][ $index ] );
            if ( empty( $file_type['ext'] ) || ! in_array( $file_type['ext'], array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ) { continue; }
            $_FILES['classificamod_image'] = array( 'name' => $files['name'][ $index ], 'type' => $files['type'][ $index ], 'tmp_name' => $files['tmp_name'][ $index ], 'error' => $files['error'][ $index ], 'size' => $files['size'][ $index ] );
            $attachment = media_handle_upload( 'classificamod_image', $post_id, array(), array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) ) );
            if ( ! is_wp_error( $attachment ) ) { $gallery[] = (int) $attachment; if ( ! has_post_thumbnail( $post_id ) ) { set_post_thumbnail( $post_id, $attachment ); } }
        }
        unset( $_FILES['classificamod_image'] ); if ( $gallery ) { update_post_meta( $post_id, '_listing_gallery', $gallery ); }
    }

    public function favorites() {
        if ( ! is_user_logged_in() ) { return '<p>' . esc_html__( 'Entre na sua conta para ver seus favoritos.', 'classificamod-core' ) . '</p>'; }
        $ids = array_values( array_filter( array_map( 'absint', (array) get_user_meta( get_current_user_id(), '_cm_favorite_listings', true ) ) ) );
        if ( ! $ids ) { return '<div class="cm-empty-state"><p>' . esc_html__( 'Você ainda não adicionou favoritos.', 'classificamod-core' ) . '</p></div>'; }
        $query = new WP_Query( array( 'post_type' => 'listing', 'post_status' => 'publish', 'post__in' => $ids, 'orderby' => 'post__in', 'posts_per_page' => count( $ids ) ) );
        ob_start();
        echo '<div class="ad-grid cm-favorites-grid">';
        while ( $query->have_posts() ) { $query->the_post(); echo '<article class="cm-favorite-listing"><h2><a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a></h2><p>' . esc_html( wp_trim_words( wp_strip_all_tags( get_the_content() ), 25 ) ) . '</p>'; echo self::favorite_button( get_the_ID() ); echo '</article>'; }
        wp_reset_postdata();
        echo '</div>';
        return ob_get_clean();
    }
    function classificamod_listing_favorite_button( $listing_id = 0 ) {
        return ClassificaMod_Shortcodes::favorite_button( $listing_id ? $listing_id : get_the_ID() );
    }
}
