<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function classificamod_featured_shortcode( $atts ) {
    $a = shortcode_atts( array( 'limit' => 6 ), $atts );
    $limit = min( 20, max( 1, absint( $a['limit'] ) ) );
    if ( function_exists( 'classificamod_boost_sponsored_listing_ids' ) ) {
        $ids = classificamod_boost_sponsored_listing_ids( $limit );
        $args = array( 'post_type' => 'listing', 'post_status' => 'publish', 'posts_per_page' => $limit, 'post__in' => $ids ?: array( 0 ), 'orderby' => 'post__in' );
    } else {
        $args = array(
            'post_type' => post_type_exists( 'listing' ) ? 'listing' : 'ad',
            'post_status' => 'publish',
            'posts_per_page' => $limit,
            'meta_key' => '_listing_featured',
            'meta_value' => 1,
            'orderby' => array( 'meta_value_num' => 'DESC', 'date' => 'DESC' ),
        );
    }
    $q = new WP_Query( $args );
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