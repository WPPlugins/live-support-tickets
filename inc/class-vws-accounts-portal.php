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
	public static function query( string $key ) {
		return is_string( $_GET[ $key ] ?? null ) ? substr( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ), 0, 120 ) : '';
	}
	/**
	 * Return the current account shortcode permalink.
	 *
	 * @return mixed
	 */
	public static function base() {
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
	public static function search( string $tab, string $q ) {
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
	public static function pages( int $page, int $total, string $tab, string $q ) {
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
	public static function domain( array $a ) {
		$domain = VWS_Lifecycle_Policy::domain( $a['domain'] ?? '' );
		return is_wp_error( $domain ) ? '' : '<a class="vws-account-domain" href="' . esc_url( 'https://' . $domain . '/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $domain ) . '</a>';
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
		$extension = apply_filters( 'vws_crm_account_connection_labels_v1', array( 'labels' => $labels, 'reports' => $reports ), $s, $a );
		$labels = $extension['labels'];
		$reports = $extension['reports'];
		if ( ! $reports ) {
			return array(
				'labels'  => $labels,
				'details' => '',
				'warning' => '',
			); }
		$html      = '<details class="vws-account-details"><summary>' . esc_html__( 'Connected plugins', 'live-support-tickets' ) . '</summary><div class="vws-billing-scroll"><table class="ui small table"><thead><tr><th>' . esc_html__( 'Plugin', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Website', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'First reported', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Last reported', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
		foreach ( $reports as $row ) {
			$html            .= '<tr><td>' . esc_html( $row['plugin'] ) . '</td><td>' . esc_html( $row['domain'] ) . '</td><td>' . esc_html( $row['created'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['created'] ) : __( 'Not recorded', 'live-support-tickets' ) ) . '</td><td>' . esc_html( $row['updated'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['updated'] ) : __( 'Not recorded', 'live-support-tickets' ) ) . '</td></tr>';
		}
		$html   .= '</tbody></table></div><p>' . esc_html__( 'These are connection reports, not a live check that every plugin is still installed. App credentials are available in Configure apps.', 'live-support-tickets' ) . '</p></details>';
		$warning = '';
		if ( ! empty( $a['properties']['loginURL'] ) && self::has_shared_streaming_callback( $reports ) ) {
			$warning = '<p class="ui warning message">' . esc_html__( 'Multiple streaming applications or websites have reported this account. They share one loginURL callback and may overwrite each other’s connection settings. Use a separate account for each streaming application or ask support to review the configuration.', 'live-support-tickets' ) . ' <a href="' . esc_url( VWS_Lifecycle::links()['support_url'] ) . '">' . esc_html__( 'Contact support', 'live-support-tickets' ) . '</a></p>';
		}
		return array(
			'labels'  => $labels,
			'details' => $html,
			'warning' => $warning,
		);
	}

	/** Check the provider's configured callback-sharing clients using existing connection reports. */
	private static function has_shared_streaming_callback( array $reports ): bool {
		/**
		 * Name clients that share one account callback, including old names for the same client.
		 *
		 * This map informs the owner warning only. It grants no account rights,
		 * accepts no callback URLs, and does not modify saved connection reports.
		 *
		 * @param array<string,string> $aliases Reported plugin slug to canonical plugin slug.
		 */
		$aliases = apply_filters( 'vws_crm_streaming_client_aliases_v1', array() );
		if ( ! is_array( $aliases ) ) {
			return false;
		}
		$aliases = array_slice( $aliases, 0, 100, true );
		$clients = array();
		foreach ( $reports as $row ) {
			$canonical = $aliases[ $row['plugin'] ] ?? '';
			if ( is_string( $canonical ) && preg_match( '/\A[a-z0-9][a-z0-9-]{0,99}\z/', $canonical ) ) {
				$clients[ $canonical . '|' . $row['domain'] ] = true;
				if ( count( $clients ) > 1 ) {
					return true;
				}
			}
		}
		return false;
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

}
