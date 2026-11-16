<?php
/**
 * Native administrator billing, delivery and payment review interface.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Billing integration implementation. */
class VWS_Billing_Admin {
	/**
	 * Resolve an explicit mode, the administrator preference, or a connected environment.
	 *
	 * @param string|null $requested Explicit environment.
	 * @return string
	 * @throws VWS_Billing_Error When configuration is invalid.
	 */
	public static function selected_mode( $requested = null ) {
		if ( is_string( $requested ) && in_array( $requested, VWS_Billing_Stripe::MODES, true ) ) {
			return $requested;
		}
		$saved = get_user_meta( get_current_user_id(), 'vws_billing_admin_mode', true );
		if ( in_array( $saved, VWS_Billing_Stripe::MODES, true ) ) {
			return $saved;
		}
		$mode   = 'sandbox';
		$latest = -1;
		foreach ( VWS_Billing_Stripe::MODES as $candidate ) {
			$config = VWS_Billing_Stripe::config( $candidate );
			if ( ! empty( $config['account'] ) && (int) ( $config['connected'] ?? 0 ) > $latest ) {
				$mode   = $candidate;
				$latest = (int) ( $config['connected'] ?? 0 );
			}
		}
		return $mode;
	}

	/**
	 * Reject unauthorized native requests with HTTP 403.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function authorize() {

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {

			wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );

		}
	}

	/**
	 * Return safe operator errors and redact unexpected exceptions.
	 *
	 * @param mixed $e E.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function error_message( $e ) {

		return $e instanceof VWS_Billing_Error ? $e->getMessage() : __( 'The operation could not be completed. Review connection health and the job receipt before retrying.', 'live-support-tickets' );
	}


	/**
	 * Menu.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function menu() {

		add_submenu_page( 'vw-support', __( 'Billing & Delivery', 'live-support-tickets' ), __( 'Billing & Delivery', 'live-support-tickets' ), 'manage_options', 'vws-billing', array( __CLASS__, 'page' ) );
	}

	/**
	 * Url.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $tab Tab.
	 * @param mixed $args Args.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function url( $mode, $tab = 'orders', $args = array() ) {

		return add_query_arg(
			array_merge(
				array(
					'page' => 'vws-billing',
					'mode' => $mode,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Start.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $op Op.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function start( $mode, $op ) {

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		wp_nonce_field( 'vws_billing_' . $op );

		echo '<input type="hidden" name="action" value="vws_billing"><input type="hidden" name="operation" value="' . esc_attr( $op ) . '"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '">';
	}

	/**
	 * Hidden.
	 *
	 * @param mixed $name Name.
	 * @param mixed $value Value.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function hidden( $name, $value ) {

		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}

	/**
	 * Button.
	 *
	 * @param mixed $text Text.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function button( $text ) {

		submit_button( $text, 'secondary', 'submit', false );

		echo '</form>';
	}

	/**
	 * Input.
	 *
	 * @param mixed $name Name.
	 * @param mixed $label Label.
	 * @param mixed $value Value.
	 * @param mixed $type Type.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function input( $name, $label, $value = '', $type = 'text' ) {

		echo '<p><label>' . esc_html( $label ) . '<br><input class="regular-text" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" autocomplete="off"></label></p>';
	}

	/**
	 * Select.
	 *
	 * @param mixed $name Name.
	 * @param mixed $label Label.
	 * @param mixed $rows Rows.
	 * @param mixed $value Value.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function select( $name, $label, $rows, $value = 0 ) {

		echo '<p><label>' . esc_html( $label ) . '<br><select name="' . esc_attr( $name ) . '"><option value="0">' . esc_html__( 'None / unchanged', 'live-support-tickets' ) . '</option>';

		foreach ( $rows as $r ) {

			echo '<option value="' . esc_attr( $r['id'] ) . '" ' . selected( (string) $value, (string) $r['id'], false ) . '>' . esc_html( $r['name'] . ' #' . $r['id'] ) . '</option>';

		}
		echo '</select></label></p>';
	}

	/**
	 * Handle allowlisted administrator POST actions after capability and nonce checks.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function post() {

		self::authorize();

		$mode = 'sandbox';

		$tab = 'orders';

		$args    = array();
		$message = __( 'Billing action completed. Review the recorded result below.', 'live-support-tickets' );

		try {

			VWS_Billing::guard();

			$in = wp_unslash( $_POST );

			$mode = VWS_Billing_Stripe::mode( $in['mode'] ?? '' );

			$op = VWS_Billing::text( $in, 'operation' );

			check_admin_referer( 'vws_billing_' . $op );

			switch ( $op ) {
				case 'select_mode':
					$tab     = isset( $in['return_tab'] ) && is_string( $in['return_tab'] ) && in_array( $in['return_tab'], array( 'transactions', 'orders', 'mappings', 'issues', 'reconcile', 'jobs', 'templates', 'health', 'customers', 'connection' ), true ) ? $in['return_tab'] : 'orders';
					$message = __( 'Admin environment saved. Customer-facing billing is unchanged.', 'live-support-tickets' );
					break;

				case 'refresh_settings':
					$tab = 'health';
					VWS_Billing_Refresh::save_minutes( $in['refresh_minutes'] ?? '' );
					$message = __( 'Recent billing refresh interval saved.', 'live-support-tickets' );
					break;
				case 'recent_sync':
					$tab = 'orders';
					VWS_Billing_Refresh::enqueue( $mode, true );
					$message = __( 'Read-only recent order and payment refresh queued.', 'live-support-tickets' );
					break;
				case 'customer_settings':
					VWS_Billing_Customer::save_settings( $mode, $in );
					$tab = 'customers';
					break;
				case 'connect':
					// Keep connection failures on the setup form, before any validation/provider call.
					$tab = 'connection';

					$key = $in['key'] ?? '';

					$wh = $in['webhook'] ?? '';

					VWS_Billing_Stripe::save_config( $mode, $key, $wh, ! empty( $in['allow_changes'] ) );

					VWS_Billing_Store::audit( VWS_Billing_Stripe::scope( $mode ), 'connection_saved' );
					$message = __( 'Stripe account verified and connection saved. Recent orders and payments refresh automatically when stale. Use a full read-only sync for catalog and historical records. Webhook delivery still needs verification.', 'live-support-tickets' );

					break;

				case 'sync':
					$tab = 'health';
					VWS_Billing_Store::lock(
						function () use ( $mode ) {

							VWS_Billing::sync_start( $mode );
							VWS_Billing::sync_step( $mode );
						}
					);

					$message = __( 'Read-only sync started. Review progress below; no CRM access changes were made.', 'live-support-tickets' );

					break;

				case 'step':
					$tab = 'health';
					VWS_Billing_Store::lock(
						function () use ( $mode ) {
							$sync = VWS_Billing_Store::get( 'jobs', VWS_Billing_Stripe::scope( $mode ), 'sync' );
							if ( ! $sync || 'running' !== $sync['state'] ) {
								throw new VWS_Billing_Error( esc_html__( 'No sync is running. Start or restart the full read-only sync.', 'live-support-tickets' ) );
							}
							VWS_Billing::sync_step( $mode );
						}
					);

					$message = __( 'One read-only sync page processed. Review the updated progress below.', 'live-support-tickets' );

					break;
				case 'worker':
					$tab = 'health';
					VWS_Billing::worker( $mode );
					$message = __( 'Pending billing work checked. Review sync progress and webhook processing states below.', 'live-support-tickets' );
					break;

				case 'mapping':
					$tab             = 'mappings';
					$args['section'] = 'edit';
					$args['price']   = isset( $in['price'] ) && is_string( $in['price'] ) && preg_match( '/\Aprice_[A-Za-z0-9]{1,160}\z/', $in['price'] ) ? $in['price'] : '';
					VWS_Billing::save_mapping( $mode, $in );

					break;

				case 'preview':
					$in['action'] = VWS_Billing::text( $in, 'intent' );

					if ( ! empty( $in['contact_override'] ) ) {

						$in['contact'] = $in['contact_override'];

					}
					$args['job'] = VWS_Billing::preview( $mode, $in );

					$tab = 'jobs';

					break;

				case 'execute':
					if ( empty( $in['impact_reviewed'] ) ) {

						throw new VWS_Billing_Error( esc_html__( 'Review the complete impact before applying.', 'live-support-tickets' ) );

					}
					VWS_Billing::execute( $mode, VWS_Billing::text( $in, 'job' ) );

					$args['job'] = VWS_Billing::text( $in, 'job' );

					$tab = 'jobs';

					break;

				case 'recover':
					VWS_Billing::recover( $mode, VWS_Billing::text( $in, 'job' ) );

					$tab = 'jobs';

					$args['job'] = VWS_Billing::text( $in, 'job' );

					break;

				case 'draft':
					VWS_Billing::draft( $mode, VWS_Billing::text( $in, 'job' ) );

					$tab = 'jobs';

					$args['job'] = VWS_Billing::text( $in, 'job' );

					break;

				case 'contact':
					$args['contact'] = VWS_Billing::create_contact( $mode, $in );

					$tab = 'orders';

					break;

				case 'paid_plans':
					$values = isset( $in['paid_plans'] ) && is_array( $in['paid_plans'] ) ? $in['paid_plans'] : array();

					$ids = array();

					foreach ( $values as $v ) {
						$ids[] = VWS_Billing::num( array( 'id' => $v ), 'id' );
					}

					update_option( 'vws_billing_paid_plans', array_values( array_unique( $ids ) ), false );

					$tab = 'reconcile';

					break;

				case 'link':
					VWS_Billing::link_customer( $mode, $in );

					$tab = 'issues';

					break;

				case 'hosting':
					VWS_Billing::hosting_note( $mode, $in );

					$tab         = 'jobs';
					$args['job'] = VWS_Billing::text( $in, 'job' );

					break;

				case 'grant':
					$account = VWS_Billing::num( $in, 'account' );

					$contact = VWS_Billing::contact( VWS_Billing::num( $in, 'contact' ) );

					$db = VWS_Billing::db();

					try {

						$row = VWS_Billing::query( $db, 'SELECT id FROM accounts WHERE id=? AND contactId=?', 'ii', array( $account, (int) ( $contact['id'] ?? 0 ) ) );

						if ( ! $row ) {

							throw new VWS_Billing_Error( esc_html__( 'Choose an account owned by the selected contact.', 'live-support-tickets' ) );

						}
					} finally {

						$db->close();
					}

					$scope = VWS_Billing_Stripe::scope( $mode );

					VWS_Billing_Store::put(
						'grants',
						$scope,
						'manual:' . wp_generate_uuid4(),
						'manual',
						array(
							'contact' => (int) $contact['id'],
							'account' => $account,
							'reason'  => VWS_Billing::required_reason( $in ),
							'until'   => VWS_Billing::num( $in, 'until' ),
							'actor'   => get_current_user_id(),
						),
						0
					);

					VWS_Billing_Store::audit( $scope, 'manual_evidence_recorded', array( 'account' => $account ) );

					$tab = 'reconcile';

					break;

				case 'templates':
					$t = array();

					foreach ( array( 'live_streaming', 'video_streaming', 'promptaur_pro' ) as $kind ) {

						$text = isset( $in[ $kind ] ) && is_string( $in[ $kind ] ) ? trim( $in[ $kind ] ) : '';

						if ( strlen( $text ) > 4000 || preg_match( '/\{(?!customer_name\}|account_name\}|plan_name\}|organization_plan\})/', $text ) || wp_strip_all_tags( $text ) !== $text ) {

							throw new VWS_Billing_Error( esc_html__( 'Use plain text and only the listed template variables.', 'live-support-tickets' ) );

						}
						$t[ $kind ] = $text;

					}
					VWS_Billing_Agent_API::save_templates( $t, VWS_Billing::text( $in, 'expected_revision' ) );

					$tab = 'templates';

					break;

				default:
					throw new VWS_Billing_Error( esc_html__( 'Unknown billing operation.', 'live-support-tickets' ) );

			}

			update_user_meta( get_current_user_id(), 'vws_billing_admin_mode', $mode );
			set_transient( 'vws_billing_notice_' . get_current_user_id(), array( 'success', $message ), 60 );

		} catch ( Throwable $e ) {

			set_transient( 'vws_billing_notice_' . get_current_user_id(), array( 'error', self::error_message( $e ) ), 60 );
		}

		wp_safe_redirect( self::url( $mode, $tab, $args ) );

		exit;
	}

	/**
	 * Render the administrator review screen with escaped output.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function page() {

		self::authorize();

		$mode = self::selected_mode( isset( $_GET['mode'] ) && is_string( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : null );

		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'orders';

		$tabs = array(
			'orders'       => __( 'New orders', 'live-support-tickets' ),
			'transactions' => __( 'Transactions', 'live-support-tickets' ),
			'mappings'     => __( 'Product mappings', 'live-support-tickets' ),
			'issues'       => __( 'Payment issues', 'live-support-tickets' ),
			'reconcile'    => __( 'Unverified accounts', 'live-support-tickets' ),
			'jobs'         => __( 'Delivery & actions', 'live-support-tickets' ),
			'templates'    => __( 'Templates', 'live-support-tickets' ),
			'health'       => __( 'Sync & security', 'live-support-tickets' ),
			'customers'    => __( 'Customer billing', 'live-support-tickets' ),
			'connection'   => __( 'Stripe connection', 'live-support-tickets' ),
		);

		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'orders';
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Billing & Delivery', 'live-support-tickets' ) . '</h1><div class="vws-billing-modes" style="display:flex;flex-wrap:wrap;gap:6px;margin-block:12px">';

		$mode_labels = array(
			'sandbox' => __( 'Sandbox', 'live-support-tickets' ),
			'test'    => __( 'Test Mode', 'live-support-tickets' ),
			'live'    => __( 'Live', 'live-support-tickets' ),
		);
		foreach ( VWS_Billing_Stripe::MODES as $m ) {

			self::start( $m, 'select_mode' );
			self::hidden( 'return_tab', $tab );
			echo '<button type="submit" class="button ' . ( $mode === $m ? 'button-primary' : '' ) . '"' . ( $mode === $m ? ' aria-pressed="true"' : ' aria-pressed="false"' ) . '>' . esc_html( $mode_labels[ $m ] ) . '</button></form>';

		}
		echo '</div><p>' . esc_html__( 'Environment buttons save your admin preference for the Billing menu. Customer-facing billing has its own environment setting. cPanel changes remain manual.', 'live-support-tickets' ) . '</p>';
		$cfg = VWS_Billing_Stripe::config( $mode );
		/* translators: %s: selected billing environment. */
		echo '<h2>' . esc_html( sprintf( __( 'Admin environment: %s', 'live-support-tickets' ), $mode_labels[ $mode ] ) ) . '</h2>';
		if ( ! empty( $cfg['account'] ) ) {
			/* translators: %s: verified Stripe account ID. */
			echo '<p>' . esc_html( sprintf( __( 'Connected Stripe account: %s', 'live-support-tickets' ), $cfg['account'] ) ) . ' <strong>' . esc_html( empty( $cfg['allow_changes'] ) ? __( 'CRM changes disabled — read-only review.', 'live-support-tickets' ) : __( 'CRM changes enabled — reviewed actions can change service access.', 'live-support-tickets' ) ) . '</strong></p>';
		}

