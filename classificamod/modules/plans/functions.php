<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function classificamod_plan_limit( $user_id ) {
    $limit = 10;
    if ( function_exists( 'classificamod_account_is_premium' ) && classificamod_account_is_premium( $user_id ) ) {
        $limit = 100;
    }
    return (int) apply_filters( 'classificamod_plan_max_ads', $limit, $user_id );
}