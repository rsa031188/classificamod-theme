<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_process_contact_form() {
    if ( empty( $_POST['cm_contact_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cm_contact_nonce'] ) ), 'cm_contact_message' ) ) { return; }
    if ( ! is_user_logged_in() || ! empty( $_POST['cm_website'] ) ) { return; }
    $listing_id = absint( $_POST['cm_listing_id'] ?? 0 ); $post = get_post( $listing_id );
    if ( ! $post || 'listing' !== $post->post_type || 'publish' !== $post->post_status ) { return; }
    $message = sanitize_textarea_field( wp_unslash( $_POST['cm_message'] ?? '' ) ); if ( strlen( $message ) < 10 ) { $GLOBALS['classificamod_contact_notice'] = __( 'Escreva uma mensagem com pelo menos 10 caracteres.', 'classificamod' ); return; }
    $sender = wp_get_current_user(); $recipient = get_userdata( $post->post_author ); if ( ! $recipient || ! is_email( $recipient->user_email ) ) { return; }
    $subject = sprintf( __( 'Nova mensagem sobre o anúncio: %s', 'classificamod' ), get_the_title( $post ) ); $body = sprintf( __( "Você recebeu uma mensagem de %s (%s):\n\n%s\n\nAnúncio: %s", 'classificamod' ), $sender->display_name, $sender->user_email, $message, get_permalink( $post ) );
    wp_mail( $recipient->user_email, $subject, $body, array( 'Reply-To: ' . $sender->user_email ) ); $GLOBALS['classificamod_contact_notice'] = __( 'Mensagem enviada ao anunciante.', 'classificamod' );
}
add_action( 'template_redirect', 'classificamod_process_contact_form' );
function classificamod_contact_form() { if ( ! is_singular( 'listing' ) && ! is_singular( 'ad' ) ) { return; } if ( ! is_user_logged_in() ) { return; } $notice = $GLOBALS['classificamod_contact_notice'] ?? ''; echo '<section class="cm-contact-box"><div class="cm-contact-box__heading"><h2>' . esc_html__( 'Fale com o anunciante', 'classificamod' ) . '</h2><p>' . esc_html__( 'Tire suas dúvidas antes de fechar negócio.', 'classificamod' ) . '</p></div>'; if ( $notice ) { echo '<div class="cm-contact-notice" role="status">' . esc_html( $notice ) . '</div>'; } echo '<form class="cm-contact-form" method="post"><label>' . esc_html__( 'Seu e-mail', 'classificamod' ) . '<input type="email" value="' . esc_attr( wp_get_current_user()->user_email ) . '" disabled></label><label>' . esc_html__( 'Mensagem', 'classificamod' ) . '<textarea name="cm_message" rows="5" required minlength="10" placeholder="Olá! Tenho interesse e gostaria de saber mais..."></textarea></label><input type="hidden" name="cm_listing_id" value="' . esc_attr( get_the_ID() ) . '"><input type="text" name="cm_website" tabindex="-1" autocomplete="off" class="screen-reader-text"><input type="hidden" name="cm_contact_nonce" value="' . esc_attr( wp_create_nonce( 'cm_contact_message' ) ) . '"><button type="submit">' . esc_html__( 'Enviar mensagem', 'classificamod' ) . '</button></form></section>'; }
add_action( 'classificamod_after_ad_content', 'classificamod_contact_form' );
