<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class ClassificaMod_Account_Admin {
    public function __construct() {
        add_users_page(
            __( 'Contas ClassificaMod', 'classificamod-accounts' ),
            __( 'Contas ClassificaMod', 'classificamod-accounts' ),
            'manage_classificamod_accounts',
            'cm-accounts',
            array( $this, 'page' )
        );
    }

    public function page() {
        if ( ! current_user_can( 'manage_classificamod_accounts' ) ) { return; }
        if ( isset( $_POST['cm_account_entitlement_action'] ) ) {
            check_admin_referer( 'cm_account_entitlement', 'cm_account_entitlement_nonce' );
            $user_id = absint( $_POST['user_id'] ?? 0 );
            $action = sanitize_key( wp_unslash( $_POST['cm_account_entitlement_action'] ) );
            if ( 'revoke' === $action ) {
                $result = ClassificaMod_Accounts_Plan_Contract::deactivate_entitlement( $user_id, 'cancelled' );
                echo is_wp_error( $result ) || ! $result ? '<div class="notice notice-error"><p>' . esc_html__( 'Não foi possível cancelar o benefício.', 'classificamod-accounts' ) . '</p></div>' : '<div class="notice notice-success"><p>' . esc_html__( 'Benefício cancelado.', 'classificamod-accounts' ) . '</p></div>';
            }
        }
        $users = get_users( array( 'number' => 50 ) );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Contas ClassificaMod', 'classificamod-accounts' ); ?></h1>
            <p><?php esc_html_e( 'Gerencie perfis, tipos de conta e acesso premium pela tela nativa de Usuários.', 'classificamod-accounts' ); ?></p>
            <table class="widefat striped">
                <thead><tr>
                    <th><?php esc_html_e( 'Nome', 'classificamod-accounts' ); ?></th>
                    <th><?php esc_html_e( 'E-mail', 'classificamod-accounts' ); ?></th>
                    <th><?php esc_html_e( 'Tipo', 'classificamod-accounts' ); ?></th>
                    <th><?php esc_html_e( 'Plano', 'classificamod-accounts' ); ?></th>
                    <th><?php esc_html_e( 'Status', 'classificamod-accounts' ); ?></th>
                    <th><?php esc_html_e( 'Benefício atual', 'classificamod-accounts' ); ?></th>
                    <th><?php esc_html_e( 'Ação', 'classificamod-accounts' ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $users as $user ) : ?>
                    <tr>
                        <td><a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->display_name ); ?></a></td>
                        <td><?php echo esc_html( $user->user_email ); ?></td>
                        <td><?php echo esc_html( get_user_meta( $user->ID, 'cm_account_type', true ) ); ?></td>
                        <td><?php echo esc_html( get_user_meta( $user->ID, 'cm_account_plan', true ) ?: __( 'Gratuito', 'classificamod-accounts' ) ); ?></td>
                        <td><?php echo esc_html( get_user_meta( $user->ID, 'cm_account_status', true ) ?: 'active' ); ?></td>
                        <?php $entitlement = ClassificaMod_Accounts_Plan_Contract::get_entitlement( $user->ID ); ?>
                        <td><?php echo esc_html( $entitlement['plan'] ? $entitlement['plan']['name'] . ' (' . $entitlement['status'] . ')' : $entitlement['status'] ); ?></td>
                        <td><?php if ( $entitlement['active'] ) : ?><form method="post"><?php wp_nonce_field( 'cm_account_entitlement', 'cm_account_entitlement_nonce' ); ?><input type="hidden" name="user_id" value="<?php echo esc_attr( $user->ID ); ?>"><button class="button" type="submit" name="cm_account_entitlement_action" value="revoke"><?php esc_html_e( 'Cancelar benefício', 'classificamod-accounts' ); ?></button></form><?php else : ?>&mdash;<?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
