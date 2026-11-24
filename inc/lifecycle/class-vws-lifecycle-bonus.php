<?php
/**
 * Reviewed account-plan incentives and timed fallback.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Offer review, transactional switches and account trial expiry. */
final class VWS_Lifecycle_Bonus {
	const OPTION  = 'vws_connect_bonus_v1';
	const MAX_PRODUCTS = 100;

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_vws_connect_bonus', array( __CLASS__, 'admin_post' ) );
	}

	public static function routes() {
		register_rest_route(
			'video-live-support/v1',
			'/connection/bonus',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( 'VWS_Lifecycle_Connection', 'permission' ),
				'callback'            => array( __CLASS__, 'claim_offer' ),
			)
		);
	}

	private static function settings() {
		return (array) get_option( self::OPTION, array() );
	}

	/** Use saved rules only. The prior per-site bonus map also serves as the old allowlist. */
	public static function products(): array {
		$config = self::settings();
		$plans  = is_array( $config['plugins'] ?? null ) ? $config['plugins'] : array();
		$list   = is_array( $config['products'] ?? null ) ? $config['products'] : array_map( 'strval', array_keys( $plans ) );
		$result = array();
		foreach ( array_slice( $list, 0, self::MAX_PRODUCTS ) as $slug ) {
			if ( self::product_slug( $slug ) ) {
				$id = (int) ( $plans[ $slug ] ?? 0 );
				$result[ $slug ] = -1 === $id ? max( 0, (int) ( $config['default_plan'] ?? 0 ) ) : $id;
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

	private static function product_slug( $value ): bool {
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
	private static function base_classification( VWS_Lifecycle_Store $store, array $properties, int $id, int $default ): string {
		$prior = VWS_Account_Quota::prior_free_plans( $store->config() );
		return self::classification( $properties, $id, in_array( $id, $prior, true ) ? $id : $default );
	}

	private static function plan( VWS_Lifecycle_Store $store, int $id ): array {
		$row   = $store->query( 'SELECT id,name,properties FROM plans WHERE id=? LIMIT 1', 'i', array( $id ) )['rows'][0] ?? null;
		$props = $row ? json_decode( $row['properties'], true ) : null;
		if ( ! is_array( $props ) ) {
			self::fail( __( 'The selected plan needs administrator review.', 'live-support-tickets' ) );
		}
		$row['props'] = $props;
		return $row;
	}

	private static function bonus_policy( array $properties, int $id, int $registration ): ?array {
		$policy = VWS_Lifecycle_Policy::from_properties( $properties );
		return 'free' === ( $properties['vws_plan_type'] ?? '' ) && ! is_wp_error( $policy ) &&
			$policy['enabled'] && ! $policy['renewal_limit'] && $id !== $registration ? $policy : null;
	}

	private static function offer_plan( VWS_Lifecycle_Store $store, int $id ): array {
		$row = self::plan( $store, $id );
		$policy = self::bonus_policy( $row['props'], $id, VWS_Account_Quota::free_plan( $store ) );
		if ( null === $policy ) {
			self::fail( __( 'A bonus needs an explicitly Free trial plan with renewals disabled, separate from the registration plan.', 'live-support-tickets' ) );
		}
		$row['policy'] = $policy;
		return $row;
	}

	/** Display only enabled catalogue items included by the exact offer plan. */
	private static function included_downloads( array $properties ): array {
		$labels = array();
		foreach ( (array) ( VWliveSupport::getOptions()['downloadsCatalog'] ?? array() ) as $download ) {
			if ( ! is_array( $download ) ) {
				continue;
			}
			$access = $download['access'] ?? '';
			$name   = $download['name'] ?? '';
			if ( ! empty( $download['disabled'] ) || ! is_string( $access ) || '' === $access || ! is_string( $name ) || ! is_numeric( $properties[ $access ] ?? null ) || (float) $properties[ $access ] <= 0 ) {
				continue;
			}
			$labels[] = sanitize_text_field( $name );
			if ( count( $labels ) >= 20 ) {
				break;
			}
		}
		return array_values( array_unique( $labels ) );
	}

	private static function enabled( VWS_Lifecycle_Store $store ): bool {
		$config = $store->config();
		return ! empty( self::settings()['enabled'] ) && ( $config['enabled'] || $config['bonus_only'] );
	}

	/** Only an exact, unique match can participate. Legacy names and stored domain hints are checked without transferring ownership. */
	private static function locate( VWS_Lifecycle_Store $store, string $domain, int $contact ): int {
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

	private static function unused( VWS_Lifecycle_Store $store, string $domain, int $id, int $plan ): string {
		$key  = hash( 'sha256', 'connect-bonus-v1|' . $domain . '|' . $plan );
		$used = $store->query( 'SELECT request_key FROM vws_lifecycle_operations WHERE request_key=? OR (operation="connect_bonus" AND object_kind="account" AND object_id=? AND input_hash=?) LIMIT 1', 'sis', array( $key, $id, hash( 'sha256', (string) $plan ) ) )['rows'];
		if ( $used ) {
			self::fail( __( 'This bonus plan has already been used for this account or domain.', 'live-support-tickets' ) );
		}
		return $key;
	}

	private static function source( VWS_Lifecycle_Store $store, array $account, ?array $record, int $bonus ): void {
		$base  = (int) $account['planId'];
		$org = VWS_Account_Quota::identity( (int) $account['contactId'] )['organization_id'];
		$default = VWS_Account_Quota::registration_plan( $store, $org )['id'];
		$state = $store->status( $account, $record );
		if ( ( $record && ( $record['contact_id'] !== (int) $account['contactId'] || ( $record['plan_id'] !== $base && empty( $record['details']['connect_bonus_completed'] ) ) ) ) || ! (int) $account['native_plan_id'] || $base === $bonus || 'free' !== self::base_classification( $store, $account['plan_properties'], $base, $default ) || ( $record && ! empty( $record['details']['connect_bonus'] ) && $record['plan_id'] === $base ) || ! in_array( $state['state'], array( 'active', 'warning', 'legacy', 'verification_required' ), true ) ) {
			self::fail( __( 'Only an eligible free account or a current trial can switch to this bonus.', 'live-support-tickets' ) );
		}
	}

	private static function verified( VWS_Lifecycle_Store $store, array $session, string $token ): string {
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

	private static function preview( VWS_Lifecycle_Store $store, array $session, string $token ): array {
		$id = self::products()[ $session['plugin'] ] ?? 0;
		if ( ! self::enabled( $store ) || ! $id ) {
			self::fail( __( 'A bonus trial is currently unavailable for this connection.', 'live-support-tickets' ) );
		}
		$domain     = self::verified( $store, $session, $token );
		try {
			$plan = self::offer_plan( $store, $id );
		} catch ( VWS_Lifecycle_Error $e ) {
			$fallback = (int) ( self::settings()['default_plan'] ?? 0 );
			if ( $fallback < 1 || $fallback === $id ) {
				throw $e;
			}
			$plan = self::offer_plan( $store, $fallback );
			$id = $fallback;
		}
		$account_id = self::locate( $store, $domain, $session['contact_id'] );
		$record     = $account_id ? $store->record( 'account', $account_id ) : null;
		$a          = $account_id ? $store->account( $account_id, $session['contact_id'] ) : null;
		if ( $a ) {
			self::source( $store, $a, $record, $id );
		}
		self::unused( $store, $domain, $account_id, $id );
		$org = VWS_Account_Quota::identity( (int) $session['contact_id'] )['organization_id'];
		$default = VWS_Account_Quota::registration_plan( $store, $org )['id'];
		$base = self::plan( $store, $a ? (int) $a['planId'] : $default );
		if ( 'free' !== self::base_classification( $store, $base['props'], (int) $base['id'], $default ) ) {
			self::fail( __( 'The free registration plan needs review.', 'live-support-tickets' ) );
		}
		$proof = hash_hmac( 'sha256', wp_json_encode( array( $session, $domain, $account_id, $id, $plan['properties'], $base['id'], $base['properties'], $record['revision'] ?? 0, $store->config()['revision'], hash( 'sha256', $token ) ) ), wp_salt( 'auth' ) );
		return array(
			'key'                => $proof,
			'account'            => $account_id,
			'name'               => $plan['name'],
			'base_name'          => $base['name'],
			'plan_id'            => $id,
			'days'               => $plan['policy']['initial_days'],
			'returns_to_free'    => 'free_plan' === $plan['policy']['end_action'],
			'included_downloads' => self::included_downloads( $plan['props'] ),
			'domain'             => $domain,
		);
	}

	/** Optional account status after the site proof for this connection succeeds. */
	public static function connected_account( VWS_Lifecycle_Store $store, array $session, string $token = '' ): ?array {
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
			$status  = $store->status( $account );
			return array(
				'name'   => $account['plan_name'] ?? '',
				'state'  => $status['state'],
				'due_at' => $status['due_at'],
			);
		} catch ( VWS_Lifecycle_Error $e ) {
			return null;
		}
	}

	public static function offer( VWS_Lifecycle_Store $store, array $session, string $token ): ?array {
		try {
			$offer = self::preview( $store, $session, $token );
			unset( $offer['plan_id'], $offer['domain'] );
			return $offer;
		} catch ( VWS_Lifecycle_Error $e ) {
			return null;
		}
	}

	public static function claim_offer( WP_REST_Request $request ) {
		try {
			$permission = VWS_Lifecycle_Connection::permission( $request );
			if ( is_wp_error( $permission ) ) {
				return $permission;
			}
			$session = $request->get_param( '_vws_connection' );
			$token   = $request->get_param( 'connection_token' );
			$key     = $request->get_param( 'offer' );
			$store   = VWS_Lifecycle_Store::connect();
			try {
				$offer = self::preview( $store, $session, $token );
				if ( ! is_string( $key ) || ! hash_equals( $offer['key'], $key ) ) {
					self::fail( __( 'Review the current offer before approving the switch.', 'live-support-tickets' ) );
				}
				self::activate(
					$store,
					$offer['account'],
					$session['contact_id'],
					$offer['domain'],
					$offer['plan_id'],
					$session['plugin'],
					'',
					static function () use ( $store, $request, $session, $token, $key ) {
						if ( is_wp_error( VWS_Lifecycle_Connection::permission( $request ) ) || ! hash_equals( self::preview( $store, $session, $token )['key'], $key ) ) {
							self::fail( __( 'The site or offer changed. Review the current offer.', 'live-support-tickets' ) );
						}
					}
				);
				return VWS_Lifecycle_Connection::status( $request );
			} finally {
				$store->close();
			}
		} catch ( VWS_Lifecycle_Error $e ) {
			return new WP_Error( $e->reason, $e->getMessage(), array( 'status' => $e->getCode() ) );
		}
	}

	/** One locked transaction covers account creation/switch, the plan snapshot and redemption history. */
	private static function activate( VWS_Lifecycle_Store $store, int $id, int $contact_id, string $domain, int $plan_id, string $source, string $reason, ?callable $review = null ): void {
		$identity = VWS_Account_Quota::identity( $contact_id );
		$scopes   = VWS_Account_Quota::scopes( $identity, array( 'domain:' . $domain, 'account:' . $id, 'bonus-policy' ) );
		$changed  = $store->locks(
			$scopes,
			static function () use ( $store, $id, $contact_id, $domain, $plan_id, $source, $reason, $identity, $review ) {
				return $store->transaction(
					static function () use ( $store, $id, $contact_id, $domain, $plan_id, $source, $reason, $identity, $review ) {
						wp_cache_delete( self::OPTION, 'options' );
						VWS_Account_Quota::unchanged( $identity );
						VWS_Lifecycle::contact( $contact_id );
						if ( ! self::enabled( $store ) ) {
							self::fail( __( 'Bonus activation and trial enforcement must be enabled first.', 'live-support-tickets' ) );
						}
						$config = $store->config();
						if ( true === ( $config['settings']['connect_bonus_only'] ?? false ) && ! $review ) {
							self::fail( __( 'This bonus must be accepted by the verified customer in Connect.', 'live-support-tickets' ), 'bonus_customer_only', 403 );
						}
						if ( $review ) {
							$review();
						}
						$a     = $id ? $store->account( $id, $contact_id, true ) : null;
						$match = self::locate( $store, $domain, $contact_id );
						if ( $id !== $match ) {
							self::fail( __( 'The website account changed. Review the current account.', 'live-support-tickets' ) );
						}
						$offer   = self::offer_plan( $store, $plan_id );
						$key     = self::unused( $store, $domain, $id, $plan_id );
						$record  = $a ? $store->record( 'account', $id, true ) : null;
						$now     = $store->now();
						$default = VWS_Account_Quota::registration_plan( $store, $identity['organization_id'], $config )['id'];
						$base    = self::plan( $store, $a ? (int) $a['planId'] : $default );
						$policy  = $offer['policy'];
						if ( 'free' !== self::base_classification( $store, $base['props'], (int) $base['id'], $default ) ) {
							self::fail( __( 'The free registration plan needs review.', 'live-support-tickets' ) );
						}
						if ( $a ) {
							self::source( $store, $a, $record, $plan_id );
						} else {
							VWS_Account_Quota::admit( $store, $contact_id );
							$token = 'vws-bonus-' . bin2hex( random_bytes( 24 ) );
							$id    = $store->query( 'INSERT INTO accounts (name,token,properties,planId,meta,contactId,organizationId,created,domain) VALUES (?,?,"{}",?,"{}",?,?,?,?)', 'ssiiiis', array( $domain, $token, $base['id'], $contact_id, $identity['organization_id'], $now, $domain ) )['insert_id'];
							$a     = $store->account( $id, $contact_id, true );
						}
						$store->claim( $domain, $id, $contact_id, 'connect_bonus' );
						$resume = null;
						if ( 'free_plan' === $policy['end_action'] ) {
							$base_policy = VWS_Lifecycle_Policy::from_properties( $base['props'] );
							if ( is_wp_error( $base_policy ) || 'suspend' !== $base_policy['end_action'] || 'free' !== self::base_classification( $store, $base['props'], (int) $base['id'], $default ) ) {
								self::fail( __( 'The original free plan needs administrator review.', 'live-support-tickets' ) );
							}
							if ( $record && $record['plan_id'] === (int) $base['id'] && $record['policy']['enabled'] ) {
								$resume                   = $record;
								$resume['remaining']      = $record['verified_at'] ? max( 0, $record['expires_at'] - $now ) : $record['policy']['initial_days'] * DAY_IN_SECONDS;
								$resume['idle_remaining'] = self::idle_remaining( $record, $now );
							} elseif ( $base_policy['enabled'] && $config['enabled'] ) {
								$resume = array(
									'policy'         => $base_policy,
									'remaining'      => $base_policy['initial_days'] * DAY_IN_SECONDS,
									'renewals'       => 0,
									'idle_remaining' => $base_policy['inactive_days'] * DAY_IN_SECONDS,
								);
							}
						}
						$details = array(
							'base_plan'    => (int) $base['id'],
							'resume'       => $resume,
							'activated_at' => $now,
							'source'       => $source,
						);
						$meta    = self::history( $a, $plan_id, $details, $now, $reason );
						$store->query( 'UPDATE accounts SET planId=?,domain=?,meta=? WHERE id=? AND contactId=?', 'issii', array( $plan_id, $domain, $meta, $id, $contact_id ) );
						$store->query( 'INSERT INTO vws_lifecycle_operations (request_key,operation,object_kind,object_id,contact_id,input_hash,state,result,created,updated) VALUES (?,"connect_bonus","account",?,?,?,"done","{}",?,?)', 'siisii', array( $key, $id, $contact_id, hash( 'sha256', (string) $plan_id ), $now, $now ) );
						self::write_record( $store, $id, $contact_id, $plan_id, $domain, $policy, $now, $now + $policy['initial_days'] * DAY_IN_SECONDS, $now, 0, array( 'connect_bonus' => $details ), $record );
						return $id;
					}
				);
			}
		);
		try {
			$store->notify_services( $changed );
		} catch ( Throwable $e ) {
			// Service refresh can recover independently after the committed account switch.
			return;
		}
	}

	private static function idle_remaining( array $record, int $now ): int {
		$seconds = $record['policy']['inactive_days'] * DAY_IN_SECONDS;
		if ( ! $record['verified_at'] ) {
			return $seconds;
		}
		return max( 0, max( $record['starts_at'], $record['renewed_at'], $record['last_activity_at'] ) + $seconds - $now );
	}

	private static function history( array $account, int $plan, array $details, int $now, string $reason ): string {
		$meta    = VWliveSupport::accessDecodeArray( $account['meta'] );
		$history = $meta['vws_bonus_history'] ?? array();
		if ( ! is_array( $history ) || count( $history ) >= 32 || isset( $history[ $plan ] ) ) {
			self::fail( __( 'Bonus history needs administrator review.', 'live-support-tickets' ) );
		}
		$history[ $plan ]          = array(
			'activated_at'      => $now,
			'deactivated_at'    => 0,
			'base_plan'         => $details['base_plan'],
			'remaining_seconds' => $details['resume']['remaining'] ?? null,
			'source'            => $details['source'],
			'reason'            => $reason,
			'administrator'     => 'admin' === $details['source'] ? get_current_user_id() : 0,
		);
		$meta['vws_bonus_history'] = $history;
		$encoded                   = wp_json_encode( $meta );
		if ( ! is_string( $encoded ) || strlen( $encoded ) > 60000 ) {
			self::fail( __( 'Account history needs administrator review.', 'live-support-tickets' ) );
		}
		return $encoded;
	}

	private static function write_record( VWS_Lifecycle_Store $store, int $id, int $contact, int $plan, string $domain, array $policy, int $start, int $end, int $renewed, int $renewals, array $details, ?array $previous ): void {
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
		$bonus = $record['details']['connect_bonus'] ?? null;
		$now   = $store->now();
		if ( (int) $a['planId'] !== $record['plan_id'] ) {
			if ( $bonus ) {
				self::close_history( $store, $a, $record['plan_id'], $now );
				unset( $record['details']['connect_bonus'] );
				$record['details']['connect_bonus_completed'] = true;
				$store->save_record( $record, $record['revision'] );
			}
			return false;
		}
		if ( $bonus && $record['expires_at'] <= $now && 'suspend' === ( $record['policy']['end_action'] ?? 'suspend' ) && empty( $bonus['ended_at'] ) ) {
			self::close_history( $store, $a, $record['plan_id'], $now );
			$record['details']['connect_bonus']['ended_at'] = $now;
			$store->save_record( $record, $record['revision'] );
			return true;
		}
		if ( ! $record['verified_at'] || $record['expires_at'] > $now || 'free_plan' !== ( $record['policy']['end_action'] ?? '' ) ) {
			return false;
		}
		$default = VWS_Account_Quota::free_plan( $store );
		$target  = (int) ( $bonus['base_plan'] ?? ( $record['policy']['fallback_plan'] ?: $default ) );
		$base    = self::plan( $store, $target );
		if ( $target === $record['plan_id'] || 'free' !== self::base_classification( $store, $base['props'], $target, $bonus ? $target : $default ) ) {
			self::fail( __( 'The free fallback plan needs administrator review.', 'live-support-tickets' ), 'lifecycle_properties' );
		}
		$base_policy = VWS_Lifecycle_Policy::from_properties( $base['props'] );
		if ( is_wp_error( $base_policy ) || 'suspend' !== $base_policy['end_action'] ) {
			self::fail( __( 'The free fallback policy needs administrator review.', 'live-support-tickets' ), 'lifecycle_properties' );
		}
		$resume = $bonus['resume'] ?? null;
		if ( ! $bonus && $base_policy['enabled'] ) {
			$resume = array(
				'policy'         => $base_policy,
				'remaining'      => $base_policy['initial_days'] * DAY_IN_SECONDS,
				'renewals'       => 0,
				'idle_remaining' => $base_policy['inactive_days'] * DAY_IN_SECONDS,
			);
		}
		if ( $resume ) {
			$policy = VWS_Lifecycle_Policy::snapshot( $resume['policy'] );
			if ( is_wp_error( $policy ) || 'suspend' !== $policy['end_action'] ) {
				self::fail( __( 'The original trial needs administrator review.', 'live-support-tickets' ), 'lifecycle_properties' );
			}
			$at    = $record['expires_at'];
			$start = min( $at, $at - $policy['inactive_days'] * DAY_IN_SECONDS + (int) $resume['idle_remaining'] );
			self::write_record( $store, (int) $a['id'], (int) $a['contactId'], $target, $record['domain'], $policy, $start, max( $start + 1, $at + (int) $resume['remaining'] ), 0, (int) $resume['renewals'], $resume['details'] ?? array(), $record );
		} elseif ( $bonus && $base_policy['enabled'] && ! $store->config()['bonus_only'] ) {
			self::fail( __( 'The original plan became a trial during the bonus. Review it before restoring the plan.', 'live-support-tickets' ), 'lifecycle_properties' );
		}
		if ( $bonus ) {
			self::close_history( $store, $a, $record['plan_id'], $now );
			if ( ! $resume ) {
				unset( $record['details']['connect_bonus'] );
				$record['details']['connect_bonus_completed'] = true;
				$store->save_record( $record, $record['revision'] );
			}
		}
		$store->query( 'UPDATE accounts SET planId=? WHERE id=? AND planId=?', 'iii', array( $target, (int) $a['id'], $record['plan_id'] ) );
		return true;
	}

	private static function close_history( VWS_Lifecycle_Store $store, array $a, int $plan, int $now ): void {
		$meta = VWliveSupport::accessDecodeArray( $a['meta'] );
		if ( isset( $meta['vws_bonus_history'][ $plan ] ) ) {
			$meta['vws_bonus_history'][ $plan ]['deactivated_at'] = $now;
			$store->query( 'UPDATE accounts SET meta=? WHERE id=?', 'si', array( wp_json_encode( $meta ), (int) $a['id'] ) );
		}
	}

	public static function menu() {
		add_submenu_page( 'vw-support', __( 'Connect bonuses', 'live-support-tickets' ), __( 'Connect bonuses', 'live-support-tickets' ), 'manage_options', 'vws-connect-bonus', array( __CLASS__, 'page' ) );
	}

	private static function plan_choices(): array {
		$choices = array( 0 => __( 'No bonus', 'live-support-tickets' ) );
		try {
			$store = VWS_Lifecycle_Store::connect();
			try {
				$registration = VWS_Account_Quota::free_plan( $store );
				foreach ( $store->query( 'SELECT id,name,properties FROM plans ORDER BY id', '', array() )['rows'] as $row ) {
					$id = (int) $row['id'];
					$properties = json_decode( $row['properties'], true );
					if ( is_array( $properties ) && self::bonus_policy( $properties, $id, $registration ) ) {
						/* translators: %1$d: account plan ID, %2$s: plan name. */
						$choices[ $id ] = sprintf( __( '#%1$d %2$s', 'live-support-tickets' ), $id, $row['name'] );
					}
				}
			} finally {
				$store->close();
			}
		} catch ( VWS_Lifecycle_Error $e ) {
			echo '<p class="notice notice-warning">' . esc_html__( 'Live Support Tickets: Eligible plans are temporarily unavailable.', 'live-support-tickets' ) . '</p>';
		}
		return $choices;
	}

	private static function select( string $name, string $label, array $choices, string $current ): void {
		if ( ! array_key_exists( $current, $choices ) ) {
			/* translators: %1$s: previously saved plan ID or form name. */
			$choices[ $current ] = sprintf( __( '%1$s (unavailable)', 'live-support-tickets' ), $current );
		}
		echo '<select name="' . esc_attr( $name ) . '" aria-label="' . esc_attr( $label ) . '">';
		foreach ( $choices as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '" ' . selected( (string) $value, $current, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$config = self::settings();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only prefill, verified against the current account at submission.
		$review_id = isset( $_GET['account'] ) && is_string( $_GET['account'] ) ? absint( wp_unslash( $_GET['account'] ) ) : 0;
		echo '<style>.vws-connect-rules{table-layout:fixed}.vws-connect-rules th{overflow-wrap:anywhere}.vws-connect-rules th:last-child{width:12%}.vws-connect-rules input:not([type=checkbox]),.vws-connect-rules select{width:100%;min-width:0;max-width:26em}</style>';
		echo '<div class="wrap"><h1>' . esc_html__( 'Connect bonuses', 'live-support-tickets' ) . '</h1>';
		echo '<p>' . esc_html__( 'Choose which plugin slugs may connect to this CRM. A bonus plan is optional. Customers approve a bonus after verifying their website.', 'live-support-tickets' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_connect_bonus"><input type="hidden" name="operation" value="settings">';
		wp_nonce_field( 'vws_connect_bonus_settings' );
		echo '<input type="hidden" name="revision" value="' . esc_attr( hash( 'sha256', serialize( $config ) ) ) . '">';
		$products = self::products();
		$plans = self::plan_choices();
		$forms = VWS_Connect_Registration::form_names( VWliveSupport::getOptions() );
		$form_choices = array_combine( $forms, $forms );
		$default_label = __( 'Default', 'live-support-tickets' );
		$plan_label = __( 'Bonus plan ID', 'live-support-tickets' );
		$form_label = __( 'Registration form', 'live-support-tickets' );
		if ( count( $products ) < self::MAX_PRODUCTS ) {
			$products[''] = -1;
		}
		echo '<table class="widefat striped vws-connect-rules"><thead><tr><th scope="col">' . esc_html__( 'Plugin slug', 'live-support-tickets' ) . '</th><th scope="col">' . esc_html( $plan_label ) . '</th><th scope="col">' . esc_html( $form_label ) . '</th><th scope="col">' . esc_html__( 'Remove', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
		$index = 0;
		foreach ( $products as $slug => $id ) {
			$row = 'products[' . $index++ . ']';
			echo '<tr><td><input class="regular-text" type="text" aria-label="' . esc_attr__( 'Plugin slug', 'live-support-tickets' ) . '" maxlength="100" pattern="[a-z0-9][a-z0-9\-]{0,99}" name="' . esc_attr( $row . '[slug]' ) . '" value="' . esc_attr( (string) $slug ) . '"></td>';
			echo '<td>';
			self::select( $row . '[plan]', $plan_label, array( -1 => $default_label ) + $plans, (string) ( $config['plugins'][ $slug ] ?? ( '' === $slug ? -1 : 0 ) ) );
			echo '</td><td>';
			self::select( $row . '[form]', $form_label, array( '' => $default_label ) + $form_choices, (string) ( $config['registration_forms'][ $slug ] ?? '' ) );
			echo '</td>';
			echo '<td>';
			if ( '' !== $slug ) {
				/* translators: %s: configured plugin slug. */
				echo '<input type="checkbox" aria-label="' . esc_attr( sprintf( __( 'Remove %s', 'live-support-tickets' ), $slug ) ) . '" name="' . esc_attr( $row . '[remove]' ) . '" value="1">';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html__( 'Default uses the settings below. Choose No bonus for connection only. Removing a rule stops new connections and offers for that slug.', 'live-support-tickets' ) . '</p>';
		echo '<h2>' . esc_html__( 'Connect defaults', 'live-support-tickets' ) . '</h2><p><label>' . esc_html__( 'Default bonus plan', 'live-support-tickets' ) . ' ';
		self::select( 'default_plan', __( 'Default bonus plan', 'live-support-tickets' ), $plans, (string) ( $config['default_plan'] ?? 0 ) );
		echo '</label></p><p><label>' . esc_html__( 'Default registration form', 'live-support-tickets' ) . ' ';
		self::select( 'default_form', __( 'Default registration form', 'live-support-tickets' ), array( '' => __( 'Register (built-in default)', 'live-support-tickets' ) ) + $form_choices, (string) ( $config['default_form'] ?? '' ) );
		echo '</label> <a href="' . esc_url( admin_url( 'admin.php?page=vw-support&tab=forms' ) ) . '">' . esc_html__( 'Edit registration forms', 'live-support-tickets' ) . '</a></p>';
		echo '<p><label><input type="checkbox" name="enabled" value="1" ' . checked( ! empty( $config['enabled'] ), true, false ) . '> ' . esc_html__( 'Offer bonuses that verified customers can accept in Connect', 'live-support-tickets' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="reviewed" value="1"> ' . esc_html__( 'I reviewed service enforcement, expiry and the mapped plans.', 'live-support-tickets' ) . '</label></p>';
		submit_button();
		echo '</form><h2>' . esc_html__( 'Apply a bonus to an account', 'live-support-tickets' ) . '</h2><p>' . esc_html__( 'Administrator grants require general trial enrollment to be enabled.', 'live-support-tickets' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_connect_bonus"><input type="hidden" name="operation" value="grant">';
		wp_nonce_field( 'vws_connect_bonus_grant' );
		foreach ( array(
			'account_id' => __( 'Account ID', 'live-support-tickets' ),
			'plan_id'    => __( 'Bonus plan ID', 'live-support-tickets' ),
		) as $key => $label ) {
			echo '<p><label>' . esc_html( $label ) . ' <input type="number" min="1" max="2147483647" required name="' . esc_attr( $key ) . '" value="' . esc_attr( 'account_id' === $key && $review_id ? (string) $review_id : '' ) . '"></label></p>';
		}
		echo '<p><label>' . esc_html__( 'Reason', 'live-support-tickets' ) . ' <textarea name="reason" required maxlength="500"></textarea></label></p>';
		submit_button( __( 'Apply reviewed bonus', 'live-support-tickets' ) );
		echo '</form></div>';
	}

	public static function admin_post() {
		if ( ! current_user_can( 'manage_options' ) || get_current_user_id() !== wp_validate_auth_cookie( '', 'logged_in' ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Live Support Tickets: A signed-in administrator POST is required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
		}
		$input = wp_unslash( $_POST );
		$op    = $input['operation'] ?? '';
		if ( ! in_array( $op, array( 'settings', 'grant' ), true ) ) {
			wp_die( '', '', array( 'response' => 400 ) );
		}
		check_admin_referer( 'vws_connect_bonus_' . $op );
		try {
			$store = VWS_Lifecycle_Store::connect();
			try {
				if ( 'settings' === $op ) {
					$store->locks(
						array( 'bonus-policy' ),
						static function () use ( $store, $input ) {
							$enabled = '1' === ( $input['enabled'] ?? '' );
							$policy = $store->config();
							if ( $enabled && ( '1' !== ( $input['reviewed'] ?? '' ) || ( ! $policy['enabled'] && ! $policy['bonus_only'] ) ) ) {
								self::fail( __( 'Activate the separately reviewed trial lifecycle and confirm rollout review first.', 'live-support-tickets' ) );
							}
							$before = self::settings();
							if ( ! is_string( $input['revision'] ?? null ) || ! hash_equals( hash( 'sha256', serialize( $before ) ), $input['revision'] ) ) {
								self::fail( __( 'The connection rules changed. Reload the page before saving.', 'live-support-tickets' ) );
							}
							$next = self::updated_settings( $store, $before, $input, $enabled );
							if ( ! update_option( self::OPTION, $next, false ) && self::settings() !== $next ) {
								self::fail( __( 'The connection rules could not be saved. Reload the page and retry.', 'live-support-tickets' ) );
							}
						}
					);
				} else {
					$id     = self::parse_id( $input['account_id'] ?? '' );
					$plan   = self::parse_id( $input['plan_id'] ?? '' );
					$reason = is_string( $input['reason'] ?? null ) ? sanitize_textarea_field( $input['reason'] ) : '';
					$a      = $store->account( $id );
					$domain = VWS_Lifecycle_Policy::domain( $a['domain'] ?: $a['name'] );
					if ( ! $plan || is_wp_error( $domain ) || strlen( $reason ) < 10 || strlen( $reason ) > 500 ) {
						self::fail( __( 'Supply the eligible account, bonus plan and a meaningful reason.', 'live-support-tickets' ) );
					}
					self::activate( $store, $id, (int) $a['contactId'], $domain, $plan, 'admin', $reason );
				}
			} finally {
				$store->close();
			}
			wp_safe_redirect( admin_url( 'admin.php?page=vws-connect-bonus' ), 303 );
			exit;
		} catch ( VWS_Lifecycle_Error $e ) {
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => (int) $e->getCode() ) );
		}
	}

	private static function updated_settings( VWS_Lifecycle_Store $store, array $before, array $input, bool $enabled ): array {
		$names = VWS_Connect_Registration::form_names( VWliveSupport::getOptions() );
		$default_plan = self::parse_id( $input['default_plan'] ?? (string) ( $before['default_plan'] ?? 0 ) );
		$default_form = self::form_choice( $input['default_form'] ?? ( $before['default_form'] ?? '' ), $names, $before['default_form'] ?? '' );
		if ( $default_plan && $default_plan !== (int) ( $before['default_plan'] ?? 0 ) ) {
			self::offer_plan( $store, $default_plan );
		}
		$rows = $input['products'] ?? null;
		if ( ! is_array( $rows ) || count( $rows ) > self::MAX_PRODUCTS ) {
			self::fail( __( 'Enter a valid list of connection products.', 'live-support-tickets' ), 'invalid_products', 400 );
		}
		$products = array();
		$forms = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['slug'] ?? null ) ) {
				self::fail( __( 'Enter a valid plugin slug for each connection rule.', 'live-support-tickets' ), 'invalid_product', 400 );
			}
			$slug = $row['slug'];
			if ( '1' === ( $row['remove'] ?? '' ) || '' === $slug ) {
				continue;
			}
			if ( ! self::product_slug( $slug ) || array_key_exists( $slug, $products ) ) {
				self::fail( __( 'Use a different, valid plugin slug for each connection rule.', 'live-support-tickets' ), 'invalid_product', 400 );
			}
			$plan = '-1' === ( $row['plan'] ?? '' ) ? -1 : self::parse_id( $row['plan'] ?? '' );
			if ( $plan > 0 && $plan !== (int) ( $before['plugins'][ $slug ] ?? 0 ) ) {
				self::offer_plan( $store, $plan );
			}
			$products[ $slug ] = $plan;
			$forms[ $slug ] = self::form_choice( $row['form'] ?? '', $names, $before['registration_forms'][ $slug ] ?? '' );
		}
		return array_replace( $before, array(
			'enabled' => $enabled,
			'products' => array_map( 'strval', array_keys( $products ) ),
			'plugins' => $products,
			'registration_forms' => array_filter( $forms ),
			'default_plan' => $default_plan,
			'default_form' => $default_form,
		) );
	}

	private static function form_choice( $value, array $names, $saved ): string {
		if ( ! is_string( $value ) || ( '' !== $value && $saved !== $value && ! in_array( $value, $names, true ) ) ) {
			self::fail( __( 'Select an available registration form.', 'live-support-tickets' ), 'invalid_form', 400 );
		}
		return $value;
	}

	private static function parse_id( $value ): int {
		if ( ! is_string( $value ) || ! preg_match( '/\A[0-9]{1,10}\z/', $value ) || (float) $value > 2147483647 ) {
			self::fail( __( 'Enter a valid plan or account ID.', 'live-support-tickets' ) );
		}
		return (int) $value;
	}
}
