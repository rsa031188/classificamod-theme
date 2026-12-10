<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Contas e área do usuário sem depender de plugin externo. */
class ClassificaMod_Accounts {
    public function __construct() {
        add_shortcode( 'listing_register', array( $this, 'register_form' ) );
        add_shortcode( 'listing_login', array( $this, 'login_form' ) );
        add_shortcode( 'listing_account', array( $this, 'account' ) );
        add_action( 'init', array( $this, 'handle_registration' ) );
        add_action( 'init', array( $this, 'handle_login' ) );
        add_action( 'init', array( $this, 'handle_profile' ) );
    }
    public function handle_registration() {
        $is_registration_post = ! isset( $_POST['classificamod_profile_nonce'] )
            && ( isset( $_POST['classificamod_register_nonce'] ) || isset( $_POST['first_name'], $_POST['last_name'], $_POST['phone'], $_POST['user_pass'] ) );
        if ( ! $is_registration_post ) { return; }
        if ( empty( $_POST['classificamod_register_nonce'] ) ) {
            $this->notice = __( 'Não foi possível validar o formulário. Atualize a página e tente novamente.', 'classificamod-core' );
            return;
        }
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['classificamod_register_nonce'] ) ), 'classificamod_register' ) ) {
            $this->notice = __( 'Sua sessão expirou. Atualize a página e tente novamente.', 'classificamod-core' );
            return;
        }
        $first = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
        $phone = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
        $email_input = wp_unslash( $_POST['user_email'] ?? '' );
        $email = is_string( $email_input ) ? sanitize_email( trim( $email_input ) ) : '';
        $password = (string) ( $_POST['user_pass'] ?? '' );
        $strong_password = strlen( $password ) >= 8 && preg_match( '/[A-Z]/', $password ) && preg_match( '/[a-z]/', $password ) && preg_match( '/[0-9]/', $password );
        if ( ! is_email( $email ) ) { $this->notice = __( 'Informe um endereço de e-mail válido.', 'classificamod-core' ); return; }
        if ( email_exists( $email ) ) { $this->notice = __( 'Este endereço de e-mail já está cadastrado.', 'classificamod-core' ); return; }
        if ( ! $strong_password || '' === $first || '' === $last || '' === $phone ) { $this->notice = __( 'Informe nome, sobrenome e telefone. Use uma senha com pelo menos 8 caracteres, letras maiúsculas, minúsculas e números.', 'classificamod-core' ); return; }
        $base_username = substr( sanitize_user( strtolower( remove_accents( $first . '.' . $last ) ), true ), 0, 40 );
        if ( '' === $base_username ) { $base_username = 'usuario'; }
        $username = $base_username;
        $suffix = 1;
        while ( username_exists( $username ) ) {
            $username = substr( $base_username, 0, 35 ) . '-' . $suffix;
            $suffix++;
        }
        $display_name = trim( $first . ' ' . $last );
        $user_id = wp_insert_user( array(
            'user_login' => $username,
            'user_pass' => $password,
            'user_email' => $email,
            'role' => 'subscriber',
            'first_name' => $first,
            'last_name' => $last,
            'nickname' => $display_name,
            'display_name' => $display_name,
        ) );
        if ( is_wp_error( $user_id ) ) { $this->notice = $user_id->get_error_message(); return; }
        wp_update_user( array( 'ID' => $user_id, 'first_name' => $first, 'last_name' => $last, 'display_name' => trim( $first . ' ' . $last ), 'role' => 'subscriber' ) );
        update_user_meta( $user_id, 'classificamod_phone', $phone );
        wp_set_auth_cookie( $user_id, true ); do_action( 'classificamod_after_registration', $user_id );
        wp_safe_redirect( home_url( '/' ) );
        exit;
    }
    public function handle_login() {
        if ( ! isset( $_POST['classificamod_login'] ) ) { return; }
        if ( empty( $_POST['classificamod_login_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['classificamod_login_nonce'] ) ), 'classificamod_login' ) ) {
            $this->notice = __( 'Não foi possível validar o formulário. Atualize a página e tente novamente.', 'classificamod-core' );
            return;
        }
        $email_input = wp_unslash( $_POST['login_email'] ?? '' );
        $email = is_string( $email_input ) ? sanitize_email( trim( $email_input ) ) : '';
        $password_input = wp_unslash( $_POST['login_password'] ?? '' );
        $password = is_string( $password_input ) ? $password_input : '';
        if ( ! is_email( $email ) || '' === $password ) {
            $this->notice = __( 'Informe um e-mail válido e sua senha.', 'classificamod-core' );
            return;
        }
        $user = get_user_by( 'email', $email );
        if ( ! $user ) {
            $this->notice = __( 'E-mail ou senha incorretos.', 'classificamod-core' );
            return;
        }
        $signed_in = wp_signon( array(
            'user_login' => $user->user_login,
            'user_password' => $password,
            'remember' => ! empty( $_POST['rememberme'] ),
        ), is_ssl() );
        if ( is_wp_error( $signed_in ) ) {
            $this->notice = __( 'E-mail ou senha incorretos.', 'classificamod-core' );
            return;
        }
        wp_safe_redirect( home_url( '/' ) );
        exit;
    }
    public function handle_profile() {
        if ( ! is_user_logged_in() || empty( $_POST['classificamod_profile_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['classificamod_profile_nonce'] ) ), 'classificamod_profile' ) ) { return; }
        $id = get_current_user_id();
        $first = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
        wp_update_user( array( 'ID' => $id, 'first_name' => $first, 'last_name' => $last, 'display_name' => trim( $first . ' ' . $last ), 'description' => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ) ) );
        update_user_meta( $id, 'classificamod_phone', sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) );
        $this->notice = __( 'Perfil atualizado.', 'classificamod-core' ); do_action( 'classificamod_profile_updated', $id );
    }
    private function notice() { if ( ! empty( $this->notice ) ) { return '<div class="classificamod-notice" role="status">' . esc_html( $this->notice ) . '</div>'; } return ''; }
    public function register_form() { if ( is_user_logged_in() ) { return '<p>' . esc_html__( 'Você já está conectado.', 'classificamod-core' ) . '</p>'; } ob_start(); echo $this->notice(); ?><form class="classificamod-account-form" data-cm-register method="post" action=""><div class="cm-form-grid"><p><label><?php esc_html_e( 'Nome', 'classificamod-core' ); ?><input name="first_name" required maxlength="50" autocomplete="given-name"></label></p><p><label><?php esc_html_e( 'Sobrenome', 'classificamod-core' ); ?><input name="last_name" required maxlength="50" autocomplete="family-name"></label></p></div><p><label><?php esc_html_e( 'E-mail', 'classificamod-core' ); ?><input type="email" name="user_email" required maxlength="100" autocomplete="email"></label></p><p><label><?php esc_html_e( 'Telefone', 'classificamod-core' ); ?><input type="tel" name="phone" required maxlength="30" autocomplete="tel"></label></p><p><label><?php esc_html_e( 'Senha', 'classificamod-core' ); ?><input type="password" name="user_pass" minlength="8" maxlength="128" required autocomplete="new-password"><small><?php esc_html_e( 'Mínimo de 8 caracteres, com letras maiúsculas, minúsculas e números.', 'classificamod-core' ); ?></small></label></p><?php wp_nonce_field( 'classificamod_register', 'classificamod_register_nonce' ); ?><button type="submit"><?php esc_html_e( 'Criar minha conta', 'classificamod-core' ); ?></button></form><?php return ob_get_clean(); }
    public function login_form() { if ( is_user_logged_in() ) { return '<p>' . esc_html__( 'Você já está conectado.', 'classificamod-core' ) . ' <a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Sair', 'classificamod-core' ) . '</a></p>'; } ob_start(); echo $this->notice(); ?><div class="cm-login-panel classificamod-account-fallback"><form class="classificamod-account-form cm-login-form" method="post" action=""><p><label><?php esc_html_e( 'E-mail', 'classificamod-core' ); ?><input type="email" name="login_email" required autocomplete="email"></label></p><p><label><?php esc_html_e( 'Senha', 'classificamod-core' ); ?><input type="password" name="login_password" required autocomplete="current-password"></label></p><label class="cm-form-check"><input type="checkbox" name="rememberme" value="1"> <?php esc_html_e( 'Lembrar-me', 'classificamod-core' ); ?></label><input type="hidden" name="classificamod_login" value="1"><?php wp_nonce_field( 'classificamod_login', 'classificamod_login_nonce' ); ?><button type="submit"><?php esc_html_e( 'Entrar', 'classificamod-core' ); ?></button></form><p class="cm-login-links"><span><?php esc_html_e( 'Ainda não tem uma conta?', 'classificamod-core' ); ?></span> <a class="cm-create-account-link" href="<?php echo esc_url( home_url( '/cadastro/' ) ); ?>"><?php esc_html_e( 'Criar uma conta', 'classificamod-core' ); ?></a></p></div><?php return ob_get_clean(); }
    public function account() { if ( ! is_user_logged_in() ) { return '<p>' . esc_html__( 'Faça login para acessar sua conta.', 'classificamod-core' ) . '</p>' . $this->login_form(); } $u = wp_get_current_user(); ob_start(); echo $this->notice(); ?><section class="classificamod-account"><h2><?php echo esc_html( sprintf( __( 'Olá, %s', 'classificamod-core' ), $u->display_name ) ); ?></h2><nav aria-label="<?php esc_attr_e( 'Área da conta', 'classificamod-core' ); ?>"><a href="<?php echo esc_url( get_post_type_archive_link( 'listing' ) ); ?>"><?php esc_html_e( 'Ver anúncios', 'classificamod-core' ); ?></a> · <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sair', 'classificamod-core' ); ?></a></nav><form class="classificamod-account-form" method="post"><div class="cm-form-grid"><p><label><?php esc_html_e( 'Nome', 'classificamod-core' ); ?><input name="first_name" value="<?php echo esc_attr( $u->first_name ); ?>" required></label></p><p><label><?php esc_html_e( 'Sobrenome', 'classificamod-core' ); ?><input name="last_name" value="<?php echo esc_attr( $u->last_name ); ?>" required></label></p></div><p><label><?php esc_html_e( 'Telefone', 'classificamod-core' ); ?><input name="phone" value="<?php echo esc_attr( get_user_meta( $u->ID, 'classificamod_phone', true ) ); ?>" required></label></p><p><label><?php esc_html_e( 'Biografia', 'classificamod-core' ); ?><textarea name="description"><?php echo esc_textarea( $u->description ); ?></textarea></label></p><?php wp_nonce_field( 'classificamod_profile', 'classificamod_profile_nonce' ); ?><button type="submit"><?php esc_html_e( 'Salvar perfil', 'classificamod-core' ); ?></button></form></section><?php return ob_get_clean(); }
}
