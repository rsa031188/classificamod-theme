<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
class ClassificaMod_Account_Forms {
    public function __construct() {
        add_shortcode( 'cm_account_register', array( $this, 'register' ) );
        add_shortcode( 'listing_register', array( $this, 'register' ) );
        add_shortcode( 'cm_account_login', array( $this, 'login' ) );
        add_shortcode( 'listing_login', array( $this, 'login' ) );
        add_shortcode( 'cm_account_dashboard', array( $this, 'dashboard' ) );
        add_shortcode( 'listing_account', array( $this, 'dashboard' ) );
        add_shortcode( 'cm_account_profile', array( $this, 'profile' ) );
        add_shortcode( 'cm_account_plans', array( $this, 'plans' ) );
        add_action( 'init', array( $this, 'process' ) );
        add_action( 'init', array( $this, 'handle_login' ) );
    }

    public function process() {
        if ( empty( $_POST['cm_accounts_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cm_accounts_nonce'] ) ), 'cm_accounts_action' ) ) { return; }
        $action = sanitize_key( wp_unslash( $_POST['cm_action'] ?? '' ) );
        if ( 'register' === $action ) { $this->process_registration(); return; }
        if ( ! is_user_logged_in() ) { return; }
        if ( 'activate_free_plan' === $action ) {
            $plan_id = absint( $_POST['plan_id'] ?? 0 );
            $result = ClassificaMod_Accounts_Plan_Contract::activate_free_plan( get_current_user_id(), $plan_id );
            $this->message = is_wp_error( $result ) ? $result->get_error_message() : __( 'Plano gratuito ativado.', 'classificamod-accounts' );
            return;
        }
        if ( 'profile' === $action ) {
            $id = get_current_user_id();
            $first = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
            $last = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
            $phone = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
            if ( '' === $first || '' === $last || '' === $phone ) { $this->message = __( 'Preencha nome, sobrenome e telefone.', 'classificamod-accounts' ); return; }
            $updated = wp_update_user( array( 'ID' => $id, 'first_name' => $first, 'last_name' => $last, 'display_name' => trim( $first . ' ' . $last ) ) );
            if ( is_wp_error( $updated ) ) { $this->message = $updated->get_error_message(); return; }
            update_user_meta( $id, 'cm_last_name', $last );
            update_user_meta( $id, 'cm_phone', $phone );
            $this->save_avatar( $id );
            $this->message = __( 'Dados da conta atualizados.', 'classificamod-accounts' );
        }
    }

    private function process_registration() {
        if ( is_user_logged_in() ) { $this->message = __( 'Você já está conectado.', 'classificamod-accounts' ); return; }
        $first = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
        $phone = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
        $email_input = wp_unslash( $_POST['user_email'] ?? '' );
        $email = is_string( $email_input ) ? sanitize_email( trim( $email_input ) ) : '';
        $password_input = wp_unslash( $_POST['user_pass'] ?? '' );
        $password = is_string( $password_input ) ? $password_input : '';
        $strong_password = strlen( $password ) >= 8 && preg_match( '/[A-Z]/', $password ) && preg_match( '/[a-z]/', $password ) && preg_match( '/[0-9]/', $password );
        if ( ! is_email( $email ) || email_exists( $email ) || ! $strong_password || '' === $first || '' === $last || '' === $phone ) {
            $this->message = __( 'Informe dados válidos e use uma senha com pelo menos 8 caracteres, letras maiúsculas, minúsculas e números.', 'classificamod-accounts' );
            return;
        }
        $base = substr( sanitize_user( strtolower( remove_accents( $first . '.' . $last ) ), true ), 0, 40 );
        if ( '' === $base ) { $base = 'usuario'; }
        $username = $base;
        for ( $suffix = 1; username_exists( $username ); $suffix++ ) { $username = substr( $base, 0, 35 ) . '-' . $suffix; }
        $display_name = trim( $first . ' ' . $last );
        $user_id = wp_insert_user( array( 'user_login' => $username, 'user_pass' => $password, 'user_email' => $email, 'role' => 'cm_vendor', 'first_name' => $first, 'last_name' => $last, 'nickname' => $display_name, 'display_name' => $display_name ) );
        if ( is_wp_error( $user_id ) ) { $this->message = $user_id->get_error_message(); return; }
        update_user_meta( $user_id, 'cm_phone', $phone );
        wp_set_auth_cookie( $user_id, true );
        do_action( 'classificamod_after_registration', $user_id );
        do_action( 'classificamod_accounts_registered', $user_id );
        wp_safe_redirect( home_url( '/minha-conta/' ) );
        exit;
    }

    public function register() {
        if ( is_user_logged_in() ) { return '<p>' . esc_html__( 'Você já está conectado.', 'classificamod-accounts' ) . '</p>'; }
        ob_start();
        echo $this->notice();
        ?><form class="cm-account-form" method="post"><input type="hidden" name="cm_action" value="register"><p><label><?php esc_html_e( 'Nome', 'classificamod-accounts' ); ?><input name="first_name" required maxlength="50" autocomplete="given-name"></label></p><p><label><?php esc_html_e( 'Sobrenome', 'classificamod-accounts' ); ?><input name="last_name" required maxlength="50" autocomplete="family-name"></label></p><p><label><?php esc_html_e( 'E-mail', 'classificamod-accounts' ); ?><input type="email" name="user_email" required maxlength="100" autocomplete="email"></label></p><p><label><?php esc_html_e( 'Telefone', 'classificamod-accounts' ); ?><input type="tel" name="phone" required maxlength="30" autocomplete="tel"></label></p><p><label><?php esc_html_e( 'Senha', 'classificamod-accounts' ); ?><input type="password" name="user_pass" minlength="8" maxlength="128" required autocomplete="new-password"><small><?php esc_html_e( 'Mínimo de 8 caracteres, com letras maiúsculas, minúsculas e números.', 'classificamod-accounts' ); ?></small></label></p><?php wp_nonce_field( 'cm_accounts_action', 'cm_accounts_nonce' ); ?><button type="submit"><?php esc_html_e( 'Criar minha conta', 'classificamod-accounts' ); ?></button></form><?php
        return ob_get_clean();
    }

    public function plans() {
        $plans = ClassificaMod_Accounts_Plan_Contract::get_catalog();
        if ( ! $plans ) { return '<p>' . esc_html__( 'Nenhum plano publicado está disponível.', 'classificamod-accounts' ) . '</p>'; }
        ob_start();
        echo '<div class="cm-account-plans">';
        foreach ( $plans as $plan ) {
            echo '<article class="cm-account-plan"><h3>' . esc_html( $plan['name'] ) . '</h3>';
            echo '<p>' . esc_html( '0.00' === $plan['price'] ? __( 'Gratuito', 'classificamod-accounts' ) : ( null === $plan['price'] ? __( 'Preço indisponível', 'classificamod-accounts' ) : number_format_i18n( (float) $plan['price'], 2 ) ) ) . '</p>';
            if ( ! $plan['catalog_valid'] ) { echo '<p>' . esc_html__( 'Plano indisponível: os dados comerciais estão incompletos.', 'classificamod-accounts' ) . '</p>'; }
            elseif ( is_user_logged_in() && '0.00' === $plan['price'] ) { ?><form method="post"><input type="hidden" name="cm_action" value="activate_free_plan"><input type="hidden" name="plan_id" value="<?php echo esc_attr( $plan['id'] ); ?>"><?php wp_nonce_field( 'cm_accounts_action', 'cm_accounts_nonce' ); ?><button type="submit"><?php esc_html_e( 'Ativar plano gratuito', 'classificamod-accounts' ); ?></button></form><?php }
            elseif ( '0.00' !== $plan['price'] ) { echo '<p>' . esc_html__( 'Consulte a área de pagamentos para iniciar o pagamento; os benefícios só serão ativados após confirmação.', 'classificamod-accounts' ) . '</p>'; }
            echo '</article>';
        }
        echo '</div>';
        return ob_get_clean();
    }
    public function handle_login() {
        if ( ! isset( $_POST['cm_accounts_login'] ) ) { return; }
        if ( empty( $_POST['cm_accounts_login_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cm_accounts_login_nonce'] ) ), 'cm_accounts_login' ) ) {
            $this->message = __( 'Não foi possível validar o formulário. Atualize a página e tente novamente.', 'classificamod-accounts' );
            return;
        }
        $email_input = wp_unslash( $_POST['cm_login_email'] ?? '' );
        $email = is_string( $email_input ) ? sanitize_email( trim( $email_input ) ) : '';
        $password_input = wp_unslash( $_POST['cm_login_password'] ?? '' );
        $password = is_string( $password_input ) ? $password_input : '';
        if ( ! is_email( $email ) || '' === $password ) {
            $this->message = __( 'Informe um e-mail válido e sua senha.', 'classificamod-accounts' );
            return;
        }
        $user = get_user_by( 'email', $email );
        if ( ! $user ) {
            $this->message = __( 'E-mail ou senha incorretos.', 'classificamod-accounts' );
            return;
        }
        $signed_in = wp_signon( array(
            'user_login' => $user->user_login,
            'user_password' => $password,
            'remember' => ! empty( $_POST['rememberme'] ),
        ), is_ssl() );
        if ( is_wp_error( $signed_in ) ) {
            $this->message = __( 'E-mail ou senha incorretos.', 'classificamod-accounts' );
            return;
        }
        wp_safe_redirect( home_url( '/minha-conta/' ) );
        exit;
    }
    private function save_avatar( $user_id ) {
        if ( empty( $_FILES['cm_avatar']['name'] ) ) { return; }
        if ( (int) $_FILES['cm_avatar']['size'] > 2 * 1024 * 1024 ) { $this->message = __( 'A foto de perfil deve ter no máximo 2 MB.', 'classificamod-accounts' ); return; }
        $file_type = wp_check_filetype_and_ext( $_FILES['cm_avatar']['tmp_name'], $_FILES['cm_avatar']['name'] );
        if ( empty( $file_type['ext'] ) || ! in_array( $file_type['ext'], array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ) { $this->message = __( 'Envie uma imagem JPG, PNG ou WebP.', 'classificamod-accounts' ); return; }
        require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment = media_handle_upload( 'cm_avatar', 0, array(), array( 'test_form' => false, 'mimes' => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) ) );
        if ( ! is_wp_error( $attachment ) ) { update_user_meta( $user_id, 'cm_avatar_id', (int) $attachment ); }
    }
    private function notice() { return empty( $this->message ) ? '' : '<div class="cm-account-notice" role="status">' . esc_html( $this->message ) . '</div>'; }
    public function login() { ob_start(); echo $this->notice(); ?><div class="cm-login-panel"><form class="cm-account-form cm-login-form" method="post" action=""><p><label><?php esc_html_e( 'E-mail', 'classificamod-accounts' ); ?><input type="email" name="cm_login_email" required autocomplete="email"></label></p><p><label><?php esc_html_e( 'Senha', 'classificamod-accounts' ); ?><input type="password" name="cm_login_password" required autocomplete="current-password"></label></p><label class="cm-form-check"><input type="checkbox" name="rememberme" value="1"> <?php esc_html_e( 'Lembrar-me', 'classificamod-accounts' ); ?></label><input type="hidden" name="cm_accounts_login" value="1"><?php wp_nonce_field( 'cm_accounts_login', 'cm_accounts_login_nonce' ); ?><button type="submit"><?php esc_html_e( 'Entrar', 'classificamod-accounts' ); ?></button></form><p class="cm-login-links"><a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Esqueci minha senha', 'classificamod-accounts' ); ?></a><span aria-hidden="true"> · </span><a class="cm-create-account-link" href="<?php echo esc_url( home_url( '/cadastro/' ) ); ?>"><?php esc_html_e( 'Criar uma conta', 'classificamod-accounts' ); ?></a></p></div><?php return ob_get_clean(); }
    public function profile() { if ( ! is_user_logged_in() ) { return $this->login(); } $u = wp_get_current_user(); $avatar_id = (int) get_user_meta( $u->ID, 'cm_avatar_id', true ); ob_start(); echo $this->notice(); ?><form class="cm-account-form cm-profile-form" method="post" enctype="multipart/form-data"><div class="cm-profile-heading"><?php if ( $avatar_id ) : ?><img src="<?php echo esc_url( wp_get_attachment_image_url( $avatar_id, 'thumbnail' ) ); ?>" alt="<?php echo esc_attr( $u->display_name ); ?>"><?php else : ?><?php echo get_avatar( $u->ID, 88 ); ?><?php endif; ?><div><h2><?php esc_html_e( 'Dados da conta', 'classificamod-accounts' ); ?></h2><p><?php esc_html_e( 'Atualize seus dados e sua foto de perfil.', 'classificamod-accounts' ); ?></p></div></div><input type="hidden" name="cm_action" value="profile"><p><label><?php esc_html_e( 'Foto de perfil', 'classificamod-accounts' ); ?><input type="file" name="cm_avatar" accept="image/jpeg,image/png,image/webp"><small><?php esc_html_e( 'JPG, PNG ou WebP. Escolha uma imagem quadrada para melhor resultado.', 'classificamod-accounts' ); ?></small></label></p><div class="cm-account-grid"><p><label><?php esc_html_e( 'Nome', 'classificamod-accounts' ); ?><input name="first_name" value="<?php echo esc_attr( $u->first_name ); ?>" required></label></p><p><label><?php esc_html_e( 'Sobrenome', 'classificamod-accounts' ); ?><input name="last_name" value="<?php echo esc_attr( get_user_meta( $u->ID, 'cm_last_name', true ) ); ?>" required></label></p></div><p><label><?php esc_html_e( 'E-mail', 'classificamod-accounts' ); ?><input value="<?php echo esc_attr( $u->user_email ); ?>" disabled></label></p><p><label><?php esc_html_e( 'Telefone', 'classificamod-accounts' ); ?><input name="phone" value="<?php echo esc_attr( get_user_meta( $u->ID, 'cm_phone', true ) ); ?>" required></label></p><?php wp_nonce_field( 'cm_accounts_action', 'cm_accounts_nonce' ); ?><button type="submit"><?php esc_html_e( 'Salvar dados da conta', 'classificamod-accounts' ); ?></button></form><?php return ob_get_clean(); }
    public function dashboard() { if ( ! is_user_logged_in() ) { return $this->login(); } $id = get_current_user_id(); $q = new WP_Query( array( 'post_type' => 'listing', 'author' => $id, 'post_status' => array( 'publish', 'pending', 'draft' ), 'posts_per_page' => 50, 'orderby' => 'date', 'order' => 'DESC' ) ); ob_start(); echo '<section class="cm-account-dashboard"><div class="cm-dashboard-top"><div><h1>' . esc_html__( 'Minha conta', 'classificamod-accounts' ) . '</h1><p>' . esc_html( sprintf( __( 'Olá, %s.', 'classificamod-accounts' ), wp_get_current_user()->display_name ) ) . '</p></div><a class="button" href="' . esc_url( home_url( '/anunciar/' ) ) . '">' . esc_html__( '+ Publicar anúncio', 'classificamod-accounts' ) . '</a></div>'; echo $this->profile(); echo '<div class="cm-dashboard-plans"><h2>' . esc_html__( 'Planos', 'classificamod-accounts' ) . '</h2>' . $this->plans() . '</div>'; echo '<div class="cm-dashboard-listings"><div class="cm-dashboard-listings__heading"><h2>' . esc_html__( 'Meus anúncios', 'classificamod-accounts' ) . '</h2><span>' . esc_html( $q->found_posts ) . ' ' . esc_html__( 'anúncio(s)', 'classificamod-accounts' ) . '</span></div>'; if ( $q->have_posts() ) { echo '<div class="cm-listing-table">'; while ( $q->have_posts() ) { $q->the_post(); $status = get_post_status_object( get_post_status() ); $price = get_post_meta( get_the_ID(), '_listing_price', true ); echo '<article class="cm-owned-listing">'; if ( has_post_thumbnail() ) { echo '<img src="' . esc_url( get_the_post_thumbnail_url( get_the_ID(), 'thumbnail' ) ) . '" alt="">'; } else { echo '<div class="cm-owned-listing__placeholder">◆</div>'; } echo '<div class="cm-owned-listing__info"><h3>' . esc_html( get_the_title() ) . '</h3><p>' . esc_html( $price ? 'R$ ' . number_format( (float) $price, 2, ',', '.' ) : __( 'Preço sob consulta', 'classificamod-accounts' ) ) . ' · ' . esc_html( get_the_date() ) . '</p></div><span class="cm-status cm-status--' . esc_attr( get_post_status() ) . '">' . esc_html( $status ? $status->label : get_post_status() ) . '</span>'; if ( 'publish' === get_post_status() ) { echo '<a class="cm-owned-listing__link" href="' . esc_url( get_permalink() ) . '">' . esc_html__( 'Ver anúncio', 'classificamod-accounts' ) . '</a>'; } echo '<a class="cm-owned-listing__edit" href="' . esc_url( add_query_arg( 'edit_listing', get_the_ID(), home_url( '/anunciar/' ) ) ) . '">' . esc_html__( 'Editar', 'classificamod-accounts' ) . '</a></article>'; } echo '</div>'; } else { echo '<div class="cm-empty-state"><p>' . esc_html__( 'Você ainda não publicou nenhum anúncio.', 'classificamod-accounts' ) . '</p><a class="button" href="' . esc_url( home_url( '/anunciar/' ) ) . '">' . esc_html__( 'Publicar meu primeiro anúncio', 'classificamod-accounts' ) . '</a></div>'; } wp_reset_postdata(); echo '</div></section>'; return ob_get_clean(); }
}
