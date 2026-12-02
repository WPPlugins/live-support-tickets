<?php
/** Read-only connected project binding and ordinary free-trial fallback. */
defined( 'ABSPATH' ) || exit;

final class VWS_CRM_Connected_Projects {
	private const MAX_PRODUCTS = 100;

	private static function settings() {
		return (array) get_option( 'vws_connect_bonus_v1', array() ); // Read existing connection form mappings.
	}

	/** Use saved rules only. The prior per-site bonus map also serves as the old allowlist. */
	public static function products(): array {
		$config = self::settings();
		$plans  = is_array( $config['plugins'] ?? null ) ? $config['plugins'] : array();
		$list   = is_array( $config['products'] ?? null ) ? $config['products'] : array_map( 'strval', array_keys( $plans ) );
		$result = array();
		foreach ( array_slice( $list, 0, self::MAX_PRODUCTS ) as $slug ) {
			if ( self::product_slug( $slug ) ) {
				$result[ $slug ] = true;
			}
		}
		return $result;
	}

	public static function registration_form( string $slug, array $names ): string {
		$config = self::settings();
		foreach ( array( $config['registration_forms'][ $slug ] ?? '', $config['default_form'] ?? '', 'Register' ) as $name ) {
			if ( is_string( $name ) && in_array( $name, $names, true ) ) {
				return $name;
			}
		}
		return 'Register';
	}

	public static function product_slug( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\A[a-z0-9][a-z0-9-]{0,99}\z/', $value );
	}

	private static function fail( $message, string $reason = 'bonus_unavailable', int $status = 409 ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught at REST or escaped at the HTML boundary.
		throw new VWS_Lifecycle_Error( $message, $reason, $status );
	}

	public static function classification( array $properties, int $id, int $default_id ): string {
		$type = $properties['vws_plan_type'] ?? '';
		if ( in_array( $type, array( 'free', 'paid' ), true ) ) {
			return $type;
		}
		if ( '' !== $type ) {
			return 'unclassified';
		}
		$policy = VWS_Lifecycle_Policy::from_properties( $properties );
		return $id === $default_id || ( ! is_wp_error( $policy ) && $policy['enabled'] ) ? 'free' : 'unclassified';
	}

	/** Existing Developer projects remain a valid bonus fallback after trial cutover. */
	public static function base_classification( VWS_Lifecycle_Store $store, array $properties, int $id, int $default ): string {
		$prior = VWS_Account_Quota::prior_free_plans( $store->config() );
		return self::classification( $properties, $id, in_array( $id, $prior, true ) ? $id : $default );
	}

	public static function plan( VWS_Lifecycle_Store $store, int $id ): array {
		$row   = $store->query( 'SELECT id,name,properties FROM plans WHERE id=? LIMIT 1', 'i', array( $id ) )['rows'][0] ?? null;
		$props = $row ? json_decode( $row['properties'], true ) : null;
		if ( ! is_array( $props ) ) {
			self::fail( __( 'The selected plan needs administrator review.', 'live-support-tickets' ) );
		}
		$row['props'] = $props;
		return $row;
	}

	/** Only an exact, unique match can participate. Legacy names and stored domain hints are checked without transferring ownership. */
	public static function locate( VWS_Lifecycle_Store $store, string $domain, int $contact ): int {
		$rows = $store->query( 'SELECT id,contactId,domain,name,meta,properties FROM accounts WHERE domain=? OR domain="" OR domain IS NULL LIMIT 5001', 's', array( $domain ) )['rows'];
		if ( count( $rows ) > 5000 ) {
			self::fail( __( 'Review the existing domain inventory before offering trials.', 'live-support-tickets' ) );
		}
		$ids = array();
		foreach ( $rows as $row ) {
			$meta  = VWliveSupport::accessDecodeArray( $row['meta'] );
			$props = VWliveSupport::accessDecodeArray( $row['properties'] );
			$hints = $row['domain'] ? array( $row['domain'] ) : array( $row['name'], $meta['domain'] ?? '', $props['loginURL'] ?? '' );
			foreach ( $hints as $hint ) {
				if ( VWS_Lifecycle_Policy::domain( $hint ) === $domain ) {
					if ( (int) $row['contactId'] !== $contact ) {
						self::fail( __( 'An existing account for this domain needs an ownership review.', 'live-support-tickets' ) );
					}
					$ids[] = (int) $row['id'];
					break;
				}
			}
		}
		if ( count( $ids ) > 1 ) {
			self::fail( __( 'More than one account uses this domain. Ask support to review the accounts.', 'live-support-tickets' ) );
		}
		return $ids[0] ?? 0;
	}

