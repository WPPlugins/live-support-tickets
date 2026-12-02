<?php
/**
 * Native administrator plan lists and explicit plan actions.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Plan copies/defaults never assign a customer or enable a policy. */
final class VWS_Plan_Admin {
	private const PAGE_SIZE = 20;

	/** Register cookie-authenticated POST actions. */
	public static function boot() {
		add_action( 'admin_post_vws_plan_action', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_vws_plan_action', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Fixed identifiers; request data never becomes a table or option name.
	 *
	 * @param string $kind Plan kind.
	 * @return array|null
	 */
	private static function target( string $kind ) {
		return array(
			'account'      => array(
				'table'  => 'plans',
				'page'   => 'vw-support-plans',
				'edit'   => 'edit-plan',
				'nonce'  => 'edit_plan',
				'option' => 'defaultAccountPlanId',
			),
			'organization' => array(
				'table'  => 'organizationPlans',
				'page'   => 'vw-support-organization-plans',
				'edit'   => 'edit-org-plan',
				'nonce'  => 'edit_org_plan',
				'option' => 'defaultOrganizationPlanId',
			),
		)[ $kind ] ?? null;
	}

	/**
	 * Strict positive database IDs, including query/form strings.
	 *
	 * @param mixed $value Candidate ID.
	 * @return int
	 */
	public static function id( $value ) {
		if ( ! ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) || (int) $value < 1 || (float) $value > 2147483647 ) {
			return 0;
		}
		return (int) $value;
	}

	/** Aggregate counts for the visible plans with a single prepared query. */
	public static function account_counts( VWS_Lifecycle_Store $store, array $ids ): array {
		if ( ! $ids ) {
			return array();
		}
		$slots = implode( ',', array_fill( 0, count( $ids ), '?' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated placeholders form SQL syntax.
		$rows = $store->query( "SELECT planId, COUNT(*) AS total FROM accounts WHERE planId IN ($slots) GROUP BY planId", str_repeat( 'i', count( $ids ) ), $ids )['rows'];
		return array_column( $rows, 'total', 'planId' );
	}

	/**
	 * Resolve the same default that registration uses, without storage writes.
	 *
	 * @param string              $kind Plan kind.
	 * @param VWS_Lifecycle_Store $store Native store.
	 * @return int
	 */
	public static function default_id( string $kind, VWS_Lifecycle_Store $store ) {
		if ( 'account' === $kind ) {
			try {
				return VWS_Account_Quota::free_plan( $store );
			} catch ( VWS_Lifecycle_Error $e ) {
				return 0; // The list can repair an invalid default; registration still fails closed.
			}
		}
		$options = VWliveSupport::getOptions();
		return self::id( $options['defaultOrganizationPlanId'] ?? 1 );
	}

	/**
	 * Save one option against exact current bytes, retaining all other settings.
	 *
	 * @param string $key Fixed default-plan option key.
	 * @param int    $id Selected plan.
	 * @return bool
	 */
	private static function save_default( string $key, int $id ) {
		global $wpdb;
		$before = get_option( 'VWsupportOptions', null );
		if ( null === $before ) {
			return add_option( 'VWsupportOptions', array( $key => $id ), '', false );
		}
		if ( ! is_array( $before ) ) {
			return false;
		}
		$after         = $before;
		$after[ $key ] = $id;
		if ( $after === $before ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact option CAS retains concurrent unrelated settings; caches are invalidated below.
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s', $wpdb->options, maybe_serialize( $after ), 'VWsupportOptions', maybe_serialize( $before ) ) );
		wp_cache_delete( 'VWsupportOptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		return 1 === $changed;
	}

	/** Enforce the same native administrator boundary for each plan write. */
	public static function require_native_post() {
		if ( ! current_user_can( 'manage_options' ) || get_current_user_id() !== wp_validate_auth_cookie( '', 'logged_in' ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Live Support Tickets: A signed-in administrator POST is required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Validate native actor, operation, exact object and scoped nonce before writes.
	 *
	 * @throws RuntimeException When a committed copy returns no ID.
	 */
	public static function handle() {
		self::require_native_post();
		$kind = isset( $_POST['kind'] ) && is_string( $_POST['kind'] ) ? sanitize_text_field( wp_unslash( $_POST['kind'] ) ) : '';
		$op   = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_text_field( wp_unslash( $_POST['operation'] ) ) : '';
		$id   = self::id( isset( $_POST['plan_id'] ) && is_string( $_POST['plan_id'] ) ? sanitize_text_field( wp_unslash( $_POST['plan_id'] ) ) : null );
		$map  = self::target( $kind );
		if ( ! $map || ! $id || ! in_array( $op, array( 'replicate', 'default' ), true ) ) {
			wp_die( esc_html__( 'Live Support Tickets: Invalid plan action.', 'live-support-tickets' ), '', array( 'response' => 400 ) );
		}
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'vws_plan_' . $kind . '_' . $op . '_' . $id ) ) {
			wp_die( esc_html__( 'Live Support Tickets: The plan action expired. Reload the page and retry.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
		}
		$store = null;
		try {
			$store = VWS_Lifecycle_Store::connect();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table comes exclusively from the fixed target map; values are bound by the native store.
			$plan = $store->query( "SELECT id,name,properties FROM {$map['table']} WHERE id=? LIMIT 1", 'i', array( $id ) )['rows'][0] ?? null;
			if ( ! $plan ) {
				wp_die( esc_html__( 'Live Support Tickets: Plan not found.', 'live-support-tickets' ), '', array( 'response' => 404 ) );
			}
			if ( 'replicate' === $op ) {
				$column = $store->query( "SELECT CHARACTER_MAXIMUM_LENGTH AS max_name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='name'", 's', array( $map['table'] ) )['rows'][0]['max_name'] ?? 0;
				/* translators: %s: original plan name. */
				$pattern = __( '%1$s Copy', 'live-support-tickets' );
				$length  = (int) $column - mb_strlen( sprintf( $pattern, '' ) );
				if ( $length < 1 ) {
					throw new RuntimeException( 'Plan name column needs review.' );
				}
				$name = sprintf( $pattern, mb_substr( $plan['name'], 0, $length ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table map, bound name and byte-preserved properties; no customer or lifecycle metadata is copied.
				$result = $store->query( "INSERT INTO {$map['table']} (name,properties) VALUES (?,?)", 'ss', array( $name, $plan['properties'] ) );
				$id     = (int) $result['insert_id'];
				if ( ! $id ) {
					throw new RuntimeException( 'Plan copy failed.' );
				}
				if ( 'account' === $kind ) {
					// Advisory notifications cannot turn a committed copy into a reported failure.
					$values = json_decode( '' !== (string) $plan['properties'] ? $plan['properties'] : '{}', true );
					try {
						do_action( 'vws_crm_plan_changed_v1', $id, array( 'keys' => array() ), array( 'keys' => is_array( $values ) ? array_slice( array_keys( $values ), 0, 200 ) : array() ) );
					} catch ( Throwable $notification_error ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- A committed copy is not replayed when an advisory listener fails.
						// Existing service refresh remains the consistency fallback.
					}
				}
			} else {
				$value    = isset( $_POST['current_default'] ) && is_string( $_POST['current_default'] ) ? sanitize_text_field( wp_unslash( $_POST['current_default'] ) ) : '';
				$expected = ctype_digit( $value ) && (float) $value <= 2147483647 ? (int) $value : null;
				if ( null === $expected || self::default_id( $kind, $store ) !== $expected ) {
					wp_die( esc_html__( 'Live Support Tickets: The default changed. Reload and review before saving.', 'live-support-tickets' ), '', array( 'response' => 409 ) );
				}
				$properties = json_decode( '' !== (string) $plan['properties'] ? $plan['properties'] : '{}', true );
				if ( ! is_array( $properties ) || ( 'organization' === $kind && array_key_exists( 'vws_trial_enabled', $properties ) && ! in_array( $properties['vws_trial_enabled'], array( false, 0, '0' ), true ) ) ) {
					wp_die( esc_html__( 'Live Support Tickets: Select a valid nontrial Default organization plan; review malformed plan properties before changing a default.', 'live-support-tickets' ), '', array( 'response' => 409 ) );
				}
				$config = $store->config();
				if ( 'account' === $kind && $config['enabled'] ) {
					$policy   = VWS_Lifecycle_Policy::from_properties( $properties );
					$revision = self::id( isset( $_POST['policy_revision'] ) && is_string( $_POST['policy_revision'] ) ? sanitize_text_field( wp_unslash( $_POST['policy_revision'] ) ) : null );
					if ( ! $revision || is_wp_error( $policy ) || ! $policy['enabled'] ) {
						wp_die( esc_html__( 'Live Support Tickets: Trial enrollment is active. Choose an explicitly configured trial plan and reload the current policy before changing its default.', 'live-support-tickets' ), '', array( 'response' => 409 ) );
					}
					$settings              = $config['settings'];
					$settings['free_plan'] = $id;
					$store->configure( $settings, $revision, true );
				} elseif ( ! self::save_default( $map['option'], $id ) ) {
					wp_die( esc_html__( 'Live Support Tickets: Settings changed. Reload and review before saving.', 'live-support-tickets' ), '', array( 'response' => 409 ) );
				}
			}
		} catch ( VWS_Lifecycle_Error $e ) {
			wp_die( esc_html__( 'Live Support Tickets: The plan action could not be completed. Reload and review the current configuration.', 'live-support-tickets' ), '', array( 'response' => 409 ) );
		} catch ( Throwable $e ) {
			wp_die( esc_html__( 'Live Support Tickets: The plan action could not be completed. Check the account database connection and retry.', 'live-support-tickets' ), '', array( 'response' => 503 ) );
		} finally {
			if ( $store ) {
				$store->close();
			}
		}
		$url = add_query_arg(
			array(
				'page'            => $map['page'],
				'vws_plan_result' => $op,
			),
			admin_url( 'admin.php' )
		);
		if ( 'replicate' === $op ) {
			$url = add_query_arg(
				array(
					'action'   => $map['edit'],
					'id'       => $id,
					'_wpnonce' => wp_create_nonce( $map['nonce'] ),
				),
				$url
			);
		}
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * A separate POST form per action: no state-changing GET or nested editor form.
	 *
	 * @param string $kind Plan kind.
	 * @param string $op Operation.
	 * @param int    $id Plan ID.
	 * @param int    $default_id Current default precondition.
	 * @param int    $revision Current trial policy revision.
	 */
	private static function button( string $kind, string $op, int $id, int $default_id, int $revision ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="vws-plan-action">';
		echo '<input type="hidden" name="action" value="vws_plan_action"><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '"><input type="hidden" name="operation" value="' . esc_attr( $op ) . '"><input type="hidden" name="plan_id" value="' . (int) $id . '">';
		if ( 'default' === $op ) {
			echo '<input type="hidden" name="current_default" value="' . (int) $default_id . '"><input type="hidden" name="policy_revision" value="' . (int) $revision . '">';
		}
		wp_nonce_field( 'vws_plan_' . $kind . '_' . $op . '_' . $id );
		echo '<button class="button" type="submit">' . ( 'replicate' === $op ? esc_html__( 'Replicate', 'live-support-tickets' ) : esc_html__( 'Set Default', 'live-support-tickets' ) ) . '</button></form>';
	}

	/**
	 * Both lists have a bounded 20-row page and preserve raw pagination URLs.
	 *
	 * @param mysqli $db Existing native connection, owned by caller.
	 * @param string $kind Plan kind.
	 */
	public static function render_list( mysqli $db, string $kind ) {
		if ( ! current_user_can( 'manage_options' ) || ! self::target( $kind ) ) {
			return;
		}
		$map   = self::target( $kind );
		$store = new VWS_Lifecycle_Store( $db );
		try {
			$default = self::default_id( $kind, $store );
			$config  = $store->config();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table identifier, no request interpolation.
			$total = (int) ( $store->query( "SELECT COUNT(*) AS total FROM {$map['table']}" )['rows'][0]['total'] ?? 0 );
			$pages = max( 1, (int) ceil( $total / self::PAGE_SIZE ) );
			$page  = min( $pages, max( 1, isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only bounded pagination.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table and bound pagination values.
			$rows = $store->query( "SELECT id,name,properties FROM {$map['table']} ORDER BY id ASC LIMIT ? OFFSET ?", 'ii', array( self::PAGE_SIZE, ( $page - 1 ) * self::PAGE_SIZE ) )['rows'];
		} catch ( Throwable $e ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Live Support Tickets: Plans could not be loaded. Check the account database connection.', 'live-support-tickets' ) . '</p></div>';
			return;
		}
		$account_list = 'account' === $kind;
		$counts       = array();
		if ( $account_list ) {
			try {
				$counts = self::account_counts( $store, array_map( 'intval', array_column( $rows, 'id' ) ) );
			} catch ( Throwable $error ) {
				$counts = null;
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Live Support Tickets: Account counts are temporarily unavailable.', 'live-support-tickets' ) . '</p></div>';
			}
		}
		echo '<style>
			.vws-plan-list{table-layout:fixed;width:100%}
			.vws-plan-list :is(th,td){vertical-align:top;overflow-wrap:anywhere}
			.vws-plan-list .vws-plan-id{width:9%}
			.vws-plan-list .vws-plan-name{width:22%}
			.vws-plan-list .vws-plan-count{width:13%}
			.vws-plan-list .vws-plan-controls{width:32%}
			.vws-plan-properties summary{cursor:pointer}
			.vws-plan-properties pre{margin:6px 0 0;max-height:15rem;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere}
			.vws-plan-action{display:inline-block;margin:0;max-width:100%}
			.vws-plan-actions{display:flex;flex-wrap:wrap;gap:5px}
			.vws-plan-actions .button{box-sizing:border-box;height:auto;max-width:100%;white-space:normal}
			.vws-plan-default{display:inline-block;margin-inline-start:6px;padding:2px 7px;background:#e7f2e8;color:#145523;border-radius:3px;font-weight:600}
		</style>';
		echo '<p>' . ( 'account' === $kind ? esc_html__( 'Default is used for new free account registrations and free-project capacity. Existing accounts keep their assigned plan. When trial enrollment is active, its reviewed free plan is used.', 'live-support-tickets' ) : esc_html__( 'Default is used for new organizations and as the fallback after an optional organization trial expires. Existing organizations keep their assigned plan.', 'live-support-tickets' ) ) . '</p>';
		$result = isset( $_GET['vws_plan_result'] ) && is_string( $_GET['vws_plan_result'] ) ? sanitize_key( wp_unslash( $_GET['vws_plan_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Allowlisted display-only result; never a permission or mutation.
		if ( in_array( $result, array( 'replicate', 'default' ), true ) ) {
			echo '<div class="notice notice-success"><p>' . ( 'replicate' === $result ? esc_html__( 'Live Support Tickets: Plan replicated. Review the copy above before making changes.', 'live-support-tickets' ) : esc_html__( 'Live Support Tickets: Default plan saved. Existing plan assignments are unchanged.', 'live-support-tickets' ) ) . '</p></div>';
		}
		if ( $account_list ) {
			do_action( 'vws_crm_account_plan_list_actions_v1', $rows, $page, $result );
		}
		echo '<table class="wp-list-table widefat striped vws-plan-list"><thead><tr>';
		if ( $account_list ) {
			do_action( 'vws_crm_account_plan_column_header_v1' );
		}
		echo '<th scope="col" class="vws-plan-id">' . esc_html__( 'ID', 'live-support-tickets' ) . '</th><th scope="col" class="vws-plan-name">' . esc_html__( 'Name', 'live-support-tickets' ) . '</th><th scope="col">' . esc_html__( 'Properties', 'live-support-tickets' ) . '</th>';
		echo '<th scope="col" class="vws-plan-count">' . ( $account_list ? esc_html__( 'Accounts', 'live-support-tickets' ) : esc_html__( 'Organizations', 'live-support-tickets' ) ) . '</th>';
		echo '<th scope="col" class="vws-plan-controls">' . esc_html__( 'Actions', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			echo '<tr>';
			if ( $account_list ) {
				do_action( 'vws_crm_account_plan_column_v1', $row );
			}
			echo '<td>' . (int) $id . '</td><td>' . esc_html( $row['name'] );
			if ( $id === $default ) {
				echo ' <span class="vws-plan-default">' . esc_html__( 'Default', 'live-support-tickets' ) . '</span>';
			}
			echo '</td><td class="vws-plan-properties"><details><summary>' . esc_html__( 'View properties', 'live-support-tickets' ) . '</summary><pre>' . esc_html( $row['properties'] ) . '</pre></details></td>';
			if ( $account_list ) {
				$url = add_query_arg( array( 'page' => 'vw-support-accounts', 'planId' => $id ), admin_url( 'admin.php' ) );
				// The filter includes every assigned account, including suspended accounts.
				echo '<td>' . ( null === $counts ? '—' : '<a href="' . esc_url( $url ) . '">' . esc_html( number_format_i18n( $counts[ $id ] ?? 0 ) ) . '</a>' ) . '</td>';
			} else {
				$count = $store->query( 'SELECT COUNT(*) AS total FROM organizations WHERE organizationPlanId=?', 'i', array( $id ) )['rows'][0]['total'] ?? 0;
				echo '<td>' . (int) $count . '</td>';
			}
			echo '<td><div class="vws-plan-actions"><a class="button" href="' . esc_url(
				wp_nonce_url(
					add_query_arg(
						array(
							'page'   => $map['page'],
							'action' => $map['edit'],
							'id'     => $id,
						),
						admin_url( 'admin.php' )
					),
					$map['nonce']
				)
			) . '">' . esc_html__( 'Edit', 'live-support-tickets' ) . '</a>';
			self::button( $kind, 'replicate', $id, $default, (int) $config['revision'] );
			if ( $id !== $default ) {
				self::button( $kind, 'default', $id, $default, (int) $config['revision'] );
				$delete = 'account' === $kind ? 'delete-plan' : 'delete-org-plan';
				$nonce  = 'account' === $kind ? 'delete_plan' : 'delete_org_plan';
				echo '<a class="button" href="' . esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'page'   => $map['page'],
								'action' => $delete,
								'id'     => $id,
							),
							admin_url( 'admin.php' )
						),
						$nonce
					)
				) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Delete this plan?', 'live-support-tickets' ) ) ) . ');">' . esc_html__( 'Delete', 'live-support-tickets' ) . '</a>';
			}
			echo '</div></td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="' . ( $account_list && has_action( 'vws_crm_account_plan_column_header_v1' ) ? 6 : 5 ) . '">' . esc_html__( 'No plans found.', 'live-support-tickets' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $pages > 1 ) {
			// Keep the placeholder raw until paginate_links performs its final escaping.
			$base = add_query_arg(
				array(
					'page'  => $map['page'],
					'paged' => '%#%',
				),
				admin_url( 'admin.php' )
			);
			echo '<div class="tablenav bottom"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => $base,
						'format'  => '',
						'total'   => $pages,
						'current' => $page,
					)
				)
			) . '</div></div>';
		}
		VWS_Service_Notifications::setup_link();
	}
}
