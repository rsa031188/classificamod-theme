<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class ClassificaMod_Accounts_Plan_Contract {
    private const PLAN_META_PREFIX = '_cm_plan_';
    private const ENTITLEMENT_META_PREFIX = 'cm_account_entitlement_';

    public static function get_catalog() {
        $plans = get_posts(
            array(
                'post_type'      => 'account_plan',
                'post_status'    => 'publish',
                'numberposts'    => -1,
                'orderby'        => array(
                    'menu_order' => 'ASC',
                    'title'      => 'ASC',
                ),
                'suppress_filters' => true,
            )
        );

        return array_values(
            array_filter(
                array_map( array( __CLASS__, 'normalize_plan' ), $plans )
            )
        );
    }

    public static function get_plan( $plan_id ) {
        $plan_id = self::normalize_integer( $plan_id );
        if ( null === $plan_id || $plan_id < 1 ) {
            return null;
        }

        $post = get_post( $plan_id );
        if ( ! $post || 'account_plan' !== $post->post_type || 'publish' !== $post->post_status ) {
            return null;
        }

        return self::normalize_plan( $post );
    }

    public static function get_entitlement( $user_id ) {
        $user_id = self::normalize_integer( $user_id );
        if ( null === $user_id || $user_id < 1 ) {
            return self::empty_entitlement( 0 );
        }

        $legacy_plan_id = self::normalize_integer( get_user_meta( $user_id, 'cm_account_plan', true ) );
        $stored_plan_id = get_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'plan_id', true );
        $plan_id        = '' === $stored_plan_id || null === $stored_plan_id
            ? $legacy_plan_id
            : self::normalize_integer( $stored_plan_id );
        $plan           = null === $plan_id ? null : self::get_plan( $plan_id );
        $stored_status  = self::normalize_key( get_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'status', true ) );
        $valid_statuses = array( 'active', 'pending', 'expired', 'cancelled', 'inactive' );
        $state          = in_array( $stored_status, $valid_statuses, true ) ? $stored_status : null;
        $start          = self::parse_datetime( get_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'starts_at', true ) );
        $end            = self::parse_datetime( get_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'ends_at', true ) );
        $period_valid   = null !== $start && null !== $end && $end > $start;
        $now            = current_time( 'timestamp', true );
        $is_paid_plan   = null;
        $payment_status = 'unconfirmed';
        $active         = false;
        $reason         = 'inactive';
        $status         = $state ? $state : ( null !== $legacy_plan_id ? 'legacy_unverified' : 'inactive' );

        if ( $plan ) {
            $is_paid_plan = null === $plan['price'] ? null : '0.00' !== $plan['price'];
        }

        if ( true === $is_paid_plan ) {
            $payment_status = 'confirmed' === self::normalize_key( get_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'payment_status', true ) )
                ? 'confirmed'
                : 'unconfirmed';
        } elseif ( false === $is_paid_plan ) {
            $payment_status = 'not_required';
        }

        if ( ! $state || 'active' !== $state ) {
            $reason = $state ? 'state_not_active' : 'explicit_state_missing';
        } elseif ( ! $plan ) {
            $status = 'inactive';
            $reason = 'published_plan_unavailable';
        } elseif ( null === $is_paid_plan ) {
            $status = 'inactive';
            $reason = 'plan_price_unknown';
        } elseif ( ! $plan['catalog_valid'] ) {
            $status = 'inactive';
            $reason = 'invalid_plan_data';
        } elseif ( ! $period_valid ) {
            $status = 'inactive';
            $reason = 'invalid_period';
        } elseif ( $start > $now ) {
            $status = 'pending';
            $reason = 'period_not_started';
        } elseif ( $end <= $now ) {
            $status = 'expired';
            $reason = 'period_ended';
        } elseif ( true === $is_paid_plan && 'confirmed' !== $payment_status ) {
            $status = 'pending';
            $reason = 'payment_unconfirmed';
        } else {
            $status = 'active';
            $active = true;
            $reason = 'active';
        }

        $normalized_start = null === $start ? null : gmdate( 'c', $start );
        $normalized_end   = null === $end ? null : gmdate( 'c', $end );

        return array(
            'user_id'         => $user_id,
            'plan_id'         => $plan ? $plan['id'] : null,
            'legacy_plan_id'  => $legacy_plan_id,
            'status'          => $status,
            'stored_status'   => $state,
            'active'          => $active,
            'is_paid_plan'    => $is_paid_plan,
            'paid_active'     => $active && true === $is_paid_plan && 'confirmed' === $payment_status,
            'payment_status'  => $payment_status,
            'starts_at'       => $normalized_start,
            'ends_at'         => $normalized_end,
            'period_valid'    => $period_valid,
            'reason'          => $reason,
            'plan'            => $plan,
            'benefits'        => $active ? array(
                'limits'   => $plan['limits'],
                'features' => $plan['features'],
            ) : null,
        );
    }

    public static function has_feature( $feature, $user_id = 0 ) {
        if ( ! is_string( $feature ) && ! is_int( $feature ) ) {
            return false;
        }
        $feature = sanitize_key( (string) $feature );
        $user_id = $user_id ? $user_id : get_current_user_id();
        $entitlement = self::get_entitlement( $user_id );

        return $entitlement['active']
            && $feature
            && in_array( $feature, $entitlement['benefits']['features'], true );
    }

    public static function activate_free_plan( $user_id, $plan_id ) {
        $plan = self::get_plan( $plan_id );
        if ( ! get_user_by( 'id', absint( $user_id ) ) || ! $plan || ! $plan['catalog_valid'] || (int) $plan['duration_days'] < 1 || '0.00' !== $plan['price'] ) {
            return new WP_Error( 'invalid_free_plan', __( 'A published, valid free plan is required.', 'classificamod-accounts' ) );
        }
        $current = self::get_entitlement( $user_id );
        if ( $current['active'] && (int) $current['plan_id'] === (int) $plan['id'] ) { return true; }
        return self::store_entitlement( absint( $user_id ), $plan, 'not_required', '' );
    }

    public static function activate_paid_plan( $user_id, $plan_id, $payment_reference ) {
        $plan = self::get_plan( $plan_id );
        $payment_reference = sanitize_text_field( (string) $payment_reference );
        if ( ! get_user_by( 'id', absint( $user_id ) ) || ! $plan || ! $plan['catalog_valid'] || (int) $plan['duration_days'] < 1 || null === $plan['price'] || (float) $plan['price'] <= 0 || '' === $payment_reference ) {
            return new WP_Error( 'invalid_paid_plan', __( 'A published paid plan and confirmed payment reference are required.', 'classificamod-accounts' ) );
        }
        if ( $payment_reference === get_user_meta( absint( $user_id ), self::ENTITLEMENT_META_PREFIX . 'payment_reference', true ) ) {
            $current = self::get_entitlement( $user_id );
            return $current['active'] && (int) $current['plan_id'] === (int) $plan['id'];
        }
        return self::store_entitlement( absint( $user_id ), $plan, 'confirmed', $payment_reference );
    }

    public static function deactivate_entitlement( $user_id, $status = 'cancelled' ) {
        $user_id = absint( $user_id );
        if ( ! $user_id || ! get_user_by( 'id', $user_id ) || ! in_array( $status, array( 'cancelled', 'inactive' ), true ) ) {
            return new WP_Error( 'invalid_entitlement', __( 'The account or entitlement status is invalid.', 'classificamod-accounts' ) );
        }
        update_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'status', $status );
        return $status === get_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'status', true );
    }

    public static function deactivate_paid_entitlement( $user_id, $payment_reference ) {
        $user_id = absint( $user_id );
        $payment_reference = sanitize_text_field( (string) $payment_reference );
        if ( ! $user_id || '' === $payment_reference || $payment_reference !== get_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'payment_reference', true ) ) {
            return false;
        }
        return self::deactivate_entitlement( $user_id, 'cancelled' );
    }

    private static function store_entitlement( $user_id, $plan, $payment_status, $payment_reference ) {
        $now = current_time( 'timestamp', true );
        $starts_at = gmdate( 'Y-m-d H:i:s', $now );
        $ends_at = gmdate( 'Y-m-d H:i:s', $now + ( (int) $plan['duration_days'] * DAY_IN_SECONDS ) );
        update_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'status', 'pending' );
        update_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'plan_id', (int) $plan['id'] );
        update_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'payment_status', $payment_status );
        update_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'starts_at', $starts_at );
        update_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'ends_at', $ends_at );
        update_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'payment_reference', $payment_reference );
        update_user_meta( $user_id, 'cm_account_plan', (int) $plan['id'] );
        update_user_meta( $user_id, self::ENTITLEMENT_META_PREFIX . 'status', 'active' );
        $entitlement = self::get_entitlement( $user_id );
        return $entitlement['active'] && (int) $entitlement['plan_id'] === (int) $plan['id'];
    }

    private static function normalize_plan( $post ) {
        if ( ! is_object( $post ) || empty( $post->ID ) || 'account_plan' !== $post->post_type ) {
            return null;
        }

        $price         = self::normalize_price( get_post_meta( $post->ID, self::PLAN_META_PREFIX . 'price', true ) );
        $duration_days = self::normalize_integer( get_post_meta( $post->ID, self::PLAN_META_PREFIX . 'days', true ) );
        $limits        = array(
            'listings' => self::normalize_integer( get_post_meta( $post->ID, self::PLAN_META_PREFIX . 'listing_limit', true ) ),
            'featured' => self::normalize_integer( get_post_meta( $post->ID, self::PLAN_META_PREFIX . 'featured_limit', true ) ),
            'images'   => self::normalize_integer( get_post_meta( $post->ID, self::PLAN_META_PREFIX . 'image_limit', true ) ),
        );
        $features      = self::normalize_features( get_post_meta( $post->ID, self::PLAN_META_PREFIX . 'features', true ) );

        return array(
            'id'             => (int) $post->ID,
            'slug'           => (string) $post->post_name,
            'name'           => (string) $post->post_title,
            'status'         => (string) $post->post_status,
            'published'      => 'publish' === $post->post_status,
            'price'          => $price,
            'currency'       => null,
            'catalog_valid'  => null !== $price && null !== $duration_days && null !== $limits['listings'] && null !== $limits['featured'] && null !== $limits['images'] && null !== $features,
            'duration_days'  => $duration_days,
            'limits'         => $limits,
            'features'       => $features,
        );
    }

    private static function empty_entitlement( $user_id ) {
        return array(
            'user_id'        => $user_id,
            'plan_id'        => null,
            'legacy_plan_id' => null,
            'status'         => 'inactive',
            'stored_status'  => null,
            'active'         => false,
            'is_paid_plan'   => null,
            'paid_active'    => false,
            'payment_status' => 'unconfirmed',
            'starts_at'      => null,
            'ends_at'        => null,
            'period_valid'   => false,
            'reason'         => 'invalid_user',
            'plan'           => null,
            'benefits'       => null,
        );
    }

    private static function normalize_integer( $value ) {
        if ( is_int( $value ) ) {
            return $value < 0 ? null : $value;
        }
        if ( ! is_string( $value ) && ! is_float( $value ) ) {
            return null;
        }

        $value = trim( (string) $value );
        if ( ! preg_match( '/^\d+$/D', $value ) ) {
            return null;
        }

        $digits = ltrim( $value, '0' );
        if ( '' === $digits ) {
            return 0;
        }
        $maximum = (string) PHP_INT_MAX;
        if ( strlen( $digits ) > strlen( $maximum ) || ( strlen( $digits ) === strlen( $maximum ) && strcmp( $digits, $maximum ) > 0 ) ) {
            return null;
        }

        return (int) $digits;
    }

    private static function normalize_key( $value ) {
        return is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
    }

    private static function normalize_price( $value ) {
        if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
            return null;
        }

        $value = trim( (string) $value );
        if ( ! preg_match( '/^\d+(?:\.\d{1,2})?$/D', $value ) ) {
            return null;
        }

        $parts   = explode( '.', $value, 2 );
        $whole   = ltrim( $parts[0], '0' );
        $whole   = '' === $whole ? '0' : $whole;
        $decimal = isset( $parts[1] ) ? str_pad( $parts[1], 2, '0' ) : '00';
        if ( strlen( $whole ) > strlen( (string) PHP_INT_MAX ) || ( strlen( $whole ) === strlen( (string) PHP_INT_MAX ) && strcmp( $whole, (string) PHP_INT_MAX ) > 0 ) ) {
            return null;
        }

        return $whole . '.' . $decimal;
    }

    private static function normalize_features( $value ) {
        if ( is_string( $value ) ) {
            $value = preg_split( '/[,;]+/', $value );
        }
        if ( ! is_array( $value ) ) {
            return null;
        }

        $features = array();
        foreach ( $value as $feature ) {
            if ( ! is_scalar( $feature ) ) {
                return null;
            }
            $feature = sanitize_key( trim( (string) $feature ) );
            if ( '' !== $feature ) {
                $features[] = $feature;
            }
        }

        return array_values( array_unique( $features ) );
    }

    private static function parse_datetime( $value ) {
        if ( ! is_string( $value ) || '' === trim( $value ) ) {
            return null;
        }
        $value = trim( $value );

        if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value ) ) {
            $date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, wp_timezone() );
            $errors = DateTimeImmutable::getLastErrors();
            if ( ! $date || ( false !== $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) || $date->format( 'Y-m-d H:i:s' ) !== $value ) {
                return null;
            }

            return $date->getTimestamp();
        }

        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value ) ) {
            return null;
        }

        try {
            return ( new DateTimeImmutable( $value ) )->getTimestamp();
        } catch ( Exception $exception ) {
            return null;
        }
    }
}
