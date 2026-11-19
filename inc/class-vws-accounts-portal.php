<?php
/**
 * Searchable owner accounts and organization install inventory.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Existing contact schema names are fixed contracts.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Service errors are escaped by the final HTML renderer.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET selectors only filter authorized reads; mutation handlers enforce POST nonces separately.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Fresh UID/membership ownership reads must not reuse a stale persistent cache.


/** Native account reader and organization install presentation. */
final class VWS_Accounts_Portal {
	/**
	 * Keep the existing native UID read right; service mutations require confirmation separately.
	 *
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	private static function read_owner() {
		if ( ! is_user_logged_in() ) {
			throw new VWS_Lifecycle_Error( __( 'Sign in to manage your accounts.', 'live-support-tickets' ), 'pro_owner', 403 ); }
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE uid=%d LIMIT 2', $wpdb->prefix . 'vws_contacts', get_current_user_id() ) );
		if ( count( $rows ) !== 1 || ! VWliveSupport::contactAccessAllowed( $rows[0] ) ) {
			throw new VWS_Lifecycle_Error( __( 'Link one active CRM contact to your WordPress user before viewing accounts.', 'live-support-tickets' ), 'pro_owner', 403 ); }
		return $rows[0];
	}
	/**
	 * Read a bounded read-only search or page selector.
	 *
	 * @param string $key Stable request or native access key.
	 * @return mixed
	 */
	private static function query( string $key ) {
		return is_string( $_GET[ $key ] ?? null ) ? substr( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ), 0, 120 ) : '';
	}
	/**
	 * Return the current account shortcode permalink.
	 *
	 * @return mixed
	 */
	private static function base() {
		$url = get_permalink();
		return $url ? $url : home_url( '/my-accounts/' );
	}
	/**
	 * Render a search form retaining the plain permalink page identifier.
	 *
	 * @param string $tab Stable selected account tab.
	 * @param string $q Sanitized search text.
	 * @return mixed
	 */
	private static function search( string $tab, string $q ) {
		parse_str( (string) wp_parse_url( self::base(), PHP_URL_QUERY ), $query );
		$page = ! empty( $query['page_id'] ) && is_scalar( $query['page_id'] ) ? '<input type="hidden" name="page_id" value="' . absint( $query['page_id'] ) . '">' : '';
		return '<form method="get" class="vws-account-search" action="' . esc_url( self::base() ) . '">' . $page . '<input type="hidden" name="vws_account_tab" value="' . esc_attr( $tab ) . '"><label for="vws-account-search">' . esc_html__( 'Search accounts or domains', 'live-support-tickets' ) . '</label><div><input id="vws-account-search" type="search" name="account_search" maxlength="120" value="' . esc_attr( $q ) . '"><button class="ui button small" type="submit">' . esc_html__( 'Search', 'live-support-tickets' ) . '</button></div></form>';
	}
	/**
	 * Render ten-item pagination links without double URL escaping.
	 *
	 * @param int    $page Current result page.
	 * @param int    $total Number of matching results.
	 * @param string $tab Stable selected account tab.
	 * @param string $q Sanitized search text.
	 * @return mixed
	 */
	private static function pages( int $page, int $total, string $tab, string $q ) {
		$base = add_query_arg(
			array(
				'vws_account_tab' => $tab,
				'account_search'  => $q,
				'accounts_page'   => 999999999,
			),
			self::base()
		);
		return '<nav class="vws-account-pagination" aria-label="' . esc_attr__( 'Account pages', 'live-support-tickets' ) . '">' . wp_kses_post(
			(string) paginate_links(
				array(
					'base'     => str_replace( '999999999', '%#%', $base ),
					'format'   => '',
					'current'  => $page,
					'total'    => max( 1, (int) ceil( $total / 10 ) ),
					'add_args' => false,
				)
			)
		) . '</nav>';
	}
	/**
	 * Render an account domain after canonical validation.
	 *
	 * @param array $a Owned account record.
	 * @return mixed
	 */
	private static function domain( array $a ) {
		$domain = VWS_Lifecycle_Policy::domain( $a['domain'] ?? '' );
		return is_wp_error( $domain ) ? '' : '<a class="vws-account-domain" href="' . esc_url( 'https://' . $domain . '/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $domain ) . '</a>';
	}
	/**
	 * Save an owner preference while retaining unrelated account properties.
	 *
	 * @param int    $id Account identifier.
	 * @param string $plugin Private plugin slug; empty selects the whole account.
	 * @param bool   $disabled Whether the native preference disables access.
	 * @param string $label Translated action label.
	 * @return mixed
	 */
	private static function preference( int $id, string $plugin, bool $disabled, string $label ) {
		return '<form method="post" class="vws-pro-preference" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="vws_pro_preference"><input type="hidden" name="account_id" value="' . $id . '"><input type="hidden" name="plugin" value="' . esc_attr( $plugin ) . '"><input type="hidden" name="disabled" value="' . ( $disabled ? 1 : 0 ) . '">' . wp_nonce_field( 'vws_pro_preference', '_wpnonce', true, false ) . '<button type="submit" class="ui button tiny">' . esc_html( $label ) . '</button></form>';
	}
	/**
	 * Safe owner-scoped install labels and connection reports, without credentials.
	 *
	 * @param VWS_Lifecycle_Store $s Account store.
	 * @param array               $a Owned account.
	 * @return array
	 */
	private static function connections( VWS_Lifecycle_Store $s, array $a ) {
		$reports = VWS_Account_Connections::reported( VWliveSupport::accessDecodeArray( $a['meta'] ?? '' ) );
		$labels  = '';
		$catalog = VWS_Pro_Installs::catalog();
		if ( VWS_Pro_Installs::settings()['prepared'] ) {
			$site = $s->query( 'SELECT domain,created,updated FROM vws_pro_sites WHERE account_id=?', 'i', array( (int) $a['id'] ) )['rows'][0] ?? null;
			if ( $site && ! is_wp_error( VWS_Lifecycle_Policy::domain( $site['domain'] ) ) ) {
				$reports['managed-updater'] = array(
					'plugin'  => 'videowhisper-updater',
					'domain'  => $site['domain'],
					'created' => (int) $site['created'],
					'updated' => (int) $site['updated'],
				);
			}
			foreach ( $s->query( 'SELECT plugin,version,state,updated FROM vws_pro_installs WHERE account_id=? AND state NOT IN ("not_reported","disconnected") ORDER BY plugin LIMIT 40', 'i', array( (int) $a['id'] ) )['rows'] as $item ) {
				$labels .= '<span class="ui small label">' . esc_html( $catalog[ $item['plugin'] ]['name'] ?? $item['plugin'] ) . ' <small>' . esc_html( $item['version'] ) . '</small></span>';
			}
		}
		if ( ! $reports ) {
			return array(
				'labels'  => $labels,
				'details' => '',
				'warning' => '',
			); }
		$html      = '<details class="vws-account-details"><summary>' . esc_html__( 'Connected plugins', 'live-support-tickets' ) . '</summary><div class="vws-billing-scroll"><table class="ui small table"><thead><tr><th>' . esc_html__( 'Plugin', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Website', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'First reported', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Last reported', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
		$streaming = array();
		foreach ( $reports as $row ) {
			$html            .= '<tr><td>' . esc_html( $row['plugin'] ) . '</td><td>' . esc_html( $row['domain'] ) . '</td><td>' . esc_html( $row['created'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['created'] ) : __( 'Not recorded', 'live-support-tickets' ) ) . '</td><td>' . esc_html( $row['updated'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['updated'] ) : __( 'Not recorded', 'live-support-tickets' ) ) . '</td></tr>';
			$streaming_plugin = 'videowhisper-live-streaming' === $row['plugin'] ? 'videowhisper-live-streaming-integration' : $row['plugin'];
			if ( in_array( $streaming_plugin, array( 'ppv-live-webcams', 'webcam-2way-videochat', 'videowhisper-live-streaming-integration' ), true ) ) {
				$streaming[ $streaming_plugin . '|' . $row['domain'] ] = true; }
		}
		$html   .= '</tbody></table></div><p>' . esc_html__( 'These are connection reports, not a live check that every plugin is still installed. App credentials are available in Configure apps.', 'live-support-tickets' ) . '</p></details>';
		$warning = '';
		if ( count( $streaming ) > 1 && ! empty( $a['properties']['loginURL'] ) ) {
			$warning = '<p class="ui warning message">' . esc_html__( 'Multiple streaming applications or websites have reported this account. They share one loginURL callback and may overwrite each other’s connection settings. Use a separate account for each streaming application or ask support to review the configuration.', 'live-support-tickets' ) . ' <a href="' . esc_url( VWS_Lifecycle::links()['support_url'] ) . '">' . esc_html__( 'Contact support', 'live-support-tickets' ) . '</a></p>';
		}
		return array(
			'labels'  => $labels,
			'details' => $html,
			'warning' => $warning,
		);
	}
	/**
	 * Render owner-scoped accounts or delegate existing detail workflows.
	 *
	 * @param mixed $atts Existing shortcode attributes.
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	public static function accounts( $atts ) {
		foreach ( array( 'statistics', 'schedule', 'streams', 'restreams', 'testStream', 'configureApps', 'status', 'editAccount', 'resetPin' ) as $key ) {
			if ( ! empty( $_GET[ $key ] ) ) {
				return VWliveSupport::videowhisper_support_accounts_content( $atts ); }
		}
		if ( ! empty( $_GET['vws_trial_account'] ) ) {
			return VWS_Lifecycle_Customer::render(); }
		$s = null;
		try {
			$c          = self::read_owner();
			$s          = VWS_Lifecycle_Store::connect();
			$q          = self::query( 'account_search' );
			$has_domain = ! empty( $s->query( "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='accounts' AND COLUMN_NAME='domain'" )['rows'] );
			$where      = 'a.contactId=?';
			$types      = 'i';
			$values     = array( (int) $c->id );
			if ( '' !== $q ) {
				$like     = '%' . str_replace( array( '=', '%', '_' ), array( '==', '=%', '=_' ), $q ) . '%';
				$where   .= $has_domain ? " AND (a.name LIKE ? ESCAPE '=' OR a.domain LIKE ? ESCAPE '=')" : " AND a.name LIKE ? ESCAPE '='";
				$types   .= $has_domain ? 'ss' : 's';
				$values[] = $like;
				if ( $has_domain ) {
					$values[] = $like; }
			}
			$total = (int) $s->query( 'SELECT COUNT(*) AS n FROM accounts a WHERE ' . $where, $types, $values )['rows'][0]['n'];
			$page  = min( max( 1, absint( self::query( 'accounts_page' ) ) ), max( 1, (int) ceil( $total / 10 ) ) );
			$rows  = $s->query( 'SELECT a.*,p.id AS native_plan_id,p.name AS plan_name,p.properties AS plan_properties FROM accounts a LEFT JOIN plans p ON p.id=a.planId WHERE ' . $where . ' ORDER BY a.id DESC LIMIT 10 OFFSET ?', $types . 'i', array_merge( $values, array( ( $page - 1 ) * 10 ) ) )['rows'];
			$html  = '<h2>' . esc_html__( 'My Accounts', 'live-support-tickets' ) . '</h2>' . ( $c->confirmed ? VWS_Lifecycle_Customer::account_overview( $s, $c ) : '' ) . self::search( 'accounts', $q );
			if ( ! $c->confirmed ) {
				$html .= '<p class="ui message">' . esc_html__( 'Confirm your contact email before managing renewals or Pro installs. You can still view your existing accounts.', 'live-support-tickets' ) . '</p>'; }
			if ( isset( $_GET['trial_saved'] ) ) {
				$html .= '<p class="ui positive message" role="status">' . esc_html__( 'Your request was saved. Review the account status below.', 'live-support-tickets' ) . '</p>'; }
			if ( ! $rows ) {
				$html .= '<p>' . esc_html__( 'No matching accounts found.', 'live-support-tickets' ) . '</p>'; }
			$settings = VWliveSupport::getOptions();
			foreach ( $rows as $a ) {
				$a['properties']      = json_decode( $a['properties'] ? $a['properties'] : '{}', true );
				$a['plan_properties'] = json_decode( $a['plan_properties'] ? $a['plan_properties'] : '{}', true );
				if ( ! is_array( $a['properties'] ) || ! is_array( $a['plan_properties'] ) ) {
					throw new VWS_Lifecycle_Error( __( 'Account properties need administrator review.', 'live-support-tickets' ), 'pro_properties', 503 ); }
				$v          = VWS_Lifecycle::summary( $s, $a );
				$html      .= '<article class="vws-account-card"><header><div><h3>' . esc_html( $a['name'] ) . '</h3>' . self::domain( $a ) . '</div><div class="vws-account-plan"><span class="ui label">' . esc_html( $a['plan_name'] ? $a['plan_name'] : __( 'Plan needs review', 'live-support-tickets' ) ) . '</span> <a class="ui button small primary" href="' . esc_url( $v['upgrade_url'] ) . '">' . esc_html__( 'Upgrade', 'live-support-tickets' ) . '</a></div></header>';
				$connection = self::connections( $s, $a );
				if ( $connection['labels'] ) {
					$html .= '<div class="vws-installed-plugins" aria-label="' . esc_attr__( 'Installed plugins', 'live-support-tickets' ) . '">' . $connection['labels'] . '</div>'; }
				$html .= $connection['warning'];
				if ( $c->confirmed ) {
					$html .= VWS_Lifecycle_Customer::account_actions( $s, $a, $v, false ); }
					$html .= '<div class="vws-account-actions">';
					$links = array(
						'editAccount' => __( 'Edit account', 'live-support-tickets' ),
						'statistics'  => __( 'Statistics', 'live-support-tickets' ),
					);
					if ( ! empty( $settings['accountsAPI'] ) ) {
						$links['status']  = __( 'Service status', 'live-support-tickets' );
						$links['streams'] = __( 'Streams', 'live-support-tickets' ); }
					if ( ! empty( $settings['accountsRTMP'] ) || ! empty( $settings['accountsHLS'] ) || ! empty( $settings['accountsWebRTC'] ) ) {
						$links['configureApps'] = __( 'Configure apps', 'live-support-tickets' ); }
					if ( ! empty( $a['plan_properties']['schedule'] ) && ! empty( $a['properties']['schedule'] ) && ! empty( $a['properties']['recordUser'] ) && ! empty( $a['properties']['schedulePath'] ) ) {
						$links['schedule'] = __( 'Schedule', 'live-support-tickets' ); }
					if ( ! empty( $settings['accountsAPI'] ) && ! empty( $a['plan_properties']['restream'] ) && ! empty( $a['properties']['restreamURL'] ) ) {
						$links['restreams'] = __( 'Restreams', 'live-support-tickets' ); }
					foreach ( $links as $key => $label ) {
						$html .= '<a class="ui button tiny" href="' . esc_url(
							add_query_arg(
								array(
									$key    => (int) $a['id'],
									'nonce' => wp_create_nonce( $key ),
								),
								self::base()
							)
						) . '">' . esc_html( $label ) . '</a>'; }
					$html .= '</div>' . $connection['details'] . '</article>';
			}
			/* translators: %d: number of matching accounts. */
			$html .= '<p>' . esc_html( sprintf( _n( '%d account found.', '%d accounts found.', $total, 'live-support-tickets' ), $total ) ) . '</p>' . self::pages( $page, $total, 'accounts', $q );
			return $html;
		} catch ( VWS_Lifecycle_Error $e ) {
			return '<p class="ui message">' . esc_html( $e->getMessage() ) . '</p>'; } finally {
			if ( $s ) {
				$s->close(); }
			}
	}

	/**
	 * Viewing the organization inventory never grants mutation rights over another contact.
	 *
	 * @return mixed
	 * @throws VWS_Lifecycle_Error When identity, storage or validated input is refused.
	 */
	public static function installs() {
		$s = null;
		try {
			$c = VWS_Lifecycle_Customer::owner();
			if ( ! VWS_Pro_Installs::settings()['prepared'] ) {
				return '<h2>' . esc_html__( 'Pro installs', 'live-support-tickets' ) . '</h2><p>' . esc_html__( 'Managed install reporting will appear after the updater connection is prepared. Existing plugin installations are unchanged.', 'live-support-tickets' ) . '</p>'; }
			global $wpdb;
			$contacts = $c->organizationId ? $wpdb->get_results( $wpdb->prepare( 'SELECT id,name,uid FROM %i WHERE organizationId=%d ORDER BY id LIMIT 2001', $wpdb->prefix . 'vws_contacts', (int) $c->organizationId ), ARRAY_A ) : array(
				array(
					'id'   => $c->id,
					'name' => $c->name,
					'uid'  => $c->uid,
				),
			);
			if ( count( $contacts ) > 2000 ) {
				throw new VWS_Lifecycle_Error( __( 'Ask support for an organization inventory export.', 'live-support-tickets' ), 'pro_inventory_limit', 409 ); }
			$map = array();
			foreach ( $contacts as $contact ) {
				$map[ (int) $contact['id'] ] = $contact; }
			if ( ! $map ) {
				throw new VWS_Lifecycle_Error( __( 'Organization membership needs review.', 'live-support-tickets' ), 'pro_owner', 403 ); }
			$s      = VWS_Lifecycle_Store::connect();
			$q      = self::query( 'account_search' );
			$where  = 'a.contactId IN (' . implode( ',', array_fill( 0, count( $map ), '?' ) ) . ')';
			$types  = str_repeat( 'i', count( $map ) );
			$values = array_keys( $map );
			if ( '' !== $q ) {
				$where .= " AND (a.name LIKE ? ESCAPE '=' OR a.domain LIKE ? ESCAPE '=' OR i.plugin LIKE ? ESCAPE '=')";
				$like   = '%' . str_replace( array( '=', '%', '_' ), array( '==', '=%', '=_' ), $q ) . '%';
				$types .= 'sss';
				array_push( $values, $like, $like, $like ); }
			$total = (int) $s->query( 'SELECT COUNT(*) AS n FROM vws_pro_installs i INNER JOIN accounts a ON a.id=i.account_id WHERE ' . $where, $types, $values )['rows'][0]['n'];
			$page  = min( max( 1, absint( self::query( 'accounts_page' ) ) ), max( 1, (int) ceil( $total / 10 ) ) );
			$rows  = $s->query( 'SELECT i.*,a.name,a.domain,a.properties,a.contactId,p.name AS plan_name,p.properties AS plan_properties FROM vws_pro_installs i INNER JOIN accounts a ON a.id=i.account_id LEFT JOIN plans p ON p.id=a.planId WHERE ' . $where . ' ORDER BY i.plugin ASC,i.updated DESC,a.id DESC LIMIT 10 OFFSET ?', $types . 'i', array_merge( $values, array( ( $page - 1 ) * 10 ) ) )['rows'];
			$html  = '<h2>' . esc_html__( 'Pro installs and organization usage', 'live-support-tickets' ) . '</h2><p>' . esc_html__( 'An account plan can include a plugin for that account. Other accounts use available organization slots. You can manage your own accounts; support can review other contacts’ allocations. Disabling a plugin releases its organization slot without cancelling hosting or subscriptions. Connected software applies the preference after refreshing or when its verified access expires, within 72 hours.', 'live-support-tickets' ) . '</p>' . self::search( 'organization', $q );
			if ( isset( $_GET['pro_saved'] ) ) {
				$html .= '<p class="ui positive message" role="status">' . esc_html__( 'Your Pro preference was saved. Refresh the connected updater to apply it immediately.', 'live-support-tickets' ) . '</p>'; }
			$catalog = VWS_Pro_Installs::catalog();
			$org     = $c->organizationId ? $s->organization_plan( (int) $c->organizationId ) : null;
			$limits  = $org ? json_decode( $org['properties'], true ) : array();
			if ( ! is_array( $limits ) ) {
				throw new VWS_Lifecycle_Error( __( 'Organization plan properties need administrator review.', 'live-support-tickets' ), 'pro_properties', 503 ); }
			foreach ( $rows as $row ) {
				$props        = json_decode( $row['properties'] ? $row['properties'] : '{}', true );
				$props        = is_array( $props ) ? $props : array();
				$blocked      = in_array( $row['plugin'], (array) ( $props['pro_plugins_disabled'] ?? array() ), true );
				$off          = ! empty( $props['pro_disabled'] );
				$access       = $catalog[ $row['plugin'] ]['access'] ?? '';
				$limit        = $access ? VWS_Pro_Installs::allowance( $limits, $access ) : 0;
				$account_plan = $access && VWS_Pro_Installs::allowance( json_decode( $row['plan_properties'] ?? '{}', true ), $access ) > 0;
				$used         = (int) $s->query( 'SELECT COUNT(*) AS n FROM vws_pro_installs WHERE organization_id=? AND plugin=? AND state="active" AND lease_until>UNIX_TIMESTAMP()', 'is', array( (int) $c->organizationId, $row['plugin'] ) )['rows'][0]['n'];
				$html        .= '<article class="vws-account-card"><header><div><h3>' . esc_html( $catalog[ $row['plugin'] ]['name'] ?? $row['plugin'] ) . '</h3><strong>' . esc_html( $row['name'] ) . '</strong><br>' . self::domain( $row ) . '</div><span class="ui label">' . esc_html( in_array( $row['state'], array( 'active', 'active_account' ), true ) && (int) $row['lease_until'] > time() ? ( 'active_account' === $row['state'] ? __( 'Account plan access', 'live-support-tickets' ) : __( 'Organization slot reserved', 'live-support-tickets' ) ) : __( 'Slot released', 'live-support-tickets' ) ) . '</span></header><p>' . esc_html( $map[ (int) $row['contactId'] ]['name'] ?? '' ) . ' · ' . esc_html__( 'Contact ID', 'live-support-tickets' ) . ': ' . (int) $row['contactId'] . ' · ' . esc_html__( 'WordPress user ID', 'live-support-tickets' ) . ': ' . (int) ( $map[ (int) $row['contactId'] ]['uid'] ?? 0 ) . '</p>';
				if ( $account_plan ) {
					/* translators: %s: native account plan name. */
					$html .= '<p>' . esc_html( sprintf( __( 'Included in account plan: %1$s. No organization slot is needed.', 'live-support-tickets' ), $row['plan_name'] ) ) . '</p>';
				}
				/* translators: 1: active installations, 2: organization allowance. */
				$html .= '<p>' . esc_html( sprintf( _n( '%1$d of %2$d account slot in use.', '%1$d of %2$d account slots in use.', $limit, 'live-support-tickets' ), $used, $limit ) ) . '</p>';
				if ( (int) $row['contactId'] === (int) $c->id || current_user_can( 'manage_options' ) ) {
					$disable_label = $account_plan ? __( 'Disable this plugin', 'live-support-tickets' ) : __( 'Disable this plugin and release slot', 'live-support-tickets' );
					$html         .= '<div class="vws-account-actions">' . self::preference( (int) $row['account_id'], $row['plugin'], ! $blocked, $blocked ? __( 'Allow this plugin', 'live-support-tickets' ) : $disable_label ) . self::preference( (int) $row['account_id'], '', ! $off, $off ? __( 'Allow Pro on this account', 'live-support-tickets' ) : __( 'Disable Pro on this account', 'live-support-tickets' ) ) . '</div>';
				}
				$html .= '</article>';
			}
			if ( ! $rows ) {
				$html .= '<p>' . esc_html__( 'No managed Pro installs reported yet. Update and connect VideoWhisper Updater on each website first.', 'live-support-tickets' ) . '</p>'; }
			return $html . self::pages( $page, $total, 'organization', $q );
		} catch ( VWS_Lifecycle_Error $e ) {
			return '<p class="ui message">' . esc_html( $e->getMessage() ) . '</p>'; } finally {
			if ( $s ) {
				$s->close(); }
			}
	}
}
