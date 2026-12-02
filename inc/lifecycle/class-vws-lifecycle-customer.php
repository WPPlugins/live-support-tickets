<?php
/** Native, owner-scoped trial actions and renewal conversations. @package LiveSupportTickets */
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exceptions are escaped by native HTML handlers or serialized as REST errors.

class VWS_Lifecycle_Customer {
	public static function owner() {
		if ( ! is_user_logged_in() && VWS_Lifecycle_Portal::session() ) {
			return VWS_Lifecycle_Portal::contact(); }
		if ( ! is_user_logged_in() ) {
			throw new VWS_Lifecycle_Error( __( 'Sign in to manage your accounts.', 'live-support-tickets' ), 'lifecycle_owner', 403 ); }
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE uid=%d AND confirmed>0 LIMIT 2', $wpdb->prefix . 'vws_contacts', get_current_user_id() ) );
		if ( 1 !== count( $rows ) && VWS_Lifecycle_Portal::session() ) {
			return VWS_Lifecycle_Portal::contact(); }
		if ( 1 !== count( $rows ) ) {
			throw new VWS_Lifecycle_Error( __( 'Link one confirmed CRM contact to your WordPress user before managing accounts.', 'live-support-tickets' ), 'lifecycle_owner', 403 ); }
		return VWS_Lifecycle::contact( (int) $rows[0] );
	}
	public static function form_settings() {
		$stored = get_option( 'vws_lifecycle_form', array() );
		return array_merge(
			array(
				'title'      => '',
				'intro'      => '',
				'reasons'    => array(),
				'department' => 0,
			),
			is_array( $stored ) ? $stored : array()
		);
	}
	public static function reasons() {
		$custom = self::form_settings()['reasons'];
		return $custom ?: array(
			'help'        => __( 'I need help with development', 'live-support-tickets' ),
			'development' => __( 'I need more time for development or testing', 'live-support-tickets' ),
			'budget'      => __( 'I do not have a budget yet', 'live-support-tickets' ),
			'price'       => __( 'The paid plan is too expensive', 'live-support-tickets' ),
			'other'       => __( 'Other reason', 'live-support-tickets' ),
		);
	}
	private static function form_open( int $id, string $operation ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_lifecycle_customer"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="account_id" value="' . $id . '"><input type="hidden" name="request_id" value="' . esc_attr( wp_generate_uuid4() ) . '">' . wp_nonce_field( 'vws_lifecycle_customer_' . $id, '_wpnonce', true, false ) . ( VWS_Lifecycle_Portal::session() ? '<input type="hidden" name="portal_csrf" value="' . esc_attr( VWS_Lifecycle_Portal::csrf( $id ) ) . '">' : '' );
	}
	/** Shared capacity is visible without activating trial clocks or owner pause controls. */
	public static function quota_overview( VWS_Lifecycle_Store $s, object $owner ) {
		try {
			$usage = VWS_Account_Quota::usage( $s, (int) $owner->id );
			if ( null === $usage['limit'] ) { return ''; }
			if ( 'organization' === $usage['scope'] ) {
				/* translators: 1: used organization project slots, 2: total organization project slots. */
				$text = sprintf( _n( 'Your organization uses %1$d of %2$d active free or trial project slot.', 'Your organization uses %1$d of %2$d active free or trial project slots.', $usage['limit'], 'live-support-tickets' ), $usage['used'], $usage['limit'] );
			} else {
				/* translators: 1: used contact project slots, 2: total contact project slots. */
				$text = sprintf( _n( 'You use %1$d of %2$d active free or trial project slot.', 'You use %1$d of %2$d active free or trial project slots.', $usage['limit'], 'live-support-tickets' ), $usage['used'], $usage['limit'] );
			}
			$html = '<p class="vws-project-capacity">' . esc_html( $text ) . ' ' . esc_html__( 'Suspended accounts and non-trial premium plans do not use these slots. Pending verification projects reserve a slot.', 'live-support-tickets' ) . '</p>';
			if ( null !== $usage['contact_limit'] && 'organization' === $usage['scope'] ) {
				/* translators: 1: contact project use, 2: per-contact ceiling within an organization. */
				$html .= '<p>' . esc_html( sprintf( __( 'Your contact uses %1$d of its %2$d project slots within this shared pool.', 'live-support-tickets' ), $usage['contact_used'], $usage['contact_limit'] ) ) . '</p>';
			}
			return $html;
		} catch ( VWS_Lifecycle_Error $error ) { return '<p class="ui message">' . esc_html( $error->getMessage() ) . '</p>'; }
	}