		if ( ! empty( $cfg['account'] ) ) {
			VWS_Billing_Refresh::render( $mode, in_array( $tab, array( 'orders', 'transactions', 'issues' ), true ) && ! isset( $_GET['invoice'] ) );
		}

		$notice = get_transient( 'vws_billing_notice_' . get_current_user_id() );

		if ( $notice ) {

			delete_transient( 'vws_billing_notice_' . get_current_user_id() );

			echo '<div class="notice notice-' . esc_attr( $notice[0] ) . '"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}

		echo '<nav class="nav-tab-wrapper">';

		foreach ( $tabs as $key => $label ) {

			echo '<a class="nav-tab ' . ( $key === $tab ? 'nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $mode, $key ) ) . '">' . esc_html( $label ) . '</a>';

		}
		echo '</nav>';
		if ( empty( $cfg['account'] ) && ! in_array( $tab, array( 'connection', 'customers', 'templates' ), true ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'This environment is not connected. Each environment has separate credentials and records; a connection in another environment remains available.', 'live-support-tickets' ) . '</p><p><a class="button" href="' . esc_url( self::url( $mode, 'connection' ) ) . '">' . esc_html__( 'Set up this environment', 'live-support-tickets' ) . '</a></p></div></div>';
			return;
		}

		try {

			if ( 'customers' === $tab ) {
				VWS_Billing_Customer::settings_form( $mode );
			} elseif ( 'connection' === $tab ) {

				self::connection( $mode );

			} elseif ( 'templates' === $tab ) {

				self::templates( $mode );

			} else {

				$scope = VWS_Billing_Stripe::scope( $mode );

				$cfg = VWS_Billing_Stripe::config( $mode );

				echo '<p>' . esc_html( $cfg['account'] . ' / ' . $mode ) . '</p>';

				switch ( $tab ) {

					case 'transactions':
					case 'orders':
					case 'issues':
						self::records( $mode, $tab );

						break;

					case 'mappings':
																																						self::mappings( $mode );

						break;

					case 'jobs':
																																						self::jobs( $mode );

						break;

					case 'reconcile':
																																						self::reconcile( $mode );

						break;

					default:
																																						self::health( $mode );
				}
			}
		} catch ( Throwable $e ) {

			echo '<div class="notice notice-error"><p>' . esc_html( self::error_message( $e ) ) . '</p></div><p><a href="' . esc_url( self::url( $mode, 'connection' ) ) . '">' . esc_html__( 'Configure Stripe', 'live-support-tickets' ) . '</a></p>';
		}

		echo '</div>';
	}

	/**
	 * Connection.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function connection( $mode ) {

		$c      = VWS_Billing_Stripe::config( $mode );
		$labels = array(
			'sandbox' => __( 'Sandbox', 'live-support-tickets' ),
			'test'    => __( 'Test Mode', 'live-support-tickets' ),
			'live'    => __( 'Live', 'live-support-tickets' ),
		);
		$paths  = array(
			'sandbox' => __( 'Recommended for a new demo or integration test. In the Stripe Dashboard account picker, choose Switch to sandbox, then create or open a dedicated general sandbox. Keep that sandbox selected when opening API keys and Webhooks.', 'live-support-tickets' ),
			'test'    => __( 'For an existing Stripe Test Mode integration. In the Stripe Dashboard, select the VideoWhisper account and open its Test Mode environment. Use that environment’s API keys and Webhooks, rather than a separate general sandbox.', 'live-support-tickets' ),
			'live'    => __( 'For reviewing real VideoWhisper billing. In the Stripe Dashboard account picker, select the intended live business account and leave Sandbox and Test Mode. Confirm the business name before creating its live key and webhook.', 'live-support-tickets' ),
		);

		echo '<div class="vws-stripe-setup" style="max-width:900px"><h2>' . esc_html__( 'Connect one VideoWhisper Stripe account', 'live-support-tickets' ) . '</h2><p>' . esc_html__( 'Connect with a restricted read-only API key and a separate webhook signing secret. Connection and synchronization read Stripe data; they do not create charges or change subscriptions.', 'live-support-tickets' ) . '</p>';

		if ( $c ) {
			/* translators: 1: selected billing environment, 2: Stripe account ID. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Connected in %1$s: %2$s', 'live-support-tickets' ), $labels[ $mode ], $c['account'] ) ) . '</strong></p>';
		}

		echo '<div class="card" style="max-width:none"><h3>' . esc_html__( '1. Select the Stripe environment', 'live-support-tickets' ) . '</h3>';
		/* translators: %s: selected billing environment. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Setting up: %s', 'live-support-tickets' ), $labels[ $mode ] ) ) . '</strong></p><p>' . esc_html( $paths[ $mode ] ) . '</p>';
		self::stripe_link( 'https://dashboard.stripe.com/', __( 'Open Stripe Dashboard', 'live-support-tickets' ), true );
		echo '<details style="margin-block:12px"><summary>' . esc_html__( 'Sandbox, Test Mode or Live?', 'live-support-tickets' ) . '</summary>';
		foreach ( $labels as $key => $label ) {
			echo '<p><a href="' . esc_url( self::url( $key, 'connection' ) ) . '"><strong>' . esc_html( $label ) . '</strong></a> — ' . esc_html( $paths[ $key ] ) . '</p>';
		}
		echo '<p>' . esc_html__( 'Sandbox and Test Mode both use rk_test_ keys, but have separate credentials, webhooks, mappings and records here. A key prefix cannot identify which test environment it belongs to. Changing the admin environment does not change the customer-facing Billing environment or apply a CRM change.', 'live-support-tickets' ) . '</p>';
		self::stripe_link( 'https://docs.stripe.com/sandboxes/dashboard/manage', __( 'Stripe: create or open a sandbox', 'live-support-tickets' ) );
		echo '</details></div>';

		echo '<div class="card" style="max-width:none"><h3>' . esc_html__( '2. Create the restricted API key', 'live-support-tickets' ) . '</h3><ol><li>' . esc_html__( 'With the correct Stripe environment still selected, open API keys and choose Create restricted key. Start with no permissions and give it a recognizable name, such as VideoWhisper CRM read-only.', 'live-support-tickets' ) . '</li><li>' . esc_html__( 'Grant Read access for the resources below, leave other resources at None, and do not grant Write or connected-account access.', 'live-support-tickets' ) . '</li><li>' . esc_html__( 'Create the key, complete Stripe verification if requested, and copy its full value into the API key field below. Stripe may reveal it only once; retain it in your secret manager.', 'live-support-tickets' ) . '</li></ol>';
		self::stripe_link( 'https://dashboard.stripe.com/apikeys', __( 'Open Stripe API keys', 'live-support-tickets' ), true );
		echo ' ';
		self::stripe_link( 'https://docs.stripe.com/keys/restricted-api-keys', __( 'Stripe: restricted-key instructions', 'live-support-tickets' ) );
		echo '<details style="margin-block:12px" open><summary>' . esc_html__( 'Required read permissions', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'Account identity, Customers, Products, Prices, Subscriptions, Invoices and Invoice Payments, PaymentIntents, Charges and Disputes. Stripe may group related resources in the permission editor. No Stripe write permissions are used.', 'live-support-tickets' ) . '</p></details>';
		/* translators: %s: required restricted API key prefix. */
		echo '<p><strong>' . esc_html( sprintf( __( 'This environment requires a key beginning with %s.', 'live-support-tickets' ), 'live' === $mode ? 'rk_live_' : 'rk_test_' ) ) . '</strong> ' . esc_html__( 'Publishable pk_ keys and unrestricted sk_ secret keys are not accepted.', 'live-support-tickets' ) . '</p></div>';

		echo '<div class="card" style="max-width:none"><h3>' . esc_html__( '3. Create the webhook and retrieve its signing secret', 'live-support-tickets' ) . '</h3><ol><li>' . esc_html__( 'In the same Stripe environment, open Workbench > Webhooks and choose Create an event destination. Select Your account, the Snapshot payload format and API version 2025-06-30.basil.', 'live-support-tickets' ) . '</li><li>' . esc_html__( 'Select the events listed below, continue, and choose Webhook endpoint. Enter this environment’s endpoint URL, then save the destination.', 'live-support-tickets' ) . '</li><li>' . esc_html__( 'Open the saved endpoint, find Signing secret and choose Reveal secret. Copy the whsec_ value into the webhook signing secret field below. This is different from the API key.', 'live-support-tickets' ) . '</li></ol><p><label><strong>' . esc_html__( 'Endpoint URL for the selected environment', 'live-support-tickets' ) . '</strong><br><input class="large-text code" type="text" readonly value="' . esc_attr( rest_url( 'vws-billing/v1/stripe/' . $mode ) ) . '" aria-label="' . esc_attr__( 'Stripe webhook endpoint URL', 'live-support-tickets' ) . '"></label></p>';
		echo '<details style="margin-block:12px"><summary>' . esc_html__( 'Events to select in Stripe', 'live-support-tickets' ) . '</summary><pre style="overflow-x:auto">' . esc_html( implode( "\n", VWS_Billing_Stripe::EVENTS ) ) . '</pre></details>';
		self::stripe_link( 'https://dashboard.stripe.com/webhooks', __( 'Open Stripe Webhooks', 'live-support-tickets' ), true );
		echo ' ';
		self::stripe_link( 'https://docs.stripe.com/webhooks', __( 'Stripe: webhook setup instructions', 'live-support-tickets' ) );
		echo '<p>' . esc_html__( 'Create a dedicated CRM endpoint. Keep WooCommerce and other integrations’ endpoints intact. Use the secret from this saved Dashboard endpoint, not a Stripe CLI listener or another environment.', 'live-support-tickets' ) . '</p></div>';

		echo '<div class="card" style="max-width:none"><h3>' . esc_html__( '4. Verify and save', 'live-support-tickets' ) . '</h3><p>' . esc_html__( 'Paste both values here on the site, rather than in chat or a support conversation. Blank fields keep existing credentials; the first connection requires both values. Leave CRM changes disabled for read-only testing.', 'live-support-tickets' ) . '</p>';
		self::start( $mode, 'connect' );

		/* translators: %s: required restricted API key prefix. */
		self::input( 'key', sprintf( __( 'Restricted API key (%s) — blank keeps current', 'live-support-tickets' ), 'live' === $mode ? 'rk_live_' : 'rk_test_' ), '', 'password' );

		self::input( 'webhook', __( 'Webhook signing secret (whsec_) — from Webhooks, not API keys', 'live-support-tickets' ), '', 'password' );
		echo '<p>' . esc_html__( 'The publishable key and secret key pair shown on Stripe’s API keys page are not the two values requested here. Enter one restricted API key and one webhook signing secret.', 'live-support-tickets' ) . '</p>';

		echo '<details><summary>' . esc_html__( 'Advanced CRM write permission (not needed for billing review)', 'live-support-tickets' ) . '</summary><p><label><input type="checkbox" name="allow_changes" value="1" ' . checked( ! empty( $c['allow_changes'] ), true, false ) . '> ' . esc_html__( 'Permit reviewed CRM changes in this mode, including fixture changes in sandbox/test. All changes use this site’s configured accounts database.', 'live-support-tickets' ) . '</label></p></details>';

		self::button( __( 'Verify and save connection', 'live-support-tickets' ) );
		echo '<p>' . esc_html__( 'Saving verifies account access and pins the returned account ID to this environment. It does not verify webhook delivery or every read permission. After saving, start a full read-only sync on Transactions and check Sync & security. Send a test delivery from the saved Stripe endpoint and check its delivery result.', 'live-support-tickets' ) . '</p><p><a href="' . esc_url( self::url( $mode, 'transactions' ) ) . '">' . esc_html__( 'Transactions and synchronization', 'live-support-tickets' ) . '</a> | <a href="' . esc_url( self::url( $mode, 'health' ) ) . '">' . esc_html__( 'Sync & security', 'live-support-tickets' ) . '</a></p><details><summary>' . esc_html__( 'Test data and missing permissions', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'Create sample customers, subscriptions and payments in Stripe’s Sandbox or Test Mode, then synchronize here. This CRM does not create test purchases. If a read is denied, inspect the failed GET request in Stripe Workbench request logs and add only the missing Read permission to this CRM key.', 'live-support-tickets' ) . '</p>';
		self::stripe_link( 'https://docs.stripe.com/testing', __( 'Stripe: testing and test payment methods', 'live-support-tickets' ) );
		echo '</details></div>';

		self::connection_live_guide( $mode );
		echo '<details style="margin-block:20px"><summary>' . esc_html__( 'Why manual connection, and how are credentials stored?', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'A hosted installation flow requires a registered Stripe App or Connect integration. New standard Connect platforms cannot request read-only OAuth access. This release uses a dedicated restricted key for one business account; a registered Stripe App is an option for future guided installation.', 'live-support-tickets' ) . '</p>';
		self::stripe_link( 'https://docs.stripe.com/stripe-apps/api-authentication/rak', __( 'Stripe Apps: restricted-key installation', 'live-support-tickets' ) );
		echo ' | ';
		self::stripe_link( 'https://docs.stripe.com/connect/oauth-reference#authorize-the-account', __( 'Stripe Connect: OAuth requirements', 'live-support-tickets' ) );
		echo '<p>' . esc_html__( 'Stored credentials are encrypted with a site-specific key derived from WordPress authentication salts. Database backups can contain the ciphertext; a server compromise can still expose credentials. Prefer the VWS_STRIPE_CREDENTIALS host configuration and protect backups. PHP Sodium is required.', 'live-support-tickets' ) . '</p></details></div>';
	}

