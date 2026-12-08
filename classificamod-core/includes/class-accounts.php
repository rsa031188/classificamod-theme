<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Contas e área do usuário sem depender de plugin externo. */
class ClassificaMod_Accounts {
    public function __construct() {
        add_shortcode( 'listing_register', array( $this, 'register_form' ) );
        add_shortcode( 'listing_login', array( $this, 'login_form' ) );
        add_shortcode( 'listing_account', array( $this, 'account' ) );
        add_action( 'init', array( $this, 'handle_registration' ) );
        add_action( 'init', array( $this, 'handle_profile' ) );
    }
    public function handle_registration() {
        if ( empty( $_POST['classificamod_register_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['classificamod_register_nonce'] ) ), 'classificamod_register' ) ) { return; }
        $email = sanitize_email( wp_unslash( $_POST['user_email'] ?? '' ) );
        $first = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
        $last = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
        $phone = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
        $password = (string) ( $_POST['user_pass'] ?? '' );
        $strong_password = strlen( $password ) >= 8 && preg_match( '/[A-Z]/', $password ) && preg_match( '/[a-z]/', $password ) && preg_match( '/[0-9]/', $password );
        if ( ! is_email( $email ) || ! $strong_password || '' === $first || '' === $last || '' === $phone ) { $this->notice = __( 'Informe nome, sobrenome, telefone, e-mail válido e uma senha com 8 caracteres, letras maiúsculas, minúsculas e números.', 'classificamod-core' ); return; }
        if ( email_exists( $email ) ) { $this->notice = __( 'Este e-mail já está cadastrado.', 'classificamod-core' ); return; }
        $username = sanitize_user( current( explode( '@', $email ) ), true ); if ( username_exists( $username ) ) { $username .= wp_rand( 100, 999 ); }
        $user_id = wp_create_user( $username, $password, $email );
        if ( is_wp_error( $user_id ) ) { $this->notice = $user_id->get_error_message(); return; }
        wp_update_user( array( 'ID' => $user_id, 'first_name' => $first, 'last_name' => $last, 'display_name' => trim( $first . ' ' . $last ), 'role' => 'subscriber' ) );
        update_user_meta( $user_id, 'classificamod_phone', $phone );
        wp_set_auth_cookie( $user_id, true ); do_action( 'classificamod_after_registration', $user_id );
        $this->notice = __( 'Conta criada com sucesso.', 'classificamod-core' );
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
    public function register_form() { if ( is_user_logged_in() ) { return '<p>' . esc_html__( 'Você já está conectado.', 'classificamod-core' ) . '</p>'; } ob_start(); echo $this->notice(); ?><form class="cm-account-form classificamod-account-form" method="post"><div class="cm-form-grid"><p><label><?php esc_html_e( 'Nome', 'classificamod-core' ); ?><input name="first_name" required autocomplete="given-name"></label></p><p><label><?php esc_html_e( 'Sobrenome', 'classificamod-core' ); ?><input name="last_name" required autocomplete="family-name"></label></p></div><p><label><?php esc_html_e( 'E-mail', 'classificamod-core' ); ?><input type="email" name="user_email" required autocomplete="email"></label></p><p><label><?php esc_html_e( 'Telefone', 'classificamod-core' ); ?><input type="tel" name="phone" required autocomplete="tel"></label></p><p><label><?php esc_html_e( 'Senha', 'classificamod-core' ); ?><input type="password" name="user_pass" minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d).{8,}" title="<?php esc_attr_e( 'Use pelo menos 8 caracteres, com letras maiúsculas, minúsculas e números.', 'classificamod-core' ); ?>" required autocomplete="new-password"></label></p><?php wp_nonce_field( 'classificamod_register', 'classificamod_register_nonce' ); ?><button type="submit"><?php esc_html_e( 'Criar minha conta', 'classificamod-core' ); ?></button></form><?php return ob_get_clean(); }
    public function login_form() { if ( is_user_logged_in() ) { return '<p>' . esc_html__( 'Você já está conectado.', 'classificamod-core' ) . ' <a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Sair', 'classificamod-core' ) . '</a></p>'; } return '<div class="cm-login-panel">' . wp_login_form( array( 'echo' => false, 'remember' => true, 'redirect' => home_url( '/' ) ) ) . '<p class="cm-login-links"><span>' . esc_html__( 'Ainda não tem uma conta?', 'classificamod-core' ) . '</span> <a class="cm-create-account-link" href="' . esc_url( home_url( '/cadastro/' ) ) . '">' . esc_html__( 'Criar uma conta', 'classificamod-core' ) . '</a></p></div>'; }
    public function account() { if ( ! is_user_logged_in() ) { return '<p>' . esc_html__( 'Faça login para acessar sua conta.', 'classificamod-core' ) . '</p>' . $this->login_form(); } $u = wp_get_current_user(); ob_start(); echo $this->notice(); ?><section class="classificamod-account"><h2><?php echo esc_html( sprintf( __( 'Olá, %s', 'classificamod-core' ), $u->display_name ) ); ?></h2><nav aria-label="<?php esc_attr_e( 'Área da conta', 'classificamod-core' ); ?>"><a href="<?php echo esc_url( get_post_type_archive_link( 'listing' ) ); ?>"><?php esc_html_e( 'Ver anúncios', 'classificamod-core' ); ?></a> · <a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Sair', 'classificamod-core' ); ?></a></nav><form class="cm-account-form classificamod-account-form" method="post"><div class="cm-form-grid"><p><label><?php esc_html_e( 'Nome', 'classificamod-core' ); ?><input name="first_name" value="<?php echo esc_attr( $u->first_name ); ?>" required></label></p><p><label><?php esc_html_e( 'Sobrenome', 'classificamod-core' ); ?><input name="last_name" value="<?php echo esc_attr( $u->last_name ); ?>" required></label></p></div><p><label><?php esc_html_e( 'Telefone', 'classificamod-core' ); ?><input name="phone" value="<?php echo esc_attr( get_user_meta( $u->ID, 'classificamod_phone', true ) ); ?>" required></label></p><p><label><?php esc_html_e( 'Biografia', 'classificamod-core' ); ?><textarea name="description"><?php echo esc_textarea( $u->description ); ?></textarea></label></p><?php wp_nonce_field( 'classificamod_profile', 'classificamod_profile_nonce' ); ?><button type="submit"><?php esc_html_e( 'Salvar perfil', 'classificamod-core' ); ?></button></form></section><?php return ob_get_clean(); }
}