	/** One account list owns its lifecycle status and actions. */
	public static function account_overview( VWS_Lifecycle_Store $s, object $owner ) {
		$html = self::quota_overview( $s, $owner );
		if ( ! $s->config()['prepared'] ) { return $html; }
		foreach ( $s->query( 'SELECT request_key,object_id FROM vws_lifecycle_operations WHERE contact_id=? AND operation="renew" AND state="committed" ORDER BY created DESC LIMIT 10', 'i', array( (int) $owner->id ) )['rows'] as $pending ) {
			$html .= self::form_open( (int) $pending['object_id'], 'complete' ) . '<input type="hidden" name="receipt_key" value="' . esc_attr( $pending['request_key'] ) . '"><p>' . esc_html__( 'A renewal was recorded but its support conversation still needs completion. This action does not extend the trial again.', 'live-support-tickets' ) . '</p><button class="ui button" type="submit">' . esc_html__( 'Complete renewal conversation', 'live-support-tickets' ) . '</button></form>';
		}
		return $html;
	}
	/** Account controls are shared without a second listing. */
	public static function account_actions( VWS_Lifecycle_Store $s, array $a, array $v, bool $show_upgrade = true ) {
		$warning = in_array( $v['state'], array( 'paused', 'warning', 'verification_required', 'unavailable', 'plan_changed' ), true );
		$html = 'legacy' !== $v['state'] || $v['due_at'] ? '<p class="vws-account-state">' . esc_html( self::state_label( $v['state'] ) ) : '';
		if ( $v['due_at'] ) {
			/* translators: %s: localized account deadline. */
			$html .= ' · ' . esc_html( sprintf( __( 'Next deadline: %s', 'live-support-tickets' ), wp_date( get_option( 'date_format' ), $v['due_at'] ) ) );
		}
		$html .= $html ? '</p>' : '';
		$html .= '<div class="vws-account-actions">';
		if ( $show_upgrade ) { $html .= '<a class="ui button small primary" href="' . esc_url( $v['upgrade_url'] ) . '">' . esc_html__( 'Upgrade', 'live-support-tickets' ) . '</a>'; }
		if ( $warning || $v['renewable'] ) { $html .= '<a class="ui button small" href="' . esc_url( $v['renew_url'] ) . '">' . esc_html( $v['renewable'] ? __( 'Renew trial', 'live-support-tickets' ) : __( 'Details / contact support', 'live-support-tickets' ) ) . '</a>'; }
		if ( $s->config()['enabled'] && in_array( $v['state'], array( 'active', 'warning', 'verification_required', 'legacy', 'plan_changed' ), true ) ) { $html .= self::form_open( (int) $a['id'], 'pause' ) . '<button class="ui button small" type="submit">' . esc_html__( 'Pause this project', 'live-support-tickets' ) . '</button></form>'; }
		if ( $s->config()['prepared'] && $s->self_paused( (int) $a['id'], (int) $a['contactId'] ) ) { $html .= self::form_open( (int) $a['id'], 'resume' ) . '<button class="ui button small" type="submit">' . esc_html__( 'Resume trial', 'live-support-tickets' ) . '</button></form>'; }
		return $html . '</div>';
	}
	public static function render() {
		try {
			$s = VWS_Lifecycle_Store::connect();
			try {
				if ( ! $s->config()['prepared'] ) {
					return ''; }
				$owner = self::owner();
				$id    = isset( $_GET['vws_trial_account'] ) && is_scalar( $_GET['vws_trial_account'] ) ? absint( $_GET['vws_trial_account'] ) : 0;
				if ( $id ) {
					return self::renew_form( $s, $s->account( $id, (int) $owner->id ) ); }
				$page = isset( $_GET['trial_page'] ) && is_scalar( $_GET['trial_page'] ) ? max( 1, absint( $_GET['trial_page'] ) ) : 1;
				$rows = $s->query( 'SELECT id AS object_id FROM accounts WHERE contactId=? ORDER BY id DESC LIMIT 11 OFFSET ?', 'ii', array( (int) $owner->id, ( $page - 1 ) * 10 ) )['rows'];
				if ( ! $rows && ! $s->config()['enabled'] ) {
					return ''; }
				$html = '<section class="ui segment vws-trials"><h3>' . esc_html__( 'Project access and trials', 'live-support-tickets' ) . '</h3>';
				if ( isset( $_GET['trial_saved'] ) ) {
					$html .= '<p role="status">' . esc_html__( 'Your request was saved. Review the current account status below. Service caches can take up to five minutes to apply a change.', 'live-support-tickets' ) . '</p>'; }
				$html .= self::quota_overview( $s, $owner );
				foreach ( $s->query( 'SELECT request_key,object_id FROM vws_lifecycle_operations WHERE contact_id=? AND operation="renew" AND state="committed" ORDER BY created DESC LIMIT 10', 'i', array( (int) $owner->id ) )['rows'] as $pending ) {
					$html .= self::form_open( (int) $pending['object_id'], 'complete' ) . '<input type="hidden" name="receipt_key" value="' . esc_attr( $pending['request_key'] ) . '"><p>' . esc_html__( 'A renewal was recorded but its support conversation still needs completion. This action does not extend the trial again.', 'live-support-tickets' ) . '</p><button class="ui button" type="submit">' . esc_html__( 'Complete renewal conversation', 'live-support-tickets' ) . '</button></form>';
				}
				foreach ( array_slice( $rows, 0, 10 ) as $row ) {
					$a     = $s->account( (int) $row['object_id'], (int) $owner->id );
					$v     = VWS_Lifecycle::summary( $s, $a );
					$html .= '<article><h4>' . esc_html( $a['name'] ) . '</h4><p>' . esc_html( self::state_label( $v['state'] ) );
					if ( $v['due_at'] ) {
						/* translators: %s: the localized trial deadline. */
						$html .= ' · ' . esc_html( sprintf( __( 'Next deadline: %s', 'live-support-tickets' ), wp_date( get_option( 'date_format' ), $v['due_at'] ) ) );
					}
					$html .= '</p><p><a class="ui button small" href="' . esc_url( $v['upgrade_url'] ) . '">' . esc_html__( 'Upgrade', 'live-support-tickets' ) . '</a> <a class="ui button small" href="' . esc_url( $v['renew_url'] ) . '">' . esc_html( $v['renewable'] ? __( 'Renew trial', 'live-support-tickets' ) : __( 'Details / contact support', 'live-support-tickets' ) ) . '</a></p>';
					if ( $s->config()['enabled'] && in_array( $v['state'], array( 'active', 'warning', 'verification_required', 'legacy', 'plan_changed' ), true ) ) {
						$html .= self::form_open( (int) $a['id'], 'pause' ) . '<p>' . esc_html__( 'Pausing releases a free project slot. It does not cancel a subscription or a hosting service.', 'live-support-tickets' ) . '</p><button class="ui button small" type="submit">' . esc_html__( 'Pause this project', 'live-support-tickets' ) . '</button></form>'; }
					if ( $s->self_paused( (int) $a['id'], (int) $owner->id ) ) {
						$html .= self::form_open( (int) $a['id'], 'resume' ) . '<button type="submit" class="ui button small">' . esc_html__( 'Resume trial', 'live-support-tickets' ) . '</button></form>'; }
					$html .= '</article>';
				}
				if ( $page > 1 ) {
					$html .= '<a href="' . esc_url( add_query_arg( 'trial_page', $page - 1 ) ) . '">' . esc_html__( 'Previous', 'live-support-tickets' ) . '</a> '; }
				if ( count( $rows ) > 10 ) {
					$html .= '<a href="' . esc_url( add_query_arg( 'trial_page', $page + 1 ) ) . '">' . esc_html__( 'Next', 'live-support-tickets' ) . '</a>'; }
				return $html . '</section>';
			} finally {
				$s->close(); }
		} catch ( VWS_Lifecycle_Error $e ) {
			return '<p class="ui message">' . esc_html( $e->getMessage() ) . '</p>'; }
	}
	/** Optional agency trials return to Default; account trial expiry remains independent. */
	public static function organization() {
		try {
			$s = VWS_Lifecycle_Store::connect();
			try {
				$c = self::owner();
				if ( ! $c->organizationId ) { return ''; }
				$html = self::quota_overview( $s, $c );
				if ( ! $s->config()['enabled'] ) { return $html; }
				$r = $s->record( 'organization', (int) $c->organizationId );
				if ( ! $r ) { return $html; }
				$current = $s->query( 'SELECT organizationPlanId FROM organizations WHERE id=?', 'i', array( (int) $c->organizationId ) )['rows'][0]['organizationPlanId'] ?? 0;
				$state = VWS_Lifecycle_Policy::evaluate( $r, $r['policy'], $s->now(), (int) $current, true );
				$expired = ( 'paused' === $state['state'] && 'trial_expired' === $state['reason'] ) || ( 'expired' === $r['state'] && (int) ( $r['details']['default_restored']['plan_id'] ?? 0 ) === (int) $current );
				$label = $expired ? __( 'Organization trial ended; Default plan applies', 'live-support-tickets' ) : self::state_label( $state['state'] );
				/* translators: %s: localized organization trial expiry date. */
				return $html . '<section class="ui message"><strong>' . esc_html( $label ) . '</strong><p>' . esc_html( sprintf( __( 'Organization trial end date: %s', 'live-support-tickets' ), wp_date( get_option( 'date_format' ), $r['expires_at'] ) ) ) . '</p><p>' . esc_html__( 'Organization trials are optional agency incentives. Expiry restores the configured Default organization plan and does not suspend account plans. A later paid organization upgrade is preserved.', 'live-support-tickets' ) . '</p><a href="' . esc_url( VWS_Lifecycle::links()['support_url'] ) . '">' . esc_html__( 'Contact support', 'live-support-tickets' ) . '</a></section>';
			} finally { $s->close(); }
		} catch ( VWS_Lifecycle_Error $error ) { return '<p>' . esc_html( $error->getMessage() ) . '</p>'; }
	}

