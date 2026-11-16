<?php
/**
 * Administrator-reviewed billing orchestration and CRM delivery receipts.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;
require_once dirname( __DIR__ ) . '/class-vws-service-notifications.php';

/** Billing integration implementation. */
class VWS_Billing {
	const SYNC_RESOURCES = array( 'prices', 'subscriptions', 'invoices', 'charges', 'customers', 'products', 'invoice_payments', 'review' );

	/**
	 * Register native hooks and the signed webhook endpoint.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function boot() {
		add_action( 'template_redirect', array( 'VWS_Billing_Customer', 'privacy_headers' ), 1 );

		VWS_Billing_Store::install();
		VWS_Billing_Refresh::boot();

		add_action( 'admin_menu', array( 'VWS_Billing_Admin', 'menu' ), 30 );

		add_action( 'admin_post_vws_billing', array( 'VWS_Billing_Admin', 'post' ) );

		add_action(
			'rest_api_init',
			function () {

				register_rest_route(
					'vws-billing/v1',
					'/stripe/(?P<mode>sandbox|test|live)',
					array(
						'methods'             => 'POST',
						'callback'            => array( __CLASS__, 'webhook' ),
						'permission_callback' => '__return_true',
					)
				);
			}
		);

		add_action( 'vws_billing_worker', array( __CLASS__, 'worker' ), 10, 1 );
	}

	/**
	 * Require a current native administrator.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function guard() {

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Administrator access required.', 'live-support-tickets' ) );
		}
	}

	/**
	 * Validate a bounded scalar text field.
	 *
	 * @param mixed $input Input.
	 * @param mixed $key Key.
	 * @param mixed $max Max.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function text( $input, $key, $max = 200 ) {

		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) || strlen( $input[ $key ] ) > $max ) {

			throw new VWS_Billing_Error( esc_html__( 'Invalid billing input.', 'live-support-tickets' ) );
		}

		return sanitize_text_field( $input[ $key ] );
	}

	/**
	 * Validate a decimal object identifier.
	 *
	 * @param mixed $input Input.
	 * @param mixed $key Key.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function num( $input, $key ) {

		$value = $input[ $key ] ?? '';

		if ( ! is_scalar( $value ) || ! preg_match( '/\A[0-9]{1,10}\z/', (string) $value ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Invalid numeric identifier.', 'live-support-tickets' ) );
		}

		return (int) $value;
	}

	/**
	 * Verify and durably receive a Stripe event without changing CRM access.
	 *
	 * @param mixed $request Request.
	 * @return mixed
	 * @throws Throwable On an interrupted provider or persistence operation.
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function webhook( $request ) {

		try {

			$mode = VWS_Billing_Stripe::mode( $request['mode'] );

			$cfg = VWS_Billing_Stripe::config( $mode );

			$body = $request->get_body();

			$header = $request->get_header( 'stripe-signature' );

			if ( strlen( $body ) > 1048576 || strlen( $header ) > 2048 ) {

				throw new VWS_Billing_Error( esc_html__( 'Invalid webhook.', 'live-support-tickets' ) );
			}

			$parts = array();

			foreach ( explode( ',', $header ) as $pair ) {

					$p = explode( '=', $pair, 2 );

				if ( count( $p ) === 2 ) {

					$parts[ $p[0] ][] = $p[1];
				}
			}

			$time = $parts['t'][0] ?? '';

			if ( ! ctype_digit( $time ) || abs( time() - (int) $time ) > 300 ) {

				throw new VWS_Billing_Error( esc_html__( 'Invalid webhook.', 'live-support-tickets' ) );
			}

			$secret = VWS_Billing_Stripe::credentials( $mode );

			$expected = hash_hmac( 'sha256', $time . '.' . $body, $secret['webhook'] );

			$valid = false;

			foreach ( $parts['v1'] ?? array() as $sig ) {

				if ( hash_equals( $expected, $sig ) ) {

						$valid = true;
				}
			}

			if ( ! $valid ) {

				throw new VWS_Billing_Error( esc_html__( 'Invalid webhook.', 'live-support-tickets' ) );
			}

			$event = json_decode( $body, true, 64 );

			if ( ! is_array( $event ) || ( $event['livemode'] ?? null ) !== ( 'live' === $mode ) || ( ! empty( $event['account'] ) && $event['account'] !== $cfg['account'] ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Invalid webhook.', 'live-support-tickets' ) );
			}

			$id = VWS_Billing_Stripe::id( $event['id'] ?? '', 'evt' );

			if ( ! in_array( $event['type'] ?? '', VWS_Billing_Stripe::EVENTS, true ) ) {

				return new WP_REST_Response( array( 'accepted' => false ), 200 );
			}

			$object = VWS_Billing_Stripe::id( $event['data']['object']['id'] ?? '' );

			$scope = VWS_Billing_Stripe::scope( $mode );

			if ( ! VWS_Billing_Store::get( 'events', $scope, $id ) ) {

				try {

					VWS_Billing_Store::put(
						'events',
						$scope,
						$id,
						'pending',
						array(
							'type'     => $event['type'],
							'object'   => $object,
							'attempts' => 0,
							'next'     => time(),
						),
						0
					);

				} catch ( Throwable $e ) {

					if ( ! VWS_Billing_Store::get( 'events', $scope, $id ) ) {

									throw $e;
					}
				}
			}

			self::schedule( $mode );

			return new WP_REST_Response( array( 'accepted' => true ), 200 );

		} catch ( Throwable $e ) {

			return new WP_Error( 'vws_webhook_rejected', __( 'Webhook could not be accepted.', 'live-support-tickets' ), array( 'status' => 400 ) );
		}
	}

	/**
	 * Schedule.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function schedule( $mode ) {

		if ( ! wp_next_scheduled( 'vws_billing_worker', array( $mode ) ) ) {

			wp_schedule_single_event( time() + 60, 'vws_billing_worker', array( $mode ) );
		}
	}

	/**
	 * Refresh current provider snapshots and retry bounded failed work.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function worker( $mode ) {

		try {

			VWS_Billing_Store::lock(
				function () use ( $mode ) {

					$scope = VWS_Billing_Stripe::scope( $mode );
					foreach ( VWS_Billing_Store::rows( 'events', $scope, 'pending', 20 ) as $row ) {

						$data = $row['data'];
						if ( ( $data['next'] ?? 0 ) > time() ) {

								continue;}

						try {

							if ( str_starts_with( $data['type'], 'invoice.' ) ) {

								$kind   = 'invoices';
								$object = VWS_Billing_Stripe::invoice( $mode, $data['object'] );
							} elseif ( str_starts_with( $data['type'], 'customer.subscription.' ) ) {

									$kind = 'subscriptions';
								$object   = VWS_Billing_Stripe::request( $mode, '/subscriptions/' . $data['object'] );} elseif ( str_starts_with( $data['type'], 'charge.dispute.' ) ) {

									$dispute = VWS_Billing_Stripe::request( $mode, '/disputes/' . $data['object'] );
								$kind        = 'charges';
								$object      = VWS_Billing_Stripe::request( $mode, '/charges/' . VWS_Billing_Stripe::id( $dispute['charge'], 'ch' ) );
								} else {

									$kind   = 'charges';
									$object = VWS_Billing_Stripe::request( $mode, '/charges/' . $data['object'] );}

								VWS_Billing_Stripe::snapshot( $mode, $kind, $object );
								VWS_Billing_Store::put( 'events', $scope, $row['object_key'], 'processed', $data, (int) $row['revision'] );
						} catch ( Throwable $e ) {

							$data['attempts']++;
							$data['next'] = time() + min( 3600, 60 * 2 ** min( 6, $data['attempts'] ) );
							VWS_Billing_Store::put( 'events', $scope, $row['object_key'], $data['attempts'] >= 8 ? 'failed' : 'pending', $data, (int) $row['revision'] );}

						break;
					}

					VWS_Billing_Refresh::step( $mode );
					$sync = VWS_Billing_Store::get( 'jobs', $scope, 'sync' );
					if ( $sync && 'running' === $sync['state'] ) {

								self::sync_step( $mode );}

					if ( VWS_Billing_Store::rows( 'events', $scope, 'pending', 1 ) || ( $sync && 'running' === $sync['state'] ) || VWS_Billing_Refresh::running( $mode ) ) {

						self::schedule( $mode );}
				}
			);
		} catch ( Throwable $e ) {

			/* Only native administrators see local health; never log provider payloads or credentials. */
			return; }
	}

	/**
	 * Sync start.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function sync_start( $mode ) {

		self::guard();

		$scope = VWS_Billing_Stripe::scope( $mode );

		VWS_Billing_Store::put(
			'jobs',
			$scope,
			'sync',
			'running',
			array(
				'started'   => time(),
				'resources' => self::SYNC_RESOURCES,
				'resource'  => 0,
				'cursor'    => '',
				'counts'    => array(),
			)
		);

		self::schedule( $mode );
	}

	/**
	 * Sync step.
	 *
	 * @param mixed $mode Mode.
	 * @return mixed
	 * @throws Throwable On an interrupted provider or persistence operation.
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function sync_step( $mode ) {

		$scope = VWS_Billing_Stripe::scope( $mode );

		$job = VWS_Billing_Store::get( 'jobs', $scope, 'sync' );

		if ( ! $job || 'running' !== $job['state'] ) {

			return;
		}

		$data = $job['data'];

		// Existing in-progress syncs retain their original stage order and cursor meaning.
		$kinds = ( $data['resources'] ?? null ) === self::SYNC_RESOURCES ? self::SYNC_RESOURCES : array( 'prices', 'subscriptions', 'invoices', 'charges' );

		$kind = $kinds[ $data['resource'] ];

		try {
			if ( 'review' === $kind ) {
				$page                     = VWS_Billing_Review::index_page( $scope, $data['cursor'] );
				$data['counts']['review'] = ( $data['counts']['review'] ?? 0 ) + $page['count'];
				$data['cursor']           = $page['cursor'];
				if ( ! $page['has_more'] ) {
					++$data['resource'];
					$data['completed'] = time();
				}
				VWS_Billing_Store::put( 'jobs', $scope, 'sync', $page['has_more'] ? 'running' : 'complete', $data, (int) $job['revision'] );
				if ( $page['has_more'] ) {
					self::schedule( $mode );
				}
				return;
			}

			$query = array( 'limit' => 100 );

			if ( 'subscriptions' === $kind ) {

				$query['status'] = 'all';

			}
			if ( $data['cursor'] ) {

				$query['starting_after'] = $data['cursor'];
			}

			$page = VWS_Billing_Stripe::request( $mode, '/' . $kind, $query );

			if ( ! is_array( $page['data'] ?? null ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Invalid Stripe list.', 'live-support-tickets' ) );
			}

			foreach ( $page['data'] as $object ) {

				VWS_Billing_Stripe::snapshot( $mode, $kind, $object );
			}

			$data['counts'][ $kind ] = ( $data['counts'][ $kind ] ?? 0 ) + count( $page['data'] );

			if ( ! empty( $page['has_more'] ) ) {

				if ( ! $page['data'] ) {

							throw new VWS_Billing_Error( esc_html__( 'Incomplete Stripe page.', 'live-support-tickets' ) );

				}
				$data['cursor'] = VWS_Billing_Stripe::id( end( $page['data'] )['id'] );

			} else {

				++$data['resource'];

					$data['cursor'] = '';
			}

			if ( count( $kinds ) === $data['resource'] ) {

				$data['completed'] = time();

				$state = 'complete';

			} else {

				$state = 'running';

				self::schedule( $mode );
			}

			VWS_Billing_Store::put( 'jobs', $scope, 'sync', $state, $data, (int) $job['revision'] );

		} catch ( Throwable $e ) {

			$data['error'] = 'stripe_sync_failed';

			VWS_Billing_Store::put( 'jobs', $scope, 'sync', 'failed', $data, (int) $job['revision'] );

			throw $e;
		}
	}

	/**
	 * Db.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function db() {

		$o = VWliveSupport::getOptions();

		if ( empty( $o['accounts_db'] ) || empty( $o['accounts_host'] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Configure the CRM accounts database first.', 'live-support-tickets' ) );
		}

		try {

			// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_init -- Separate Node-managed CRM database; fixed prepared queries and transaction required.
			$db = mysqli_init();

			$db->options( MYSQLI_OPT_CONNECT_TIMEOUT, 5 );

			$db->real_connect( $o['accounts_host'], $o['accounts_user'], $o['accounts_pass'], $o['accounts_db'], (int) ( $o['accounts_port'] ?? 3306 ) );

			$db->set_charset( 'utf8mb4' );

			if ( $db->connect_errno ) {

				throw new VWS_Billing_Error();

			}
			return $db;

		} catch ( Throwable $e ) {

			throw new VWS_Billing_Error( esc_html__( 'The CRM accounts database is unavailable.', 'live-support-tickets' ) );
		}
	}

	/**
	 * Query.
	 *
	 * @param mixed $db Db.
	 * @param mixed $sql Sql.
	 * @param mixed $types Types.
	 * @param mixed $values Values.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function query( $db, $sql, $types = '', $values = array() ) {

		$stmt = $db->prepare( $sql );

		if ( ! $stmt ) {

			throw new VWS_Billing_Error( esc_html__( 'CRM database operation failed.', 'live-support-tickets' ) );
		}

		try {

			if ( $types ) {

				$stmt->bind_param( $types, ...$values );

			}
			if ( ! $stmt->execute() ) {

				throw new VWS_Billing_Error( esc_html__( 'CRM database operation failed.', 'live-support-tickets' ) );

			}
			$r = $stmt->get_result();

			return $r ? $r->fetch_all( MYSQLI_ASSOC ) : array();

		} finally {

			$stmt->close();
		}
	}

	/**
	 * Catalog.
	 *
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function catalog() {

		$db = self::db();

		try {

			return array(
				'accounts'          => self::query( $db, 'SELECT id,name,contactId,organizationId,planId FROM accounts ORDER BY id DESC LIMIT 1000' ),
				'plans'             => self::query( $db, 'SELECT id,name,properties FROM plans ORDER BY name LIMIT 1000' ),
				'organizationPlans' => self::query( $db, 'SELECT id,name,properties FROM organizationPlans ORDER BY name LIMIT 1000' ),
			);

		} finally {

			$db->close();
		}
	}

	/**
	 * Read names only for target plans on one displayed mapping page.
	 *
	 * @param int[] $plans Account plan IDs.
	 * @param int[] $organizations Organization plan IDs.
	 * @return array Names keyed by mapping target type and exact CRM ID.
	 * @throws VWS_Billing_Error When too many targets are requested or the database is unavailable.
	 */
	public static function plan_names( $plans, $organizations ) {
		$ids = array(
			'plan'     => array_values( array_unique( array_filter( array_map( 'intval', $plans ), static fn( $id ) => $id > 0 ) ) ),
			'org_plan' => array_values( array_unique( array_filter( array_map( 'intval', $organizations ), static fn( $id ) => $id > 0 ) ) ),
		);
		if ( count( $ids['plan'] ) + count( $ids['org_plan'] ) > 20 ) {
			throw new VWS_Billing_Error( esc_html__( 'Too many plans for a mapping page.', 'live-support-tickets' ) );
		}
		$out = array(
			'plan'     => array(),
			'org_plan' => array(),
		);
		if ( ! $ids['plan'] && ! $ids['org_plan'] ) {
			return $out;
		}
		$db = self::db();
		try {
			foreach ( array(
				'plan'     => 'plans',
				'org_plan' => 'organizationPlans',
			) as $key => $table ) {
				if ( ! $ids[ $key ] ) {
					continue;
				}
				$placeholders = implode( ',', array_fill( 0, count( $ids[ $key ] ), '?' ) );
				$rows         = self::query( $db, "SELECT id,name FROM $table WHERE id IN ($placeholders)", str_repeat( 'i', count( $ids[ $key ] ) ), $ids[ $key ] );
				$out[ $key ]  = array_column( $rows, 'name', 'id' );
			}
			return $out;
		} finally {
			$db->close();
		}
	}

	/** Find bounded current CRM plan-name matches for mapping search. */
	public static function matching_plan_ids( $search ) {
		$db = self::db();
		try {
			$out = array();
			foreach ( array( 'plan' => 'plans', 'org_plan' => 'organizationPlans' ) as $key => $table ) {
				$like = '%' . addcslashes( $search, '%_\\' ) . '%';
				$rows = self::query( $db, "SELECT id FROM $table WHERE name LIKE ? ORDER BY id LIMIT 501", 's', array( $like ) );
				if ( count( $rows ) > 500 ) {
					throw new VWS_Billing_Error( esc_html__( 'Too many CRM plan names match. Use a more specific search.', 'live-support-tickets' ) );
				}
				$out[ $key ] = array_map( 'intval', array_column( $rows, 'id' ) );
			}
			return $out;
		} finally {
			$db->close();
		}
	}

	/**
	 * Count all CRM accounts for the bounded set of displayed contacts, without catalog truncation.
	 *
	 * @param int[] $contact_ids Displayed contact IDs.
	 * @return array Counts keyed by contact ID; an empty result means zero accounts.
	 * @throws VWS_Billing_Error When the CRM database cannot be read.
	 */
	public static function account_counts( $contact_ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $contact_ids ) ) ) );
		if ( count( $ids ) > 500 ) {
			throw new VWS_Billing_Error( esc_html__( 'Too many contacts for an account count.', 'live-support-tickets' ) );
		}
		if ( ! $ids ) {
			return array();
		}
		$db = self::db();
		try {
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '?' ) );
			$rows         = self::query( $db, "SELECT contactId,COUNT(*) AS total FROM accounts WHERE contactId IN ($placeholders) GROUP BY contactId", str_repeat( 'i', count( $ids ) ), $ids );
			return array_map( 'intval', array_column( $rows, 'total', 'contactId' ) );
		} finally {
			$db->close();
		}
	}

	/**
	 * Contacts.
	 *
	 * @param mixed $email Email.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function contacts( $email = '' ) {

		global $wpdb;

		$table = $wpdb->prefix . 'vws_contacts';

		return $email ? $wpdb->get_results( $wpdb->prepare( "SELECT id,name,contact,confirmed,organizationId FROM %i WHERE type='email' AND LOWER(contact)=LOWER(%s) ORDER BY id LIMIT 50", $table, $email ), ARRAY_A ) : array();
	}

	/**
	 * Contact.
	 *
	 * @param mixed $id Id.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function contact( $id ) {

		global $wpdb;

		return $wpdb->get_row( $wpdb->prepare( 'SELECT id,name,contact,confirmed,organizationId FROM %i WHERE id=%d AND type=%s', $wpdb->prefix . 'vws_contacts', $id, 'email' ), ARRAY_A );
	}

	/**
	 * Mapping.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $price Price.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function mapping( $mode, $price ) {

		return VWS_Billing_Store::get( 'mappings', VWS_Billing_Stripe::scope( $mode ), VWS_Billing_Stripe::id( $price, 'price' ) );
	}

	/**
	 * Save mapping.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $input Input.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function save_mapping( $mode, $input ) {

		self::guard();

		$price = VWS_Billing_Stripe::request( $mode, '/prices/' . VWS_Billing_Stripe::id( self::text( $input, 'price' ), 'price' ) );

		$type = self::text( $input, 'template' );

		if ( ! in_array( $type, array( 'live_streaming', 'video_streaming', 'promptaur_pro' ), true ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Invalid delivery template.', 'live-support-tickets' ) );
		}

		$plan = self::num( $input, 'plan' );

		$org = self::num( $input, 'org_plan' );

		$db = self::db();

		try {

			if ( $plan && ! self::query( $db, 'SELECT id FROM plans WHERE id=?', 'i', array( $plan ) ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Account plan not found.', 'live-support-tickets' ) );

			}
			if ( $org && ! self::query( $db, 'SELECT id FROM organizationPlans WHERE id=?', 'i', array( $org ) ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Organization plan not found.', 'live-support-tickets' ) );

			}
		} finally {

			$db->close();
		}

		if ( ! $plan && ! $org ) {

			throw new VWS_Billing_Error( esc_html__( 'Choose an account or organization plan.', 'live-support-tickets' ) );
		}

		$data = array(
			'price'    => $price['id'],
			'product'  => VWS_Billing_Stripe::id( $price['product'], 'prod' ),
			'currency' => $price['currency'],
			'plan'     => $plan,
			'org_plan' => $org,
			'template' => $type,
			'cpanel'   => ! empty( $input['cpanel'] ),
		);

		$scope = VWS_Billing_Stripe::scope( $mode );

		VWS_Billing_Store::put( 'mappings', $scope, $price['id'], 'mapped', $data, self::num( $input, 'revision' ) );

		VWS_Billing_Store::audit( $scope, 'mapping_saved', array( 'price' => $price['id'] ) );
	}

	/**
	 * Delivery.
	 *
	 * @param mixed $template Template.
	 * @param mixed $vars Vars.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function delivery( $template, $vars ) {

		$templates = array(
			'live_streaming'  => __( 'Hello {customer_name}, your live streaming service for {account_name} is ready for setup. Account plan: {plan_name}. Organization plan: {organization_plan}. Sign in to your Support CRM account to review connection information. Hosting and cPanel setup, if included, will be confirmed separately.', 'live-support-tickets' ),
			'video_streaming' => __( 'Hello {customer_name}, your video streaming service for {account_name} has been provisioned. Account plan: {plan_name}. Organization plan: {organization_plan}. Sign in to your Support CRM account for access. Site installation and content migration, if included, will be confirmed separately.', 'live-support-tickets' ),
			'promptaur_pro'   => __( 'Hello {customer_name}, your Promptaur service for {account_name} has been provisioned. Account plan: {plan_name}. Organization plan: {organization_plan}. Sign in to your Support CRM account to review your available downloads and setup instructions.', 'live-support-tickets' ),
		);

		if ( ! isset( $templates[ $template ] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Delivery template not found.', 'live-support-tickets' ) );
		}

		$replace = array();

		foreach ( array( 'customer_name', 'account_name', 'plan_name', 'organization_plan' ) as $key ) {

			$replace[ '{' . $key . '}' ] = sanitize_text_field( $vars[ $key ] ?? '' );
		}

		$custom = get_option( 'vws_billing_templates', array() );

		if ( ! empty( $custom[ $template ] ) && is_string( $custom[ $template ] ) ) {

			$templates[ $template ] = $custom[ $template ];
		}

		return strtr( $templates[ $template ], $replace );
	}

	/**
	 * Account fingerprint.
	 *
	 * @param mixed $a A.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	private static function account_fingerprint( $a ) {

		return hash( 'sha256', wp_json_encode( $a ) );
	}

	/**
	 * Build an expiring, actor-bound preview after ownership and payment checks.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $input Input.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function preview( $mode, $input ) {

		self::guard();

		$cfg = VWS_Billing_Stripe::config( $mode );

		if ( empty( $cfg['allow_changes'] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Enable reviewed CRM changes for this mode first.', 'live-support-tickets' ) );
		}

		$scope = VWS_Billing_Stripe::scope( $mode );

		$action = self::text( $input, 'action' );

		if ( ! in_array( $action, array( 'provision', 'suspend', 'plan' ), true ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Invalid billing action.', 'live-support-tickets' ) );
		}

		$contact = self::contact( self::num( $input, 'contact' ) );

		if ( ! $contact || empty( $input['identity_reviewed'] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Choose a contact and review the buyer association.', 'live-support-tickets' ) );
		}

		$account_id = self::num( $input, 'account' );

		$db = self::db();
		try {

				$account = $account_id ? ( self::query( $db, 'SELECT id,name,contactId,organizationId,planId,properties,meta FROM accounts WHERE id=?', 'i', array( $account_id ) )[0] ?? null ) : null;

			if ( $account_id && ( ! $account || (int) $account['contactId'] !== (int) $contact['id'] ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Account does not belong to the selected contact.', 'live-support-tickets' ) );
			}

				$org_id = (int) $contact['organizationId'];

			if ( $account && ! empty( $account['organizationId'] ) && (int) $account['organizationId'] !== $org_id ) {

				throw new VWS_Billing_Error( esc_html__( 'Account organization does not match the contact.', 'live-support-tickets' ) );
			}

				$org = $org_id ? ( self::query( $db, 'SELECT id,name,organizationPlanId,properties,meta FROM organizations WHERE id=?', 'i', array( $org_id ) )[0] ?? null ) : null;

			if ( $org_id && ! $org ) {

				throw new VWS_Billing_Error( esc_html__( 'Organization not found.', 'live-support-tickets' ) );
			}

				$plan = 0;

			$org_plan = 0;

			$message = '';

			$map = null;

			$invoice = null;

			$line = null;

			$evidence = array();

			if ( 'provision' === $action ) {

				$invoice = VWS_Billing_Stripe::invoice( $mode, self::text( $input, 'invoice' ) );

				VWS_Billing_Stripe::paid_evidence( $mode, $invoice );

				foreach ( $invoice['lines']['data'] as $candidate ) {

					if ( self::text( $input, 'line' ) === $candidate['id'] ) {

						$line = VWS_Billing_Stripe::line( $candidate );

							break;
					}
				}

				if ( ! $line || $line['proration'] || 1 !== $line['quantity'] || $line['amount'] <= 0 || ! in_array( $invoice['billing_reason'] ?? '', array( 'subscription_create', 'manual' ), true ) ) {

					throw new VWS_Billing_Error( esc_html__( 'This line needs manual review: only initial or one-time single-unit purchases are provisioned here.', 'live-support-tickets' ) );
				}

				if ( $line['subscription'] && (int) ( $line['period']['end'] ?? 0 ) < time() ) {

					throw new VWS_Billing_Error( esc_html__( 'This initial purchase period has expired. Review its renewal evidence.', 'live-support-tickets' ) );
				}

				if ( $line['subscription'] ) {

					$sub = VWS_Billing_Stripe::request( $mode, '/subscriptions/' . VWS_Billing_Stripe::id( $line['subscription'], 'sub' ) );

					if ( 'active' !== ( $sub['status'] ?? '' ) || VWS_Billing_Stripe::id( $sub['customer'], 'cus' ) !== VWS_Billing_Stripe::id( $invoice['customer'], 'cus' ) ) {

						throw new VWS_Billing_Error( esc_html__( 'The subscription is not active for this buyer.', 'live-support-tickets' ) );
					}
				}

				$map = self::mapping( $mode, $line['price'] );

				if ( ! $map || $map['data']['product'] !== $line['product'] || $map['data']['currency'] !== $invoice['currency'] ) {

					throw new VWS_Billing_Error( esc_html__( 'Map this product and price before provisioning.', 'live-support-tickets' ) );
				}

				$done = VWS_Billing_Store::get( 'grants', $scope, $invoice['id'] . ':' . $line['id'] );

				if ( $done ) {

					throw new VWS_Billing_Error( esc_html__( 'This order line has already been provisioned or reserved. Review its job.', 'live-support-tickets' ) );
				}

				$link = VWS_Billing_Store::get( 'links', $scope, VWS_Billing_Stripe::id( $invoice['customer'], 'cus' ) );

				if ( $link && (int) $link['data']['contact'] !== (int) $contact['id'] ) {

					throw new VWS_Billing_Error( esc_html__( 'This Stripe customer is linked to another contact. Resolve the link first.', 'live-support-tickets' ) );
				}

				if ( $line['subscription'] ) {

					self::subscription_line( $sub, $line );
				}

				$plan = ! empty( $map['data']['plan'] ) ? (int) $map['data']['plan'] : (int) ( $account['planId'] ?? 0 );

				$org_plan = (int) $map['data']['org_plan'];

			} else {

				if ( ! $account ) {

					throw new VWS_Billing_Error( esc_html__( 'Choose the associated CRM account.', 'live-support-tickets' ) );

				}
				$evidence = self::evidence( $mode, (int) $contact['id'], (int) $account['id'] );

				$plan = 'plan' === $action ? self::num( $input, 'plan' ) : (int) $account['planId'];

			}

			if ( 'provision' === $action ) {

				$evidence = self::evidence( $mode, (int) $contact['id'], $account_id );

			}

			$p = $plan ? ( self::query( $db, 'SELECT id,name,properties FROM plans WHERE id=?', 'i', array( $plan ) )[0] ?? null ) : null;

			$op = $org_plan ? ( self::query( $db, 'SELECT id,name,properties FROM organizationPlans WHERE id=?', 'i', array( $org_plan ) )[0] ?? null ) : null;

			if ( ( $plan && ! $p ) || ( $org_plan && ! $op ) ) {

				throw new VWS_Billing_Error( esc_html__( 'The mapped plan no longer exists.', 'live-support-tickets' ) );
			}

			$name = $account ? $account['name'] : self::text( $input, 'name', 100 );

			if ( ! preg_match( '/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,99}\z/', $name ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Use a simple account name or domain.', 'live-support-tickets' ) );
			}

			if ( ! $account && self::query( $db, 'SELECT id FROM accounts WHERE name=? LIMIT 1', 's', array( $name ) ) ) {

				throw new VWS_Billing_Error( esc_html__( 'That account name already exists. Select the correct owned account.', 'live-support-tickets' ) );
			}

			$impact = $org ? self::query( $db, 'SELECT id,name,contactId FROM accounts WHERE organizationId=? ORDER BY id LIMIT 1001', 'i', array( $org_id ) ) : array();

			if ( count( $impact ) > 1000 ) {

				throw new VWS_Billing_Error( esc_html__( 'Organization is too large for this review.', 'live-support-tickets' ) );
			}

			if ( $map ) {

				$message = self::delivery(
					$map['data']['template'],
					array(
						'customer_name'     => $contact['name'],
						'account_name'      => $name,
						'plan_name'         => $p['name'] ?? __( 'Unchanged', 'live-support-tickets' ),
						'organization_plan' => $op['name'] ?? __( 'Unchanged', 'live-support-tickets' ),
					)
				);
			}

			global $wpdb;
			$impact_contacts = $org_id ? $wpdb->get_results( $wpdb->prepare( 'SELECT id,name FROM %i WHERE organizationId=%d ORDER BY id LIMIT 1001', $wpdb->prefix . 'vws_contacts', $org_id ), ARRAY_A ) : array();
			if ( count( $impact_contacts ) > 1000 ) {
				throw new VWS_Billing_Error( esc_html__( 'Organization is too large for this review.', 'live-support-tickets' ) ); }
			$plan_review = array();
			foreach ( array(
				'account'      => $p,
				'organization' => $op,
			) as $kind => $selected ) {
				if ( ! $selected ) {
					continue; }
				$props                = json_decode( $selected['properties'], true );
				$plan_review[ $kind ] = array(
					'name'          => $selected['name'],
					'property_keys' => is_array( $props ) ? array_keys( $props ) : array(),
					'allowances'    => is_array( $props ) ? array_filter( $props, static fn( $v ) => is_int( $v ) || is_bool( $v ) || is_float( $v ) ) : array(),
				);
			}
			$data = array(
				'impact_contacts'  => $impact_contacts,
				'plan_review'      => $plan_review,
				'mode'             => $mode,
				'action'           => $action,
				'actor'            => get_current_user_id(),
				'expires'          => time() + 900,
				'epoch'            => $cfg['epoch'],
				'contact'          => $contact,
				'account'          => $account_id,
				'name'             => $name,
				'account_hash'     => self::account_fingerprint( $account ),
				'org_hash'         => self::account_fingerprint( $org ),
				'plan'             => $plan,
				'org_plan'         => $org_plan,
				'plans_hash'       => self::account_fingerprint( array( $p, $op ) ),
				'before_plan'      => (int) ( $account['planId'] ?? 0 ),
				'before_org_plan'  => (int) ( $org['organizationPlanId'] ?? 0 ),
				'impact'           => $impact,
				'message'          => $message,
				'mapping_revision' => $map ? (int) $map['revision'] : 0,
				'invoice'          => $invoice ? $invoice['id'] : '',
				'line'             => $line ? $line : array(),
				'customer'         => $invoice ? VWS_Billing_Stripe::id( $invoice['customer'], 'cus' ) : '',
				'reason'           => self::text( $input, 'reason', 500 ),
				'cpanel'           => $map ? ! empty( $map['data']['cpanel'] ) : ! empty( $input['cpanel'] ),
				'evidence'         => $evidence,
			);

			if ( '' === $data['reason'] ) {

				throw new VWS_Billing_Error( esc_html__( 'A reason is required.', 'live-support-tickets' ) );
			}

			$key = wp_generate_uuid4();

			VWS_Billing_Store::put( 'jobs', $scope, $key, 'prepared', $data, 0 );

			return $key;

		} finally {

			$db->close();
		}
	}

	/**
	 * Subscription line.
	 *
	 * @param mixed $sub Sub.
	 * @param mixed $line Line.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function subscription_line( $sub, $line ) {

		if ( ! empty( $sub['items']['has_more'] ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Subscription items require manual review.', 'live-support-tickets' ) );
		}

		foreach ( $sub['items']['data'] ?? array() as $item ) {

			if ( ( $item['price']['id'] ?? '' ) === $line['price'] && (int) ( $item['quantity'] ?? 1 ) === 1 && (int) ( $line['period']['end'] ?? 0 ) >= time() ) {

				return;
			}
		}

		throw new VWS_Billing_Error( esc_html__( 'The current subscription no longer contains this purchased price.', 'live-support-tickets' ) );
	}

	/**
	 * Fetch current payment, subscription, refund and overlapping grant summaries.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $contact Contact.
	 * @param mixed $account Account.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function evidence( $mode, $contact, $account ) {

		$scope = VWS_Billing_Stripe::scope( $mode );

		$out = array(
			'invoices'      => array(),
			'subscriptions' => array(),
			'charges'       => array(),
			'grants'        => array(),
		);

		foreach ( VWS_Billing_Store::rows( 'links', $scope, 'confirmed', 1000 ) as $link ) {

			if ( (int) ( $link['data']['contact'] ?? 0 ) !== $contact ) {

				continue;
			}

			$list = VWS_Billing_Stripe::request(
				$mode,
				'/invoices',
				array(
					'customer' => $link['object_key'],
					'limit'    => 100,
				)
			);

			if ( ! is_array( $list['data'] ?? null ) ) {

				throw new VWS_Billing_Error( esc_html__( 'Payment evidence is unavailable.', 'live-support-tickets' ) );
			}

			$out['more'] = ! empty( $out['more'] ) || ! empty( $list['has_more'] );

			foreach ( array( 'subscriptions', 'charges' ) as $resource ) {

				$q = array(
					'customer' => $link['object_key'],
					'limit'    => 100,
				);

				if ( 'subscriptions' === $resource ) {
					$q['status'] = 'all';
				}

				$current = VWS_Billing_Stripe::request( $mode, '/' . $resource, $q );

				if ( ! is_array( $current['data'] ?? null ) ) {
					throw new VWS_Billing_Error( esc_html__( 'Payment evidence is unavailable.', 'live-support-tickets' ) );
				}

				$out['more'] = ! empty( $out['more'] ) || ! empty( $current['has_more'] );

				foreach ( $current['data'] as $v ) {

					$out[ $resource ][] = array_intersect_key( $v, array_flip( array( 'id', 'status', 'cancel_at_period_end', 'cancel_at', 'ended_at', 'amount', 'amount_refunded', 'refunded', 'disputed', 'paid' ) ) );

				}
			}

			foreach ( $list['data'] as $i ) {

				$out['invoices'][] = array_intersect_key( $i, array_flip( array( 'id', 'status', 'amount_paid', 'amount_remaining', 'due_date', 'next_payment_attempt' ) ) );
			}
		}

		foreach ( VWS_Billing_Store::rows( 'grants', $scope, '', 1000 ) as $g ) {

			if ( (int) ( $g['data']['account'] ?? 0 ) === $account ) {

				$out['grants'][] = array(
					'key'   => $g['object_key'],
					'state' => $g['state'],
					'data'  => $g['data'],
				);
			}
		}

		return $out;
	}

	/**
	 * Patch top-level JSON keys while preserving unknown serialized values losslessly.
	 *
	 * @param mixed $raw Raw.
	 * @param mixed $patch Patch.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function patch_json( $raw, $patch ) {
		$raw = (string) $raw;

		if ( '' === trim( $raw ) || '[]' === trim( $raw ) ) {

			$raw = '{}';
		}

		$decoded = json_decode( $raw );

		if ( ! is_object( $decoded ) || JSON_ERROR_NONE !== json_last_error() ) {

			throw new VWS_Billing_Error( esc_html__( 'Existing JSON needs native review.', 'live-support-tickets' ) );
		}

		preg_match_all( '/"(?:[^"\\\\]|\\\\.)*"|[{}\[\],:]|[^\s{}\[\],:]+/s', $raw, $matches, PREG_OFFSET_CAPTURE );

		$tokens = $matches[0];

		$entries = array();

		$seen = array();

		$i = 1;

		while ( isset( $tokens[ $i ] ) && '}' !== $tokens[ $i ][0] ) {

			$key = json_decode( $tokens[ $i ][0] );

			if ( ! is_string( $key ) || isset( $seen[ $key ] ) || ( $tokens[ $i + 1 ][0] ?? '' ) !== ':' ) {

				throw new VWS_Billing_Error( esc_html__( 'Duplicate or malformed JSON properties require review.', 'live-support-tickets' ) );

			}
			$seen[ $key ] = true;

			$i += 2;

			$start = $tokens[ $i ][1];

			$depth = 0;

			while ( isset( $tokens[ $i ] ) ) {

				$v = $tokens[ $i ][0];

				if ( ( ',' === $v || '}' === $v ) && 0 === $depth ) {

							break;

				}
				if ( '{' === $v || '[' === $v ) {

							++$depth;

				}
				if ( '}' === $v || ']' === $v ) {

						--$depth;

				}
				++$i;
			}

			$end = $tokens[ $i ][1];

			$entries[ $key ] = trim( substr( $raw, $start, $end - $start ) );

			if ( ( $tokens[ $i ][0] ?? '' ) === ',' ) {

				++$i;
			}
		}

		foreach ( $patch as $k => $v ) {

			$entries[ $k ] = wp_json_encode( $v, JSON_UNESCAPED_SLASHES );

		}
		$out = array();

		foreach ( $entries as $k => $v ) {

			$out[] = wp_json_encode( $k ) . ':' . $v;

		}
		return '{' . implode( ',', $out ) . '}';
	}

	/**
	 * Apply exactly the reviewed changes with external transaction and durable receipts.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $key Key.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function execute( $mode, $key ) {

		self::guard();
		return VWS_Billing_Store::lock(
			function () use ( $mode, $key ) {

				$scope = VWS_Billing_Stripe::scope( $mode );
				$job   = VWS_Billing_Store::get( 'jobs', $scope, $key );
				$cfg   = VWS_Billing_Stripe::config( $mode );
				if ( ! $job || 'prepared' !== $job['state'] ) {

					throw new VWS_Billing_Error( esc_html__( 'This action was used or needs recovery review.', 'live-support-tickets' ) );
				}
				$d = $job['data'];
				if ( get_current_user_id() !== $d['actor'] || $d['expires'] < time() || ( $cfg['epoch'] ?? '' ) !== $d['epoch'] || empty( $cfg['allow_changes'] ) ) {

					throw new VWS_Billing_Error( esc_html__( 'This preview expired or the connection changed. Review again.', 'live-support-tickets' ) );}

				if ( self::contact( (int) $d['contact']['id'] ) !== $d['contact'] ) {

					throw new VWS_Billing_Error( esc_html__( 'The contact changed. Review again.', 'live-support-tickets' ) );}

				if ( $d['invoice'] ) {

					$invoice = VWS_Billing_Stripe::invoice( $mode, $d['invoice'] );
					VWS_Billing_Stripe::paid_evidence( $mode, $invoice );
					$current = null;
					foreach ( $invoice['lines']['data'] as $l ) {

						if ( $l['id'] === $d['line']['id'] ) {

								$current = VWS_Billing_Stripe::line( $l );}
					}

					$mapping = self::mapping( $mode, $d['line']['price'] );
					if ( $current !== $d['line'] || ! $mapping || (int) $mapping['revision'] !== $d['mapping_revision'] || VWS_Billing_Stripe::id( $invoice['customer'], 'cus' ) !== $d['customer'] ) {

						throw new VWS_Billing_Error( esc_html__( 'The order or mapping changed. Review again.', 'live-support-tickets' ) );}

					if ( $current['subscription'] ) {

						$sub = VWS_Billing_Stripe::request( $mode, '/subscriptions/' . VWS_Billing_Stripe::id( $current['subscription'], 'sub' ) );
						if ( 'active' !== ( $sub['status'] ?? '' ) ) {

							throw new VWS_Billing_Error( esc_html__( 'The subscription changed. Review again.', 'live-support-tickets' ) );
						}
						self::subscription_line( $sub, $current );}

					$existing = VWS_Billing_Store::get( 'links', $scope, $d['customer'] );
					if ( $existing && (int) $existing['data']['contact'] !== (int) $d['contact']['id'] ) {

						throw new VWS_Billing_Error( esc_html__( 'The buyer link changed. Review again.', 'live-support-tickets' ) );}
				}

				if ( self::evidence( $mode, (int) $d['contact']['id'], (int) $d['account'] ) !== $d['evidence'] ) {

					throw new VWS_Billing_Error( esc_html__( 'Payment evidence or other grants changed. Review again.', 'live-support-tickets' ) );}

				global $wpdb;
				$members = ! empty( $d['contact']['organizationId'] ) ? $wpdb->get_results( $wpdb->prepare( 'SELECT id,name FROM %i WHERE organizationId=%d ORDER BY id LIMIT 1001', $wpdb->prefix . 'vws_contacts', $d['contact']['organizationId'] ), ARRAY_A ) : array();
				if ( $members !== $d['impact_contacts'] ) {
					throw new VWS_Billing_Error( esc_html__( 'Organization members changed. Review again.', 'live-support-tickets' ) ); }
				$db         = self::db();
				$committed  = false;
				$vws_before = VWS_Service_Notifications::account_snapshot( $db, (int) ( $d['account'] ?? 0 ) );
				try {

					$engines = self::query( $db, "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('accounts','organizations')" );
					if ( count( $engines ) !== 2 || array_filter( $engines, static fn( $r ) => 'INNODB' !== strtoupper( $r['ENGINE'] ) ) ) {
						throw new VWS_Billing_Error( esc_html__( 'Transactional InnoDB accounts and organizations tables are required.', 'live-support-tickets' ) ); }

					if ( ! $db->begin_transaction() ) {
						throw new VWS_Billing_Error( esc_html__( 'CRM transaction could not start.', 'live-support-tickets' ) ); }

					$a      = $d['account'] ? ( self::query( $db, 'SELECT id,name,contactId,organizationId,planId,properties,meta FROM accounts WHERE id=? FOR UPDATE', 'i', array( $d['account'] ) )[0] ?? null ) : null;
					$org_id = (int) $d['contact']['organizationId'];
					$org    = $org_id ? ( self::query( $db, 'SELECT id,name,organizationPlanId,properties,meta FROM organizations WHERE id=? FOR UPDATE', 'i', array( $org_id ) )[0] ?? null ) : null;
					$p      = $d['plan'] ? ( self::query( $db, 'SELECT id,name,properties FROM plans WHERE id=? FOR UPDATE', 'i', array( $d['plan'] ) )[0] ?? null ) : null;
					$op     = $d['org_plan'] ? ( self::query( $db, 'SELECT id,name,properties FROM organizationPlans WHERE id=? FOR UPDATE', 'i', array( $d['org_plan'] ) )[0] ?? null ) : null;
					$impact = $org ? self::query( $db, 'SELECT id,name,contactId FROM accounts WHERE organizationId=? ORDER BY id LIMIT 1001 FOR UPDATE', 'i', array( $org_id ) ) : array();
					if ( self::account_fingerprint( $a ) !== $d['account_hash'] || self::account_fingerprint( $org ) !== $d['org_hash'] || self::account_fingerprint( array( $p, $op ) ) !== $d['plans_hash'] || $impact !== $d['impact'] ) {

						throw new VWS_Billing_Error( esc_html__( 'The account, organization or plans changed. Review again.', 'live-support-tickets' ) );}

					if ( ! $a && self::query( $db, 'SELECT id FROM accounts WHERE name=? FOR UPDATE', 's', array( $d['name'] ) ) ) {

						throw new VWS_Billing_Error( esc_html__( 'Account name is no longer available.', 'live-support-tickets' ) );}

					if ( $d['invoice'] ) {

						VWS_Billing_Store::put(
							'grants',
							$scope,
							$d['invoice'] . ':' . $d['line']['id'],
							'reserved',
							array(
								'job'     => $key,
								'contact' => (int) $d['contact']['id'],
								'account' => $d['account'],
								'invoice' => $d['invoice'],
								'line'    => $d['line'],
								'cpanel'  => $d['cpanel'],
							),
							0
						);}

					VWS_Billing_Store::put( 'jobs', $scope, $key, 'applying', $d, (int) $job['revision'] );
					if ( 'provision' === $d['action'] ) {

						if ( ! $org ) {

							self::query( $db, 'INSERT INTO organizations (name,organizationPlanId,properties,meta) VALUES (?,?,?,?)', 'siss', array( $d['contact']['name'], $d['org_plan'], '{}', wp_json_encode( array( 'vws_billing_job' => $key ) ) ) );
							$org_id = (int) $db->insert_id;
						} elseif ( $d['org_plan'] ) {

							self::query( $db, 'UPDATE organizations SET organizationPlanId=? WHERE id=?', 'ii', array( $d['org_plan'], $org_id ) );}

						if ( ! $a ) {

							$token = 'vws-' . $d['name'] . '-' . $d['contact']['id'] . '-' . bin2hex( random_bytes( 16 ) );
							self::query( $db, 'INSERT INTO accounts (name,token,planId,contactId,organizationId,properties,meta,created) VALUES (?,?,?,?,?,?,?,?)', 'ssiiissi', array( $d['name'], $token, $d['plan'], (int) $d['contact']['id'], $org_id, '{}', wp_json_encode( array( 'vws_billing_job' => $key ) ), time() ) );
							$d['result_account'] = (int) $db->insert_id;
						} else {

							$meta = self::patch_json( $a['meta'], array( 'vws_billing_job' => $key ) );
							self::query( $db, 'UPDATE accounts SET planId=?,organizationId=?,meta=? WHERE id=?', 'iisi', array( $d['plan'] ? $d['plan'] : $a['planId'], $org_id, $meta, $d['account'] ) );
							$d['result_account'] = $d['account'];
						}
					} elseif ( 'plan' === $d['action'] ) {

						self::query( $db, 'UPDATE accounts SET planId=? WHERE id=?', 'ii', array( $d['plan'], $d['account'] ) );
							$d['result_account'] = $d['account'];} else {

							$properties = json_decode( $a['properties'], true );
						$meta           = json_decode( (string) $a['meta'], true );
						if ( ! is_array( $properties ) || ( ! is_array( $meta ) && trim( (string) $a['meta'] ) !== '' ) ) {

							throw new VWS_Billing_Error( esc_html__( 'Account properties or metadata need native administrator review.', 'live-support-tickets' ) );}

						if ( ! empty( $properties['suspended'] ) || ! empty( $meta['suspended'] ) ) {

							throw new VWS_Billing_Error( esc_html__( 'This account is already suspended. Its existing reason is retained.', 'live-support-tickets' ) );}

							$properties = self::patch_json( $a['properties'], array( 'suspended' => true ) );
						$meta           = self::patch_json(
							$a['meta'],
							array(
								'vws_billing_suspension' => array(
									'job'    => $key,
									'actor'  => get_current_user_id(),
									'time'   => time(),
									'reason' => $d['reason'],
								),
							)
						);
												self::query( $db, 'UPDATE accounts SET properties=?,meta=? WHERE id=?', 'ssi', array( $properties, $meta, $d['account'] ) );
											$d['result_account'] = $d['account'];
							}

							if ( ! $db->commit() ) {

								throw new VWS_Billing_Error( esc_html__( 'CRM commit could not be confirmed.', 'live-support-tickets' ) );
							}
							$committed = true;
							VWS_Service_Notifications::emit_account( $db, (int) ( $d['result_account'] ?? 0 ), $vws_before );
							$d['result_org'] = $org_id;
							VWS_Billing_Store::put( 'jobs', $scope, $key, 'crm_applied', $d );
							self::finish( $mode, $key, $d );
							return $d;
				} catch ( Throwable $e ) {

					$db->rollback();
					$fresh = VWS_Billing_Store::get( 'jobs', $scope, $key );
					if ( $fresh && in_array( $fresh['state'], array( 'applying', 'crm_applied' ), true ) ) {

							VWS_Billing_Store::put( 'jobs', $scope, $key, $committed ? 'crm_applied' : 'needs_review', $d );}

					throw new VWS_Billing_Error( esc_html__( 'The action needs review. Check its job receipt before retrying; no customer data was deleted.', 'live-support-tickets' ) );
				} finally {

					$db->close();}
			}
		);
	}

	/**
	 * Complete local association and entitlement receipts after CRM commit.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $key Key.
	 * @param mixed $d D.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function finish( $mode, $key, $d ) {

		$scope = VWS_Billing_Stripe::scope( $mode );

		global $wpdb;

		if ( 'provision' === $d['action'] ) {

			if ( (int) $d['contact']['organizationId'] !== (int) $d['result_org'] ) {

				$ok = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET organizationId=%d WHERE id=%d AND organizationId=%d', $wpdb->prefix . 'vws_contacts', $d['result_org'], $d['contact']['id'], $d['contact']['organizationId'] ) );

				$contact = self::contact( (int) $d['contact']['id'] );

				if ( ! $contact || (int) $contact['organizationId'] !== (int) $d['result_org'] ) {

							throw new VWS_Billing_Error( esc_html__( 'Contact organization needs reconciliation.', 'live-support-tickets' ) );
				}
			}

			$link = VWS_Billing_Store::get( 'links', $scope, $d['customer'] );

			if ( $link && (int) $link['data']['contact'] !== (int) $d['contact']['id'] ) {

				throw new VWS_Billing_Error( esc_html__( 'Customer link needs native reconciliation.', 'live-support-tickets' ) );
			}

			VWS_Billing_Store::put(
				'links',
				$scope,
				$d['customer'],
				'confirmed',
				array(
					'contact' => (int) $d['contact']['id'],
					'actor'   => $d['actor'],
				)
			);

			VWS_Billing_Store::put(
				'grants',
				$scope,
				$d['invoice'] . ':' . $d['line']['id'],
				'provisioned',
				array(
					'job'     => $key,
					'contact' => (int) $d['contact']['id'],
					'account' => $d['result_account'],
					'invoice' => $d['invoice'],
					'line'    => $d['line'],
					'cpanel'  => $d['cpanel'],
				)
			);

		}

		VWS_Billing_Store::audit(
			$scope,
			$d['action'],
			array(
				'job'     => $key,
				'contact' => $d['contact']['id'],
				'account' => $d['result_account'],
				'reason'  => $d['reason'],
			)
		);

		VWS_Billing_Store::put( 'jobs', $scope, $key, 'complete', $d );
	}

	/**
	 * Finish only a confirmed external commit without repeating CRM mutations.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $key Key.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function recover( $mode, $key ) {

		self::guard();

		return VWS_Billing_Store::lock(
			function () use ( $mode, $key ) {

				$scope = VWS_Billing_Stripe::scope( $mode );
				$job   = VWS_Billing_Store::get( 'jobs', $scope, $key );
				if ( ! $job || 'crm_applied' !== $job['state'] ) {

					throw new VWS_Billing_Error( esc_html__( 'Only a confirmed CRM receipt can be finished. Other partial actions require native review.', 'live-support-tickets' ) );}

				$d   = $job['data'];
				$cfg = VWS_Billing_Stripe::config( $mode );
				if ( empty( $cfg['allow_changes'] ) ) {

					throw new VWS_Billing_Error( esc_html__( 'Reviewed CRM changes are disabled for this mode.', 'live-support-tickets' ) );
				}
				if ( (int) get_current_user_id() !== $d['actor'] ) {

					throw new VWS_Billing_Error( esc_html__( 'The original administrator must reconcile this receipt.', 'live-support-tickets' ) );}

				$db = self::db();
				try {

					$a = self::query( $db, 'SELECT id,contactId,organizationId,planId,properties,meta FROM accounts WHERE id=?', 'i', array( $d['result_account'] ) )[0] ?? null;
					if ( ! $a || (int) $a['contactId'] !== (int) $d['contact']['id'] || (int) $a['organizationId'] !== (int) $d['result_org'] ) {

						throw new VWS_Billing_Error( esc_html__( 'The target changed; native reconciliation is required.', 'live-support-tickets' ) );
					}
					$meta = json_decode( (string) $a['meta'], true );
					if ( (int) $a['planId'] !== (int) $d['plan'] || ( 'provision' === $d['action'] && ( $meta['vws_billing_job'] ?? '' ) !== $key ) || ( 'suspend' === $d['action'] && ( $meta['vws_billing_suspension']['job'] ?? '' ) !== $key ) ) {
						throw new VWS_Billing_Error( esc_html__( 'The CRM result changed after its receipt. Native reconciliation is required.', 'live-support-tickets' ) );
					}
					self::finish( $mode, $key, $d );
				} finally {

					$db->close();}
			}
		);
	}

	/**
	 * Required reason.
	 *
	 * @param mixed $input Input.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function required_reason( $input ) {

		$reason = self::text( $input, 'reason', 500 );

		if ( '' === $reason ) {
			throw new VWS_Billing_Error( esc_html__( 'A reason is required.', 'live-support-tickets' ) );
		}

		return $reason;
	}

	/**
	 * Link customer.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $input Input.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function link_customer( $mode, $input ) {

		self::guard();

		$scope = VWS_Billing_Stripe::scope( $mode );

		$customer = VWS_Billing_Stripe::id( self::text( $input, 'customer' ), 'cus' );

		$contact = self::contact( self::num( $input, 'contact' ) );

		if ( ! $contact || empty( $input['identity_reviewed'] ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Review the exact buyer and contact identity first.', 'live-support-tickets' ) );
		}

		$reason = self::required_reason( $input );

		// A customer-scoped list verifies this ID under the configured read-only key.
		VWS_Billing_Stripe::request(
			$mode,
			'/invoices',
			array(
				'customer' => $customer,
				'limit'    => 1,
			)
		);

		VWS_Billing_Store::lock(
			function () use ( $scope, $customer, $contact, $reason ) {

				$old = VWS_Billing_Store::get( 'links', $scope, $customer );
				if ( $old && (int) $old['data']['contact'] !== (int) $contact['id'] ) {
						throw new VWS_Billing_Error( esc_html__( 'Customer is already linked to another contact. Native reconciliation is required.', 'live-support-tickets' ) ); }

				VWS_Billing_Store::put(
					'links',
					$scope,
					$customer,
					'confirmed',
					array(
						'contact' => (int) $contact['id'],
						'actor'   => get_current_user_id(),
					),
					$old ? (int) $old['revision'] : 0
				);
				VWS_Billing_Store::audit(
					$scope,
					'buyer_linked',
					array(
						'customer' => $customer,
						'contact'  => $contact['id'],
						'reason'   => $reason,
					)
				);
			}
		);
	}

	/**
	 * Hosting note.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $input Input.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function hosting_note( $mode, $input ) {

		self::guard();

		$scope = VWS_Billing_Stripe::scope( $mode );

		$key = self::text( $input, 'job' );

		$job = VWS_Billing_Store::get( 'jobs', $scope, $key );

		if ( ! $job || 'complete' !== $job['state'] || empty( $job['data']['cpanel'] ) ) {
			throw new VWS_Billing_Error( esc_html__( 'Choose a completed job with a manual hosting checklist.', 'live-support-tickets' ) );
		}

		$d                 = $job['data'];
		$d['hosting_note'] = self::required_reason( $input );

		VWS_Billing_Store::put( 'jobs', $scope, $key, 'complete', $d, (int) $job['revision'] );

		VWS_Billing_Store::audit(
			$scope,
			'hosting_action_recorded',
			array(
				'job'  => $key,
				'note' => $d['hosting_note'],
			)
		);
	}

	/**
	 * Create contact.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $input Input.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function create_contact( $mode, $input ) {

		self::guard();

		$email = self::text( $input, 'email' );

		if ( ! is_email( $email ) || self::contacts( $email ) ) {

			throw new VWS_Billing_Error( esc_html__( 'Use a valid email without an existing CRM contact.', 'live-support-tickets' ) );
		}

		global $wpdb;

		$ok = $wpdb->insert(
			$wpdb->prefix . 'vws_contacts',
			array(
				'uid'       => 0,
				'name'      => self::text( $input, 'name', 64 ),
				'contact'   => $email,
				'type'      => 'email',
				'pin'       => VWliveSupport::pinGenerate(),
				'created'   => time(),
				'confirmed' => 0,
				'meta'      => maybe_serialize( array( 'created_by' => 'billing_manual' ) ),
			)
		);

		if ( ! $ok ) {

			throw new VWS_Billing_Error( esc_html__( 'Contact could not be created.', 'live-support-tickets' ) );
		}

		VWS_Billing_Store::audit( VWS_Billing_Stripe::scope( $mode ), 'contact_created', array( 'contact' => $wpdb->insert_id ) );

		return $wpdb->insert_id;
	}

	/**
	 * Create one private representative delivery draft without sending a notification.
	 *
	 * @param mixed $mode Mode.
	 * @param mixed $key Key.
	 * @return mixed
	 * @throws VWS_Billing_Error When validation, provider access or a reviewed operation fails.
	 */
	public static function draft( $mode, $key ) {
		self::guard();
		return VWS_Billing_Store::lock( static function () use ( $mode, $key ) {
			$scope = VWS_Billing_Stripe::scope( $mode );
			$job = VWS_Billing_Store::get( 'jobs', $scope, $key );
			if ( ! $job || 'complete' !== $job['state'] || empty( $job['data']['message'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught by the billing administrator handler and escaped at the final output context.
				throw new VWS_Billing_Error( __( 'Complete provisioning first.', 'live-support-tickets' ) );
			}
			$d = $job['data'];
			// Retain existing legacy conversation receipts; never recreate or migrate their messages.
			if ( ! empty( $d['ticket'] ) ) { return $d['ticket']; }
			if ( ! empty( $d['delivery_draft_id'] ) ) { return $d['delivery_draft_id']; }
			$draft = VWS_Conversation_Drafts::create( array(
				'contact_id' => (int) $d['contact']['id'], 'message' => $d['message'],
				'request_key' => 'billing-' . hash( 'sha256', $scope . ':' . $key ),
				'source' => 'billing-job:' . substr( $key, 0, 80 ),
			), 'billing-job' );
			$d['delivery_draft_id'] = $draft['id'];
			VWS_Billing_Store::put( 'jobs', $scope, $key, 'complete', $d, (int) $job['revision'] );
			return $draft['id'];
		} );
	}
}
