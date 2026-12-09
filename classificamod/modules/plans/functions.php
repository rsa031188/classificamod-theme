<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function classificamod_plan_limit( $user_id ) {
    $limit = 10;
    if ( class_exists( 'ClassificaMod_Accounts_Plan_Contract' ) ) {
        $entitlement = ClassificaMod_Accounts_Plan_Contract::get_entitlement( $user_id );
        if ( ! empty( $entitlement['active'] ) && isset( $entitlement['benefits']['limits']['listings'] ) ) {
            $limit = (int) $entitlement['benefits']['limits']['listings'];
        }
    } elseif ( function_exists( 'classificamod_account_is_premium' ) && classificamod_account_is_premium( $user_id ) ) {
        $limit = 100;
    }
    return (int) apply_filters( 'classificamod_plan_max_ads', $limit, $user_id );
}