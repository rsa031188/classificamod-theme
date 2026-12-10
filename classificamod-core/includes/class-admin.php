<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

class ClassificaMod_Admin {
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'dashboard' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_dashboard_styles' ) );
        add_filter( 'manage_listing_posts_columns', array( $this, 'columns' ) );
        add_action( 'manage_listing_posts_custom_column', array( $this, 'column' ), 10, 2 );
        add_action( 'admin_init', array( $this, 'settings' ) );
    }

    public function dashboard() {
        add_menu_page( __( 'ClassificaMod', 'classificamod-core' ), __( 'ClassificaMod', 'classificamod-core' ), 'manage_options', 'classificamod-dashboard', array( $this, 'page' ), 'dashicons-store', 25 );
    }

    public function enqueue_dashboard_styles( $hook ) {
        if ( 'toplevel_page_classificamod-dashboard' !== $hook ) { return; }
        wp_enqueue_style( 'classificamod-core-admin', plugins_url( 'assets/css/admin.css', CLASSIFICAMOD_CORE_FILE ), array(), CLASSIFICAMOD_CORE_VERSION );
    }

    public function page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $counts = wp_count_posts( 'listing' );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Dashboard de classificados', 'classificamod-core' ); ?></h1>
            <div class="cm-admin-summary">
                <div class="card"><h2><?php echo esc_html( (int) $counts->publish ); ?></h2><p><?php esc_html_e( 'Anúncios publicados', 'classificamod-core' ); ?></p></div>
                <div class="card"><h2><?php echo esc_html( (int) $counts->pending ); ?></h2><p><?php esc_html_e( 'Aguardando aprovação', 'classificamod-core' ); ?></p></div>
                <div class="card"><h2><?php echo esc_html( (int) $counts->draft ); ?></h2><p><?php esc_html_e( 'Rascunhos', 'classificamod-core' ); ?></p></div>
                <div class="card"><h2><?php echo esc_html( (int) count_users()['total_users'] ); ?></h2><p><?php esc_html_e( 'Usuários', 'classificamod-core' ); ?></p></div>
            </div>
            <p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=listing' ) ); ?>"><?php esc_html_e( 'Adicionar anúncio', 'classificamod-core' ); ?></a></p>
        </div>
        <?php
    }

    public function columns( $columns ) {
        $columns['listing_price'] = __( 'Preço', 'classificamod-core' );
        $columns['listing_status'] = __( 'Status', 'classificamod-core' );
        $columns['listing_views'] = __( 'Visualizações', 'classificamod-core' );
        return $columns;
    }

    public function column( $column, $post_id ) {
        if ( 'listing_price' === $column ) { echo esc_html( get_post_meta( $post_id, '_listing_price', true ) ); }
        if ( 'listing_status' === $column ) { echo esc_html( get_post_meta( $post_id, '_listing_approval_status', true ) ); }
        if ( 'listing_views' === $column ) { echo esc_html( (int) get_post_meta( $post_id, '_listing_views', true ) ); }
    }

    public function settings() {
        register_setting( 'classificamod_core_settings', 'classificamod_core_settings', array( 'sanitize_callback' => function ( $value ) { return array_map( 'sanitize_text_field', (array) $value ); } ) );
    }
}
