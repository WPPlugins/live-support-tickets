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
		$label = 'organization' === $tab ? __( 'Search plugins, accounts or domains', 'live-support-tickets' ) : __( 'Search accounts or domains', 'live-support-tickets' );
		return '<form method="get" class="vws-account-search" action="' . esc_url( self::base() ) . '">' . $page . '<input type="hidden" name="vws_account_tab" value="' . esc_attr( $tab ) . '"><label for="vws-account-search">' . esc_html( $label ) . '</label><div><input id="vws-account-search" type="search" name="account_search" maxlength="120" value="' . esc_attr( $q ) . '"><button class="ui button small" type="submit">' . esc_html__( 'Search', 'live-support-tickets' ) . '</button></div></form>';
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
		$label = 'organization' === $tab ? __( 'Plugin pages', 'live-support-tickets' ) : __( 'Account pages', 'live-support-tickets' );
		return '<nav class="vws-account-pagination" aria-label="' . esc_attr( $label ) . '">' . wp_kses_post(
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
	 * Render grouped managed installations for the confirmed owner's current organization.
	 * The existing preference handler independently verifies mutation rights.
	 *
	 * @return string
	 */
	public static function installs() {
		$s = null;
		try {
			$c = VWS_Lifecycle_Customer::owner();
			$html = '<h2>' . esc_html__( 'Pro installs and organization usage', 'live-support-tickets' ) . '</h2>';
			if ( ! VWS_Pro_Installs::settings()['prepared'] ) {
				return $html . '<p>' . esc_html__( 'Managed install reporting will appear after the updater connection is prepared.', 'live-support-tickets' ) . '</p>';
			}

			global $wpdb;
			$organization = (int) $c->organizationId;
			$contacts = $organization ? $wpdb->get_results( $wpdb->prepare( 'SELECT id,name FROM %i WHERE organizationId=%d ORDER BY id LIMIT 2001', $wpdb->prefix . 'vws_contacts', $organization ), ARRAY_A ) : array(
				array( 'id' => $c->id, 'name' => $c->name ),
			);
			$names = array_column( $contacts, 'name', 'id' );
			if ( count( $names ) > 2000 ) {
				throw new VWS_Lifecycle_Error( __( 'Ask support for an organization inventory export.', 'live-support-tickets' ), 'pro_inventory_limit', 409 );
			}
			if ( ! isset( $names[ (int) $c->id ] ) ) {
				throw new VWS_Lifecycle_Error( __( 'Organization membership needs review.', 'live-support-tickets' ), 'pro_owner', 403 );
			}

			$s       = VWS_Lifecycle_Store::connect();
			$q       = self::query( 'account_search' );
			$catalog = VWS_Pro_Installs::catalog();
			$org     = $organization ? $s->organization_plan( $organization ) : null;
			$limits  = $org ? json_decode( $org['properties'], true ) : array();
			if ( ! is_array( $limits ) ) {
				throw new VWS_Lifecycle_Error( __( 'Organization plan properties need administrator review.', 'live-support-tickets' ), 'pro_properties', 503 );
			}
			$matching = array();
			$groups   = array();
			foreach ( $catalog as $slug => $plugin ) {
				$name = is_string( $plugin['name'] ) ? $plugin['name'] : $slug;
				if ( '' === $q || false !== stripos( $name, $q ) || false !== stripos( $slug, $q ) ) {
					$matching[] = $slug;
					if ( VWS_Pro_Installs::allowance( $limits, $plugin['access'] ) > 0 ) {
						$groups[ $slug ] = 0;
					}
				}
			}

			// Scope reported installs by current contact ownership and the organization on the report.
			$from   = ' FROM vws_pro_installs i INNER JOIN accounts a ON a.id=i.account_id AND a.contactId=i.contact_id';
			$where  = ' WHERE i.organization_id=? AND i.state NOT IN ("not_reported","disconnected") AND a.contactId IN (' . implode( ',', array_fill( 0, count( $names ), '?' ) ) . ')';
			$types  = 'i' . str_repeat( 'i', count( $names ) );
			$values = array_merge( array( $organization ), array_keys( $names ) );
			if ( '' !== $q ) {
				$like   = '%' . str_replace( array( '=', '%', '_' ), array( '==', '=%', '=_' ), $q ) . '%';
				$search = " AND (a.name LIKE ? ESCAPE '=' OR a.domain LIKE ? ESCAPE '=' OR i.plugin LIKE ? ESCAPE '='";
				$types .= 'sss';
				array_push( $values, $like, $like, $like );
				if ( $matching ) {
					$search .= ' OR i.plugin IN (' . implode( ',', array_fill( 0, count( $matching ), '?' ) ) . ')';
					$types  .= str_repeat( 's', count( $matching ) );
					$values  = array_merge( $values, $matching );
				}
				$where .= $search . ')';
			}
			foreach ( $s->query( 'SELECT i.plugin,COUNT(*) AS n' . $from . $where . ' GROUP BY i.plugin', $types, $values )['rows'] as $group ) {
				$groups[ $group['plugin'] ] = (int) $group['n'];
			}
			ksort( $groups, SORT_NATURAL | SORT_FLAG_CASE );
			$total    = count( $groups );
			$page     = min( max( 1, absint( self::query( 'accounts_page' ) ) ), max( 1, (int) ceil( $total / 10 ) ) );
			$visible  = array_slice( $groups, ( $page - 1 ) * 10, 10, true );
			$reserved = array();
			if ( $organization && $visible ) {
				// Count the same live reservations as the allocator, regardless of search or account page.
				$slugs = array_keys( $visible );
				$slots = $s->query( 'SELECT plugin,COUNT(*) AS n FROM vws_pro_installs WHERE organization_id=? AND state="active" AND lease_until>UNIX_TIMESTAMP() AND plugin IN (' . implode( ',', array_fill( 0, count( $slugs ), '?' ) ) . ') GROUP BY plugin', 'i' . str_repeat( 's', count( $slugs ) ), array_merge( array( $organization ), $slugs ) )['rows'];
				$reserved = array_column( $slots, 'n', 'plugin' );
			}
			$html .= '<p>' . esc_html__( 'Account plan access uses no shared slot. You can manage Pro access for your own accounts. Disabling a plugin releases its slot. Its updater applies the change at its next refresh or when verified access expires, within 72 hours.', 'live-support-tickets' ) . '</p>' . self::search( 'organization', $q );
			if ( isset( $_GET['pro_saved'] ) ) {
				$html .= '<p class="ui positive message" role="status">' . esc_html__( 'Your Pro preference was saved. Refresh the connected updater to apply it immediately.', 'live-support-tickets' ) . '</p>';
			}
			if ( ! $visible ) {
				return $html . '<p>' . esc_html( '' === $q ? __( 'No managed Pro installs reported yet. Update and connect VideoWhisper Updater on each website first.', 'live-support-tickets' ) : __( 'No Pro plugins or accounts match your search.', 'live-support-tickets' ) ) . '</p>';
			}

			$focused   = sanitize_key( self::query( 'pro_install_plugin' ) );
			$requested = max( 1, absint( self::query( 'pro_install_page' ) ) );
			$now       = $s->now();
			foreach ( $visible as $slug => $count ) {
				$plugin = $catalog[ $slug ] ?? array();
				$limit  = isset( $plugin['access'] ) ? VWS_Pro_Installs::allowance( $limits, $plugin['access'] ) : 0;
				$used   = (int) ( $reserved[ $slug ] ?? 0 );
				$name   = is_string( $plugin['name'] ?? null ) ? $plugin['name'] : $slug;
				$anchor = 'vws-pro-' . sanitize_html_class( $slug );
				/* translators: 1: reserved organization slots, 2: available slots, 3: organization allowance. */
				$stats  = sprintf( __( 'Organization slots · %1$d used / %2$d available (%3$d total)', 'live-support-tickets' ), $used, max( 0, $limit - $used ), $limit );
				$html  .= '<article class="vws-account-card vws-pro-group" id="' . esc_attr( $anchor ) . '"><h3>' . esc_html( $name ) . '</h3><p class="vws-pro-slots">' . esc_html( $stats ) . '</p>';
				if ( $count > 0 ) {
					$last = (int) ceil( $count / 10 );
					$p    = $slug === $focused ? min( $requested, $last ) : 1;
					$rows = $s->query( 'SELECT i.account_id,i.plugin,i.version,i.state,i.lease_until,i.updated,a.name,a.domain,a.properties,a.contactId,p.name AS plan_name' . $from . ' LEFT JOIN plans p ON p.id=a.planId' . $where . ' AND i.plugin=? ORDER BY i.updated DESC,a.id DESC LIMIT 10 OFFSET ?', $types . 'si', array_merge( $values, array( $slug, ( $p - 1 ) * 10 ) ) )['rows'];
					$html .= self::install_table( $rows, $names, $c, $now );
					$html .= self::install_pages( $p, $last, $page, $q, $slug, $anchor );
				} else {
					$html .= '<p>' . esc_html( '' === $q ? __( 'No accounts have reported this plugin.', 'live-support-tickets' ) : __( 'No matching accounts have reported this plugin.', 'live-support-tickets' ) ) . '</p>';
				}
				$html .= '</article>';
			}
			return $html . ( $total > 10 ? self::pages( $page, $total, 'organization', $q ) : '' );
		} catch ( VWS_Lifecycle_Error $e ) {
			return '<p class="ui message">' . esc_html( $e->getMessage() ) . '</p>';
		} finally {
			if ( $s ) {
				$s->close();
			}
		}
	}

	/**
	 * Render the account rows for a single plugin.
	 *
	 * @param array  $rows Organization-scoped install reports.
	 * @param array  $names Verified organization contact names.
	 * @param object $owner Current confirmed contact.
	 * @param int    $now Current account database time.
	 * @return string
	 */
	private static function install_table( array $rows, array $names, object $owner, int $now ): string {
		$html = '<table class="ui stackable table vws-pro-install-table"><thead><tr>';
		foreach ( array( __( 'Account', 'live-support-tickets' ), __( 'Contact', 'live-support-tickets' ), __( 'Install', 'live-support-tickets' ), __( 'Actions', 'live-support-tickets' ) ) as $column ) {
			$html .= '<th scope="col">' . esc_html( $column ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		$admin = current_user_can( 'manage_options' );
		foreach ( $rows as $row ) {
			$props   = json_decode( $row['properties'] ?: '{}', true );
			$blocked = is_array( $props['pro_plugins_disabled'] ?? null ) && in_array( $row['plugin'], $props['pro_plugins_disabled'], true );
			$off     = ! empty( $props['pro_disabled'] );
			$active  = (int) $row['lease_until'] > $now;
			$shared  = $active && 'active' === $row['state'];
			$status  = __( 'No active access', 'live-support-tickets' );
			if ( $off || $blocked ) {
				$status = __( 'Disabled', 'live-support-tickets' );
			} elseif ( 'user_disabled' === $row['state'] ) {
				$status = __( 'Awaiting updater refresh', 'live-support-tickets' );
			} elseif ( $shared ) {
				$status = __( 'Organization slot reserved', 'live-support-tickets' );
			} elseif ( $active && 'active_account' === $row['state'] ) {
				$status = __( 'Account plan access', 'live-support-tickets' );
			} elseif ( 'active' === $row['state'] || 'active_account' === $row['state'] ) {
				$status = __( 'Verified access expired', 'live-support-tickets' );
			}
			$html .= '<tr><th scope="row"><strong>' . esc_html( $row['name'] ) . '</strong>' . self::domain( $row );
			if ( ! empty( $row['plan_name'] ) ) {
				$html .= '<small class="vws-pro-install-detail">' . esc_html( $row['plan_name'] ) . '</small>';
			}
			$html .= '</th><td>' . esc_html( $names[ (int) $row['contactId'] ] ?? '' ) . '</td><td>' . esc_html( $status );
			if ( ! empty( $row['version'] ) ) {
				/* translators: %s: reported plugin version. */
				$html .= '<small class="vws-pro-install-detail">' . esc_html( sprintf( __( 'Version %s', 'live-support-tickets' ), $row['version'] ) ) . '</small>';
			}
			if ( (int) $row['updated'] > 0 ) {
				/* translators: %s: date when the install entry last changed. */
				$html .= '<small class="vws-pro-install-detail">' . esc_html( sprintf( __( 'Updated %s', 'live-support-tickets' ), wp_date( get_option( 'date_format' ), (int) $row['updated'] ) ) ) . '</small>';
			}
			$html .= '</td><td>';
			if ( (int) $row['contactId'] === (int) $owner->id || $admin ) {
				$disable = $shared ? __( 'Disable plugin and release slot', 'live-support-tickets' ) : __( 'Disable plugin', 'live-support-tickets' );
				$html   .= '<div class="vws-account-actions">' . self::preference( (int) $row['account_id'], $row['plugin'], ! $blocked, $blocked ? __( 'Allow this plugin', 'live-support-tickets' ) : $disable ) . self::preference( (int) $row['account_id'], '', ! $off, $off ? __( 'Allow Pro on account', 'live-support-tickets' ) : __( 'Disable Pro on account', 'live-support-tickets' ) ) . '</div>';
			} else {
				$html .= esc_html__( 'Managed by account owner', 'live-support-tickets' );
			}
			$html .= '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Keep other plugin groups on their first account page when paging one group.
	 *
	 * @param int    $page Current account page.
	 * @param int    $last Total account pages.
	 * @param int    $group_page Current plugin group page.
	 * @param string $q Sanitized search text.
	 * @param string $slug Reported plugin slug.
	 * @param string $anchor Plugin group anchor.
	 * @return string
	 */
	private static function install_pages( int $page, int $last, int $group_page, string $q, string $slug, string $anchor ): string {
		if ( $last < 2 ) {
			return '';
		}
		$args = array(
			'vws_account_tab'     => 'organization',
			'account_search'      => $q,
			'accounts_page'       => $group_page,
			'pro_install_plugin'  => $slug,
		);
		/* translators: 1: current account page, 2: total account pages. */
		$number = sprintf( __( 'Page %1$d of %2$d', 'live-support-tickets' ), $page, $last );
		$html = '<nav class="vws-account-pagination" aria-label="' . esc_attr__( 'Install account pages', 'live-support-tickets' ) . '"><span>' . esc_html( $number ) . '</span>';
		foreach ( array( $page - 1 => __( 'Previous accounts', 'live-support-tickets' ), $page + 1 => __( 'Next accounts', 'live-support-tickets' ) ) as $next => $label ) {
			if ( $next >= 1 && $next <= $last ) {
				$url   = add_query_arg( $args + array( 'pro_install_page' => $next ), self::base() );
				$html .= '<a href="' . esc_url( $url . '#' . $anchor ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		return $html . '</nav>';
	}
}
