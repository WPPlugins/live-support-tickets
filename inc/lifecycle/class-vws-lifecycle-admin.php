<?php
/** Native lifecycle setup, previews and explicitly reviewed exceptions. @package LiveSupportTickets */
defined( 'ABSPATH' ) || exit;
class VWS_Lifecycle_Admin {
	public static function menu() {
		add_submenu_page( 'vw-support', __( 'Trial lifecycle', 'live-support-tickets' ), __( 'Trial lifecycle', 'live-support-tickets' ), 'manage_options', 'vws-lifecycle', array( __CLASS__, 'render' ) ); }
	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new VWS_Lifecycle_Error( __( 'Administrator access is required.', 'live-support-tickets' ), 'lifecycle_admin', 403 ); } }
	public static function prepare() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = $wpdb->prefix . 'vws_lifecycle_messages';
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE $t (request_key char(64) NOT NULL,tid bigint unsigned NOT NULL,created bigint unsigned NOT NULL,PRIMARY KEY  (request_key)) ENGINE=InnoDB $charset;" );
		$codes = $wpdb->prefix . 'vws_lifecycle_codes';
		dbDelta( "CREATE TABLE $codes (email_hash char(64) NOT NULL,contact_id bigint unsigned NOT NULL,code_hash varchar(255) NOT NULL,attempts int unsigned NOT NULL,expires bigint unsigned NOT NULL,state varchar(16) NOT NULL,PRIMARY KEY  (email_hash)) ENGINE=InnoDB $charset;" );
		VWS_Lifecycle::require_wp_storage( array( 'vws_lifecycle_messages', 'vws_lifecycle_codes' ) );
		$s = VWS_Lifecycle_Store::connect();
		try {
			$s->prepare_schema();
		} finally {
			$s->close(); }
	}
	private static function open( string $operation, int $revision = 0 ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_lifecycle"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="revision" value="' . $revision . '">' . wp_nonce_field( 'vws_lifecycle_admin', '_wpnonce', true, false );
	}
	public static function render() {
		try {
			self::guard();
			$s = VWS_Lifecycle_Store::connect();
			try {
				$c    = $s->config();
				$tab  = isset( $_GET['section'] ) && is_string( $_GET['section'] ) ? sanitize_key( $_GET['section'] ) : 'review';
				$tabs = array(
					'review'        => __( 'Accounts / preview', 'live-support-tickets' ),
					'settings'      => __( 'Policy setup', 'live-support-tickets' ),
					'form'          => __( 'Renewal form', 'live-support-tickets' ),
					'notifications' => __( 'Notifications', 'live-support-tickets' ),
				);
				$status = __( 'Restrictions are disabled. Existing accounts are retained.', 'live-support-tickets' );
				if ( $c['bonus_only'] ) {
					$status = __( 'Trial enforcement applies to customer-accepted Connect bonuses only.', 'live-support-tickets' );
				} elseif ( $c['enabled'] ) {
					$status = __( 'New trial enrollment is enabled.', 'live-support-tickets' );
				}
				echo '<div class="wrap"><h1>' . esc_html__( 'Trial lifecycle', 'live-support-tickets' ) . '</h1><p><strong>' . esc_html( $status ) . '</strong></p><nav class="nav-tab-wrapper">';
				foreach ( $tabs as $key => $label ) {
					echo '<a class="nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' ) . '" href="' . esc_url(
						add_query_arg(
							array(
								'page'    => 'vws-lifecycle',
								'section' => $key,
							),
							admin_url( 'admin.php' )
						)
					) . '">' . esc_html( $label ) . '</a>'; }
				echo '</nav>';
				if ( ! $c['prepared'] ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
					echo '<p>' . esc_html__( 'Prepare additive lifecycle storage before configuring trials. Preparation does not activate restrictions or enroll accounts.', 'live-support-tickets' ) . '</p>' . self::open( 'prepare' ) . '<button class="button button-primary">' . esc_html__( 'Prepare storage (restrictions stay off)', 'live-support-tickets' ) . '</button></form>'; } elseif ( 'settings' === $tab ) {
					self::settings( $s, $c ); } elseif ( 'form' === $tab ) {
						self::form(); } elseif ( 'notifications' === $tab ) {
						self::notifications( $s ); } else {
									self::review( $s, $c ); }
						echo '</div>';
			} finally {
				$s->close(); }
		} catch ( VWS_Lifecycle_Error $e ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $e->getMessage() ) . '</p></div>'; }
	}
	private static function settings( VWS_Lifecycle_Store $s, array $c ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
		echo self::open( 'prepare' ) . '<p><button class="button">' . esc_html__( 'Prepare or recheck storage', 'live-support-tickets' ) . '</button></p></form>';
		$v = array_merge(
			array(
				'free_plan'      => 0,
				'free_limit'     => 3,
				'legacy_days'    => 90,
				'legacy_daily'   => 10,
				'legacy_enabled' => false,
			),
			$c['settings']
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
		echo '<p>' . esc_html__( 'Trial plan properties opt in explicitly. Defaults: 60 days, two 30-day renewals, inactivity after 30 days and a warning five days before the next deadline. Existing accounts remain unenrolled until individually reviewed.', 'live-support-tickets' ) . '</p>' . self::open( 'settings', $c['revision'] );
		echo '<p><label>' . esc_html__( 'Free account plan', 'live-support-tickets' ) . ' <select name="free_plan"><option value="0">' . esc_html__( 'Select a plan', 'live-support-tickets' ) . '</option>';
		foreach ( $s->query( 'SELECT id,name FROM plans ORDER BY name,id LIMIT 500' )['rows'] as $plan ) {
			echo '<option value="' . (int) $plan['id'] . '" ' . selected( (int) $v['free_plan'], (int) $plan['id'], false ) . '>' . esc_html( $plan['name'] ) . '</option>'; }
		echo '</select></label></p>';
		foreach ( array(
			'free_limit'   => __( 'Active free projects per contact', 'live-support-tickets' ),
			'legacy_days'  => __( 'Legacy campaign inactivity days', 'live-support-tickets' ),
			'legacy_daily' => __( 'Legacy campaign maximum pauses per UTC day', 'live-support-tickets' ),
		) as $key => $label ) {
			echo '<p><label>' . esc_html( $label ) . ' <input name="' . esc_attr( $key ) . '" type="number" min="1" max="3650" value="' . (int) $v[ $key ] . '"></label></p>'; }
		echo '<p><label><input type="checkbox" name="enabled" value="1" ' . checked( $c['enabled'], true, false ) . '> ' . esc_html__( 'Enable trial enrollment for new registrations', 'live-support-tickets' ) . '</label></p><p><label><input type="checkbox" name="legacy_enabled" value="1" ' . checked( ! empty( $v['legacy_enabled'] ), true, false ) . '> ' . esc_html__( 'Also enable the separately reviewed legacy dormant campaign', 'live-support-tickets' ) . '</label></p><p><label><input type="checkbox" name="rollout_reviewed" value="1"> ' . esc_html__( 'I approve this rollout and have installed and tested the compatible streaming server and connection clients. I reviewed domains, paid plans, notifications and the rollback procedure.', 'live-support-tickets' ) . '</label></p><button class="button button-primary">' . esc_html__( 'Save reviewed policy settings', 'live-support-tickets' ) . '</button></form><details><summary>' . esc_html__( 'Plan property reference', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'Set these properties on the selected account plan or an organization incentive plan. Values are snapshots at enrollment; later plan edits do not silently rewrite existing trials. Account trials can suspend or return to a free plan on expiry. Organization trials are optional and return to the configured Default organization plan after expiry.', 'live-support-tickets' ) . '</p><pre>' . esc_html(
			wp_json_encode(
				array(
					'vws_trial_enabled'     => true,
					'vws_trial_days'        => 60,
					'vws_trial_renew_days'  => 30,
					'vws_trial_renew_limit' => 2,
					'vws_inactivity_days'   => 30,
					'vws_warning_days'      => 5,
					'vws_domain_required'   => true,
					'vws_free_accounts'     => 3,
				),
				JSON_PRETTY_PRINT
			)
		) . '</pre></details>';
	}
	private static function form() {
		$f = VWS_Lifecycle_Customer::form_settings();
		$defaults = array(
			'title' => __( 'Trial renewal request', 'live-support-tickets' ),
			'intro' => __( 'Tell us what you are building and what would help you launch. Your submission opens a support conversation.', 'live-support-tickets' ),
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
		echo self::open( 'form' );
		foreach ( array(
			'title' => __( 'Form title (blank uses default)', 'live-support-tickets' ),
			'intro' => __( 'Form introduction (blank uses default)', 'live-support-tickets' ),
		) as $key => $label ) {
			echo '<p><label>' . esc_html( $label ) . '<br><textarea rows="3" cols="80" name="' . esc_attr( $key ) . '" placeholder="' . esc_attr( $defaults[ $key ] ) . '">' . esc_textarea( $f[ $key ] ) . '</textarea></label></p>'; }
		$lines = array();
		foreach ( $f['reasons'] as $key => $label ) {
			$lines[] = $key . '|' . $label; }
		$example = array();
		foreach ( VWS_Lifecycle_Customer::reasons() as $key => $label ) {
			$example[] = $key . '|' . $label;
		}
		echo '<p><label>' . esc_html__( 'Reason choices: stable key|label, one per line (blank uses defaults)', 'live-support-tickets' ) . '<br><textarea rows="6" cols="80" name="reasons" placeholder="' . esc_attr( implode( "\n", $example ) ) . '">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea></label></p><p><label>' . esc_html__( 'Support department ID', 'live-support-tickets' ) . ' <input name="department" type="number" min="0" value="' . (int) $f['department'] . '"></label></p><button class="button button-primary">' . esc_html__( 'Save renewal form', 'live-support-tickets' ) . '</button></form>';
	}
	private static function notifications( VWS_Lifecycle_Store $s ) {
		$health = get_option( 'vws_lifecycle_worker_health', array() );
		if ( is_array( $health ) && 'review_required' === ( $health['status'] ?? '' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The last lifecycle worker found records that need review. Other valid records can still be processed. Review the affected accounts and delivery receipts before retrying a failed or ambiguous notification.', 'live-support-tickets' ) . '</p><pre>' . esc_html( wp_json_encode( $health ) ) . '</pre></div>';
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
		echo '<p>' . esc_html__( 'Allowed placeholders: {name}, {account}, {deadline}, {account_url}, {upgrade_url}, {support_url}. No credentials are included. Sending starts only after policy activation; failed or ambiguous handoffs require review.', 'live-support-tickets' ) . '</p>' . self::open( 'templates' );
		foreach ( VWS_Lifecycle_Notifications::templates() as $key => $value ) {
			echo '<p><label>' . esc_html( $key ) . '<br><textarea name="' . esc_attr( $key ) . '" cols="90" rows="' . ( str_ends_with( $key, '_subject' ) ? 1 : 7 ) . '">' . esc_textarea( $value ) . '</textarea></label></p>'; }
		echo '<button class="button button-primary">' . esc_html__( 'Save notification templates', 'live-support-tickets' ) . '</button></form><h2>' . esc_html__( 'Recent delivery receipts', 'live-support-tickets' ) . '</h2><table class="widefat"><tr><th>' . esc_html__( 'Account', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Notification', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'State', 'live-support-tickets' ) . '</th></tr>';
		foreach ( $s->query( 'SELECT object_id,kind,state FROM vws_lifecycle_outbox ORDER BY created DESC LIMIT 10' )['rows'] as $r ) {
			echo '<tr><td>' . (int) $r['object_id'] . '</td><td>' . esc_html( $r['kind'] ) . '</td><td>' . esc_html( $r['state'] ) . '</td></tr>'; }
		echo '</table>';
	}
	private static function review( VWS_Lifecycle_Store $s, array $c ) {
		$q    = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['q'] ) ), 0, 200 ) : '';
		$page = isset( $_GET['trial_page'] ) && is_scalar( $_GET['trial_page'] ) ? max( 1, absint( $_GET['trial_page'] ) ) : 1;
		$rows = $s->query( 'SELECT id,name,contactId,planId,domain,lastActivityAt,lastAccess FROM accounts WHERE name LIKE ? OR domain LIKE ? ORDER BY id DESC LIMIT 11 OFFSET ?', 'ssi', array( '%' . addcslashes( $q, '%_\\' ) . '%', '%' . addcslashes( $q, '%_\\' ) . '%', ( $page - 1 ) * 10 ) )['rows'];
		echo '<p>' . esc_html__( 'Preview only. Missing activity or inferred domains need review. Do not apply a new deadline to old accounts in bulk. Domain claims and renewal history are retained after upgrades or pauses.', 'live-support-tickets' ) . '</p><form method="get"><input type="hidden" name="page" value="vws-lifecycle"><input name="q" value="' . esc_attr( $q ) . '"><button class="button">' . esc_html__( 'Search accounts', 'live-support-tickets' ) . '</button></form><table class="widefat"><thead><tr><th>' . esc_html__( 'Account / contact', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Domain', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Activity / trial status', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $rows, 0, 10 ) as $r ) {
			$a      = $s->account( (int) $r['id'] );
			$status = $s->status( $a );
			echo '<tr><td><a href="' . esc_url(
				add_query_arg(
					array(
						'page'   => 'vw-support-accounts',
						'action' => 'edit-account',
						'id'     => (int) $r['id'],
					),
					admin_url( 'admin.php' )
				)
			) . '">' . esc_html( $r['name'] ) . '</a> / #' . (int) $r['contactId'] . '</td><td>' . esc_html( $r['domain'] ?: __( 'Unverified / missing', 'live-support-tickets' ) ) . '</td><td>' . esc_html( $r['lastActivityAt'] ? wp_date( 'Y-m-d H:i', (int) $r['lastActivityAt'] ) : __( 'No verified activity timestamp', 'live-support-tickets' ) ) . '<br>' . esc_html( VWS_Lifecycle_Customer::state_label( $status['state'] ) ) . '<br>' . esc_html( $r['lastAccess'] ?? '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'trial_page', $page - 1 ) ) . '">' . esc_html__( 'Previous', 'live-support-tickets' ) . '</a> '; }
		if ( count( $rows ) > 10 ) {
			echo '<a class="button" href="' . esc_url( add_query_arg( 'trial_page', $page + 1 ) ) . '">' . esc_html__( 'Next', 'live-support-tickets' ) . '</a>'; }
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
		echo '<details><summary>' . esc_html__( 'Reviewed account exception', 'live-support-tickets' ) . '</summary>' . self::open( 'exception' ) . '<p><label>' . esc_html__( 'Account ID', 'live-support-tickets' ) . ' <input type="number" min="1" name="account_id" required></label></p><p><label>' . esc_html__( 'Operation', 'live-support-tickets' ) . ' <select name="exception"><option value="attest">' . esc_html__( 'Attest verified domain ownership', 'live-support-tickets' ) . '</option><option value="enroll">' . esc_html__( 'Enroll this reviewed account in its trial plan', 'live-support-tickets' ) . '</option><option value="resume">' . esc_html__( 'Clear the owner pause only', 'live-support-tickets' ) . '</option><option value="renew">' . esc_html__( 'Extend an enrolled trial', 'live-support-tickets' ) . '</option></select></label></p><p><label>' . esc_html__( 'Verified domain', 'live-support-tickets' ) . ' <input name="domain"></label></p><p><label>' . esc_html__( 'Optional reviewed legacy last-use date (YYYY-MM-DD)', 'live-support-tickets' ) . ' <input name="last_access_date" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" maxlength="10"></label><br>' . esc_html__( 'For domain attestation only: must match the stored last-use date. Its end of day in the account database timezone becomes migration evidence; missing history is never assumed dormant.', 'live-support-tickets' ) . '</p><p><label>' . esc_html__( 'Extension days', 'live-support-tickets' ) . ' <input type="number" name="days" value="30" min="1" max="3650"></label></p><p><label>' . esc_html__( 'Ownership evidence / exception reason', 'live-support-tickets' ) . '<br><textarea required name="reason" rows="3" cols="80" maxlength="2000"></textarea></label></p><input type="hidden" name="request_id" value="' . esc_attr( wp_generate_uuid4() ) . '"><button class="button">' . esc_html__( 'Apply selected reviewed exception', 'live-support-tickets' ) . '</button></form></details>';
		self::organization_form( $s );
	}
	private static function organization_form( VWS_Lifecycle_Store $s ) {
		echo '<p>' . esc_html__( 'The organization plan accounts property is one shared pool of active free or trial projects across its contacts. Suspended and non-trial premium accounts are excluded. An optional vws_free_accounts ceiling from zero to 100 can limit each contact within that pool.', 'live-support-tickets' ) . '</p>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The local markup builder escapes every dynamic field; identifiers/statuses are typed integers.
		echo '<details><summary>' . esc_html__( 'Reviewed organization incentive', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'Organization trials are optional for future agency offers. Account plans can provide Pro trials directly. This reviewed operation only changes an organization from its configured Default plan to a trial plan; expiry restores Default. It never installs a plugin or suspends account plans, and a later paid upgrade is preserved.', 'live-support-tickets' ) . '</p>' . self::open( 'organization' );
		$default = $s->default_organization_plan();
		if ( ! $default ) { echo '<p>' . esc_html__( 'Configure a valid non-trial Default organization plan in Accounts settings before using organization trials.', 'live-support-tickets' ) . '</p></form></details>'; return; }
		echo '<input type="hidden" name="base_plan" value="' . (int) $default['id'] . '"><p><strong>' . esc_html__( 'Default organization plan:', 'live-support-tickets' ) . '</strong> ' . esc_html( $default['name'] ) . ' #' . (int) $default['id'] . '</p>';
		foreach ( array(
			'organization_id' => __( 'Organization ID', 'live-support-tickets' ),
			'contact_id'      => __( 'Owner contact ID', 'live-support-tickets' ),
			'trial_plan'      => __( 'Trial organization plan ID', 'live-support-tickets' ),
			'days'            => __( 'Trial days', 'live-support-tickets' ),
		) as $key => $label ) {
			echo '<p><label>' . esc_html( $label ) . ' <input required name="' . esc_attr( $key ) . '" type="number" min="1" value="' . ( 'days' === $key ? 30 : '' ) . '"></label></p>';
		}
		echo '<p><label><input required type="checkbox" name="rollout_reviewed" value="1"> ' . esc_html__( 'I approve this specific organization trial and its return to the configured Default plan.', 'live-support-tickets' ) . '</label></p><button class="button">' . esc_html__( 'Grant reviewed organization trial', 'live-support-tickets' ) . '</button></form></details>';
	}

	public static function post() {
		try {
			self::guard();
			check_admin_referer( 'vws_lifecycle_admin' );
			$in = wp_unslash( $_POST );
			$op = $in['operation'] ?? '';
			if ( 'prepare' === $op ) {
				self::prepare(); } elseif ( 'form' === $op ) {
				$reasons = array();
				$raw     = self::text( $in, 'reasons', 5000 );
				foreach ( preg_split( '/\R/', $raw ) as $line ) {
					if ( '' === trim( $line ) ) {
						continue;
					} $parts = explode( '|', $line, 2 );
					if ( ! preg_match( '/\A[a-z][a-z0-9_]{0,31}\z/', $parts[0] ) || empty( $parts[1] ) || count( $reasons ) >= 20 || isset( $reasons[ $parts[0] ] ) ) {
						throw new VWS_Lifecycle_Error( __( 'Use up to 20 unique reason keys and nonempty labels.', 'live-support-tickets' ), 'lifecycle_form' );
					} $reasons[ $parts[0] ] = sanitize_text_field( $parts[1] ); }
				update_option(
					'vws_lifecycle_form',
					array(
						'title'      => self::text( $in, 'title', 200 ),
						'intro'      => self::text( $in, 'intro', 2000 ),
						'department' => self::number( $in, 'department', 0, 2147483647 ),
						'reasons'    => $reasons,
					),
					false
				);
				} elseif ( 'templates' === $op ) {
					$values = array();
					foreach ( VWS_Lifecycle_Notifications::defaults() as $key => $default ) {
								$values[ $key ] = self::text( $in, $key, 10000 );
						if ( '' === trim( $values[ $key ] ) ) {
							$values[ $key ] = $default;
						}
					} update_option( 'vws_lifecycle_templates', $values, false );
				} else {
					$s = VWS_Lifecycle_Store::connect(); try {
						if ( 'settings' === $op ) {
							$c       = $s->config();
							$enabled = '1' === ( $in['enabled'] ?? '' );
							$legacy  = '1' === ( $in['legacy_enabled'] ?? '' );
							if ( ( $enabled || $legacy ) && '1' !== ( $in['rollout_reviewed'] ?? '' ) ) {
								throw new VWS_Lifecycle_Error( __( 'Review and approve the concrete rollout before enabling restrictions or the legacy campaign.', 'live-support-tickets' ), 'lifecycle_approval', 409 ); }
							$v = array(
								'free_plan'      => self::number( $in, 'free_plan', 1, 2147483647 ),
								'free_limit'     => self::number( $in, 'free_limit', 1, 100 ),
								'legacy_days'    => self::number( $in, 'legacy_days', 1, 3650 ),
								'legacy_daily'   => self::number( $in, 'legacy_daily', 1, 100 ),
								'legacy_enabled' => $enabled && $legacy,
							);
							if ( $c['bonus_only'] && ! $enabled ) {
								$v['connect_bonus_only'] = true;
							}
							if ( $enabled ) {
								$p      = $s->query( 'SELECT properties FROM plans WHERE id=?', 'i', array( $v['free_plan'] ) )['rows'][0] ?? null;
								$policy = VWS_Lifecycle_Policy::from_properties( $p ? json_decode( $p['properties'], true ) : null );
								if ( is_wp_error( $policy ) || ! $policy['enabled'] ) {
														throw new VWS_Lifecycle_Error( __( 'Explicitly opt the selected free plan into trials before activation.', 'live-support-tickets' ), 'lifecycle_plan', 409 ); }
							}
							$s->configure( $v, self::number( $in, 'revision', 1, PHP_INT_MAX ), $enabled );
							if ( ( $enabled || $c['bonus_only'] ) && ! wp_next_scheduled( VWS_Lifecycle::HOOK ) ) {
								wp_schedule_event( time() + 300, 'vws_lifecycle_quarter_hour', VWS_Lifecycle::HOOK );
								} elseif ( ! $enabled && ! $c['bonus_only'] ) {
												wp_clear_scheduled_hook( VWS_Lifecycle::HOOK ); }
						} elseif ( 'organization' === $op ) {
							$contact  = VWS_Lifecycle::contact( self::number( $in, 'contact_id', 1, 2147483647 ) );
							$org_id   = self::number( $in, 'organization_id', 1, 2147483647 );
							$verified = $s->query( 'SELECT id FROM vws_lifecycle_sites WHERE contact_id=? AND verified_at>0 LIMIT 1', 'i', array( (int) $contact->id ) )['rows'];
							if ( (int) $contact->organizationId !== $org_id || ! $verified || '1' !== ( $in['rollout_reviewed'] ?? '' ) ) {
								throw new VWS_Lifecycle_Error( __( 'Review the contact, verified site and incentive approval before granting an organization trial.', 'live-support-tickets' ), 'lifecycle_incentive', 409 ); }
							$s->organization_trial( $org_id, (int) $contact->id, self::number( $in, 'trial_plan', 1, 2147483647 ), self::number( $in, 'base_plan', 1, 2147483647 ), self::number( $in, 'days', 1, 3650 ) );
						} elseif ( 'exception' === $op ) {
							$id = self::number( $in, 'account_id', 1, 2147483647 );
							$a  = $s->account( $id );
							VWS_Lifecycle::contact( (int) $a['contactId'] );
							$reason = self::text( $in, 'reason', 2000 );
							if ( strlen( trim( $reason ) ) < 10 ) {
												throw new VWS_Lifecycle_Error( __( 'Record meaningful ownership evidence or an exception reason.', 'live-support-tickets' ), 'lifecycle_evidence' ); }
							$action      = $in['exception'] ?? '';
							$legacy_date = self::text( $in, 'last_access_date', 10 );
							if ( 'resume' === $action ) {
								$s->mutate(
									$id,
									(int) $a['contactId'],
									'resume',
									self::text( $in, 'request_id', 36 ),
									array(
										'reason' => $reason,
										'administrator_uid' => get_current_user_id(),
									),
									true
								);
								$s->notify_services( $id ); } elseif ( 'renew' === $action ) {
								$s->mutate(
									$id,
									(int) $a['contactId'],
									'renew',
									self::text( $in, 'request_id', 36 ),
									array(
										'days'   => self::number( $in, 'days', 1, 3650 ),
										'reason' => $reason,
										'administrator_uid' => get_current_user_id(),
									),
									true
								); } elseif ( in_array( $action, array( 'attest', 'enroll' ), true ) ) {
														$d = VWS_Lifecycle_Policy::domain( self::text( $in, 'domain', 2048 ) );
									if ( is_wp_error( $d ) ) {
										throw new VWS_Lifecycle_Error( $d->get_error_message(), 'lifecycle_domain' ); }
									if ( 'enroll' === $action ) {
										$p = VWS_Lifecycle_Policy::from_properties( $a['plan_properties'] );
										if ( is_wp_error( $p ) ) {
													throw new VWS_Lifecycle_Error( $p->get_error_message(), 'lifecycle_policy' );
										} $s->enroll( $id, $p, $d, true, $reason ); } else {
											$s->locks(
												array( 'domain:' . $d, 'contact:' . $a['contactId'] ),
												function () use ( $s, $d, $id, $a, $reason, $legacy_date ) {
													$s->transaction(
														function () use ( $s, $d, $id, $a, $reason, $legacy_date ) {
															$existing = $s->record( 'account', $id, true );
															if ( $existing && $existing['domain'] !== $d ) {
																throw new VWS_Lifecycle_Error( __( 'Changing an enrolled domain requires a separate ownership migration review.', 'live-support-tickets' ), 'lifecycle_domain', 409 ); }
															$current = $s->account( $id, (int) $a['contactId'], true );
															if ( '' !== $legacy_date ) {
																$stored_date    = $current['lastAccess'] ?? '';
																$date           = DateTimeImmutable::createFromFormat( '!Y-m-d', $legacy_date, new DateTimeZone( 'UTC' ) );
																$activity_upper = (int) ( $s->query( 'SELECT UNIX_TIMESTAMP(CONCAT(?," 23:59:59")) AS upper_bound', 's', array( $legacy_date ) )['rows'][0]['upper_bound'] ?? 0 );
																if ( ! $date || $activity_upper < 1 || $date->format( 'Y-m-d' ) !== $legacy_date || $legacy_date !== $stored_date || $activity_upper > $s->now() ) {
																	throw new VWS_Lifecycle_Error( __( 'The reviewed last-use date must match the stored historical date and be in the past.', 'live-support-tickets' ), 'lifecycle_activity', 409 ); }
																$s->query( 'UPDATE accounts SET lastActivityAt=GREATEST(lastActivityAt,?) WHERE id=?', 'ii', array( $activity_upper, $id ) );
																$reason .= ' [legacy lastAccess: ' . $legacy_date . ' account DB day-end]';
															}
															$s->claim( $d, $id, (int) $a['contactId'], $reason );
															$s->query( 'UPDATE accounts SET domain=? WHERE id=?', 'si', array( $d, $id ) );
														}
													);
												}
											);
										if ( $s->record( 'account', $id ) ) {
											$s->verify( $id, (int) $a['contactId'], $d, $reason ); }
										}
								} else {
									throw new VWS_Lifecycle_Error( __( 'Choose a supported trial operation.', 'live-support-tickets' ), 'lifecycle_operation' ); }
						} else {
							throw new VWS_Lifecycle_Error( __( 'Choose a supported trial operation.', 'live-support-tickets' ), 'lifecycle_operation' ); }
					} finally {
						$s->close(); }
				}
				wp_safe_redirect( admin_url( 'admin.php?page=vws-lifecycle' ) );
				exit;
		} catch ( VWS_Lifecycle_Error $e ) {
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => (int) $e->getCode() ) ); }
	}
	private static function text( array $in, string $key, int $max ) {
		$v = $in[ $key ] ?? '';
		if ( ! is_string( $v ) || strlen( $v ) > $max ) {
			throw new VWS_Lifecycle_Error( __( 'Invalid or oversized trial setting.', 'live-support-tickets' ), 'lifecycle_input' );
		} return sanitize_textarea_field( $v ); }
	private static function number( array $in, string $key, int $min, int $max ) {
		$v = $in[ $key ] ?? '';
		if ( ! is_scalar( $v ) || ! preg_match( '/\A(?:0|[1-9][0-9]*)\z/', (string) $v ) || (int) $v < $min || (int) $v > $max ) {
			throw new VWS_Lifecycle_Error( __( 'Trial setting is outside its permitted range.', 'live-support-tickets' ), 'lifecycle_input' );
		} return (int) $v; }
}
