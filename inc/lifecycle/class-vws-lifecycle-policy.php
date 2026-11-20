<?php
/**
 * Versioned, side-effect-free trial and free-project policy.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Policy never grants ownership, changes plans or treats absent history as proof. */
class VWS_Lifecycle_Policy {
	const VERSION = 1;
	const DAY     = 86400;

	/** Runtime defaults; creating a definition does not opt a plan in. */
	public static function defaults() {
		return array(
			'version'              => 1,
			'enabled'              => false,
			'initial_days'         => 60,
			'renewal_days'         => 30,
			'renewal_limit'        => 2,
			'inactive_days'        => 30,
			'warning_days'         => 5,
			'legacy_inactive_days' => 90,
			'free_limit'           => 3,
			'fallback_plan'        => 0,
			'end_action'           => 'suspend',
			'require_domain'       => true,
		);
	}

	/** Parse the small explicit plan contract; no plan-name or arbitrary-property inference. */
	public static function from_properties( $properties ) {
		if ( ! is_array( $properties ) ) {
			return new WP_Error( 'vws_trial_policy', __( 'Trial plan properties must be a JSON object.', 'live-support-tickets' ) );
		}
		$policy = self::defaults();
		if ( array_key_exists( 'vws_trial_end', $properties ) ) {
			if ( ! in_array( $properties['vws_trial_end'], array( 'suspend', 'free_plan' ), true ) ) {
				return new WP_Error( 'vws_trial_policy', __( 'Select a valid trial end action.', 'live-support-tickets' ) );
			}
			$policy['end_action'] = $properties['vws_trial_end'];
		}
		foreach ( array(
			'vws_trial_enabled'   => 'enabled',
			'vws_domain_required' => 'require_domain',
		) as $key => $target ) {
			if ( array_key_exists( $key, $properties ) ) {
				if ( ! in_array( $properties[ $key ], array( true, false, 0, 1, '0', '1' ), true ) ) {
					return new WP_Error( 'vws_trial_policy', __( 'Trial toggles must be true or false.', 'live-support-tickets' ) );
				}
				$policy[ $target ] = in_array( $properties[ $key ], array( true, 1, '1' ), true );
			}
		}
		$numbers = array(
			'vws_trial_days'             => array( 'initial_days', 1, 3650 ),
			'vws_trial_renew_days'       => array( 'renewal_days', 0, 3650 ),
			'vws_trial_renew_limit'      => array( 'renewal_limit', 0, 100 ),
			'vws_inactivity_days'        => array( 'inactive_days', 0, 3650 ),
			'vws_warning_days'           => array( 'warning_days', 0, 365 ),
			'vws_legacy_inactivity_days' => array( 'legacy_inactive_days', 0, 3650 ),
			'vws_free_accounts'          => array( 'free_limit', 0, 100 ),
			'vws_trial_fallback_plan'    => array( 'fallback_plan', 0, 2147483647 ),
		);
		foreach ( $numbers as $key => $spec ) {
			if ( ! array_key_exists( $key, $properties ) ) {
				continue;
			}
			$value = $properties[ $key ];
			if ( ! ( is_int( $value ) || is_string( $value ) ) || ! preg_match( '/\A(?:0|[1-9][0-9]{0,9})\z/', (string) $value ) || (int) $value < $spec[1] || (int) $value > $spec[2] ) {
				/* translators: %s: a fixed trial-policy property key. */
				return new WP_Error( 'vws_trial_policy', sprintf( __( 'Invalid trial policy value for %s.', 'live-support-tickets' ), $key ) );
			}
			$policy[ $spec[0] ] = (int) $value;
		}
		if ( 0 === $policy['renewal_days'] ) {
			// Keep the v1 snapshot readable by the existing streaming runtime.
			$policy['renewal_days'] = self::defaults()['renewal_days'];
			$policy['renewal_limit'] = 0;
		}
		return $policy;
	}

