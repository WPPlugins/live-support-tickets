<?php
/**
 * Shared organization capacity for active free and trial projects.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Typed service exceptions are serialized as REST data or escaped at the native HTML boundary.

/** Capacity is independent of billing proof, Pro seats and trial activation. */
final class VWS_Account_Quota {
	/**
	 * Use the explicit free-registration default; active trials retain their reviewed plan.
	 *
	 * @param VWS_Lifecycle_Store $store Native account store.
	 * @param ?array              $config Current rollout configuration.
	 * @return int
	 * @throws VWS_Lifecycle_Error When the registration policy needs review.
	 */
	public static function free_plan( VWS_Lifecycle_Store $store, ?array $config = null ) {
		$config  = $config ?? $store->config();
		$options = VWliveSupport::getOptions();
		$value   = $config['enabled'] ? ( $config['settings']['free_plan'] ?? 0 ) : ( $options['defaultAccountPlanId'] ?? 1 );
		if ( ! ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) || (int) $value < 1 || (int) $value > 2147483647 ) {
			throw new VWS_Lifecycle_Error( __( 'Configure the free registration plan before enforcing project allowances.', 'live-support-tickets' ), 'lifecycle_quota', 409 ); }
		return (int) $value;
	}

	/** Keep the reviewed legacy cohort in free-account workflows after the site default changes. */
	public static function prior_free_plans( array $config ): array {
		return array(
			(int) ( VWliveSupport::getOptions()['defaultAccountPlanId'] ?? 1 ),
			(int) ( $config['settings']['legacy_source_plan'] ?? 0 ),
		);
	}

	/** Resolve a native account plan without interpreting its name as a grant. */
	public static function account_plan( VWS_Lifecycle_Store $store, $value ): ?array {
		if ( ! ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) || (int) $value < 1 || (int) $value > 2147483647 ) {
			return null;
		}
		$row = $store->query( 'SELECT id,name,properties FROM plans WHERE id=?', 'i', array( (int) $value ) )['rows'][0] ?? null;
		$properties = $row ? json_decode( $row['properties'] ?: '{}', true ) : null;
		if ( ! is_array( $properties ) ) {
			return null;
		}
		$row['id'] = (int) $row['id'];
		$row['properties'] = $properties;
		return $row;
	}

	/** A missing or stale override falls back to the site registration plan. */
	public static function organization_account_plan( VWS_Lifecycle_Store $store, ?array $organization_plan ): ?array {
		$properties = json_decode( $organization_plan['properties'] ?? '{}', true );
		$row = self::account_plan( $store, $properties['accountPlan'] ?? null );
		return 'paid' === ( $row['properties']['vws_plan_type'] ?? '' ) ? null : $row;
	}

	/** Check the manual JSON editor and the common properties dropdown equally. */
	public static function validate_organization_account_plan( VWS_Lifecycle_Store $store, string $json ): bool {
		$properties = json_decode( $json, true );
		return ! is_array( $properties ) || ! array_key_exists( 'accountPlan', $properties ) ||
			null !== self::organization_account_plan( $store, array( 'properties' => $json ) );
	}

	/** Resolve registration against the current contact's organization. */
	public static function registration_plan( VWS_Lifecycle_Store $store, int $organization_id, ?array $config = null ): array {
		$organization = $organization_id ? $store->organization_plan( $organization_id ) : $store->default_organization_plan();
		$override = self::organization_account_plan( $store, $organization );
		$row = $override ?? self::account_plan( $store, self::free_plan( $store, $config ) );
		if ( ! $row || 'paid' === ( $row['properties']['vws_plan_type'] ?? '' ) ) {
			throw new VWS_Lifecycle_Error( __( 'The default account plan needs administrator review.', 'live-support-tickets' ), 'lifecycle_plan', 409 );
		}
		$row['organization_override'] = null !== $override;
		return $row;
	}

	/**
	 * Current CRM membership, never a request's organization or an old account link.
	 *
	 * @param int $contact_id Native CRM contact ID.
	 * @return array
	 * @throws VWS_Lifecycle_Error When the native contact is unavailable.
	 */
	public static function identity( int $contact_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh native membership is required for the capacity lock scope.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id,organizationId FROM %i WHERE id=%d', $wpdb->prefix . 'vws_contacts', $contact_id ), ARRAY_A );
		if ( ! $row ) {
			throw new VWS_Lifecycle_Error( __( 'A current CRM contact is required for project allowances.', 'live-support-tickets' ), 'lifecycle_contact', 403 ); }
		return array(
			'contact_id'      => $contact_id,
			'organization_id' => (int) ( $row['organizationId'] ?? 0 ),
		);
	}

	/**
	 * The same advisory organization lock is used for create, renew and resume.
	 *
	 * @param array $identity Server-resolved membership.
	 * @param array $extra Additional fixed lock scopes.
	 * @return array
	 */
	public static function scopes( array $identity, array $extra = array() ) {
		$extra[] = 'contact:' . $identity['contact_id'];
		if ( $identity['organization_id'] ) {
			$extra[] = 'organization:' . $identity['organization_id'];
		}
		return $extra;
	}

	/**
	 * A membership change cannot move a mutation to an unlocked organization.
	 *
	 * @param array $identity Membership captured before taking locks.
	 * @return void
	 * @throws VWS_Lifecycle_Error When membership, capacity or validated policy needs review.
	 */
	public static function unchanged( array $identity ) {
		if ( self::identity( $identity['contact_id'] ) !== $identity ) {
			throw new VWS_Lifecycle_Error( __( 'Organization membership changed. Reload before continuing.', 'live-support-tickets' ), 'lifecycle_quota_changed', 409 );
		}
	}

	/**
	 * Only the registration plan or an explicit current-plan trial is non-premium.
	 *
	 * @param array  $account Native account and plan properties.
	 * @param int    $free_plan Current registration plan ID.
	 * @param ?array $record Optional current-plan enrollment snapshot.
	 * @return bool
	 */
	public static function non_premium( array $account, int $free_plan, ?array $record = null, array $other_free_plans = array() ) {
		$type = $account['plan_properties']['vws_plan_type'] ?? '';
		if ( in_array( $type, array( 'free', 'paid' ), true ) ) {
			return 'free' === $type;
		}
		if ( (int) $account['planId'] === $free_plan || in_array( (int) $account['planId'], $other_free_plans, true ) || ( isset( $account['native_plan_id'] ) && ! $account['native_plan_id'] ) ) {
			return true;
		}
		$properties = $account['plan_properties'];
		if ( array_key_exists( 'vws_trial_enabled', $properties ) && ! in_array( $properties['vws_trial_enabled'], array( false, 0, '0' ), true ) ) {
			return true; // Invalid trial metadata cannot establish a paid exemption.
		}
		return $record && (int) $record['plan_id'] === (int) $account['planId'] && ( ! is_array( $record['policy'] ) || ! empty( $record['policy']['enabled'] ) );
	}

	/**
	 * Accept existing integer/boolean allowances, rejecting malformed grants.
	 *
	 * @param mixed $value Native plan or configuration allowance.
	 * @return int
	 * @throws VWS_Lifecycle_Error When membership, capacity or validated policy needs review.
	 */
	private static function limit( $value ) {
		if ( is_bool( $value ) ) {
			return (int) $value;
		}
		if ( ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) || ( is_float( $value ) && is_finite( $value ) && floor( $value ) === $value ) ) && $value >= 0 && $value <= 100000 ) {
			return (int) $value;
		}
		throw new VWS_Lifecycle_Error( __( 'The project allowance needs administrator review.', 'live-support-tickets' ), 'lifecycle_quota', 409 );
	}

	/**
	 * Build capacity from the effective organization plan; no storage or grant writes.
	 *
	 * @param VWS_Lifecycle_Store $store Native account store.
	 * @param int                 $contact_id Native CRM contact ID.
	 * @param ?int                $fallback Existing caller policy default.
	 * @return array
	 * @throws VWS_Lifecycle_Error When membership, capacity or validated policy needs review.
	 */
	public static function context( VWS_Lifecycle_Store $store, int $contact_id, ?int $fallback = null ) {
		$config   = $store->config();
		$identity = self::identity( $contact_id );
		$options  = VWliveSupport::getOptions();
		$base     = $config['enabled'] ? ( $config['settings']['free_limit'] ?? $fallback ?? 3 ) : ( $options['accountsLimit'] ?? $fallback ?? 1 );
		$base     = self::limit( $base );
		$context  = array_merge(
			$identity,
			array(
				'scope'         => 'contact',
				'limit'         => ! $config['enabled'] && ! $base ? null : $base,
				'contact_limit' => null,
				'members'       => array( $contact_id ),
				'free_plan'     => self::free_plan( $store, $config ),
				'config'        => $config,
				'other_free_plans' => self::prior_free_plans( $config ),
			)
		);
		if ( ! $identity['organization_id'] ) {
			return $context;
		}
		$plan = $store->organization_plan( $identity['organization_id'] );
		if ( ! $plan || ! $plan['id'] ) {
			throw new VWS_Lifecycle_Error( __( 'The organization plan needs administrator review.', 'live-support-tickets' ), 'lifecycle_quota', 409 );
		}
		$properties = json_decode( $plan['properties'] ? $plan['properties'] : '{}', true );
		if ( ! is_array( $properties ) ) {
			throw new VWS_Lifecycle_Error( __( 'The organization allowance needs administrator review.', 'live-support-tickets' ), 'lifecycle_quota', 409 );
		}
		$override = self::organization_account_plan( $store, $plan );
		if ( $override ) {
			$context['other_free_plans'][] = $override['id'];
		}
		if ( array_key_exists( 'accounts', $properties ) ) {
			$context['scope'] = 'organization';
			$context['limit'] = self::limit( $properties['accounts'] );
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recheck the current organization pool under its advisory lock.
			$members = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE organizationId=%d ORDER BY id LIMIT 10001', $wpdb->prefix . 'vws_contacts', $identity['organization_id'] ) );
			if ( count( $members ) > 10000 || ! in_array( $contact_id, array_map( 'intval', $members ), true ) ) {
				throw new VWS_Lifecycle_Error( __( 'Organization membership needs administrator review.', 'live-support-tickets' ), 'lifecycle_quota', 409 );
			}
			$context['members'] = array_map( 'intval', $members );
		}
		// Existing explicit per-contact overrides remain below the shared organization ceiling.
		if ( $config['enabled'] ) {
			$organization = $store->query( 'SELECT properties FROM organizations WHERE id=?', 'i', array( $identity['organization_id'] ) )['rows'][0] ?? array();
			foreach ( array( $properties, json_decode( $organization['properties'] ?? '{}', true ) ) as $source ) {
				if ( is_array( $source ) && array_key_exists( 'vws_free_accounts', $source ) ) {
					$context['contact_limit'] = self::limit( $source['vws_free_accounts'] );
					if ( $context['contact_limit'] > 100 ) {
						throw new VWS_Lifecycle_Error( __( 'The per-contact project allowance must be between zero and 100.', 'live-support-tickets' ), 'lifecycle_quota', 409 ); }
				}
			}
		}
		if ( 'contact' === $context['scope'] && null !== $context['contact_limit'] ) {
			$context['limit'] = $context['contact_limit'];
		}
		return $context;
	}

	/**
	 * Count current owners, not stale accounts.organizationId values; pending projects reserve capacity.
	 *
	 * @param VWS_Lifecycle_Store $store Native account store.
	 * @param array               $contacts Authoritative member contact IDs.
	 * @param int                 $free_plan Current registration plan ID.
	 * @param ?array              $config Current rollout configuration.
	 * @param int                 $exclude Account being admitted, if any.
	 * @return array
	 * @throws VWS_Lifecycle_Error When membership, capacity or validated policy needs review.
	 */
	public static function counts( VWS_Lifecycle_Store $store, array $contacts, int $free_plan, ?array $config = null, int $exclude = 0, array $other_free_plans = array() ) {
		if ( ! $contacts ) {
			return array(); }
		$config = $config ?? $store->config();
		$counts = array_fill_keys( $contacts, 0 );
		$marks  = implode( ',', array_fill( 0, count( $contacts ), '?' ) );
		$trial  = $config['prepared'] ? ',r.plan_id AS enrollment_plan,r.policy AS enrollment_policy' : '';
		$join   = $config['prepared'] ? ' LEFT JOIN vws_lifecycle_records r ON r.object_kind="account" AND r.object_id=a.id' : '';
		$rows   = $store->query( 'SELECT a.*,p.id AS native_plan_id,p.properties AS plan_properties' . $trial . ' FROM accounts a LEFT JOIN plans p ON p.id=a.planId' . $join . ' WHERE a.contactId IN (' . $marks . ') ORDER BY a.id LIMIT 20001', str_repeat( 'i', count( $contacts ) ), $contacts )['rows'];
		if ( count( $rows ) > 20000 ) {
			throw new VWS_Lifecycle_Error( __( 'The project inventory needs administrator review.', 'live-support-tickets' ), 'lifecycle_quota', 409 );
		}
		foreach ( $rows as $account ) {
			if ( (int) $account['id'] === $exclude ) {
				continue;
			}
			$account['properties']      = json_decode( $account['properties'] ? $account['properties'] : '{}', true );
			$account['plan_properties'] = json_decode( $account['plan_properties'] ? $account['plan_properties'] : '{}', true );
			if ( ! is_array( $account['properties'] ) || ! is_array( $account['plan_properties'] ) ) {
				throw new VWS_Lifecycle_Error( __( 'Account properties need administrator review.', 'live-support-tickets' ), 'lifecycle_quota', 409 );
			}
			$record = empty( $account['enrollment_plan'] ) ? null : array(
				'plan_id' => (int) $account['enrollment_plan'],
				'policy'  => json_decode( $account['enrollment_policy'], true ),
			);
			if ( self::non_premium( $account, $free_plan, $record, $other_free_plans ) && 'paused' !== $store->status( $account, null, $config )['state'] ) {
				++$counts[ (int) $account['contactId'] ];
			}
		}
		return $counts;
	}

	/**
	 * Public projection contains counts only, not the member directory or other account data.
	 *
	 * @param VWS_Lifecycle_Store $store Native account store.
	 * @param int                 $contact_id Native CRM contact ID.
	 * @param ?int                $fallback Existing caller policy default.
	 * @param int                 $exclude Account being admitted, if any.
	 * @return array
	 */
	public static function usage( VWS_Lifecycle_Store $store, int $contact_id, ?int $fallback = null, int $exclude = 0 ) {
		$context = self::context( $store, $contact_id, $fallback );
		$counts  = self::counts( $store, $context['members'], $context['free_plan'], $context['config'], $exclude, $context['other_free_plans'] );
		$used    = array_sum( $counts );
		$mine    = $counts[ $contact_id ] ?? 0;
		$left    = null === $context['limit'] ? null : max( 0, $context['limit'] - $used );
		$own     = null === $context['contact_limit'] ? null : max( 0, $context['contact_limit'] - $mine );
		return array(
			'scope'         => $context['scope'],
			'limit'         => $context['limit'],
			'used'          => $used,
			'remaining'     => null === $left ? $own : ( null === $own ? $left : min( $left, $own ) ),
			'contact_used'  => $mine,
			'contact_limit' => $context['contact_limit'],
			'can_create'    => ( null === $left || $left > 0 ) && ( null === $own || $own > 0 ),
		);
	}

	/**
	 * Called inside the owner's contact and organization locks immediately before admission.
	 *
	 * @param VWS_Lifecycle_Store $store Native account store.
	 * @param int                 $contact_id Native CRM contact ID.
	 * @param ?int                $fallback Existing caller policy default.
	 * @param int                 $exclude Account being admitted, if any.
	 * @return array
	 * @throws VWS_Lifecycle_Error When membership, capacity or validated policy needs review.
	 */
	public static function admit( VWS_Lifecycle_Store $store, int $contact_id, ?int $fallback = null, int $exclude = 0 ) {
		$usage = self::usage( $store, $contact_id, $fallback, $exclude );
		if ( ! $usage['can_create'] ) {
			throw new VWS_Lifecycle_Error( __( 'The active free or trial project allowance is full. Pause an unused project or upgrade it to a non-trial premium plan to release a slot. Organization slots are shared across its contacts.', 'live-support-tickets' ), 'lifecycle_quota', 409 );
		}
		return $usage;
	}

	/**
	 * Legacy registration shares the same pool without enabling trials or creating ledger storage.
	 *
	 * @param VWS_Lifecycle_Store $store Native account store.
	 * @param int                 $contact_id Authenticated or newly registered contact.
	 * @param string              $domain Legacy account name derived from the site.
	 * @param string              $token New server-generated account credential.
	 * @param string              $meta Encoded native registration metadata.
	 * @param callable            $ensure_organization Trusted native default-organization creator.
	 * @return array
	 * @throws VWS_Lifecycle_Error When membership, capacity or validated policy needs review.
	 */
	public static function create_legacy( VWS_Lifecycle_Store $store, int $contact_id, string $domain, string $token, string $meta, callable $ensure_organization ) {
		$identity = self::identity( $contact_id );
		return $store->locks(
			self::scopes( $identity, array( 'domain:' . $domain ) ),
			function () use ( $store, $contact_id, $domain, $token, $meta, $ensure_organization, $identity ) {
				self::unchanged( $identity );
				$organization_id = (int) $ensure_organization();
				$insert          = function () use ( $store, $contact_id, $domain, $token, $meta, $organization_id ) {
					if ( $store->config()['enabled'] ) {
						throw new VWS_Lifecycle_Error( __( 'Registration policy changed. Reload before creating an account.', 'live-support-tickets' ), 'lifecycle_quota_changed', 409 ); }
					$current = self::identity( $contact_id );
					if ( $current['organization_id'] !== $organization_id ) {
						throw new VWS_Lifecycle_Error( __( 'Organization membership changed. Reload before continuing.', 'live-support-tickets' ), 'lifecycle_quota_changed', 409 );
					}
					$existing = $store->query( 'SELECT id,name,token,contactId,planId FROM accounts WHERE name=? LIMIT 2', 's', array( $domain ) )['rows'];
					if ( $existing ) {
						if ( count( $existing ) !== 1 || (int) $existing[0]['contactId'] !== $contact_id ) {
							throw new VWS_Lifecycle_Error( __( 'An existing account uses this domain. Ask support to review ownership before linking it.', 'live-support-tickets' ), 'lifecycle_owner', 409 );
						}
						return array(
							'created' => false,
							'account' => $existing[0],
						);
					}
					self::admit( $store, $contact_id );
					$plan = self::registration_plan( $store, $organization_id );
					$policy = VWS_Lifecycle_Policy::from_properties( $plan['properties'] );
					if ( is_wp_error( $policy ) || $policy['enabled'] ) {
						throw new VWS_Lifecycle_Error( __( 'Enable reviewed trial enrollment before assigning a trial registration plan.', 'live-support-tickets' ), 'lifecycle_disabled', 409 );
					}
					$plan_id = $plan['id'];
					$created = $store->query( 'INSERT INTO accounts (name,token,properties,planId,meta,contactId,organizationId,created) VALUES (?, ?,"{}",?,?,?,?,?)', 'ssisiii', array( $domain, $token, $plan_id, $meta, $contact_id, $organization_id, $store->now() ) );
					return array(
						'created' => true,
						'account' => array(
							'id'        => $created['insert_id'],
							'name'      => $domain,
							'token'     => $token,
							'contactId' => $contact_id,
							'planId'    => $plan_id,
						),
					);
				};
				// A newly created organization was not available when the outer scopes were acquired.
				return $organization_id && $organization_id !== $identity['organization_id'] ? $store->locks( array( 'organization:' . $organization_id ), $insert ) : $insert();
			}
		);
	}
}