	public static function state_label( string $key ) {
		$labels = array(
			'active'                => __( 'Active trial', 'live-support-tickets' ),
			'warning'               => __( 'Trial deadline approaching', 'live-support-tickets' ),
			'paused'                => __( 'Paused', 'live-support-tickets' ),
			'verification_required' => __( 'Domain verification required', 'live-support-tickets' ),
			'plan_changed'          => __( 'Plan changed; previous trial no longer applies', 'live-support-tickets' ),
			'legacy'                => __( 'Existing account; no trial restriction', 'live-support-tickets' ),
			'unavailable'           => __( 'Status needs administrator review', 'live-support-tickets' ),
		);
		return $labels[ $key ] ?? $labels['unavailable'];
	}
	private static function renew_form( VWS_Lifecycle_Store $s, array $a ) {
		$v    = VWS_Lifecycle::summary( $s, $a );
		$f    = self::form_settings();
		$html = '<section class="ui segment"><h3>' . esc_html( $f['title'] ?: __( 'Trial renewal request', 'live-support-tickets' ) ) . '</h3><p>' . esc_html( $a['name'] . ' · ' . self::state_label( $v['state'] ) ) . '</p><p>' . esc_html( $f['intro'] ?: __( 'Tell us what you are building and what would help you launch. Your submission opens a support conversation.', 'live-support-tickets' ) ) . '</p>';
		if ( 'verification_required' === $v['state'] ) {
			$html .= '<p>' . esc_html__( 'Save this account in the website plugin and use Verify domain in its connection screen. For other projects, contact support for DNS verification or an ownership review.', 'live-support-tickets' ) . '</p>'; }
		if ( $v['renewable'] ) {
			$r = $s->record( 'account', (int) $a['id'] );
			/* translators: %d: number of days added by a renewal. */
			$duration = sprintf( _n( 'This renewal adds %d day.', 'This renewal adds %d days.', $r['policy']['renewal_days'], 'live-support-tickets' ), $r['policy']['renewal_days'] );
			/* translators: %d: number of automatic renewals still available. */
			$remaining = sprintf( _n( 'You have %d automatic renewal remaining.', 'You have %d automatic renewals remaining.', $v['renewals_remaining'], 'live-support-tickets' ), $v['renewals_remaining'] );
			$html     .= '<p>' . esc_html( $duration ) . '</p><p>' . esc_html( $remaining ) . '</p>' . self::form_open( (int) $a['id'], 'renew' ) . '<label>' . esc_html__( 'Why do you need more time?', 'live-support-tickets' ) . ' <select required name="reason">';
			foreach ( self::reasons() as $key => $label ) {
				$html .= '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; }
			$html .= '</select></label><p><label>' . esc_html__( 'Project details and message (optional)', 'live-support-tickets' ) . '<textarea name="message" maxlength="5000" rows="5"></textarea></label></p><button type="submit" class="ui button primary">' . esc_html__( 'Submit and renew trial', 'live-support-tickets' ) . '</button></form>';
		} else {
			$html .= '<p>' . esc_html__( 'Automatic renewal is not currently available. Upgrade or contact us about development help, student or nonprofit use, client demos, or a longer project.', 'live-support-tickets' ) . '</p>'; }
		return $html . '<p><a class="ui button" href="' . esc_url( $v['upgrade_url'] ) . '">' . esc_html__( 'Upgrade', 'live-support-tickets' ) . '</a> <a class="ui button" href="' . esc_url( $v['support_url'] ) . '">' . esc_html__( 'Contact support', 'live-support-tickets' ) . '</a> <a href="' . esc_url( $v['account_url'] ) . '">' . esc_html__( 'Back to accounts', 'live-support-tickets' ) . '</a></p></section>';
	}
	public static function post() {
		try {
			$c  = self::owner();
			$id = isset( $_POST['account_id'] ) && is_scalar( $_POST['account_id'] ) ? absint( $_POST['account_id'] ) : 0;
			if ( is_user_logged_in() ) {
				check_admin_referer( 'vws_lifecycle_customer_' . $id );
			} else {
				VWS_Lifecycle_Portal::verify_csrf( $id ); }
			$input      = wp_unslash( $_POST );
			$operation  = is_string( $input['operation'] ?? null ) ? $input['operation'] : '';
			$request_id = is_string( $input['request_id'] ?? null ) ? $input['request_id'] : '';
			$reason     = $input['reason'] ?? '';
			$message    = $input['message'] ?? '';
			if ( ! is_string( $message ) || strlen( $message ) > 5000 || ! is_string( $reason ) || ( 'renew' === $operation && ! isset( self::reasons()[ $reason ] ) ) ) {
				throw new VWS_Lifecycle_Error( __( 'Review the renewal reason and message before submitting.', 'live-support-tickets' ), 'lifecycle_form' ); }
			$s = VWS_Lifecycle_Store::connect();
			try {
				if ( 'complete' === $operation ) {
					$key = $input['receipt_key'] ?? '';
					if ( ! is_string( $key ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $key ) ) {
						throw new VWS_Lifecycle_Error( __( 'Invalid renewal receipt.', 'live-support-tickets' ), 'lifecycle_receipt' ); }
					$s->account( $id, (int) $c->id );
					$pending = $s->query( 'SELECT result FROM vws_lifecycle_operations WHERE request_key=? AND contact_id=? AND object_id=? AND operation="renew"', 'sii', array( $key, (int) $c->id, $id ) )['rows'][0] ?? null;
					if ( ! $pending ) {
						throw new VWS_Lifecycle_Error( __( 'Renewal receipt access denied.', 'live-support-tickets' ), 'lifecycle_receipt', 403 ); }
					$saved = json_decode( $pending['result'], true );
					self::conversation( $key, $id, $c, $saved['details']['last_action']['input'] );
					$s->query( 'UPDATE vws_lifecycle_operations SET state="message_done",updated=UNIX_TIMESTAMP() WHERE request_key=?', 's', array( $key ) );
					wp_safe_redirect( add_query_arg( 'trial_saved', 1, VWS_Lifecycle::links()['account_url'] ) );
					exit;
				}
				$data    = array(
					'reason'     => $reason,
					'message'    => sanitize_textarea_field( $message ),
					'free_limit' => VWS_Lifecycle::free_limit( $s, $c ),
				);
				$receipt = $s->mutate( $id, (int) $c->id, $operation, $request_id, $data );
				if ( ! $receipt['replayed'] ) {
					$s->notify_services( $id ); }
				if ( 'renew' === $operation ) {
					self::conversation( $receipt['key'], $id, $c, $data );
					$s->query( 'UPDATE vws_lifecycle_operations SET state="message_done",updated=UNIX_TIMESTAMP() WHERE request_key=?', 's', array( $receipt['key'] ) );
				}
			} finally {
				$s->close(); }
			wp_safe_redirect( add_query_arg( 'trial_saved', 1, VWS_Lifecycle::links()['account_url'] ) );
			exit;
		} catch ( VWS_Lifecycle_Error $e ) {
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => (int) $e->getCode() ) ); }
	}
	/** Transactional receipt + message; retry converges without extending again or duplicating a ticket. */
	public static function conversation( string $key, int $account_id, object $contact, array $data ) {
		$meta = array(
			'created_contact'     => (int) $contact->id,
			'created_by'          => 'trial_renewal',
			'lifecycle_operation' => $key,
			'account_id'          => $account_id,
			'fields'              => $data,
		);
		/* translators: 1: account ID, 2: renewal reason, 3: customer message. */
		$content = sprintf( __( 'Trial renewal for account #%1$d. Reason: %2$s. Message: %3$s', 'live-support-tickets' ), $account_id, self::reasons()[ $data['reason'] ] ?? $data['reason'], $data['message'] );
		try {
			return self::create_conversation( $key, $contact, (int) self::form_settings()['department'], $meta, $content );
		} catch ( VWS_Lifecycle_Error $e ) {
			throw new VWS_Lifecycle_Error( __( 'Your renewal is recorded. Retry this same submission to complete its support conversation without granting another extension.', 'live-support-tickets' ), $e->reason, $e->getCode() );
		}
	}

	/** Create an owner-scoped conversation with a transactional, idempotent receipt. */
	public static function create_conversation( string $key, object $contact, int $department, array $meta, string $content ): int {
		global $wpdb;
		$receipt = $wpdb->prefix . 'vws_lifecycle_messages';
		$tables  = array( $receipt, $wpdb->prefix . 'vws_tickets', $wpdb->prefix . 'vws_ticket_contacts', $wpdb->prefix . 'vws_messages' );
		foreach ( $tables as $table ) {
			$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
			if ( 'InnoDB' !== $engine ) {
				throw new VWS_Lifecycle_Error( __( 'The support conversation needs administrator database preparation.', 'live-support-tickets' ), 'lifecycle_conversation', 503 ); }
		}
		$wpdb->query( 'START TRANSACTION' );
		try {
			$prior = $wpdb->get_var( $wpdb->prepare( 'SELECT tid FROM %i WHERE request_key=%s FOR UPDATE', $receipt, $key ) );
			if ( $prior ) {
				$wpdb->query( 'COMMIT' );
				return (int) $prior; }
			$now = time();
			$ok  = $wpdb->insert(
				$tables[1],
				array(
					'department' => $department,
					'created'    => $now,
					'updated'    => $now,
					'meta'       => maybe_serialize( $meta ),
					'status'     => 0,
					'type'       => 0,
					'site'       => 0,
					'content'    => 0,
					'creator'    => 0,
				)
			);
			$tid  = (int) $wpdb->insert_id;
			if ( ! $ok || ! $tid ) {
				throw new RuntimeException(); }
			if ( ! $wpdb->insert(
				$tables[2],
				array(
					'tid' => $tid,
					'cid' => (int) $contact->id,
					'pin' => VWliveSupport::pinGenerate(),
					'rep' => 0,
				)
			) || ! $wpdb->insert(
				$tables[3],
				array(
					'tid'     => $tid,
					'cid'     => (int) $contact->id,
					'content' => $content,
					'meta'    => maybe_serialize( array( 'lifecycle_operation' => $key ) ),
					'created' => $now,
				)
			) || ! $wpdb->insert(
				$receipt,
				array(
					'request_key' => $key,
					'tid'         => $tid,
					'created'     => $now,
				)
			) ) {
				throw new RuntimeException(); }
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new RuntimeException(); }
			return $tid;
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw new VWS_Lifecycle_Error( __( 'The support conversation could not be saved. Retry this same request.', 'live-support-tickets' ), 'lifecycle_conversation', 503 ); }
	}
}