	/** Validate stored policy snapshots before they can affect admission or renewal. */
	public static function snapshot( $policy ) {
		if ( ! is_array( $policy ) || 1 !== ( $policy['version'] ?? null ) || ! is_bool( $policy['enabled'] ?? null ) || ! is_bool( $policy['require_domain'] ?? null ) ) {
			return new WP_Error( 'vws_trial_policy', __( 'Trial policy snapshot needs review.', 'live-support-tickets' ) ); }
		$map        = array(
			'enabled'              => 'vws_trial_enabled',
			'require_domain'       => 'vws_domain_required',
			'initial_days'         => 'vws_trial_days',
			'renewal_days'         => 'vws_trial_renew_days',
			'renewal_limit'        => 'vws_trial_renew_limit',
			'inactive_days'        => 'vws_inactivity_days',
			'warning_days'         => 'vws_warning_days',
			'legacy_inactive_days' => 'vws_legacy_inactivity_days',
			'free_limit'           => 'vws_free_accounts',
			'fallback_plan'        => 'vws_trial_fallback_plan',
		);
		$properties = array( 'vws_trial_end' => $policy['end_action'] ?? 'suspend' );
		foreach ( $map as $key => $property ) {
			if ( ! array_key_exists( $key, $policy ) ) {
				return new WP_Error( 'vws_trial_policy', __( 'Trial policy snapshot is incomplete.', 'live-support-tickets' ) );
			} $properties[ $property ] = $policy[ $key ]; }
		return self::from_properties( $properties );
	}

	/** Canonical host identity; a valid result still does not prove domain ownership. */
	public static function domain( $input ) {
		if ( ! is_string( $input ) || strlen( $input ) > 2048 || trim( $input ) !== $input || preg_match( '/[\x00-\x20\\\\]/', $input ) ) {
			return self::domain_error();
		}
		$url   = strpos( $input, '://' ) === false ? 'https://' . $input : $input;
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || ( isset( $parts['port'] ) && ! in_array( $parts['port'], array( 80, 443 ), true ) ) ) {
			return self::domain_error();
		}
		$host = strtolower( rtrim( $parts['host'] ?? '', '.' ) );
		if ( function_exists( 'idn_to_ascii' ) ) {
			$ascii = idn_to_ascii( $host, IDNA_USE_STD3_RULES | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ | IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46 );
			if ( false === $ascii ) {
				return self::domain_error();
			}
			$host = strtolower( $ascii );
		}
		if ( str_starts_with( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		if ( strlen( $host ) > 253 || strpos( $host, '.' ) === false || preg_match( '/\.[0-9]+\z/', $host ) || filter_var( $host, FILTER_VALIDATE_IP ) || ! filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) || preg_match( '/\.(?:localhost|local|internal|invalid|test)\z/', $host ) ) {
			return self::domain_error();
		}
		return $host;
	}

	/** A proof request must target the exact public HTTPS site, with no redirects. */
	public static function site( $input ) {
		$domain = self::domain( $input );
		if ( is_wp_error( $domain ) ) {
			return $domain;
		}
		$url = strpos( $input, '://' ) === false ? 'https://' . $input : $input;
		$p   = wp_parse_url( $url );
		if ( 'https' !== strtolower( $p['scheme'] ) || ( isset( $p['port'] ) && 443 !== $p['port'] ) || preg_match( '#(?:^|/)(?:\.|\.\.)(?:/|$)#', rawurldecode( $p['path'] ?? '' ) ) ) {
			return self::domain_error();
		}
		return rtrim( $url, '/' ) . '/';
	}

	/** Plain error; native HTML and REST handlers escape/serialize at their final boundary. */
	private static function domain_error() {
		return new WP_Error( 'vws_domain', __( 'Enter a public website domain or HTTPS site URL without credentials, a query or a custom port.', 'live-support-tickets' ) );
	}

