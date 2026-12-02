<?php
/**
 * Plugin Name: WooCommerce GBP Rate Sync
 * Description: Syncs WooCommerce exchange rates against GBP every 6 hours using WP transients.
 * Version: 1.0.2
 * Author: Ahmar Saddique
 * Author URI: https://ahmarsaddiquedev.vercel.app/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DD_GBP_RATES_TRANSIENT', 'dd_gbp_rates_cache' );
define( 'DD_GBP_RATES_FALLBACK', 'dd_gbp_rates_last_good' );
define( 'DD_GBP_CRON_HOOK', 'dd_sync_gbp_exchange_rates' );

// Register a 6-hour cron interval.
add_filter( 'cron_schedules', function ( $schedules ) {
	if ( ! isset( $schedules['six_hours'] ) ) {
		$schedules['six_hours'] = array(
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => 'Every 6 Hours',
		);
	}
	return $schedules;
} );

// Schedule the sync event if missing.
add_action( 'init', function () {
	if ( ! wp_next_scheduled( DD_GBP_CRON_HOOK ) ) {
		wp_schedule_event( time(), 'six_hours', DD_GBP_CRON_HOOK );
	}
} );

// Manual refresh for admins during QA (?force_rate_sync=1).
add_action( 'init', function () {
	if ( empty( $_GET['force_rate_sync'] ) || '1' !== $_GET['force_rate_sync'] ) {
		return;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	delete_transient( DD_GBP_RATES_TRANSIENT );
	dd_fetch_gbp_exchange_rates();
} );

add_action( DD_GBP_CRON_HOOK, 'dd_fetch_gbp_exchange_rates' );

function dd_fetch_gbp_exchange_rates() {
	$cached = get_transient( DD_GBP_RATES_TRANSIENT );
	if ( is_array( $cached ) && ! empty( $cached ) ) {
		return $cached;
	}

	$res = wp_remote_get( 'https://open.er-api.com/v6/latest/GBP', array(
		'timeout' => 8,
	) );

	if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
		return get_option( DD_GBP_RATES_FALLBACK, array() );
	}

	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $data['rates'] ) || ! is_array( $data['rates'] ) ) {
		return get_option( DD_GBP_RATES_FALLBACK, array() );
	}

	$rates = array();
	foreach ( $data['rates'] as $code => $value ) {
		$clean_code = strtoupper( preg_replace( '/[^A-Za-z]/', '', $code ) );
		if ( strlen( $clean_code ) === 3 && is_numeric( $value ) && $value > 0 ) {
			$rates[ $clean_code ] = round( (float) $value, 4 );
		}
	}

	if ( ! empty( $rates ) ) {
		set_transient( DD_GBP_RATES_TRANSIENT, $rates, 6 * HOUR_IN_SECONDS );
		update_option( DD_GBP_RATES_FALLBACK, $rates, false );
	}

	return $rates;
}

// Feed synced rate into WooCommerce currency conversion.
add_filter( 'woocommerce_currency_exchange_rate', function ( $rate, $currency ) {
	$rates = dd_fetch_gbp_exchange_rates();
	$code  = strtoupper( trim( (string) $currency ) );

	if ( isset( $rates[ $code ] ) && $rates[ $code ] > 0 ) {
		return $rates[ $code ];
	}

	return $rate;
}, 20, 2 );
