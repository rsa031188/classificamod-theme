<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_favorites_shortcode() {
    return function_exists( 'classificamod_listing_favorite_button' ) ? classificamod_listing_favorite_button( get_the_ID() ) : '';
}
add_shortcode( 'classificamod_favorites', 'classificamod_favorites_shortcode' );