	/** Evaluate one canonical enrollment at a trusted server time. */
	public static function evaluate( $record, $policy, $now, $current_plan, $enforcement = false, $other_suspension = false ) {
		$out = array(
			'contract'           => 1,
			'state'              => 'legacy',
			'reason'             => '',
			'enforced'           => false,
			'due_at'             => 0,
			'remaining_seconds'  => null,
			'renewable'          => false,
			'renewals_remaining' => 0,
		);
		if ( $other_suspension ) {
			return array_replace(
				$out,
				array(
					'state'  => 'paused',
					'reason' => 'other_suspension',
				)
			);
		}
		if ( ! $enforcement || ! is_array( $record ) || ! $record || empty( $policy['enabled'] ) ) {
			return $out;
		}
		if ( ! is_int( $now ) || $now < 1 || (int) ( $record['version'] ?? 0 ) !== 1 || (int) ( $record['plan_id'] ?? 0 ) < 1 || is_wp_error( self::snapshot( $policy ) ) ) {
			return array_replace(
				$out,
				array(
					'state'  => 'unavailable',
					'reason' => 'invalid_lifecycle',
				)
			);
		}
		if ( (int) ( $record['plan_id'] ?? 0 ) !== (int) $current_plan ) {
			return array_replace( $out, array( 'state' => 'plan_changed' ) );
		}
		$out['enforced'] = true;
		if ( ! empty( $record['self_paused'] ) ) {
			return array_replace(
				$out,
				array(
					'state'  => 'paused',
					'reason' => 'self_paused',
				)
			);
		}
		if ( ! empty( $policy['require_domain'] ) && empty( $record['verified_at'] ) ) {
			return array_replace(
				$out,
				array(
					'state'  => 'verification_required',
					'reason' => 'domain_unverified',
				)
			);
		}
		$start = (int) ( $record['starts_at'] ?? 0 );
		$until = (int) ( $record['expires_at'] ?? 0 );
		if ( $start < 1 || $until <= $start || $start > $now + 300 ) {
			return array_replace(
				$out,
				array(
					'state'  => 'unavailable',
					'reason' => 'invalid_dates',
				)
			);
		}
		$used                      = max( 0, (int) ( $record['renewals'] ?? 0 ) );
		$out['renewals_remaining'] = max( 0, $policy['renewal_limit'] - $used );
		$last                      = (int) ( $record['last_activity_at'] ?? 0 );
		if ( $last > $now + 300 || (int) ( $record['renewed_at'] ?? 0 ) > $now + 300 ) {
			return array_replace(
				$out,
				array(
					'state'  => 'unavailable',
					'reason' => 'activity_clock_review',
				)
			);
		}
		$anchor                   = max( $start, $last, (int) ( $record['renewed_at'] ?? 0 ) );
		$inactive                 = $policy['inactive_days'] ? $anchor + $policy['inactive_days'] * self::DAY : 0;
		$due                      = $inactive ? min( $until, $inactive ) : $until;
		$reason                   = $due === $until ? 'trial_expired' : 'inactive';
		$out['due_at']            = $due;
		$out['remaining_seconds'] = max( 0, $due - $now );
		if ( $due <= $now ) {
			return array_replace(
				$out,
				array(
					'state'     => 'paused',
					'reason'    => $reason,
					'renewable' => $out['renewals_remaining'] > 0,
				)
			);
		}
		return array_replace( $out, array( 'state' => $policy['warning_days'] && $due - $now <= $policy['warning_days'] * self::DAY ? 'warning' : 'active' ) );
	}

	/** Pure new renewal dates; authority and durable CAS/idempotence belong to the store/controller. */
	public static function renewal( $record, $policy, $now, $current_plan, $administrator = false, $days = null, $other_suspension = false ) {
		$state = self::evaluate( $record, $policy, $now, $current_plan, true, $other_suspension );
		if ( ! $administrator && empty( $state['renewable'] ) ) {
			return new WP_Error( 'vws_trial_renewal', __( 'This account is not eligible for an automatic trial renewal. Contact support or review upgrade options.', 'live-support-tickets' ) );
		}
		if ( $administrator && ( ! in_array( $state['state'], array( 'active', 'warning', 'paused' ), true ) || in_array( $state['reason'], array( 'other_suspension', 'self_paused' ), true ) ) ) {
			return new WP_Error( 'vws_trial_renewal', __( 'Resolve the independent suspension or plan change before renewing this trial.', 'live-support-tickets' ) );
		}
		$period = $administrator ? $days : $policy['renewal_days'];
		if ( ! is_int( $period ) || $period < 1 || $period > 3650 ) {
			return new WP_Error( 'vws_trial_renewal', __( 'Choose a renewal period between one and 3650 days.', 'live-support-tickets' ) );
		}
		return array_replace(
			$record,
			array(
				'expires_at'   => max( $now, (int) $record['expires_at'] ) + $period * self::DAY,
				'renewed_at'   => $now,
				'renewals'     => (int) ( $record['renewals'] ?? 0 ) + ( $administrator ? 0 : 1 ),
				'state'        => 'active',
				'pause_reason' => '',
			)
		);
	}
}
