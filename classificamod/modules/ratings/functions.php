<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_rating_stars() {
    if ( ! is_singular( 'listing' ) || ! has_filter( 'classificamod_reviews_summary' ) ) { return; }
    $summary = apply_filters( 'classificamod_reviews_summary', array(), (int) get_post_field( 'post_author', get_queried_object_id() ) );
    if ( empty( $summary['total'] ) || null === $summary['average'] ) { return; }
    echo '<p class="cm-rating" aria-label="' . esc_attr( sprintf( __( '%1$s out of 5 from %2$d reviews', 'classificamod' ), number_format_i18n( $summary['average'], 2 ), $summary['total'] ) ) . '">';
    echo esc_html( sprintf( __( '%1$s / 5 · %2$d reviews', 'classificamod' ), number_format_i18n( $summary['average'], 2 ), $summary['total'] ) ) . '</p>';
}
add_action( 'classificamod_after_ad_content', 'classificamod_rating_stars' );