	public static function verified( VWS_Lifecycle_Store $store, array $session, string $token ): string {
		$domain = VWS_Lifecycle_Policy::domain( $session['site'] );
		if ( is_wp_error( $domain ) ) {
			self::fail( __( 'Verify this website before reviewing bonuses.', 'live-support-tickets' ) );
		}
		$row  = $store->query( 'SELECT contact_id,site_url,verified_at,meta FROM vws_lifecycle_sites WHERE domain=? AND plugin=?', 'ss', array( $domain, $session['plugin'] ) )['rows'][0] ?? null;
		$meta = $row ? json_decode( $row['meta'], true ) : null;
		if ( empty( $session['contact_hash'] ) || ! is_array( $meta ) || ! $row || (int) $row['contact_id'] !== $session['contact_id'] || $row['site_url'] !== $session['site'] || empty( $row['verified_at'] ) || ! hash_equals( hash( 'sha256', $token ), (string) ( $meta['bonus_proof'] ?? '' ) ) ) {
			self::fail( __( 'Verify this website before reviewing bonuses.', 'live-support-tickets' ) );
		}
		return $domain;
	}

	/** Optional account status after the site proof for this connection succeeds. */
	public static function connected_account( VWS_Lifecycle_Store $store, array $session, string $token = '', bool $classify = false ): ?array {
		try {
			if ( ! $store->config()['prepared'] || ! $token ) {
				return null;
			}
			$domain = self::verified( $store, $session, $token );
			$id     = self::locate( $store, $domain, $session['contact_id'] );
			if ( ! $id ) {
				return null;
			}
			$account = $store->account( $id, $session['contact_id'] );
			$status  = $classify ? VWS_Lifecycle::summary( $store, $account ) : $store->status( $account );
			return array(
				'name'   => $account['plan_name'] ?? '',
				'state'  => $status['state'],
				'due_at' => $status['due_at'],
			) + ( $classify ? array( 'quota_applies' => $status['quota_applies'] ) : array() );
		} catch ( VWS_Lifecycle_Error $e ) {
			return null;
		}
	}

	public static function write_record( VWS_Lifecycle_Store $store, int $id, int $contact, int $plan, string $domain, array $policy, int $start, int $end, int $renewed, int $renewals, array $details, ?array $previous ): void {
		$values = array( $plan, $contact, $start, $end, $renewed, $renewals, $start, $domain, wp_json_encode( $policy ), wp_json_encode( $details ), $id );
		if ( $previous ) {
			$store->query( 'UPDATE vws_lifecycle_records SET plan_id=?,contact_id=?,state="active",pause_reason="",starts_at=?,expires_at=?,renewed_at=?,renewals=?,verified_at=?,domain=?,policy=?,details=?,revision=revision+1,updated=UNIX_TIMESTAMP() WHERE object_kind="account" AND object_id=?', 'iiiiiiisssi', $values );
			return;
		}
		$store->query( 'INSERT INTO vws_lifecycle_records (plan_id,contact_id,starts_at,expires_at,renewed_at,renewals,verified_at,domain,policy,details,object_id,object_kind,state,created,updated) VALUES (?,?,?,?,?,?,?,?,?,?,?,"account","active",UNIX_TIMESTAMP(),UNIX_TIMESTAMP())', 'iiiiiiisssi', $values );
	}

	/** Invoked only under the worker's account lock and transaction. */
	public static function expire( VWS_Lifecycle_Store $store, array $a, ?array $record ): bool {
		if ( ! $record || $record['contact_id'] !== (int) $a['contactId'] ) {
			return false;
		}
		if ( ! empty( $record['details']['connect_bonus'] ) || $record['plan_id'] !== (int) $a['planId'] ||
			! $record['verified_at'] || $record['expires_at'] > $store->now() || 'free_plan' !== ( $record['policy']['end_action'] ?? '' ) ) {
			return false;
		}
		$default = VWS_Account_Quota::free_plan( $store );
		$target  = (int) ( $record['policy']['fallback_plan'] ?: $default );
		$base    = self::plan( $store, $target );
		if ( $target === $record['plan_id'] || 'free' !== self::base_classification( $store, $base['props'], $target, $default ) ) {
			self::fail( __( 'The free fallback plan needs administrator review.', 'live-support-tickets' ), 'lifecycle_properties' );
		}
		$base_policy = VWS_Lifecycle_Policy::from_properties( $base['props'] );
		if ( is_wp_error( $base_policy ) || 'suspend' !== $base_policy['end_action'] ) {
			self::fail( __( 'The free fallback policy needs administrator review.', 'live-support-tickets' ), 'lifecycle_properties' );
		}

		if ( $base_policy['enabled'] ) {
			$at = $record['expires_at'];
			self::write_record( $store, (int) $a['id'], (int) $a['contactId'], $target, $record['domain'], $base_policy, $at, $at + $base_policy['initial_days'] * DAY_IN_SECONDS, 0, 0, array(), $record );
		}
		$store->query( 'UPDATE accounts SET planId=? WHERE id=? AND planId=?', 'iii', array( $target, (int) $a['id'], $record['plan_id'] ) );
		return true;
	}
}
