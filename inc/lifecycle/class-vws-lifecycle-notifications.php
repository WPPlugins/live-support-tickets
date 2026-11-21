<?php
/** Bounded lifecycle review, notification outbox and separately approved dormant campaign. @package LiveSupportTickets */
defined( 'ABSPATH' ) || exit;
class VWS_Lifecycle_Notifications {
	public static function defaults() {
		return array(
			'warning_subject'    => 'Your trial project needs attention',
			'warning_message'    => "Hello {name},\n\nYour free trial project {account} will pause on {deadline} because of its trial or inactivity policy. Upgrade for continued service, or review the available limited trial renewals in My Accounts.\n\n{account_url}\nUpgrade: {upgrade_url}\nNeed help or a longer development exception? Contact us: {support_url}",
			'suspension_subject' => 'Your trial project is paused',
			'suspension_message' => "Hello {name},\n\nYour free project {account} is paused under its trial or inactivity policy. Your account history is retained. Upgrade to a paid plan, use a limited automatic renewal if eligible, or contact us about your project. Pausing does not cancel a separate paid subscription or cPanel hosting service.\n\n{account_url}\nUpgrade: {upgrade_url}\nSupport: {support_url}",
		);
	}
	public static function templates() {
		$stored     = get_option( 'vws_lifecycle_templates', array() );
		$stored     = is_array( $stored ) ? $stored : array();
		$english    = self::defaults();
		$translated = array(
			'warning_subject'    => __( 'Your trial project needs attention', 'live-support-tickets' ),
			'warning_message'    => __( "Hello {name},\n\nYour free trial project {account} will pause on {deadline} because of its trial or inactivity policy. Upgrade for continued service, or review the available limited trial renewals in My Accounts.\n\n{account_url}\nUpgrade: {upgrade_url}\nNeed help or a longer development exception? Contact us: {support_url}", 'live-support-tickets' ),
			'suspension_subject' => __( 'Your trial project is paused', 'live-support-tickets' ),
			'suspension_message' => __( "Hello {name},\n\nYour free project {account} is paused under its trial or inactivity policy. Your account history is retained. Upgrade to a paid plan, use a limited automatic renewal if eligible, or contact us about your project. Pausing does not cancel a separate paid subscription or cPanel hosting service.\n\n{account_url}\nUpgrade: {upgrade_url}\nSupport: {support_url}", 'live-support-tickets' ),
		);
		foreach ( $translated as $key => $value ) {
			if ( ! isset( $stored[ $key ] ) || $english[ $key ] === $stored[ $key ] ) {
				$stored[ $key ] = $value; }
		}
		return $stored;
	}
	public static function tick() {
		$s = null;
		try {
			$s      = VWS_Lifecycle_Store::connect();
			$config = $s->config();
			if ( ! $config['enabled'] && ! $config['bonus_only'] ) {
				return; }
			$s->locks(
				array( 'worker' ),
				function () use ( $s, $config ) {
					$s->expire_organization_trials();
					$cursor = (int) get_option( 'vws_lifecycle_cursor', 0 );
					$rows   = $s->query( 'SELECT object_id FROM vws_lifecycle_records WHERE object_kind="account" AND object_id>? AND (?=0 OR CASE WHEN JSON_VALID(details) THEN JSON_EXTRACT(details,\'$.connect_bonus\') IS NOT NULL ELSE FALSE END) ORDER BY object_id ASC LIMIT 100', 'ii', array( $cursor, (int) $config['bonus_only'] ) )['rows'];
					$review = array();
					foreach ( $rows as $row ) {
						$id     = (int) $row['object_id'];
						$cursor = $id;
						try {
							$changed = $s->locks(
								array( 'account:' . $id ),
								static function () use ( $s, $id ) {
									return $s->transaction(
										static function () use ( $s, $id ) {
											$a = $s->account( $id, 0, true );
											$r = $s->record( 'account', $id, true );
											if ( VWS_Lifecycle_Bonus::expire( $s, $a, $r ) ) {
												return array( 'keys' => array_keys( $a['plan_properties'] ) );
											}
											$status = $s->status( $a, $r );
											if ( ! in_array( $status['state'], array( 'warning', 'paused' ), true ) || in_array( $status['reason'], array( 'self_paused', 'other_suspension' ), true ) ) {
												return null;
											}
											if ( $r['state'] !== $status['state'] || $r['pause_reason'] !== $status['reason'] ) {
												$r['state']        = $status['state'];
												$r['pause_reason'] = $status['reason'];
												$r                 = $s->save_record( $r, $r['revision'] );
											}
											$s->queue( $r, 'warning' === $status['state'] ? 'warning' : 'suspension', $status['due_at'] );
											return null;
										}
									);
								}
							);
							if ( $changed ) {
								$s->notify_services( $id, $changed );
							}
						} catch ( VWS_Lifecycle_Error $e ) {
							if ( ! in_array( $e->reason, array( 'lifecycle_owner', 'lifecycle_record', 'lifecycle_properties' ), true ) ) {
								throw $e;
							}
							$review[] = $id;
						}
					}
					update_option(
						'vws_lifecycle_worker_health',
						array(
							'at'          => time(),
							'status'      => $review ? 'review_required' : 'complete',
							'account_ids' => array_slice( $review, 0, 20 ),
						),
						false
					);
					update_option( 'vws_lifecycle_cursor', count( $rows ) < 100 ? 0 : $cursor, false );
					if ( $config['enabled'] && ! empty( $config['settings']['legacy_enabled'] ) ) {
						self::legacy( $s, $config ); }
					self::deliver( $s );
					VWS_Lifecycle_Portal::cleanup_codes();
				}
			);
		} catch ( Throwable $e ) {
			update_option(
				'vws_lifecycle_worker_health',
				array(
					'at'     => time(),
					'status' => 'review_required',
				),
				false
			); } finally {
			if ( $s ) {
				$s->close(); }
			}
	}
	public static function deliver( VWS_Lifecycle_Store $s ) {
		$options = VWliveSupport::getOptions();
		$config  = $s->config();
		if ( empty( $options['notifyEmail'] ) || ( ! $config['enabled'] && ! $config['bonus_only'] ) ) {
			return; }
		$rows = $s->query( 'SELECT o.* FROM vws_lifecycle_outbox o WHERE o.state="pending" AND o.next_at<=UNIX_TIMESTAMP() AND (?=0 OR EXISTS(SELECT 1 FROM vws_lifecycle_records r WHERE r.object_kind="account" AND r.object_id=o.object_id AND CASE WHEN JSON_VALID(r.details) THEN JSON_EXTRACT(r.details,\'$.connect_bonus\') IS NOT NULL ELSE FALSE END)) ORDER BY o.next_at ASC LIMIT 10', 'i', array( (int) $config['bonus_only'] ) )['rows'];
		foreach ( $rows as $event ) {
			try {
				$a      = $s->account( (int) $event['object_id'] );
				$r      = $s->record( 'account', (int) $a['id'] );
				$status = $s->status( $a, $r );
			} catch ( VWS_Lifecycle_Error $e ) {
				if ( 'lifecycle_owner' !== $e->reason && 'lifecycle_properties' !== $e->reason && 'lifecycle_record' !== $e->reason ) {
					throw $e; }
				$s->query( 'UPDATE vws_lifecycle_outbox SET state=? WHERE event_key=? AND state="pending"', 'ss', array( 'lifecycle_owner' === $e->reason ? 'obsolete' : 'review', $event['event_key'] ) );
				continue;
			}
			$valid = $r && $r['revision'] === (int) $event['revision'] && $status['due_at'] === (int) $event['deadline'] && ( 'warning' === $event['kind'] ? 'warning' === $status['state'] : 'paused' === $status['state'] ) && ! in_array( $status['reason'], array( 'self_paused', 'other_suspension' ), true );
			try {
				$contact = VWS_Lifecycle::contact( (int) $a['contactId'] );
				if ( 'email' !== $contact->type || ! is_email( $contact->contact ) ) {
					$valid = false;
				}
			} catch ( VWS_Lifecycle_Error $e ) {
				$valid = false; }
			if ( ! $valid ) {
				$s->query( 'UPDATE vws_lifecycle_outbox SET state="obsolete" WHERE event_key=? AND state="pending"', 's', array( $event['event_key'] ) );
				continue; }
			$claimed = $s->query( 'UPDATE vws_lifecycle_outbox SET state="sending",claimed_at=UNIX_TIMESTAMP(),attempts=attempts+1 WHERE event_key=? AND state="pending"', 's', array( $event['event_key'] ) );
			if ( 1 !== $claimed['affected'] ) {
				continue; }
			// A crash after handoff stays "sending": never blindly resend an ambiguous message.
			$templates = self::templates();
			$links     = VWS_Lifecycle::links( (int) $a['id'] );
			$vars      = array(
				'{name}'        => $contact->name,
				'{account}'     => $a['name'],
				'{deadline}'    => wp_date( get_option( 'date_format' ), $status['due_at'] ),
				'{account_url}' => $links['account_url'],
				'{upgrade_url}' => $links['upgrade_url'],
				'{support_url}' => $links['support_url'],
			);
			$prefix    = 'warning' === $event['kind'] ? 'warning' : 'suspension';
			$subject = $templates[ $prefix . '_subject' ];
			$message = $templates[ $prefix . '_message' ];
			if ( 'warning' === $prefix && $r['expires_at'] === $status['due_at'] && 'free_plan' === ( $r['policy']['end_action'] ?? '' ) ) {
				$subject = __( 'Your trial plan is ending soon', 'live-support-tickets' );
				$message = __( "Hello {name},\n\nThe trial plan for {account} is scheduled to end on {deadline}. Your account will return to its free plan. Check My Accounts for plan and renewal options.\n\n{account_url}", 'live-support-tickets' );
			}
			$error     = VWliveSupport::notifyContact( (int) $contact->id, strtr( $subject, $vars ), strtr( $message, $vars ), $options, true, 0, '', 'account' );
			$s->query( 'UPDATE vws_lifecycle_outbox SET state=?,sent_at=IF(?="sent",UNIX_TIMESTAMP(),0) WHERE event_key=? AND state="sending"', 'sss', array( $error ? 'failed' : 'sent', $error ? 'failed' : 'sent', $event['event_key'] ) );
		}
	}
	/** Global UTC budget applies to actual suspensions, never a page load or preview. */
	public static function legacy( VWS_Lifecycle_Store $s, array $config ) {
		$plan  = (int) ( $config['settings']['free_plan'] ?? 0 );
		$days  = (int) ( $config['settings']['legacy_days'] ?? 90 );
		$limit = (int) ( $config['settings']['legacy_daily'] ?? 10 );
		if ( $days < 1 || $limit < 1 ) {
			return; }
		$rows = $s->query( 'SELECT a.id FROM accounts a LEFT JOIN vws_lifecycle_records r ON r.object_kind="account" AND r.object_id=a.id WHERE a.planId=? AND a.lastActivityAt>0 AND a.lastActivityAt<=UNIX_TIMESTAMP()-? AND r.object_id IS NULL ORDER BY a.lastActivityAt ASC,a.id ASC LIMIT 50', 'ii', array( $plan, $days * VWS_Lifecycle_Policy::DAY ) )['rows'];
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			$a  = $s->account( $id );
			$s->locks(
				array( 'account:' . $id, 'contact:' . $a['contactId'], 'domain:' . $a['domain'] ),
				function () use ( $s, $id, $days, $limit, $plan ) {
					$s->transaction(
						function () use ( $s, $id, $days, $limit, $plan ) {
							$a     = $s->account( $id, 0, true );
							$claim = $s->query( 'SELECT * FROM vws_lifecycle_domains WHERE domain=? AND account_id=? AND contact_id=?', 'sii', array( $a['domain'], $id, (int) $a['contactId'] ) )['rows'][0] ?? null;
							$p     = VWS_Lifecycle_Policy::from_properties( $a['plan_properties'] );
							if ( ! $claim || ! $claim['verified_at'] || is_wp_error( $p ) || ! $p['enabled'] || (int) $a['planId'] !== $plan || ! $s->legacy_candidate( $a, $days ) ) {
								return; }
							$day = gmdate( 'Y-m-d', $s->now() );
							$s->query( 'INSERT IGNORE INTO vws_lifecycle_budgets (kind,day,used) VALUES ("legacy",?,0)', 's', array( $day ) );
							$budget = $s->query( 'UPDATE vws_lifecycle_budgets SET used=used+1 WHERE kind="legacy" AND day=? AND used<?', 'si', array( $day, $limit ) );
							if ( 1 !== $budget['affected'] ) {
								return; }
							$now = $s->now();
							$s->query( 'INSERT INTO vws_lifecycle_records (object_kind,object_id,plan_id,contact_id,state,pause_reason,starts_at,expires_at,verified_at,domain,policy,details,created,updated) VALUES ("account",?,?,?,"paused","inactive",?,?,?,?,?,"{}",?,?)', 'iiiiiissii', array( $id, $plan, (int) $a['contactId'], (int) $a['lastActivityAt'], $now - 1, (int) $claim['verified_at'], $a['domain'], wp_json_encode( $p ), $now, $now ) );
							$r     = $s->record( 'account', $id );
							$state = $s->status( $a, $r );
							$s->queue( $r, 'suspension', $state['due_at'] );
						}
					);
				}
			);
		}
	}
}
