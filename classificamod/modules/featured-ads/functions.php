<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function classificamod_featured_shortcode( $atts ) {
    $a = shortcode_atts( array( 'limit' => 6 ), $atts );
    $q = new WP_Query( array(
        'post_type' => post_type_exists( 'listing' ) ? 'listing' : 'ad',
        'post_status' => 'publish',
        'posts_per_page' => min( 20, max( 1, absint( $a['limit'] ) ) ),
        'meta_key' => '_listing_featured',
        'meta_value' => 1,
        'orderby' => array( 'meta_value_num' => 'DESC', 'date' => 'DESC' ),
    ) );
    ob_start();
    echo '<div class="ad-grid classificamod-featured-grid">';
    while ( $q->have_posts() ) {
        $q->the_post();
        if ( function_exists( 'classificamod_ad_card' ) ) {
            classificamod_ad_card();
        } else {
            echo '<article class="ad-card"><h3><a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a></h3></article>';
        }
    }
    wp_reset_postdata();
    echo '</div>';
    return ob_get_clean();
}
add_shortcode( 'classificamod_featured', 'classificamod_featured_shortcode' );