	/**
	 * Render an official Stripe setup link without passing site or credential data.
	 *
	 * @param string $url Official HTTPS URL.
	 * @param string $label Translated link label.
	 * @param bool   $button Whether to use the native button style.
	 */
	private static function stripe_link( $url, $label, $button = false ) {
		echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer"' . ( $button ? ' class="button"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}

	/**
	 * Explain the explicit, separate migration from testing to live billing.
	 *
	 * @param string $mode Selected environment.
	 */
	private static function connection_live_guide( $mode ) {
		echo '<details class="card" style="max-width:none"' . ( 'live' === $mode ? ' open' : '' ) . '><summary><strong>' . esc_html__( 'Switch from Sandbox or Test Mode to Live', 'live-support-tickets' ) . '</strong></summary><ol><li>' . esc_html__( 'Finish read-only test synchronization and review webhook delivery. In Stripe, switch to the real business account’s Live environment. In this CRM, open Live > Stripe connection.', 'live-support-tickets' ) . '</li><li>' . esc_html__( 'Create a separate rk_live_ restricted key with the same read permissions. Create a new live Snapshot webhook using the Live endpoint displayed here and its own whsec_ signing secret. Test keys and signing secrets cannot be reused.', 'live-support-tickets' ) . '</li><li>' . esc_html__( 'Save the Live connection with CRM changes disabled. Confirm the connected account ID against Stripe, synchronize and review real transactions. Product and Price IDs are environment-specific; review live product-to-plan mappings and buyer links separately. Test mappings, grants and records are not copied.', 'live-support-tickets' ) . '</li><li>' . esc_html__( 'When ready to show customers real billing, choose Live under Customer billing. Configure the live public customer portal login URL and the intended plan-page links there. The admin environment buttons alone do not switch the customer view.', 'live-support-tickets' ) . '</li></ol><p><a href="' . esc_url( self::url( 'live', 'connection' ) ) . '">' . esc_html__( 'Set up Live connection', 'live-support-tickets' ) . '</a> | <a href="' . esc_url( self::url( 'live', 'customers' ) ) . '">' . esc_html__( 'Configure customer-facing billing', 'live-support-tickets' ) . '</a></p>';
		self::stripe_link( 'https://docs.stripe.com/keys#switch-to-live-mode', __( 'Stripe: switch to live keys', 'live-support-tickets' ) );
		echo '</details>';
	}

	/**
	 * Read an optional native review filter; this does not grant access.
	 *
	 * @return int
	 */
	private static function review_contact() {
		return isset( $_GET['contact'] ) && is_string( $_GET['contact'] ) ? absint( wp_unslash( $_GET['contact'] ) ) : 0;
	}

	/**
	 * Records.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $tab Tab.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function records( $mode, $tab ) {

		$scope = VWS_Billing_Stripe::scope( $mode );
		if ( self::review_contact() ) {
			$c = VWS_Billing::contact( self::review_contact() );
			echo '<h2>' . esc_html( $c ? $c['name'] . ' #' . $c['id'] : __( 'Contact unavailable', 'live-support-tickets' ) ) . '</h2>';
		}
		$invoice = isset( $_GET['invoice'] ) && is_string( $_GET['invoice'] ) ? sanitize_text_field( wp_unslash( $_GET['invoice'] ) ) : '';

		if ( $invoice ) {

			self::order( $mode, $invoice );

			return;
		}

		$sections = array(
			'invoices' => __( 'Invoices', 'live-support-tickets' ),
		);
		if ( 'orders' !== $tab ) {
			$sections['payments']      = __( 'Payments', 'live-support-tickets' );
			$sections['subscriptions'] = __( 'Subscriptions', 'live-support-tickets' );
			$sections                  = array( 'active' => __( 'Active Subscriptions', 'live-support-tickets' ) ) + $sections;
		}
		if ( 'issues' === $tab ) {
			$sections['buyers'] = __( 'Buyer links', 'live-support-tickets' );
			$sections['access'] = __( 'Account actions', 'live-support-tickets' );
		}
		$section = isset( $_GET['section'] ) && is_string( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : array_key_first( $sections );
		if ( ! isset( $sections[ $section ] ) ) {
			$section = array_key_first( $sections );
		}
		echo '<nav class="nav-tab-wrapper vws-billing-subtabs" aria-label="' . esc_attr__( 'Billing review sections', 'live-support-tickets' ) . '">';
		foreach ( $sections as $key => $label ) {
			echo '<a class="nav-tab ' . ( $section === $key ? 'nav-tab-active' : '' ) . '"' . ( $section === $key ? ' aria-current="page"' : '' ) . ' href="' . esc_url(
				self::url(
					$mode,
					$tab,
					array(
						'section' => $key,
						'contact' => self::review_contact(),
					)
				)
			) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'buyers' === $section ) {
			$customer = isset( $_GET['customer'] ) && is_string( $_GET['customer'] ) ? sanitize_text_field( wp_unslash( $_GET['customer'] ) ) : '';
			self::link_form( $mode, $customer );
		} elseif ( 'access' === $section ) {
			self::access_form( $mode, VWS_Billing::catalog() );
		} else {
			$kinds = array(
				'invoices'      => 'invoices',
				'payments'      => 'charges',
				'subscriptions' => 'subscriptions',
				'active'        => 'subscriptions',
			);
			VWS_Billing_Review::render( $mode, $scope, $kinds[ $section ], $tab, $section, 'active' === $section ? 'active' : $tab );
		}
	}

	/**
	 * Render the legacy payments entry point using the bounded review list.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $scope Scope.
	 * @param mixed $issues Issues.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	private static function charges( $mode, $scope, $issues ) {
		VWS_Billing_Review::render( $mode, $scope, 'charges', $issues ? 'issues' : 'transactions', 'payments', $issues ? 'issues' : '' );
	}

	/**
	 * Render the legacy subscription entry point using the bounded review list.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $scope Scope.
	 * @return mixed
	 * @throws VWS_Billing_Error When a provider identifier or review operation is invalid.
	 */
	private static function subscriptions( $mode, $scope ) {
		VWS_Billing_Review::render( $mode, $scope, 'subscriptions', 'issues', 'subscriptions' );
	}

	/**
	 * Link form.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $customer Customer.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function link_form( $mode, $customer = '' ) {

		echo '<h3>' . esc_html__( 'Confirm an existing buyer association', 'live-support-tickets' ) . '</h3><p>' . esc_html__( 'This links a Stripe customer to a CRM contact for payment review. It grants no access, changes no WordPress user and does not verify email ownership. Existing links to another contact require native reconciliation.', 'live-support-tickets' ) . '</p>';

		self::start( $mode, 'link' );

		self::input( 'customer', __( 'Stripe Customer ID', 'live-support-tickets' ), $customer );

		self::input( 'contact', __( 'Reviewed CRM contact ID', 'live-support-tickets' ), self::review_contact() ? self::review_contact() : '', 'number' );

		self::input( 'reason', __( 'Identity evidence / reason (no credentials)', 'live-support-tickets' ) );

		echo '<p><label><input type="checkbox" name="identity_reviewed" value="1" required> ' . esc_html__( 'I verified this buyer association independently.', 'live-support-tickets' ) . '</label></p>';

		self::button( __( 'Confirm buyer link', 'live-support-tickets' ) );
	}

	/**
	 * Simple rows.
	 *
	 * @param mixed $rows Rows.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function simple_rows( $rows ) {

		echo '<table class="widefat striped"><tbody>';

		foreach ( $rows as $row ) {

			echo '<tr><td>' . esc_html( $row['object_key'] ) . '</td><td><pre style="white-space:pre-wrap">' . esc_html( wp_json_encode( $row['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre></td></tr>';

		}
		echo '</tbody></table>';
	}

	/**
	 * Order.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $id Id.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function order( $mode, $id ) {

		$invoice = VWS_Billing_Stripe::invoice( $mode, $id );

		$scope = VWS_Billing_Stripe::scope( $mode );

		VWS_Billing_Stripe::snapshot( $mode, 'invoices', $invoice );

		echo '<h2>' . esc_html( $invoice['id'] ) . '</h2><p>' . esc_html( ( $invoice['customer_email'] ?? '' ) . ' / ' . $invoice['status'] . ' / ' . VWS_Billing_Customer::amount( $invoice['amount_paid'] ?? 0, $invoice['currency'] ?? '' ) ) . '</p>';

		echo '<p>' . esc_html__( 'The invoice and payment are re-fetched before provisioning. An email match is a suggestion; review the exact contact and account. Nonstandard settlements, refunds, disputes, prorations, quantities and renewal orders require manual handling.', 'live-support-tickets' ) . '</p>';

		$catalog = VWS_Billing::catalog();

		$contacts = VWS_Billing::contacts( $invoice['customer_email'] ?? '' );

		$link = VWS_Billing_Store::get( 'links', $scope, VWS_Billing_Stripe::id( $invoice['customer'], 'cus' ) );

		if ( $link ) {

			$c = VWS_Billing::contact( (int) $link['data']['contact'] );

			if ( $c ) {

				$contacts[ $c['id'] ] = $c;
			}
		}

		foreach ( $invoice['lines']['data'] as $raw ) {

			try {

				$line = VWS_Billing_Stripe::line( $raw );

			} catch ( Throwable $e ) {

				echo '<p>' . esc_html__( 'This line has no supported Stripe price. Handle it manually.', 'live-support-tickets' ) . '</p>';

					continue;
			}

			$map = VWS_Billing::mapping( $mode, $line['price'] );

			echo '<hr><h3>' . esc_html( $line['description'] . ' / ' . $line['price'] ) . '</h3>';

			if ( ! $map ) {

				echo '<p><a class="button" href="' . esc_url( self::url( $mode, 'mappings', array( 'price' => $line['price'] ) ) ) . '">' . esc_html__( 'Map this product first', 'live-support-tickets' ) . '</a></p>';

				continue;
			}

			$grant = VWS_Billing_Store::get( 'grants', $scope, $invoice['id'] . ':' . $line['id'] );

			if ( $grant ) {

				echo '<p><a href="' . esc_url( self::url( $mode, 'jobs', array( 'job' => $grant['data']['job'] ) ) ) . '">' . esc_html__( 'View existing delivery job', 'live-support-tickets' ) . '</a></p>';

				continue;
			}

			self::start( $mode, 'preview' );

			self::hidden( 'invoice', $invoice['id'] );

			self::hidden( 'line', $line['id'] );

			// action is reserved by admin-post; the business action uses intent.
			self::hidden( 'intent', 'provision' );

			self::select( 'contact', __( 'Suggested contact', 'live-support-tickets' ), $contacts );

			self::input( 'contact_override', __( 'Other reviewed contact ID (optional)', 'live-support-tickets' ), '', 'number' );

			self::select( 'account', __( 'Existing account to upgrade (ownership checked)', 'live-support-tickets' ), $catalog['accounts'] );

			self::input( 'name', __( 'New account name / website domain', 'live-support-tickets' ) );

			self::input( 'reason', __( 'Delivery note / reason', 'live-support-tickets' ) );

			echo '<p><label><input type="checkbox" name="identity_reviewed" value="1" required> ' . esc_html__( 'I reviewed buyer identity and the selected contact/account association.', 'live-support-tickets' ) . '</label></p>';

			self::button( __( 'Preview provisioning', 'live-support-tickets' ) );

		}

		echo '<h3>' . esc_html__( 'Create an unconfirmed contact if needed', 'live-support-tickets' ) . '</h3><p>' . esc_html__( 'This creates no WordPress user and sends no email. Confirmation and customer access remain in the native CRM flow.', 'live-support-tickets' ) . '</p>';

		self::start( $mode, 'contact' );

		self::input( 'email', __( 'Buyer email', 'live-support-tickets' ), $invoice['customer_email'] ?? '', 'email' );

		self::input( 'name', __( 'Contact name', 'live-support-tickets' ) );

		self::button( __( 'Create unconfirmed CRM contact', 'live-support-tickets' ) );

		self::link_form( $mode, $invoice['customer'] );

		self::access_form( $mode, $catalog, $contacts );
	}

	/**
	 * Mappings.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function mappings( $mode ) {

		$scope    = VWS_Billing_Stripe::scope( $mode );
		$price    = isset( $_GET['price'] ) && is_string( $_GET['price'] ) ? sanitize_text_field( wp_unslash( $_GET['price'] ) ) : '';
		$sections = array(
			'edit'     => __( 'Price to Plans', 'live-support-tickets' ),
			'mappings' => __( 'Mappings', 'live-support-tickets' ),
			'prices'   => __( 'Prices', 'live-support-tickets' ),
		);
		$default  = $price ? 'edit' : 'mappings';
		$section  = isset( $_GET['section'] ) && is_string( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : $default;
		if ( ! isset( $sections[ $section ] ) ) {
			$section = $default;
		}
		echo '<nav class="nav-tab-wrapper vws-billing-catalog-tabs" aria-label="' . esc_attr__( 'Product mapping sections', 'live-support-tickets' ) . '">';
		foreach ( $sections as $key => $label ) {
			$args = array( 'section' => $key );
			if ( 'edit' === $key && $price ) {
				$args['price'] = $price;
			}
			echo '<a class="nav-tab ' . ( $section === $key ? 'nav-tab-active' : '' ) . '"' . ( $section === $key ? ' aria-current="page"' : '' ) . ' href="' . esc_url( self::url( $mode, 'mappings', $args ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'edit' !== $section ) {
			self::mapping_catalog( $mode, $scope, $section );
			return;
		}
		$map = $price ? VWS_Billing::mapping( $mode, $price ) : null;

		$catalog = VWS_Billing::catalog();

		echo '<h2>' . esc_html__( 'Price to CRM plans', 'live-support-tickets' ) . '</h2><p>' . esc_html__( 'Mappings are specific to this Stripe account and mode. They do not change existing access. Organization-plan changes can affect every member, account allowance and download access in that organization.', 'live-support-tickets' ) . '</p>';

		if ( $price ) {
			self::selected_price( $scope, $price );
		}

		self::start( $mode, 'mapping' );

		self::input( 'price', __( 'Stripe Price ID', 'live-support-tickets' ), $price );

		self::hidden( 'revision', $map ? $map['revision'] : 0 );

		self::select( 'plan', __( 'Account plan', 'live-support-tickets' ), $catalog['plans'], $map['data']['plan'] ?? 0 );

		self::select( 'org_plan', __( 'Organization plan', 'live-support-tickets' ), $catalog['organizationPlans'], $map['data']['org_plan'] ?? 0 );

		echo '<p><label>' . esc_html__( 'Delivery template', 'live-support-tickets' ) . ' <select name="template">';

		foreach ( array(
			'live_streaming'  => __( 'Live Streaming Site', 'live-support-tickets' ),
			'video_streaming' => __( 'Video Streaming Site', 'live-support-tickets' ),
			'promptaur_pro'   => __( 'Promptaur Pro', 'live-support-tickets' ),
		) as $key => $label ) {

			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $map['data']['template'] ?? '', $key, false ) . '>' . esc_html( $label ) . '</option>';

		}
		echo '</select></label></p><p><label><input type="checkbox" name="cpanel" value="1" ' . checked( ! empty( $map['data']['cpanel'] ), true, false ) . '> ' . esc_html__( 'Includes cPanel/hosting: keep a separate manual setup and suspension checklist.', 'live-support-tickets' ) . '</label></p>';

		self::button( __( 'Save mapping', 'live-support-tickets' ) );
	}

	/**
	 * Identify the selected cached Stripe price without a provider request.
	 *
	 * @param string $scope Billing namespace.
	 * @param string $id Selected price ID.
	 */
	private static function selected_price( $scope, $id ) {
		$row = VWS_Billing_Store::get( 'records', $scope, 'prices:' . $id );
		echo '<div class="notice notice-info inline vws-billing-selected-price" style="overflow-wrap:anywhere"><h3>' . esc_html__( 'Selected Stripe price', 'live-support-tickets' ) . '</h3><p><code>' . esc_html( $id ) . '</code></p>';
		if ( ! $row || ( $row['data']['id'] ?? '' ) !== $id ) {
			echo '<p>' . esc_html__( 'Price details unavailable. Synchronize Stripe prices and products, then reload this editor.', 'live-support-tickets' ) . '</p></div>';
			return;
		}
		$price         = $row['data'];
		$product       = ! empty( $price['product'] ) && is_string( $price['product'] ) ? VWS_Billing_Store::get( 'records', $scope, 'products:' . $price['product'] ) : null;
		$name          = $product['data']['name'] ?? $price['nickname'] ?? '';
		$one_time      = array_key_exists( 'recurring', $price ) && null === $price['recurring'];
		$display_price = $price;
		if ( $one_time ) {
			$display_price['recurring'] = array( 'usage_type' => 'licensed' );
		}
		$terms = VWS_Billing_Review::subscription_details(
			$scope,
			array(
				'items' => array(
					array(
						'price'       => $id,
						'price_terms' => $display_price,
						'quantity'    => 1,
					),
				),
			)
		)[0];
		if ( $one_time ) {
			$terms['interval'] = __( 'One-time payment', 'live-support-tickets' );
		}
		echo '<p class="vws-selected-product"><strong>' . esc_html( is_string( $name ) && '' !== $name ? $name : __( 'Name unavailable', 'live-support-tickets' ) ) . '</strong></p><dl>';
		echo '<dt>' . esc_html__( 'Per-unit amount', 'live-support-tickets' ) . '</dt><dd class="vws-selected-amount">' . esc_html( $terms['amount'] ) . '</dd>';
		echo '<dt>' . esc_html__( 'Billing interval', 'live-support-tickets' ) . '</dt><dd class="vws-selected-interval">' . esc_html( $terms['interval'] ) . '</dd></dl></div>';
	}

	/**
	 * Render only the requested, locally cached mapping or price page.
	 *
	 * @param string $mode Billing mode.
	 * @param string $scope Billing namespace.
	 * @param string $section Selected list.
	 */
	private static function mapping_catalog( $mode, $scope, $section ) {
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['s'] ) ), 0, 200 ) : '';
		$page   = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, min( 1000000, (int) $_GET['paged'] ) ) : 1;
		try {
		$result = VWS_Billing_Store::catalog_page( $scope, $section, $page, $search );
		} catch ( VWS_Billing_Error $e ) {
			// A CRM plan-name search failure is unrelated to Stripe connection setup.
			echo '<div class="notice notice-error"><p>' . esc_html( self::error_message( $e ) ) . '</p></div>';
			return;
		}
		$prices = 'prices' === $section;
		$names  = array(
			'plan'     => array(),
			'org_plan' => array(),
		);
		if ( ! $prices && $result['rows'] ) {
			try {
				$targets = array_column( $result['rows'], 'data' );
				$names   = VWS_Billing::plan_names( array_column( $targets, 'plan' ), array_column( $targets, 'org_plan' ) );
			} catch ( Throwable $e ) {
				// Keep cached mappings available and identify missing names without exposing database errors.
				$names = array(
					'plan'     => array(),
					'org_plan' => array(),
				);
			}
		}
		echo '<h2>' . esc_html( $prices ? __( 'Imported Stripe prices', 'live-support-tickets' ) : __( 'Current mappings', 'live-support-tickets' ) ) . '</h2>';
		echo '<form class="vws-billing-catalog-search" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
		foreach ( array(
			'page'    => 'vws-billing',
			'mode'    => $mode,
			'tab'     => 'mappings',
			'section' => $section,
		) as $key => $value ) {
			self::hidden( $key, $value );
		}
		$label = $prices ? __( 'Search price ID, product, nickname or currency', 'live-support-tickets' ) : __( 'Search price ID, product, CRM plan name or delivery template', 'live-support-tickets' );
		echo '<p><label for="vws-billing-catalog-search">' . esc_html( $label ) . '</label><br><input id="vws-billing-catalog-search" type="search" name="s" maxlength="200" value="' . esc_attr( $search ) . '"> <button type="submit" class="button">' . esc_html__( 'Search', 'live-support-tickets' ) . '</button></p></form>';
		echo '<p><a class="button" href="' . esc_url( self::url( $mode, 'mappings', array( 'section' => 'edit' ) ) ) . '">' . esc_html__( 'Map a price to plans', 'live-support-tickets' ) . '</a> <a href="' . esc_url( self::url( $mode, 'health' ) ) . '">' . esc_html__( 'Synchronize customer and item details', 'live-support-tickets' ) . '</a></p>';
		echo '<div style="overflow-x:auto"><table class="widefat striped vws-billing-catalog"><thead><tr><th>' . esc_html__( 'Stripe price / product', 'live-support-tickets' ) . '</th>';
		if ( $prices ) {
			echo '<th>' . esc_html__( 'Per-unit amount / billing interval', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Price status', 'live-support-tickets' ) . '</th>';
		} else {
			echo '<th>' . esc_html__( 'Per-unit amount / billing interval', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Account plan', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Organization plan', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Delivery template', 'live-support-tickets' ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $result['rows'] as $row ) {
			$id      = $prices ? ( $row['data']['id'] ?? '' ) : $row['object_key'];
			$price   = $prices ? $row['data'] : ( VWS_Billing_Store::get( 'records', $scope, 'prices:' . $id )['data'] ?? array() );
			$product = ! empty( $price['product'] ) && is_string( $price['product'] ) ? VWS_Billing_Store::get( 'records', $scope, 'products:' . $price['product'] ) : null;
			$name    = $product['data']['name'] ?? $price['nickname'] ?? '';
			echo '<tr><td><a href="' . esc_url(
				self::url(
					$mode,
					'mappings',
					array(
						'section' => 'edit',
						'price'   => $id,
					)
				)
			) . '">' . esc_html( $id ) . '</a><br>' . esc_html( is_string( $name ) ? $name : '' ) . '</td>';
			if ( $prices ) {
				$terms = VWS_Billing_Review::subscription_details(
					$scope,
					array(
						'items' => array(
							array(
								'price'       => $id,
								'price_terms' => $price,
								'quantity'    => 1,
							),
						),
					)
				)[0];
				echo '<td>' . esc_html( $terms['amount'] ) . '<br>' . esc_html( $terms['interval'] ) . '</td><td>' . esc_html( ! empty( $price['active'] ) ? __( 'Active', 'live-support-tickets' ) : __( 'Inactive', 'live-support-tickets' ) ) . '</td>';
			} else {
				$terms = VWS_Billing_Review::price_terms( $scope, $price );
				echo '<td class="vws-mapping-rate">' . esc_html( $terms['amount'] ) . '<br>' . esc_html( $terms['interval'] ) . '</td>';
				foreach ( array( 'plan', 'org_plan' ) as $key ) {
					$target = (int) ( $row['data'][ $key ] ?? 0 );
					echo '<td>';
					if ( $target > 0 ) {
						$org  = 'org_plan' === $key;
						$name = $names[ $key ][ $target ] ?? '';
						/* translators: 1: CRM plan name or unavailable label, 2: CRM plan ID. */
						$label = sprintf( __( '%1$s (#%2$d)', 'live-support-tickets' ), is_string( $name ) && '' !== $name ? $name : __( 'Name unavailable', 'live-support-tickets' ), $target );
						$url   = add_query_arg(
							array(
								'page'   => $org ? 'vw-support-organization-plans' : 'vw-support-plans',
								'action' => $org ? 'edit-org-plan' : 'edit-plan',
								'id'     => $target,
							),
							admin_url( 'admin.php' )
						);
						echo '<a href="' . esc_url( wp_nonce_url( $url, 'vwsec' ) ) . '">' . esc_html( $label ) . '</a>';
					} else {
						echo esc_html__( 'None / unchanged', 'live-support-tickets' );
					}
					echo '</td>';
				}
				echo '<td>' . esc_html( $row['data']['template'] ?? '' );
				if ( ! empty( $row['data']['cpanel'] ) ) {
					echo '<br>' . esc_html__( 'Manual cPanel/hosting checklist', 'live-support-tickets' );
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		if ( ! $result['rows'] ) {
			echo '<tr><td colspan="' . ( $prices ? '3' : '5' ) . '">' . esc_html__( 'No matching catalog records.', 'live-support-tickets' ) . '</td></tr>';
		}
		echo '</tbody></table></div><nav class="tablenav" aria-label="' . esc_attr__( 'Billing catalog pages', 'live-support-tickets' ) . '"><div class="tablenav-pages">';
		/* translators: 1: total records, 2: current page, 3: total pages. */
		echo '<span class="displaying-num">' . esc_html( sprintf( _n( '%1$d record. Page %2$d of %3$d.', '%1$d records. Page %2$d of %3$d.', $result['total'], 'live-support-tickets' ), $result['total'], $result['page'], $result['pages'] ) ) . '</span> ';
		foreach ( array(
			-1 => __( 'Previous page', 'live-support-tickets' ),
			1  => __( 'Next page', 'live-support-tickets' ),
		) as $delta => $label ) {
			$next = $result['page'] + $delta;
			if ( $next >= 1 && $next <= $result['pages'] ) {
				echo '<a class="button" href="' . esc_url(
					self::url(
						$mode,
						'mappings',
						array(
							'section' => $section,
							's'       => $search,
							'paged'   => $next,
						)
					)
				) . '">' . esc_html( $label ) . '</a> ';
			}
		}
		echo '</div></nav>';
	}

	/**
	 * Access form.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $catalog Catalog.
	 * @param mixed $contacts Contacts.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function access_form( $mode, $catalog, $contacts = array() ) {

		echo '<h3>' . esc_html__( 'Manual account action', 'live-support-tickets' ) . '</h3>';

		self::start( $mode, 'preview' );

		echo '<p><select name="intent"><option value="suspend">' . esc_html__( 'Suspend this CRM account', 'live-support-tickets' ) . '</option><option value="plan">' . esc_html__( 'Change account plan', 'live-support-tickets' ) . '</option></select></p>';

		self::input( 'contact', __( 'Reviewed CRM contact ID', 'live-support-tickets' ), self::review_contact() ? self::review_contact() : '', 'number' );

		self::select( 'account', __( 'Associated account', 'live-support-tickets' ), $catalog['accounts'] );

		self::select( 'plan', __( 'Target account plan', 'live-support-tickets' ), $catalog['plans'] );

		self::input( 'reason', __( 'Reason (required)', 'live-support-tickets' ) );

		echo '<p><label><input type="checkbox" name="identity_reviewed" value="1" required> ' . esc_html__( 'I reviewed current payment evidence, manual grants and account ownership.', 'live-support-tickets' ) . '</label></p><p><label><input type="checkbox" name="cpanel" value="1"> ' . esc_html__( 'Track a separate manual cPanel/hosting action.', 'live-support-tickets' ) . '</label></p>';

		self::button( __( 'Preview manual action', 'live-support-tickets' ) );
	}

	/**
	 * Jobs.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function jobs( $mode ) {

		$scope = VWS_Billing_Stripe::scope( $mode );

		$key = isset( $_GET['job'] ) && is_string( $_GET['job'] ) ? sanitize_text_field( wp_unslash( $_GET['job'] ) ) : '';

		if ( ! $key ) {

			foreach ( VWS_Billing_Store::rows( 'jobs', $scope, '', 100 ) as $r ) {

				echo '<p><a href="' . esc_url( self::url( $mode, 'jobs', array( 'job' => $r['object_key'] ) ) ) . '">' . esc_html( $r['object_key'] . ' / ' . $r['state'] ) . '</a></p>';

			}
			return;
		}

		$row = VWS_Billing_Store::get( 'jobs', $scope, $key );

		if ( ! $row ) {

			throw new VWS_Billing_Error( esc_html__( 'Job not found.', 'live-support-tickets' ) );

		}
		$d = $row['data'];

		if ( ! isset( $d['action'] ) ) {

			self::simple_rows( array( $row ) );

			return;
		}

		echo '<h2>' . esc_html( $d['action'] . ' / ' . $row['state'] ) . '</h2><p>' . esc_html__( 'Contact and account:', 'live-support-tickets' ) . ' ' . esc_html( $d['contact']['name'] . ' #' . $d['contact']['id'] . ' / ' . $d['name'] ) . '</p><p>' . esc_html__( 'Account plan change:', 'live-support-tickets' ) . ' ' . esc_html( $d['before_plan'] . ' → ' . $d['plan'] ) . '</p><p>' . esc_html__( 'Organization plan change (zero preserves the current plan):', 'live-support-tickets' ) . ' ' . esc_html( $d['before_org_plan'] . ' → ' . $d['org_plan'] ) . '</p><p>' . esc_html__( 'Reason:', 'live-support-tickets' ) . ' ' . esc_html( $d['reason'] ) . '</p>';

		echo '<p>' . esc_html__( 'Affected organization accounts:', 'live-support-tickets' ) . ' ' . esc_html( implode( ', ', array_column( $d['impact'], 'name' ) ) ) . '</p>';

		if ( ! empty( $d['plan_review'] ) ) {
			echo '<h3>' . esc_html__( 'Plan and organization access impact', 'live-support-tickets' ) . '</h3><pre style="white-space:pre-wrap">' . esc_html( wp_json_encode( $d['plan_review'], JSON_PRETTY_PRINT ) ) . '</pre>';
		}
		if ( ! empty( $d['impact_contacts'] ) ) {
			echo '<p>' . esc_html__( 'Affected organization contacts:', 'live-support-tickets' ) . ' ' . esc_html( implode( ', ', array_column( $d['impact_contacts'], 'name' ) ) ) . '</p>';
		}
		if ( ! empty( $d['evidence'] ) ) {

			echo '<h3>' . esc_html__( 'Current payment evidence and other grants', 'live-support-tickets' ) . '</h3><pre style="white-space:pre-wrap">' . esc_html( wp_json_encode( $d['evidence'], JSON_PRETTY_PRINT ) ) . '</pre>';
		}

		if ( $d['message'] ) {

			echo '<h3>' . esc_html__( 'Delivery conversation preview', 'live-support-tickets' ) . '</h3><pre style="white-space:pre-wrap">' . esc_html( $d['message'] ) . '</pre>';
		}

		if ( $d['cpanel'] ) {

			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Manual hosting checklist: review the cPanel username and affected websites in your hosting system. Perform and record setup/suspension there separately. No WHM request is sent by this integration.', 'live-support-tickets' ) . '</p></div>';
		}

		if ( $d['cpanel'] && 'complete' === $row['state'] ) {

			echo '<p>' . esc_html( $d['hosting_note'] ?? __( 'Hosting action has not been recorded.', 'live-support-tickets' ) ) . '</p>';

			self::start( $mode, 'hosting' );
			self::hidden( 'job', $key );

			self::input( 'reason', __( 'Completed hosting action / reference (no credentials)', 'live-support-tickets' ) );

			self::button( __( 'Record manual hosting action', 'live-support-tickets' ) );

		}

		if ( 'prepared' === $row['state'] ) {

			self::start( $mode, 'execute' );

			self::hidden( 'job', $key );

			echo '<p><label><input type="checkbox" name="impact_reviewed" value="1" required> ' . esc_html__( 'I reviewed all changes, overlapping purchases/manual grants and organization-wide effects. Apply exactly this preview.', 'live-support-tickets' ) . '</label></p>';

			self::button( __( 'Apply reviewed CRM changes', 'live-support-tickets' ) );

		} elseif ( 'crm_applied' === $row['state'] ) {

			self::start( $mode, 'recover' );

					self::hidden( 'job', $key );

					self::button( __( 'Finish confirmed CRM receipt', 'live-support-tickets' ) );

		} elseif ( 'needs_review' === $row['state'] || 'applying' === $row['state'] ) {

			echo '<p>' . esc_html__( 'Interrupted or uncertain outcome. Do not repeat provisioning. Reconcile the account/organization job marker and billing receipt with a native administrator first.', 'live-support-tickets' ) . '</p>';

		} elseif ( 'complete' === $row['state'] && $d['message'] ) {

			if ( ! empty( $d['delivery_draft_id'] ) ) {
				echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=vws-conversation-drafts&draft=' . (int) $d['delivery_draft_id'] ) ) . '">' . esc_html__( 'Review delivery draft', 'live-support-tickets' ) . '</a></p>';
			} elseif ( ! empty( $d['ticket'] ) ) {

				echo '<p>' . esc_html__( 'Delivery draft conversation:', 'live-support-tickets' ) . ' #' . esc_html( $d['ticket'] ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=vw-support-conversations' ) ) . '">' . esc_html__( 'Open Conversations to review and send', 'live-support-tickets' ) . '</a></p>';

			} else {

				self::start( $mode, 'draft' );

				self::hidden( 'job', $key );

				self::button( __( 'Create delivery conversation draft', 'live-support-tickets' ) );
			}
		}
	}

	/**
	 * Reconcile.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function reconcile( $mode ) {

		$scope = VWS_Billing_Stripe::scope( $mode );

		$catalog = VWS_Billing::catalog();

		$paid_plans = get_option( 'vws_billing_paid_plans', array() );

		$grants = VWS_Billing_Store::rows( 'grants', $scope, '', 1000 );

		$sync = VWS_Billing_Store::get( 'jobs', $scope, 'sync' );

		self::start( $mode, 'paid_plans' );

		echo '<h2>' . esc_html__( 'Plans requiring payment review', 'live-support-tickets' ) . '</h2>';

		foreach ( $catalog['plans'] as $p ) {

			echo '<p><label><input type="checkbox" name="paid_plans[]" value="' . esc_attr( $p['id'] ) . '" ' . checked( in_array( (int) $p['id'], $paid_plans, true ), true, false ) . '> ' . esc_html( $p['name'] ) . '</label></p>';

		}

		self::button( __( 'Save paid-plan selection', 'live-support-tickets' ) );

		echo '<p>' . esc_html__( 'Only selected paid plans are shown for review. Missing linkage is not proof of nonpayment. This report covers at most 1,000 accounts and grants. No account is suspended automatically.', 'live-support-tickets' ) . '</p><p>' . esc_html__( 'Sync state:', 'live-support-tickets' ) . ' ' . esc_html( $sync ? $sync['state'] : __( 'Never synced', 'live-support-tickets' ) ) . '</p><table class="widefat striped"><tbody>';

		foreach ( $catalog['accounts'] as $a ) {

			if ( ! in_array( (int) $a['planId'], $paid_plans, true ) ) {

				continue;

			}
			$e = array();

			foreach ( $grants as $g ) {

				if ( (int) ( $g['data']['account'] ?? 0 ) === (int) $a['id'] ) {

						$e[] = $g['state'] . ' / ' . ( $g['data']['invoice'] ?? $g['data']['reason'] ?? '' ) . ' / ' . ( $g['data']['until'] ?? '' );

				}
			}
			echo '<tr><td>' . esc_html( $a['name'] . ' #' . $a['id'] . ' / contact #' . $a['contactId'] ) . '</td><td>' . esc_html( $e ? implode( '; ', $e ) : __( 'No linked evidence — review required', 'live-support-tickets' ) ) . '</td></tr>';

		}
		echo '</tbody></table>';

		self::access_form( $mode, $catalog );

		echo '<h3>' . esc_html__( 'Record manual or non-Stripe evidence', 'live-support-tickets' ) . '</h3>';

		self::start( $mode, 'grant' );

		self::input( 'contact', __( 'Contact ID', 'live-support-tickets' ), '', 'number' );

		self::select( 'account', __( 'Associated account', 'live-support-tickets' ), $catalog['accounts'] );

		self::input( 'reason', __( 'Evidence reference / reason (no credentials)', 'live-support-tickets' ) );

		self::input( 'until', __( 'Review/expiry Unix timestamp; 0 for no expiry', 'live-support-tickets' ), '0', 'number' );

		self::button( __( 'Record manual evidence', 'live-support-tickets' ) );
	}

	/**
	 * Templates.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function templates( $mode ) {

		echo '<h2>' . esc_html__( 'Delivery templates', 'live-support-tickets' ) . '</h2><p>' . esc_html__( 'Plain text only. Variables: {customer_name}, {account_name}, {plan_name}, {organization_plan}. Never include credentials or private access URLs. Blank uses the default template. Delivery is saved as a representative draft; sending remains in the native CRM flow.', 'live-support-tickets' ) . '</p>';

		$t = get_option( 'vws_billing_templates', array() );

		self::start( $mode, 'templates' );
		self::hidden( 'expected_revision', VWS_Billing_Agent_API::templates()['revision'] );

		foreach ( array( 'live_streaming', 'video_streaming', 'promptaur_pro' ) as $kind ) {

			echo '<p><label>' . esc_html( $kind ) . '<br><textarea name="' . esc_attr( $kind ) . '" cols="90" rows="4">' . esc_textarea( $t[ $kind ] ?? '' ) . '</textarea></label></p>';

		}
		self::button( __( 'Save delivery templates', 'live-support-tickets' ) );
	}

	/**
	 * Health.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function refresh_settings( $mode ) {
		echo '<h2>' . esc_html__( 'Recent order and payment refresh', 'live-support-tickets' ) . '</h2><p>' . esc_html__( 'Opening Billing or saving a connection refreshes stale recent invoices and payments. The default is 90 minutes. Background progress continues without changing service access or Stripe billing.', 'live-support-tickets' ) . '</p>';
		self::start( $mode, 'refresh_settings' );
		echo '<label for="vws-refresh-minutes">' . esc_html__( 'Refresh after this many minutes', 'live-support-tickets' ) . '</label> <input type="number" id="vws-refresh-minutes" name="refresh_minutes" min="0" max="10080" value="' . esc_attr( VWS_Billing_Refresh::minutes() ) . '"><p>' . esc_html__( 'Use 5–10080 minutes, or zero to disable automatic refresh. This setting applies to all connected environments; each environment has its own refresh state.', 'live-support-tickets' ) . '</p>';
		self::button( __( 'Save refresh interval', 'live-support-tickets' ) );
		self::start( $mode, 'recent_sync' );
		self::button( __( 'Refresh recent orders and payments now', 'live-support-tickets' ) );
		echo '<details><summary>' . esc_html__( 'Recent refresh and full synchronization', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'Recent refresh reads invoices and payments created since the previous successful check, with a one-day overlap. Without a previous sync it reads the last 30 days. Webhooks keep older record changes current; use full synchronization for historical records, customers, products, prices and invoice-payment links. Each request processes at most 100 records; interrupted jobs retain progress and failures do not advance the successful watermark.', 'live-support-tickets' ) . '</p></details>';
	}

	private static function health( $mode ) {
		self::refresh_settings( $mode );
		$scope        = VWS_Billing_Stripe::scope( $mode );
		$sync         = VWS_Billing_Store::get( 'jobs', $scope, 'sync' );
		$data         = $sync['data'] ?? array();
		$state        = $sync['state'] ?? 'none';
		$labels       = array(
			'prices'           => __( 'Prices', 'live-support-tickets' ),
			'subscriptions'    => __( 'Subscriptions', 'live-support-tickets' ),
			'invoices'         => __( 'Invoices', 'live-support-tickets' ),
			'charges'          => __( 'Payments / charges', 'live-support-tickets' ),
			'customers'        => __( 'Customers', 'live-support-tickets' ),
			'products'         => __( 'Products', 'live-support-tickets' ),
			'invoice_payments' => __( 'Invoice payment links', 'live-support-tickets' ),
			'review'           => __( 'Customer and item search index', 'live-support-tickets' ),
		);
		$states       = array(
			'none'     => __( 'Not started', 'live-support-tickets' ),
			'running'  => __( 'In progress', 'live-support-tickets' ),
			'complete' => __( 'Complete', 'live-support-tickets' ),
			'failed'   => __( 'Failed — review and restart', 'live-support-tickets' ),
		);
		$resources    = ( $data['resources'] ?? null ) === VWS_Billing::SYNC_RESOURCES ? VWS_Billing::SYNC_RESOURCES : array( 'prices', 'subscriptions', 'invoices', 'charges' );
		$labels       = array_intersect_key( $labels, array_flip( $resources ) );
		$total_stages = count( $labels );
		$stage        = min( $total_stages, max( 0, (int) ( $data['resource'] ?? 0 ) ) );
		echo '<div class="vws-sync-health" style="max-width:960px"><h2>' . esc_html__( 'Read-only synchronization health', 'live-support-tickets' ) . '</h2><p><strong>' . esc_html( $states[ $state ] ?? $states['none'] ) . '</strong></p>';
		if ( $sync ) {
			/* translators: 1: completed sync stages, 2: total sync stages. */
			echo '<p>' . esc_html( sprintf( __( 'Stages completed: %1$d of %2$d', 'live-support-tickets' ), $stage, $total_stages ) ) . '</p><progress aria-label="' . esc_attr__( 'Synchronization stages completed', 'live-support-tickets' ) . '" value="' . esc_attr( $stage ) . '" max="' . esc_attr( $total_stages ) . '" style="width:100%"></progress><p>';
			/* translators: 1: start date, 2: last progress date. */
			echo esc_html( sprintf( __( 'Started: %1$s. Last progress: %2$s.', 'live-support-tickets' ), self::date( $data['started'] ?? 0 ), self::date( $sync['updated'] ) ) ) . '</p>';
			if ( ! empty( $data['completed'] ) ) {
				/* translators: %s: completion date. */
				echo '<p>' . esc_html( sprintf( __( 'Completed: %s', 'live-support-tickets' ), self::date( $data['completed'] ) ) ) . '</p>';
			}
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Resource', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Objects read in this sync', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Progress', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
		$i = 0;
		foreach ( $labels as $kind => $label ) {
			$progress = $i < $stage ? __( 'Complete', 'live-support-tickets' ) : ( $i === $stage && 'running' === $state ? __( 'Next page to read', 'live-support-tickets' ) : ( $i === $stage && 'failed' === $state ? __( 'Failed', 'live-support-tickets' ) : __( 'Not read yet', 'live-support-tickets' ) ) );
			echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( isset( $data['counts'][ $kind ] ) ? number_format_i18n( (int) $data['counts'][ $kind ] ) : '—' ) . '</td><td>' . esc_html( $progress ) . '</td></tr>';
			++$i;
		}
		echo '</tbody></table><p>' . esc_html__( 'Zero means Stripe returned no objects for that resource in this environment. It is a valid result. Unread stages do not establish whether objects exist. Counts describe this synchronization, not revenue or proof that every CRM account has paid.', 'live-support-tickets' ) . '</p>';
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Automatic WP-Cron triggering is disabled. A server cron must run scheduled WordPress events. Continue manually below if no server scheduler is configured.', 'live-support-tickets' ) . '</p></div>';
		}
		$next = wp_next_scheduled( 'vws_billing_worker', array( $mode ) );
		if ( 'running' === $state ) {
			if ( $next && $next < time() - 60 ) {
				/* translators: %s: due date of the background worker. */
				echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'The background worker is overdue since %s. Use Process next sync page to continue now, or arrange a server cron.', 'live-support-tickets' ), self::date( $next ) ) ) . '</p></div>';
			} elseif ( $next ) {
				/* translators: %s: next scheduled worker date. */
				echo '<p>' . esc_html( sprintf( __( 'Next scheduled worker: %s. Scheduled time does not guarantee execution.', 'live-support-tickets' ), self::date( $next ) ) ) . '</p>';
			} else {
				echo '<p>' . esc_html__( 'No background worker is scheduled. Continue manually or restart the sync.', 'live-support-tickets' ) . '</p>';
			}
			self::start( $mode, 'step' );
			self::button( __( 'Process next sync page', 'live-support-tickets' ) );
		}
		self::start( $mode, 'sync' );
		self::button( $sync ? __( 'Restart full read-only sync', 'live-support-tickets' ) : __( 'Start full read-only sync', 'live-support-tickets' ) );
		self::start( $mode, 'worker' );
		self::button( __( 'Process pending billing updates now', 'live-support-tickets' ) );
		echo '<p>' . esc_html__( 'Sync reads one page at a time. Refresh this page to see background progress. Webhooks refresh billing records and never provision or suspend accounts.', 'live-support-tickets' ) . '</p><p><a href="' . esc_url( self::url( $mode, 'health' ) ) . '">' . esc_html__( 'Refresh status', 'live-support-tickets' ) . '</a> | <a href="' . esc_url( self::url( $mode, 'transactions' ) ) . '">' . esc_html__( 'Review synchronized transactions', 'live-support-tickets' ) . '</a></p><h3>' . esc_html__( 'Webhook delivery verification', 'live-support-tickets' ) . '</h3>';
		$events = VWS_Billing_Store::rows( 'events', $scope, '', 50 );
		if ( 'live' !== $mode ) {
			echo '<details><summary>' . esc_html__( 'Generate a test invoice event in Stripe', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'In the same Stripe Test Mode account or sandbox, open Developers > Workbench > Shell and run the command below. It creates a test customer, invoice and payment, which should generate invoice.paid for your saved endpoint. Keep CRM changes disabled.', 'live-support-tickets' ) . '</p><pre>stripe trigger invoice.paid</pre>';
			self::stripe_link( 'https://docs.stripe.com/webhooks#test-your-handler', __( 'Stripe: trigger test events', 'live-support-tickets' ) );
			echo '</details>';
		}
		if ( ! $events ) {
			echo '<p><strong>' . esc_html__( 'Not verified — no signed webhook received in this environment.', 'live-support-tickets' ) . '</strong></p>';
		} else {
			echo '<p>' . esc_html__( 'Signed deliveries received. Review processing states below; signature acceptance and successful processing are separate checks.', 'live-support-tickets' ) . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Event type', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Processing state', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Last update', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
			foreach ( $events as $event ) {
				$event_states = array(
					'pending'   => __( 'Pending', 'live-support-tickets' ),
					'processed' => __( 'Processed', 'live-support-tickets' ),
					'failed'    => __( 'Failed — review required', 'live-support-tickets' ),
				);
				echo '<tr><td>' . esc_html( $event['data']['type'] ?? '' ) . '</td><td>' . esc_html( $event_states[ $event['state'] ] ?? __( 'Review required', 'live-support-tickets' ) ) . '</td><td>' . esc_html( self::date( $event['updated'] ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p>' . esc_html__( 'In Stripe, open the saved webhook for this environment and send a supported test event, then check its delivery result and this screen. A 2xx delivery confirms signature acceptance; processing can still fail when a sample event references an object that cannot be retrieved.', 'live-support-tickets' ) . '</p><details><summary>' . esc_html__( 'Live setup checklist', 'live-support-tickets' ) . '</summary><p>' . esc_html__( 'Check account identity, a complete read-only sync, signed webhook delivery and processing. Create separate Live credentials and endpoint, keep CRM changes disabled, then review live records and mappings. Customer billing switches environments only in its own settings.', 'live-support-tickets' ) . '</p><a href="' . esc_url( self::url( 'live', 'connection' ) ) . '">' . esc_html__( 'Configure Live connection', 'live-support-tickets' ) . '</a></details><details style="margin-block:20px"><summary>' . esc_html__( 'Technical diagnostics and audit history', 'live-support-tickets' ) . '</summary>';
		if ( $sync ) {
			self::simple_rows( array( $sync ) );
		}
		self::simple_rows( $events );
		self::simple_rows( VWS_Billing_Store::rows( 'audit', $scope, '', 50 ) );
		echo '</details><p>' . esc_html__( 'Billing pages require native administrator capability and form nonces. Records and encrypted secrets are scoped per site/account/environment. Protect backups and administrator accounts. Removing the plugin retains billing records.', 'live-support-tickets' ) . '</p></div>';
	}

	/**
	 * Render an existing timestamp in the WordPress site timezone.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private static function date( $timestamp ) {
		return $timestamp ? wp_date( 'Y-m-d H:i:s T', (int) $timestamp ) : __( 'Unknown', 'live-support-tickets' );
	}
}
