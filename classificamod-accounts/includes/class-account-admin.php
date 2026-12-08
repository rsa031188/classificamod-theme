<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class ClassificaMod_Account_Admin {
    public function __construct() {
        add_users_page(
            __( 'Contas ClassificaMod', 'classificamod-accounts' ),
            __( 'Contas ClassificaMod', 'classificamod-accounts' ),
            'manage_options',
            'cm-accounts',
            array( $this, 'page' )
        );
    }

    public function page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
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
                </tr></thead>
                <tbody>
                <?php foreach ( $users as $user ) : ?>
                    <tr>
                        <td><a href="<?php echo esc_url( get_edit_user_link( $user->ID ) ); ?>"><?php echo esc_html( $user->display_name ); ?></a></td>
                        <td><?php echo esc_html( $user->user_email ); ?></td>
                        <td><?php echo esc_html( get_user_meta( $user->ID, 'cm_account_type', true ) ); ?></td>
                        <td><?php echo esc_html( get_user_meta( $user->ID, 'cm_account_plan', true ) ?: __( 'Gratuito', 'classificamod-accounts' ) ); ?></td>
                        <td><?php echo esc_html( get_user_meta( $user->ID, 'cm_account_status', true ) ?: 'active' ); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}
