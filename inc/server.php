<?php
namespace VideoWhisper\LiveSupport;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

require_once __DIR__ . '/class-vws-service-notifications.php';

trait Server {

	/** Open the separately configured streaming account database. */
	private static function openAccountsDatabase( array $options ): \mysqli {
		// phpcs:ignore WordPress.DB.RestrictedClasses.mysql__mysqli -- This optional remote database is distinct from the WordPress database.
		return new \mysqli( $options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], (int) ( $options['accounts_port'] ?? 3306 ) );
	}

	static function pinGenerate($pinLength = 6)
	{
		$charSet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
		$charLen = strlen($charSet);
		$pin = '';
		$bytes = random_bytes($pinLength);
		for ($a = 0; $a < $pinLength; $a++) {
			$pin .= $charSet[ ord($bytes[$a]) % $charLen ];
		}
		return $pin;
	}

	function restRoutes() {

	 register_rest_route( 'video-live-support/v1', '/login', array(
		 'methods' => 'GET',
		 'callback' =>  array(  $this, 'rest_login' ),
		 'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	   ) );

	 register_rest_route( 'video-live-support/v1', '/contact_new', array(
			'methods' => 'POST',
			'callback' =>  array(  $this, 'rest_contact_new' ),
			'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
		 ) );

	register_rest_route( 'video-live-support/v1', '/contact_confirm', array(
		'methods' => 'POST',
		'callback' =>  array(  $this, 'rest_contact_confirm' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	 ) );

	register_rest_route( 'video-live-support/v1', '/ticket', array(
		 'methods' => 'POST',
		 'callback' =>  array(  $this, 'rest_ticket' ),
		 'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	  ) );

	register_rest_route( 'video-live-support/v1', '/read-receipts', array(
		'methods'             => \WP_REST_Server::CREATABLE,
		'callback'            => array( \VWS_Read_Receipts::class, 'record' ),
		'permission_callback' => '__return_true', // The callback verifies the conversation proof from the POST body.
	) );

	register_rest_route( 'video-live-support/v1', '/conversation-attention', array(
		'methods'             => \WP_REST_Server::CREATABLE,
		'callback'            => array( \VWS_Conversation_Attention::class, 'update' ),
		'permission_callback' => '__return_true', // The callback verifies the conversation proof.
	) );

	register_rest_route( 'video-live-support/v1', '/attachment', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_attachment' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/list', array(
		   'methods' => 'POST',
		   'callback' =>  array(  $this, 'rest_list' ),
		   'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
		) );

	register_rest_route( 'video-live-support/v1', '/form', array(
			 'methods' => 'POST',
			 'callback' =>  array(  $this, 'rest_form' ),
			 'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
		  ) );

	register_rest_route( 'video-live-support/v1', '/draft', array(
			 'methods' => 'POST',
			 'callback' =>  array(  $this, 'rest_draft' ),
			 'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
		  ) );

	register_rest_route( 'video-live-support/v1', '/downloads', array(
			 'methods' => 'POST',
			 'callback' =>  array(  $this, 'rest_downloads' ),
			 'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
		  ) );

	// Remote Connect API endpoints
	register_rest_route( 'video-live-support/v1', '/remote/config', array(
		'methods' => 'GET',
		'callback' => array( $this, 'rest_remote_config' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/remote/register', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_remote_register' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/remote/confirm', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_remote_confirm' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/remote/login', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_remote_login' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/remote/accounts', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_remote_accounts' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/remote/account_new', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_remote_account_new' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/remote/settings', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_remote_settings' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/remote/push', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_remote_push' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	register_rest_route( 'video-live-support/v1', '/remote/reminder', array(
		'methods' => 'POST',
		'callback' => array( $this, 'rest_remote_reminder' ),
		'permission_callback' => function ( \WP_REST_Request $request ) { return true; },
	) );

	}

	static function downloadsCatalog( $options = null ) {
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$downloads = $options['downloadsCatalog'] ?? array();
		if ( ! is_array( $downloads ) ) {
			$downloads = array();
		}

		return $downloads;
	}

	static function downloadRepositoryUrl( $download ) {
		if ( ! is_array( $download ) || empty( $download['wp_repository'] ) ) {
			return '';
		}

		$slug = sanitize_title( $download['slug'] ?? preg_replace( '/\.zip$/i', '', (string) ( $download['file_name'] ?? '' ) ) );
		if ( ! $slug ) {
			return '';
		}

		$type = sanitize_text_field( $download['type'] ?? 'generic' );
		if ( 'wp_theme' === $type ) {
			return 'https://wordpress.org/themes/' . rawurlencode( $slug ) . '/';
		}
		if ( 'wp_plugin' === $type ) {
			return 'https://wordpress.org/plugins/' . rawurlencode( $slug ) . '/';
		}

		return '';
	}

	static function downloadHomePageUrl( $download ) {
		if ( ! is_array( $download ) || empty( $download['home_page'] ) ) {
			return '';
		}

		return esc_url_raw( $download['home_page'] );
	}

	static function downloadIsDisabled( $download ) {
		if ( ! is_array( $download ) ) {
			return false;
		}

		return self::accessTruthy( $download['disabled'] ?? false );
	}

	static function downloadIncrementCounter( $download_id, $counter_type = 'web', $options = null ) {
		// Increment download counters: 'api' or 'web'. Also updates count_all.
		// Valid counter_type values: 'api', 'web'
		
		if ( ! in_array( $counter_type, array( 'api', 'web' ), true ) ) {
			return;
		}

		if ( ! $options ) {
			$options = self::getOptions();
		}

		$downloads = $options['downloadsCatalog'] ?? array();
		if ( ! is_array( $downloads ) ) {
			return;
		}

		$download_id = sanitize_text_field( (string) $download_id );
		if ( ! isset( $downloads[ $download_id ] ) ) {
			return;
		}

		$item = $downloads[ $download_id ];
		if ( ! is_array( $item ) ) {
			return;
		}

		// Increment the appropriate counter
		if ( $counter_type === 'api' ) {
			$item['count_api'] = intval( $item['count_api'] ?? 0 ) + 1;
		} else {
			$item['count_web'] = intval( $item['count_web'] ?? 0 ) + 1;
		}

		// Update count_all
		$item['count_all'] = intval( $item['count_api'] ?? 0 ) + intval( $item['count_web'] ?? 0 );

		$downloads[ $download_id ] = $item;
		$options['downloadsCatalog'] = $downloads;
		update_option( 'VWsupportOptions', $options );
	}

	static function downloadFindItem( $download_id, $options = null ) {
		$download_id = sanitize_text_field( (string) $download_id );
		if ( ! $download_id ) {
			return null;
		}

		$downloads = self::downloadsCatalog( $options );
		if ( isset( $downloads[ $download_id ] ) && is_array( $downloads[ $download_id ] ) ) {
			$item = $downloads[ $download_id ];
			if ( empty( $item['id'] ) ) {
				$item['id'] = $download_id;
			}
			return $item;
		}

		foreach ( $downloads as $key => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$item_id = sanitize_text_field( (string) ( $item['id'] ?? $key ) );
			if ( $item_id === $download_id ) {
				$item['id'] = $item_id;
				return $item;
			}
		}

		return null;
	}

	static function downloadContactByCredentials( $contact_id, $confirm = '' ) {
		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';

		$contact_id = intval( $contact_id );
		if ( ! $contact_id ) {
			return null;
		}

		if ( $confirm !== '' ) {
			$confirm = sanitize_text_field( (string) $confirm );
			if ( ! $confirm ) {
				return null;
			}

			return $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `$table_contacts` WHERE `id` = %d AND `pin` = %s AND `confirmed` > 0 LIMIT 1",
					$contact_id,
					$confirm
				)
			);
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE `id` = %d AND `confirmed` > 0 LIMIT 1",
				$contact_id
			)
		);
	}

	static function downloadContactByUser( $user_id ) {
		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';

		$user_id = intval( $user_id );
		if ( ! $user_id ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE `uid` = %d AND `confirmed` > 0 ORDER BY id DESC LIMIT 1",
				$user_id
			)
		);
	}


	/** Verify the same contact/ticket proof before spending translation quota. */
	static function translationAccessAllowed( $contact_id, $ticket_id, $pin, $rep, $options ) {
		global $wpdb;
		if ( empty( $options['translations'] ) || ! is_string( $pin ) || ! is_string( $rep ) ) {
			return false;
		}
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$table_tickets = $wpdb->prefix . 'vws_tickets';
		$table_members = $wpdb->prefix . 'vws_ticket_contacts';
		$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE id = %d", $contact_id ) );
		$ticket = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_tickets` WHERE id = %d", $ticket_id ) );
		if ( ! $contact || ! $ticket || ! self::contactAccessAllowed( $contact, $options )
			|| ( 'registered' === $options['translations'] && empty( $contact->uid ) ) ) {
			return false;
		}
		if ( '' !== $rep ) {
			return ! empty( $contact->pin ) && hash_equals( (string) $contact->pin, $rep ) && (bool) self::isRepresentative( $contact, $ticket );
		}
		$member = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_members` WHERE cid = %d AND tid = %d LIMIT 1", $contact_id, $ticket_id ) );
		return $member && '' !== $pin && ! empty( $member->pin ) && hash_equals( (string) $member->pin, $pin );
	}


	/** Decode legacy data without invoking serialized PHP object methods. */
	static function dataUnserialize( $value ) {
		return is_serialized( $value )
			? @unserialize( trim( $value ), array( 'allowed_classes' => false ) )
			: $value;
	}

	static function accessTruthy( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_numeric( $value ) ) {
			return intval( $value ) > 0;
		}

		if ( is_string( $value ) ) {
			$value = strtolower( trim( $value ) );
			return in_array( $value, array( '1', 'true', 'yes', 'on', 'suspended', 'disabled', 'blocked' ), true );
		}

		return false;
	}

	static function accessDecodeArray( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}

		if ( ! is_string( $raw ) || $raw === '' ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		$unserialized = self::dataUnserialize(  $raw );
		if ( is_array( $unserialized ) ) {
			return $unserialized;
		}

		return array();
	}

	static function configuredFieldType( $field_name, $options = null ) {
		$field_name = sanitize_text_field( $field_name );
		if ( ! $field_name ) {
			return '';
		}

		if ( ! $options ) {
			$options = self::getOptions();
		}

		if ( ! is_array( $options['fields'] ?? null ) || empty( $options['fields'][ $field_name ]['type'] ) ) {
			return '';
		}

		return sanitize_text_field( $options['fields'][ $field_name ]['type'] );
	}

	static function normalizeFieldValueList( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				$value = $decoded;
			} elseif ( strpos( $value, ',' ) !== false ) {
				$value = explode( ',', $value );
			} else {
				$value = array( $value );
			}
		}

		if ( ! is_array( $value ) ) {
			$value = array( $value );
		}

		$sanitized = array();
		foreach ( $value as $item ) {
			if ( is_array( $item ) || is_object( $item ) ) {
				continue;
			}

			$item = trim( sanitize_text_field( (string) $item ) );
			if ( $item !== '' ) {
				$sanitized[] = $item;
			}
		}

		return $sanitized;
	}

	static function prepareFieldValueForStorage( $field_name, $value, $options = null ) {
		$field_type = self::configuredFieldType( $field_name, $options );

		if ( 'multiselect' === $field_type || is_array( $value ) ) {
			return implode( ', ', self::normalizeFieldValueList( $value ) );
		}

		return sanitize_textarea_field( $value );
	}

	static function prepareFieldValueForForm( $field_name, $value, $options = null ) {
		$field_type = self::configuredFieldType( $field_name, $options );

		if ( 'multiselect' === $field_type ) {
			return self::normalizeFieldValueList( $value );
		}

		if ( is_array( $value ) ) {
			return implode( ', ', self::normalizeFieldValueList( $value ) );
		}

		return $value;
	}

	static function contactIsSuspended( $contact ) {
		if ( ! $contact || ! is_object( $contact ) ) {
			return false;
		}

		$meta = self::accessDecodeArray( $contact->meta ?? '' );
		return self::accessTruthy( $meta['suspended'] ?? false );
	}

	static function organizationIsSuspended( $organization_id, $options = null ) {
		$organization_id = intval( $organization_id );
		if ( ! $organization_id ) {
			return false;
		}

		if ( ! $options ) {
			$options = self::getOptions();
		}

		if ( ! ( $options['accounts_db'] ?? false ) || ! ( $options['accounts_host'] ?? false ) ) {
			return false;
		}

		$accountsDB = self::openAccountsDatabase( $options );
		if ( $accountsDB->connect_error ) {
			return false;
		}

		$tableCheck = $accountsDB->query( "SHOW TABLES LIKE 'organizations'" );
		if ( ! $tableCheck || $tableCheck->num_rows === 0 ) {
			$accountsDB->close();
			return false;
		}

		$stmt = $accountsDB->prepare( "SELECT `properties`, `meta` FROM `organizations` WHERE `id` = ? LIMIT 1" );
		if ( ! $stmt ) {
			$accountsDB->close();
			return false;
		}

		$stmt->bind_param( 'i', $organization_id );
		$stmt->execute();
		$row = $stmt->get_result()->fetch_assoc();
		$stmt->close();
		$accountsDB->close();

		if ( ! $row ) {
			return false;
		}

		$properties = self::accessDecodeArray( $row['properties'] ?? '' );
		$meta       = self::accessDecodeArray( $row['meta'] ?? '' );

		if ( self::accessTruthy( $properties['suspended'] ?? false ) || self::accessTruthy( $meta['suspended'] ?? false ) ) {
			return true;
		}

		$status = strtolower( sanitize_text_field( $properties['status'] ?? '' ) );
		return in_array( $status, array( 'suspended', 'disabled', 'blocked' ), true );
	}

	static function accountIsSuspended( $account_row ) {
		if ( ! is_array( $account_row ) ) {
			return false;
		}

		$properties = self::accessDecodeArray( $account_row['properties'] ?? '' );
		$meta       = self::accessDecodeArray( $account_row['meta'] ?? '' );

		if ( self::accessTruthy( $properties['suspended'] ?? false ) || self::accessTruthy( $meta['suspended'] ?? false ) ) {
			return true;
		}

		$status = strtolower( sanitize_text_field( $properties['status'] ?? '' ) );
		return in_array( $status, array( 'suspended', 'disabled', 'blocked' ), true );
	}

	static function contactAccessAllowed( $contact, $options = null, &$error = '' ) {
		$error = '';

		if ( ! $contact || ! is_object( $contact ) ) {
			$error = __( 'Contact access is not valid.', 'live-support-tickets' );
			return false;
		}

		if ( self::contactIsSuspended( $contact ) ) {
			$error = __( 'Contact is suspended.', 'live-support-tickets' );
			return false;
		}

		if ( self::organizationIsSuspended( intval( $contact->organizationId ?? 0 ), $options ) ) {
			$error = __( 'Organization access is suspended.', 'live-support-tickets' );
			return false;
		}

		return true;
	}

	static function accountTokenAccessAllowed( $token, $options = null ) {
		$result = array(
			'ok'      => false,
			'status'  => 403,
			'error'   => __( 'Account access denied.', 'live-support-tickets' ),
			'account' => null,
			'contact' => null,
		);

		$token = sanitize_text_field( trim( (string) $token ) );
		if ( ! $token ) {
			$result['status'] = 400;
			$result['error']  = __( 'Account token is required.', 'live-support-tickets' );
			return $result;
		}

		if ( ! $options ) {
			$options = self::getOptions();
		}

		if ( ! ( $options['accounts_db'] ?? false ) || ! ( $options['accounts_host'] ?? false ) ) {
			$result['status'] = 500;
			$result['error']  = __( 'Accounts database is not configured.', 'live-support-tickets' );
			return $result;
		}

		$accountsDB = self::openAccountsDatabase( $options );
		if ( $accountsDB->connect_error ) {
			$result['status'] = 500;
			$result['error']  = __( 'Accounts database connection failed.', 'live-support-tickets' );
			return $result;
		}

		$stmt = $accountsDB->prepare( "SELECT * FROM `accounts` WHERE `token` = ? LIMIT 1" );
		if ( ! $stmt ) {
			$accountsDB->close();
			$result['status'] = 500;
			$result['error']  = __( 'Account query failed.', 'live-support-tickets' );
			return $result;
		}

		$stmt->bind_param( 's', $token );
		$stmt->execute();
		$account = $stmt->get_result()->fetch_assoc();
		$stmt->close();
		$accountsDB->close();

		if ( ! $account ) {
			$result['status'] = 404;
			$result['error']  = __( 'Account not found.', 'live-support-tickets' );
			return $result;
		}

		try { $owner_paused = \VWS_Lifecycle::self_paused( (int) $account['id'], (int) $account['contactId'] ); } catch ( \VWS_Lifecycle_Error $e ) { $result['status'] = 503; $result['error'] = __( 'Account status is unavailable. Retry or contact support.', 'live-support-tickets' ); return $result; }
		if ( self::accountIsSuspended( $account ) || $owner_paused ) {
			$result['error'] = __( 'Account access is suspended.', 'live-support-tickets' );
			return $result;
		}

		$contact = self::downloadContactByCredentials( intval( $account['contactId'] ?? 0 ), '' );
		if ( ! $contact ) {
			$result['error'] = __( 'Account contact is not valid.', 'live-support-tickets' );
			return $result;
		}

		$contact_error = '';
		if ( ! self::contactAccessAllowed( $contact, $options, $contact_error ) ) {
			$result['error'] = $contact_error ? $contact_error : __( 'Contact access is suspended.', 'live-support-tickets' );
			return $result;
		}

		$account_org_id = intval( $account['organizationId'] ?? 0 );
		if ( $account_org_id && self::organizationIsSuspended( $account_org_id, $options ) ) {
			$result['error'] = __( 'Organization access is suspended.', 'live-support-tickets' );
			return $result;
		}

		$result['ok']      = true;
		$result['status']  = 200;
		$result['error']   = '';
		$result['account'] = $account;
		$result['contact'] = $contact;

		return $result;
	}

	static function downloadPlanInfo( $contact, $options = null ) {
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$result = array(
			'plan_name'  => '',
			'properties' => array(),
		);

		if ( ! $contact || ! is_object( $contact ) ) {
			return $result;
		}

		if ( ! ( $options['accounts_db'] ?? false ) || ! ( $options['accounts_host'] ?? false ) ) {
			return $result;
		}

		$org_id = intval( $contact->organizationId ?? 0 );

		$accountsDB = self::openAccountsDatabase( $options );
		if ( $accountsDB->connect_error ) {
			return $result;
		}

		$stmt = $org_id ? $accountsDB->prepare( "SELECT op.name AS planName, op.properties AS planProperties FROM organizations o LEFT JOIN organizationPlans op ON o.organizationPlanId = op.id WHERE o.id = ? LIMIT 1" ) : false;
		if ( $stmt ) {
			$stmt->bind_param( 'i', $org_id );
			$stmt->execute();
			$query = $stmt->get_result();
			if ( $query && $row = $query->fetch_assoc() ) {
				$result['plan_name'] = sanitize_text_field( $row['planName'] ?? '' );
				if ( ! empty( $row['planProperties'] ) ) {
					$decoded = json_decode( $row['planProperties'], true );
					if ( is_array( $decoded ) ) {
						$result['properties'] = $decoded;
					}
				}
			}
			$stmt->close();
		}

		$trial_store = new \VWS_Lifecycle_Store( $accountsDB );
		if ( $org_id && $trial_store->config()['enabled'] ) {
			$effective = $trial_store->organization_plan( $org_id );
			if ( $effective ) { $result['plan_name'] = sanitize_text_field( $effective['name'] ); $result['properties'] = json_decode( $effective['properties'], true ) ?: array(); }
		}
		// Account-plan downloads belong only to accounts owned by this authenticated contact.
		$owned = $trial_store->query( 'SELECT a.id,a.planId,a.contactId,a.properties,a.meta,p.properties AS plan_properties FROM accounts a LEFT JOIN plans p ON p.id=a.planId WHERE a.contactId=? ORDER BY a.id LIMIT 2001', 'i', array( (int) $contact->id ) )['rows'];
		if ( count( $owned ) <= 2000 ) {
			$access_keys = array();
			foreach ( self::downloadsCatalog( $options ) as $item ) {
				if ( is_array( $item ) && ! self::downloadIsDisabled( $item ) && is_string( $item['access'] ?? null ) && preg_match( '/\A[a-z0-9][a-z0-9_-]{0,99}\z/', $item['access'] ) ) { $access_keys[ $item['access'] ] = true; }
			}
			foreach ( $owned as $row ) {
				$account = $row;
				$account['properties'] = json_decode( $row['properties'] ?: '{}', true );
				$account['plan_properties'] = json_decode( $row['plan_properties'] ?: '{}', true );
				if ( ! is_array( $account['properties'] ) || ! is_array( $account['plan_properties'] ) ) { continue; }
				$included = array_filter( array_keys( $access_keys ), static fn( $key ) => \VWS_CRM_Download_Metadata::allowance( $account['plan_properties'], $key ) > 0 );
				if ( ! $included ) { continue; }
				if ( in_array( $trial_store->status( $account )['state'], array( 'paused', 'unavailable', 'verification_required' ), true ) ) { continue; }
				foreach ( $included as $key ) {
					if ( \VWS_CRM_Download_Metadata::allowance( $account['plan_properties'], $key ) > 0 ) { $result['properties'][ $key ] = max( 1, \VWS_CRM_Download_Metadata::allowance( $result['properties'], $key ) ); }
				}
			}
		}
		$accountsDB->close();
		return $result;
	}

	/** Current capacity is shared across native organization members. */
	static function contactAccountsQuota( $contact, $options = null ) {
		$options = $options ?: self::getOptions();
		$id = is_object( $contact ) ? (int) $contact->id : (int) $contact;
		if ( ! $id || empty( $options['accounts_db'] ) || empty( $options['accounts_host'] ) ) { return null; }
		$store = null;
		try {
			$store = \VWS_Lifecycle_Store::connect();
			$quota = \VWS_Account_Quota::usage( $store, $id );
			$membership = \VWS_Account_Quota::identity( $id );
			try {
				$plan = \VWS_Account_Quota::registration_plan( $store, $membership['organization_id'] );
				$quota['new_account_plan_name'] = sanitize_text_field( $plan['name'] );
			} catch ( \VWS_Lifecycle_Error $error ) {
				// Preserve quota data when the registration plan needs review.
			}
			if ( $membership['organization_id'] ) {
				$profile = $store->query( 'SELECT o.name AS org_name, p.name AS plan_name FROM organizations o LEFT JOIN organizationPlans p ON p.id=o.organizationPlanId WHERE o.id=?', 'i', array( $membership['organization_id'] ) )['rows'][0] ?? array();
				$quota['organization_name'] = sanitize_text_field( $profile['org_name'] ?? '' );
				$quota['organization_plan_name'] = sanitize_text_field( $profile['plan_name'] ?? '' );
			}
			return $quota;
		} catch ( \VWS_Lifecycle_Error $error ) {
			return array( 'scope' => 'unavailable', 'can_create' => false, 'reason' => 'review_required' );
		} finally { if ( $store ) { $store->close(); } }
	}

	static function contactAccountsLimit( $contact, $options = null ) {
		$options = $options ?: self::getOptions();
		$id = is_object( $contact ) ? (int) $contact->id : (int) $contact;
		if ( ! $id || empty( $options['accounts_db'] ) || empty( $options['accounts_host'] ) ) { return (int) ( $options['accountsLimit'] ?? 0 ); }
		$store = null;
		try {
			$store = \VWS_Lifecycle_Store::connect();
			return (int) ( \VWS_Account_Quota::context( $store, $id )['limit'] ?? 0 );
		} catch ( \VWS_Lifecycle_Error $error ) { return 0;
		} finally { if ( $store ) { $store->close(); } }
	}

	static function downloadIsAllowed( $download, $plan_properties = array() ) {
		if ( ! is_array( $download ) ) {
			return false;
		}

		$access_key = sanitize_key( $download['access'] ?? '' );
		if ( ! $access_key ) {
			return true; // empty access key means public
		}

		$limit = intval( $plan_properties[ $access_key ] ?? 0 );
		return $limit > 0;
	}

	static function downloadResolvePath( $download ) {
		if ( ! is_array( $download ) ) {
			return '';
		}

		$file_path = sanitize_text_field( (string) ( $download['file_path'] ?? '' ) );
		if ( $file_path ) {
			$file_path = wp_normalize_path( $file_path );
			if ( file_exists( $file_path ) ) {
				return $file_path;
			}
		}

		$file_url = esc_url_raw( (string) ( $download['file_url'] ?? '' ) );
		if ( ! $file_url ) {
			return '';
		}

		$upload_dir = wp_get_upload_dir();
		$base_url   = trailingslashit( $upload_dir['baseurl'] ?? '' );
		$base_dir   = trailingslashit( $upload_dir['basedir'] ?? '' );

		if ( $base_url && $base_dir && strpos( $file_url, $base_url ) === 0 ) {
			$relative = ltrim( substr( $file_url, strlen( $base_url ) ), '/' );
			$path = wp_normalize_path( $base_dir . $relative );
			if ( file_exists( $path ) ) {
				return $path;
			}
		}

		return '';
	}

	static function downloadFileSize( $download ) {
		if ( ! is_array( $download ) ) {
			return 0;
		}

		$file_size = intval( $download['file_size'] ?? 0 );
		if ( $file_size > 0 ) {
			return $file_size;
		}

		$file_path = self::downloadResolvePath( $download );
		if ( ! $file_path || ! is_readable( $file_path ) ) {
			return 0;
		}

		$file_size = filesize( $file_path );

		return false !== $file_size ? intval( $file_size ) : 0;
	}

	static function downloadFileSizeLabel( $download ) {
		$file_size = self::downloadFileSize( $download );

		return $file_size > 0 ? self::humanSize( $file_size ) . 'B' : '-';
	}

	static function downloadTokenGenerate( $download_id, $contact_id, $ttl = 900 ) {
		$download_id = sanitize_text_field( (string) $download_id );
		$contact_id  = intval( $contact_id );
		$ttl         = max( 60, min( 3600, intval( $ttl ) ) );

		if ( ! $download_id || ! $contact_id ) {
			return '';
		}

		$expires = time() + $ttl;
		$payload = $contact_id . '|' . $download_id . '|' . $expires;
		$sig     = hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );
		$token   = $payload . '|' . $sig;

		return rtrim( strtr( base64_encode( $token ), '+/', '-_' ), '=' );
	}

	static function downloadTokenVerify( $token, $download_id = '' ) {
		$token = sanitize_text_field( (string) $token );
		if ( ! $token ) {
			return null;
		}

		$b64 = strtr( $token, '-_', '+/' );
		$pad = strlen( $b64 ) % 4;
		if ( $pad > 0 ) {
			$b64 .= str_repeat( '=', 4 - $pad );
		}

		$decoded = base64_decode( $b64, true );
		if ( ! $decoded ) {
			return null;
		}

		$parts = explode( '|', $decoded );
		if ( count( $parts ) !== 4 ) {
			return null;
		}

		$contact_id      = intval( $parts[0] );
		$token_download  = sanitize_text_field( $parts[1] );
		$expires         = intval( $parts[2] );
		$signature       = sanitize_text_field( $parts[3] );

		if ( ! $contact_id || ! $token_download || ! $expires || ! $signature ) {
			return null;
		}

		if ( $download_id && $token_download !== sanitize_text_field( (string) $download_id ) ) {
			return null;
		}

		if ( $expires < time() ) {
			return null;
		}

		$payload  = $contact_id . '|' . $token_download . '|' . $expires;
		$expected = hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );
		if ( ! hash_equals( $expected, $signature ) ) {
			return null;
		}

		return array(
			'contact_id'  => $contact_id,
			'download_id' => $token_download,
			'expires'     => $expires,
		);
	}

	static function downloadEndpointUrl( $download_id, $token = '' ) {
		$args = array(
			'action'      => 'vws_download',
			'download_id' => sanitize_text_field( (string) $download_id ),
		);

		if ( $token ) {
			$args['token'] = sanitize_text_field( (string) $token );
		}

		return add_query_arg( $args, admin_url( 'admin-ajax.php' ) );
	}

	static function downloadError( $status, $message ) {
		$status  = intval( $status );
		$message = sanitize_text_field( (string) $message );

		status_header( $status );
		nocache_headers();
		wp_die( esc_html( $message ), esc_html__( 'Download Error', 'live-support-tickets' ), array( 'response' => absint( $status ) ) );
	}

	function rest_downloads( \WP_REST_Request $request ) {
		$options = self::getOptions();

		// Rate limit: downloads requests per IP per hour.
		$ip       = self::get_ip_address();
		$dl_key   = 'vws_dl_' . md5( $ip );
		$dl_limit = intval( $options['downloadsRateLimit'] ?? 100 );
		$dl_count = intval( get_transient( $dl_key ) );
		if ( $dl_limit > 0 && $dl_count >= $dl_limit ) {
			return self::remoteResponse(
				array(
					'result' => false,
					'error'  => __( 'Downloads rate limit exceeded. Please try again later.', 'live-support-tickets' ),
				),
				429
			);
		}
		set_transient( $dl_key, $dl_count + 1, HOUR_IN_SECONDS );

		$contact = null;
		if ( is_user_logged_in() ) {
			$contact = self::downloadContactByUser( get_current_user_id() );
		}

		if ( ! $contact ) {
			$contact_id = intval( $request->get_param( 'contact_id' ) ?? 0 );
			$confirm    = sanitize_text_field( (string) ( $request->get_param( 'confirm' ) ?? '' ) );
			if ( $contact_id && $confirm ) {
				$contact = self::downloadContactByCredentials( $contact_id, $confirm );
			}
		}

		if ( ! $contact ) {
			return self::remoteResponse(
				array(
					'result' => false,
					'error'  => __( 'Authentication required.', 'live-support-tickets' ),
				),
				403
			);
		}

		$access_error = '';
		if ( ! self::contactAccessAllowed( $contact, $options, $access_error ) ) {
			return self::remoteResponse(
				array(
					'result' => false,
					'error'  => $access_error,
				),
				403
			);
		}

		$token_ttl  = max( 60, min( 3600, intval( $request->get_param( 'token_ttl' ) ?? 900 ) ) );
		$plan_info  = self::downloadPlanInfo( $contact, $options );
		$downloads  = self::downloadsCatalog( $options );
		$available  = array();
		$managed_allowances = apply_filters( 'vws_crm_managed_download_allowances_v1', array(), $request, $contact );

		foreach ( $downloads as $key => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			if ( self::downloadIsDisabled( $item ) ) {
				continue;
			}
			$minimum_updater = \VWS_CRM_Download_Metadata::minimum_updater( $item );
			$client_updater = $request->get_param( 'updater_version' );
			if ( $minimum_updater && ! \VWS_CRM_Download_Metadata::updater_meets_minimum( $client_updater, $minimum_updater ) ) { continue; }
			if ( $minimum_updater && empty( $managed_allowances[ $item['slug'] ?? '' ] ) ) { continue; }

			$item_id = sanitize_text_field( (string) ( $item['id'] ?? $key ) );
			if ( ! $item_id ) {
				continue;
			}

			if ( ! self::downloadIsAllowed( $item, $plan_info['properties'] ) ) {
				continue;
			}

			$file_path = self::downloadResolvePath( $item );
			if ( ! $file_path || ! is_readable( $file_path ) ) {
				continue;
			}

			$token = self::downloadTokenGenerate( $item_id, intval( $contact->id ), $token_ttl );
			$dependencies = \VWS_CRM_Download_Metadata::plugin_dependencies( $item );

			$available[] = array(
				'id'           => $item_id,
				'slug'         => sanitize_title( $item['slug'] ?? preg_replace( '/\.zip$/i', '', (string) ( $item['file_name'] ?? '' ) ) ),
				'name'         => sanitize_text_field( $item['name'] ?? '' ),
				'version'      => sanitize_text_field( $item['version'] ?? '' ),
				'type'         => sanitize_text_field( $item['type'] ?? 'generic' ),
				'description'  => sanitize_textarea_field( $item['description'] ?? '' ),
				'file_size'    => self::downloadFileSize( $item ),
				'file_size_human' => self::downloadFileSizeLabel( $item ),
				'upload_time'  => intval( $item['upload_time'] ?? 0 ),
				'updated_time' => intval( $item['updated_time'] ?? 0 ),
				'download_url' => self::downloadEndpointUrl( $item_id, $token ),
				'requires_updater' => $minimum_updater,
				'requires_plugins' => $dependencies['requires_plugins'],
				'requires_any_plugins' => $dependencies['requires_any_plugins'],
			);
		}

		// Build service page URLs from configured pages settings.
		$service_urls = array();
		if ( ! empty( $options['p_videowhisper_support_terms_of_use'] ) ) {
			$u = get_permalink( intval( $options['p_videowhisper_support_terms_of_use'] ) );
			if ( $u ) $service_urls['terms_of_use'] = $u;
		}
		if ( ! empty( $options['p_videowhisper_support_privacy_policy'] ) ) {
			$u = get_permalink( intval( $options['p_videowhisper_support_privacy_policy'] ) );
			if ( $u ) $service_urls['privacy_policy'] = $u;
		}
		// Support page: prefer appURL, fall back to support page permalink.
		if ( ! empty( $options['appURL'] ) ) {
			$service_urls['support'] = esc_url_raw( $options['appURL'] );
		} elseif ( ! empty( $options['p_videowhisper_support'] ) ) {
			$u = get_permalink( intval( $options['p_videowhisper_support'] ) );
			if ( $u ) $service_urls['support'] = $u;
		}

		// Increment API counter for each available download
		foreach ( $available as $dl_item ) {
			if ( ! empty( $dl_item['id'] ) ) {
				self::downloadIncrementCounter( $dl_item['id'], 'api', $options );
			}
		}

		return self::remoteResponse(
			array(
				'result'      => true,
				'contact_id'  => intval( $contact->id ),
				'plan'        => $plan_info['plan_name'],
				'token_ttl'   => $token_ttl,
				'downloads'   => $available,
				'urls'        => $service_urls,
			)
		);
	}

	function vws_download() {
		$options = self::getOptions();
		$download_id = sanitize_text_field( wp_unslash( $_REQUEST['download_id'] ?? '' ) );

		if ( ! $download_id ) {
			self::downloadError( 400, __( 'Missing download_id.', 'live-support-tickets' ) );
		}

		$item = self::downloadFindItem( $download_id, $options );
		if ( ! $item ) {
			self::downloadError( 404, __( 'Download not found.', 'live-support-tickets' ) );
		}

		if ( self::downloadIsDisabled( $item ) ) {
			self::downloadError( 404, __( 'Download not found.', 'live-support-tickets' ) );
		}

		$contact = null;
		$token   = sanitize_text_field( wp_unslash( $_REQUEST['token'] ?? '' ) );

		if ( $token ) {
			$token_data = self::downloadTokenVerify( $token, $download_id );
			if ( ! $token_data ) {
				self::downloadError( 403, __( 'Invalid or expired download token.', 'live-support-tickets' ) );
			}

			$contact = self::downloadContactByCredentials( intval( $token_data['contact_id'] ), '' );
		}

		if ( ! $contact && is_user_logged_in() ) {
			$contact = self::downloadContactByUser( get_current_user_id() );
		}

		if ( ! $contact ) {
			$contact_id = intval( $_REQUEST['contact_id'] ?? 0 );
			$confirm    = sanitize_text_field( wp_unslash( $_REQUEST['confirm'] ?? '' ) );
			if ( $contact_id && $confirm ) {
				$contact = self::downloadContactByCredentials( $contact_id, $confirm );
			}
		}

		if ( ! $contact ) {
			self::downloadError( 403, __( 'Authentication required for download access.', 'live-support-tickets' ) );
		}

		$access_error = '';
		if ( ! self::contactAccessAllowed( $contact, $options, $access_error ) ) {
			self::downloadError( 403, $access_error );
		}

		$plan_info = self::downloadPlanInfo( $contact, $options );
		if ( ! self::downloadIsAllowed( $item, $plan_info['properties'] ) ) {
			self::downloadError( 403, __( 'This download is not available for your plan.', 'live-support-tickets' ) );
		}

		$file_path = self::downloadResolvePath( $item );
		if ( ! $file_path || ! is_readable( $file_path ) ) {
			self::downloadError( 404, __( 'Download file not found.', 'live-support-tickets' ) );
		}

		$file_name = sanitize_file_name( (string) ( $item['file_name'] ?? '' ) );
		if ( ! $file_name ) {
			$file_name = basename( $file_path );
		}

		$file_mime = sanitize_text_field( (string) ( $item['file_mime'] ?? '' ) );
		if ( ! $file_mime ) {
			$file_info = wp_check_filetype( $file_name );
			$file_mime = sanitize_text_field( $file_info['type'] ?? '' );
		}
		if ( ! $file_mime ) {
			$file_mime = 'application/octet-stream';
		}

		// Increment web counter before delivering file
		$item_id = sanitize_text_field( (string) ( $item['id'] ?? '' ) );
		if ( $item_id ) {
			self::downloadIncrementCounter( $item_id, 'web', $options );
		}

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		nocache_headers();
		status_header( 200 );
		header( 'Content-Description: File Transfer' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Type: ' . $file_mime );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $file_name ) . '"' );
		$file_size = filesize( $file_path );
		if ( false !== $file_size ) {
			header( 'Content-Length: ' . $file_size );
			header( 'X-Download-File-Size: ' . intval( $file_size ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream an authenticated local download without loading it into memory.
		readfile( $file_path );
		exit;
	}


	// --- Remote Connect API Endpoints ---

	/**
	 * Build a WP_REST_Response with CORS headers for cross-origin Remote Connect calls.
	 */
	static function remoteResponse( $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Access-Control-Allow-Headers', 'Content-Type' );
		return $response;
	}


	/**
	 * Build a normalized remote-context payload from request params.
	 */
	static function remoteContext( $params = array(), $fallback = array() ) {
		$context = array(
			'time'     => time(),
			'ip'       => self::get_ip_address(),
			'plugin'   => '',
			'site'     => '',
			'site_url' => '',
			'endpoint' => '',
		);

		if ( is_array( $fallback ) ) {
			if ( ! empty( $fallback['time'] ) ) {
				$context['time'] = intval( $fallback['time'] );
			}
			if ( ! empty( $fallback['ip'] ) ) {
				$context['ip'] = sanitize_text_field( $fallback['ip'] );
			}
			if ( ! empty( $fallback['plugin'] ) ) {
				$context['plugin'] = sanitize_text_field( $fallback['plugin'] );
			}
			if ( ! empty( $fallback['site'] ) ) {
				$context['site'] = sanitize_text_field( strtolower( (string) $fallback['site'] ) );
			}
			if ( ! empty( $fallback['site_url'] ) ) {
				$context['site_url'] = esc_url_raw( $fallback['site_url'] );
			}
			if ( ! empty( $fallback['endpoint'] ) ) {
				$context['endpoint'] = sanitize_text_field( $fallback['endpoint'] );
			}
		}

		if ( is_array( $params ) ) {
			if ( isset( $params['client_plugin'] ) && $params['client_plugin'] !== '' ) {
				$context['plugin'] = sanitize_text_field( $params['client_plugin'] );
			}
			if ( isset( $params['client_site'] ) && $params['client_site'] !== '' ) {
				$context['site'] = sanitize_text_field( strtolower( (string) $params['client_site'] ) );
			}
			if ( isset( $params['client_site_url'] ) && $params['client_site_url'] !== '' ) {
				$context['site_url'] = esc_url_raw( $params['client_site_url'] );
			}
			if ( isset( $params['endpoint'] ) && $params['endpoint'] !== '' ) {
				$context['endpoint'] = sanitize_text_field( $params['endpoint'] );
			}
		}

		if ( ! $context['site'] && $context['site_url'] ) {
			$site_host = wp_parse_url( $context['site_url'], PHP_URL_HOST );
			if ( $site_host ) {
				$context['site'] = sanitize_text_field( strtolower( $site_host ) );
			}
		}

		return $context;
	}


	/**
	 * Keep only valid, unexpired remote token sessions and cap count.
	 */
	static function remoteTokenSessionsNormalize( $sessions, $max_sessions = 20 ) {
		$sessions = self::accessDecodeArray( $sessions );
		$clean    = array();
		$now      = time();

		if ( ! is_array( $sessions ) ) {
			return $clean;
		}

		foreach ( $sessions as $session_token => $entry ) {
			$token = '';

			if ( is_string( $session_token ) && $session_token !== '' ) {
				$token = sanitize_text_field( $session_token );
			}

			if ( ! $token && is_array( $entry ) && ! empty( $entry['token'] ) ) {
				$token = sanitize_text_field( $entry['token'] );
			}

			if ( ! $token ) {
				continue;
			}

			$entry = self::accessDecodeArray( $entry );
			if ( ! is_array( $entry ) ) {
				$entry = array();
			}

			$expires = intval( $entry['expires'] ?? ( $entry['expire'] ?? 0 ) );
			if ( $expires > 0 && $expires < $now ) {
				continue;
			}

			$issued = intval( $entry['issued'] ?? 0 );
			if ( ! $issued ) {
				$issued = $now;
			}

			$site_url = esc_url_raw( $entry['site_url'] ?? '' );
			$site     = sanitize_text_field( strtolower( (string) ( $entry['site'] ?? '' ) ) );

			if ( ! $site && $site_url ) {
				$site_host = wp_parse_url( $site_url, PHP_URL_HOST );
				if ( $site_host ) {
					$site = sanitize_text_field( strtolower( $site_host ) );
				}
			}

			$clean[ $token ] = array(
				'token'    => $token,
				'issued'   => $issued,
				'expire'   => $expires,
				'expires'  => $expires,
				'last'     => intval( $entry['last'] ?? $issued ),
				'plugin'   => sanitize_text_field( $entry['plugin'] ?? '' ),
				'site'     => $site,
				'site_url' => $site_url,
				'ip'       => sanitize_text_field( $entry['ip'] ?? '' ),
			);
		}

		if ( ! empty( $clean ) ) {
			uasort( $clean, function ( $a, $b ) {
				return intval( $b['issued'] ?? 0 ) <=> intval( $a['issued'] ?? 0 );
			} );
		}

		$max_sessions = max( 1, intval( $max_sessions ) );
		if ( count( $clean ) > $max_sessions ) {
			$clean = array_slice( $clean, 0, $max_sessions, true );
		}

		return $clean;
	}


	/**
	 * Update remote usage metadata for a contact.
	 */
	static function remoteContactUsageTouch( $contact_id, $context = array(), $options = null, $extra = array() ) {
		$contact_id = intval( $contact_id );
		if ( ! $contact_id ) {
			return false;
		}

		if ( ! $options ) {
			$options = self::getOptions();
		}

		$context = self::remoteContext( array(), $context );
		$extra   = self::accessDecodeArray( $extra );

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contact        = $wpdb->get_row( $wpdb->prepare( "SELECT `meta` FROM `$table_contacts` WHERE `id` = %d LIMIT 1", $contact_id ) );
		if ( ! $contact ) {
			return false;
		}

		$meta = self::accessDecodeArray( $contact->meta ?? '' );
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}

		$mark_created = ! empty( $extra['mark_created'] );
		if ( $mark_created && empty( $meta['remote_created_time'] ) ) {
			$meta['remote_created_time'] = intval( $context['time'] );
			if ( ! empty( $context['plugin'] ) ) {
				$meta['remote_created_plugin'] = sanitize_text_field( $context['plugin'] );
			}
			if ( ! empty( $context['site_url'] ) ) {
				$meta['remote_created_site_url'] = esc_url_raw( $context['site_url'] );
			}
			if ( ! empty( $context['ip'] ) ) {
				$meta['remote_created_ip'] = sanitize_text_field( $context['ip'] );
			}
			if ( ! empty( $context['endpoint'] ) ) {
				$meta['remote_created_endpoint'] = sanitize_text_field( $context['endpoint'] );
			}
		}

		$meta['remote_last_connect_time'] = intval( $context['time'] );
		if ( ! empty( $context['plugin'] ) ) {
			$meta['remote_last_connect_plugin'] = sanitize_text_field( $context['plugin'] );
		}
		if ( ! empty( $context['site_url'] ) ) {
			$meta['remote_last_connect_site_url'] = esc_url_raw( $context['site_url'] );
		}
		if ( ! empty( $context['ip'] ) ) {
			$meta['remote_last_connect_ip'] = sanitize_text_field( $context['ip'] );
		}
		if ( ! empty( $context['endpoint'] ) ) {
			$meta['remote_last_connect_endpoint'] = sanitize_text_field( $context['endpoint'] );
		}

		$account_name = sanitize_text_field( $extra['account_name'] ?? '' );
		$account_id   = intval( $extra['account_id'] ?? 0 );
		if ( $account_name || $account_id ) {
			$meta['remote_last_account_time'] = intval( $context['time'] );
			if ( $account_name ) {
				$meta['remote_last_account_name'] = $account_name;
			}
			if ( $account_id ) {
				$meta['remote_last_account_id'] = $account_id;
			}
			if ( ! empty( $context['plugin'] ) ) {
				$meta['remote_last_account_plugin'] = sanitize_text_field( $context['plugin'] );
			}
			if ( ! empty( $context['site_url'] ) ) {
				$meta['remote_last_account_site_url'] = esc_url_raw( $context['site_url'] );
			}
			if ( ! empty( $context['ip'] ) ) {
				$meta['remote_last_account_ip'] = sanitize_text_field( $context['ip'] );
			}
		}

		$wpdb->update(
			$table_contacts,
			array( 'meta' => maybe_serialize( $meta ) ),
			array( 'id' => $contact_id ),
			array( '%s' ),
			array( '%d' )
		);

		return true;
	}


	/**
	 * Update remote usage metadata for an account identified by token.
	 */
	static function remoteAccountUsageTouchByToken( $token, $context = array(), $contact_id = 0, $options = null, $extra = array() ) {
		$token = sanitize_text_field( trim( (string) $token ) );
		if ( ! $token ) {
			return array( 'ok' => false );
		}

		if ( ! $options ) {
			$options = self::getOptions();
		}

		if ( ! ( $options['accounts_db'] ?? false ) || ! ( $options['accounts_host'] ?? false ) ) {
			return array( 'ok' => false );
		}

		$context = self::remoteContext( array(), $context );
		$extra   = self::accessDecodeArray( $extra );

		$mysqli = self::openAccountsDatabase( $options );
		if ( $mysqli->connect_errno ) {
			return array( 'ok' => false );
		}

		if ( ! $mysqli->begin_transaction() ) { $mysqli->close(); return array( 'ok' => false ); }
		$stmt = $mysqli->prepare( "SELECT `id`, `name`, `contactId`, `meta` FROM `accounts` WHERE `token` = ? LIMIT 1 FOR UPDATE" );
		if ( ! $stmt ) {
			$mysqli->close();
			return array( 'ok' => false );
		}

		$stmt->bind_param( 's', $token );
		$stmt->execute();
		$account = $stmt->get_result()->fetch_assoc();
		$stmt->close();

		if ( ! $account ) {
			$mysqli->close();
			return array( 'ok' => false );
		}

		$meta = self::accessDecodeArray( $account['meta'] ?? '' );
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}
		$meta = \VWS_Account_Connections::record( $meta, $context );

		$mark_created = ! empty( $extra['mark_created'] );
		if ( $mark_created && empty( $meta['remote_created_time'] ) ) {
			$meta['remote_created_time'] = intval( $context['time'] );
			if ( ! empty( $context['plugin'] ) ) {
				$meta['remote_created_plugin'] = sanitize_text_field( $context['plugin'] );
			}
			if ( ! empty( $context['site_url'] ) ) {
				$meta['remote_created_site_url'] = esc_url_raw( $context['site_url'] );
			}
			if ( ! empty( $context['ip'] ) ) {
				$meta['remote_created_ip'] = sanitize_text_field( $context['ip'] );
			}
			if ( ! empty( $context['endpoint'] ) ) {
				$meta['remote_created_endpoint'] = sanitize_text_field( $context['endpoint'] );
			}
		}

		$meta['remote_last_connect_time'] = intval( $context['time'] );
		if ( ! empty( $context['plugin'] ) ) {
			$meta['remote_last_connect_plugin'] = sanitize_text_field( $context['plugin'] );
		}
		if ( ! empty( $context['site_url'] ) ) {
			$meta['remote_last_connect_site_url'] = esc_url_raw( $context['site_url'] );
		}
		if ( ! empty( $context['ip'] ) ) {
			$meta['remote_last_connect_ip'] = sanitize_text_field( $context['ip'] );
		}
		if ( ! empty( $context['endpoint'] ) ) {
			$meta['remote_last_connect_endpoint'] = sanitize_text_field( $context['endpoint'] );
		}

		$resolved_contact_id = intval( $contact_id );
		if ( ! $resolved_contact_id ) {
			$resolved_contact_id = intval( $account['contactId'] ?? 0 );
		}
		if ( $resolved_contact_id ) {
			$meta['remote_last_connect_contact_id'] = $resolved_contact_id;
		}

		if ( ! empty( $extra['mark_linked'] ) ) {
			$meta['remote_last_linked_time'] = intval( $context['time'] );
			if ( $resolved_contact_id ) {
				$meta['remote_last_linked_contact_id'] = $resolved_contact_id;
			}
			if ( ! empty( $context['plugin'] ) ) {
				$meta['remote_last_linked_plugin'] = sanitize_text_field( $context['plugin'] );
			}
			if ( ! empty( $context['site_url'] ) ) {
				$meta['remote_last_linked_site_url'] = esc_url_raw( $context['site_url'] );
			}
			if ( ! empty( $context['ip'] ) ) {
				$meta['remote_last_linked_ip'] = sanitize_text_field( $context['ip'] );
			}
		}

		$meta_json = wp_json_encode( $meta );
		$stmt_u    = $mysqli->prepare( "UPDATE `accounts` SET `meta` = ? WHERE `id` = ?" );
		if ( $stmt_u ) {
			$account_id = intval( $account['id'] );
			$stmt_u->bind_param( 'si', $meta_json, $account_id );
			$saved = $stmt_u->execute();
			$stmt_u->close();
		} else { $saved = false; }
		if ( ! $saved || ! $mysqli->commit() ) { $mysqli->rollback(); $mysqli->close(); return array( 'ok' => false ); }

		$mysqli->close();

		return array(
			'ok'         => true,
			'account_id' => intval( $account['id'] ?? 0 ),
			'name'       => sanitize_text_field( $account['name'] ?? '' ),
			'contact_id' => intval( $account['contactId'] ?? 0 ),
		);
	}


	/**
	 * Generate a cryptographically secure remote session token (32 hex chars).
	 */
	static function remoteTokenGenerate() {
		return bin2hex( random_bytes( 16 ) );
	}


	/**
	 * Issue a new remote_token for a contact. Stores in contact meta and returns token + expiry timestamp.
	 *
	 * @param int   $contact_id  The contact row ID.
	 * @param array $options     Plugin options (uses remoteTokenExpirationDays).
	 * @return array { 'remote_token' => string, 'remote_token_expires' => int|0 }
	 */
	static function remoteTokenIssue( $contact_id, $options = null, $token_context = array() ) {
		if ( ! $options ) $options = self::getOptions();
		$token_context = self::remoteContext( array(), $token_context );

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contact = $wpdb->get_row( $wpdb->prepare(
			"SELECT `meta` FROM `$table_contacts` WHERE `id` = %d LIMIT 1",
			$contact_id
		) );
		if ( ! $contact ) return null;

		$meta = $contact->meta ? unserialize( $contact->meta, array( 'allowed_classes' => false ) ) : array();
		if ( ! is_array( $meta ) ) $meta = array();

		$token = self::remoteTokenGenerate();
		$expDays = intval( $options['remoteTokenExpirationDays'] ?? 30 );
		$issued  = time();
		$expires = ( $expDays > 0 ) ? ( $issued + $expDays * DAY_IN_SECONDS ) : 0; // 0 = never expires
		$sessions = self::remoteTokenSessionsNormalize( $meta['remote_tokens'] ?? array() );
		$sessions[ $token ] = array(
			'token'    => $token,
			'issued'   => $issued,
			'expire'   => $expires,
			'expires'  => $expires,
			'last'     => $issued,
			'plugin'   => sanitize_text_field( $token_context['plugin'] ?? '' ),
			'site'     => sanitize_text_field( strtolower( (string) ( $token_context['site'] ?? '' ) ) ),
			'site_url' => esc_url_raw( $token_context['site_url'] ?? '' ),
			'ip'       => sanitize_text_field( $token_context['ip'] ?? '' ),
		);
		$sessions = self::remoteTokenSessionsNormalize( $sessions );

		$meta['remote_token']         = $token;
		$meta['remote_token_issued']  = $issued;
		$meta['remote_token_expires'] = $expires;
		$meta['remote_tokens']        = $sessions;

		$wpdb->update(
			$table_contacts,
			array( 'meta' => maybe_serialize( $meta ) ),
			array( 'id' => $contact_id ),
			array( '%s' ),
			array( '%d' )
		);

		return array(
			'remote_token'         => $token,
			'remote_token_expires' => $expires,
		);
	}


	/**
	 * Verify a remote_token for a contact. Returns the contact row on success or null on failure.
	 *
	 * @param int    $contact_id   The contact row ID.
	 * @param string $remote_token The token to verify.
	 * @return object|null  Contact row on success, null on failure or expiry.
	 */
	static function remoteTokenVerify( $contact_id, $remote_token ) {
		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$now = time();

		$contact = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `$table_contacts` WHERE `id` = %d AND `confirmed` > 0 LIMIT 1",
			$contact_id
		) );
		if ( ! $contact ) return null;

		$meta = $contact->meta ? unserialize( $contact->meta, array( 'allowed_classes' => false ) ) : array();
		if ( ! is_array( $meta ) ) return null;

		$remote_token = sanitize_text_field( trim( (string) $remote_token ) );
		if ( ! $remote_token ) return null;

		$storedToken = $meta['remote_token'] ?? '';
		$legacy_valid = false;
		if ( $storedToken && hash_equals( $storedToken, $remote_token ) ) {
			$legacy_expires = intval( $meta['remote_token_expires'] ?? 0 );
			if ( $legacy_expires <= 0 || $legacy_expires >= $now ) {
				$legacy_valid = true;
			}
		}

		$sessions_before = self::accessDecodeArray( $meta['remote_tokens'] ?? array() );
		$sessions        = self::remoteTokenSessionsNormalize( $sessions_before );
		$session_entry   = $sessions[ $remote_token ] ?? null;

		$session_valid = false;
		if ( is_array( $session_entry ) ) {
			$session_expires = intval( $session_entry['expires'] ?? 0 );
			if ( $session_expires <= 0 || $session_expires >= $now ) {
				$session_valid = true;
			}
		}

		if ( ! $legacy_valid && ! $session_valid ) {
			// Persist normalized (pruned) session list if it changed.
			if ( $sessions_before !== $sessions ) {
				$meta['remote_tokens'] = $sessions;
				$wpdb->update(
					$table_contacts,
					array( 'meta' => maybe_serialize( $meta ) ),
					array( 'id' => $contact_id ),
					array( '%s' ),
					array( '%d' )
				);
			}
			return null;
		}

		$meta_changed = false;
		if ( $session_valid ) {
			$sessions[ $remote_token ]['last'] = $now;
			$meta_changed = true;
		} elseif ( $legacy_valid ) {
			$legacy_site_url = esc_url_raw( $meta['remote_last_connect_site_url'] ?? '' );
			$legacy_site     = '';
			if ( $legacy_site_url ) {
				$legacy_site_host = wp_parse_url( $legacy_site_url, PHP_URL_HOST );
				if ( $legacy_site_host ) {
					$legacy_site = sanitize_text_field( strtolower( $legacy_site_host ) );
				}
			}

			// Backfill legacy token entry for compatibility with older contacts.
			$sessions[ $remote_token ] = array(
				'token'    => $remote_token,
				'issued'   => intval( $meta['remote_token_issued'] ?? $now ),
				'expire'   => intval( $meta['remote_token_expires'] ?? 0 ),
				'expires'  => intval( $meta['remote_token_expires'] ?? 0 ),
				'last'     => $now,
				'plugin'   => sanitize_text_field( $meta['remote_last_connect_plugin'] ?? '' ),
				'site'     => $legacy_site,
				'site_url' => $legacy_site_url,
				'ip'       => sanitize_text_field( $meta['remote_last_connect_ip'] ?? '' ),
			);
			$meta_changed = true;
		}

		if ( $meta_changed || $sessions_before !== $sessions ) {
			$meta['remote_tokens'] = self::remoteTokenSessionsNormalize( $sessions );
			$wpdb->update(
				$table_contacts,
				array( 'meta' => maybe_serialize( $meta ) ),
				array( 'id' => $contact_id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		// Legacy expiration already checked above; session expiration checked per entry.

		$access_error = '';
		if ( ! self::contactAccessAllowed( $contact, null, $access_error ) ) return null;

		return $contact;
	}

	/**
	 * Issue a temporary login PIN for a contact. Stored in contact meta with short expiry.
	 * Returns the generated PIN string, or null on failure.
	 *
	 * @param int   $contact_id  The contact row ID.
	 * @param array $options     Plugin options (uses remoteLoginPinExpirationMinutes).
	 * @return string|null  The temporary PIN, or null on failure.
	 */
	static function remoteLoginPinIssue( $contact_id, $options = null ) {
		if ( ! $options ) $options = self::getOptions();

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contact = $wpdb->get_row( $wpdb->prepare(
			"SELECT `meta` FROM `$table_contacts` WHERE `id` = %d LIMIT 1",
			$contact_id
		) );
		if ( ! $contact ) return null;

		$meta = $contact->meta ? unserialize( $contact->meta, array( 'allowed_classes' => false ) ) : array();
		if ( ! is_array( $meta ) ) $meta = array();

		$loginPin = self::pinGenerate( 6 );
		$expMinutes = intval( $options['remoteLoginPinExpirationMinutes'] ?? 15 );
		if ( $expMinutes < 1 ) $expMinutes = 15;

		$meta['remote_login_pin']         = $loginPin;
		$meta['remote_login_pin_issued']  = time();
		$meta['remote_login_pin_expires'] = time() + $expMinutes * MINUTE_IN_SECONDS;

		$wpdb->update(
			$table_contacts,
			array( 'meta' => maybe_serialize( $meta ) ),
			array( 'id' => $contact_id ),
			array( '%s' ),
			array( '%d' )
		);

		return $loginPin;
	}


	/**
	 * Verify a temporary login PIN for a contact. Returns true on match, false otherwise.
	 * On success, clears the temporary PIN (single-use).
	 *
	 * @param int    $contact_id The contact row ID.
	 * @param string $pin        The PIN to verify.
	 * @return object|null  Contact row on success, null on failure or expiry.
	 */
	static function remoteLoginPinVerify( $contact_id, $pin ) {
		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';

		$contact = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `$table_contacts` WHERE `id` = %d AND `confirmed` > 0 LIMIT 1",
			$contact_id
		) );
		if ( ! $contact ) return null;

		$meta = $contact->meta ? unserialize( $contact->meta, array( 'allowed_classes' => false ) ) : array();
		if ( ! is_array( $meta ) ) return null;

		$storedPin = $meta['remote_login_pin'] ?? '';
		if ( ! $storedPin || ! hash_equals( $storedPin, $pin ) ) return null;

		// Check expiration
		$expires = intval( $meta['remote_login_pin_expires'] ?? 0 );
		if ( $expires > 0 && time() > $expires ) return null;

		$access_error = '';
		if ( ! self::contactAccessAllowed( $contact, null, $access_error ) ) return null;

		// Clear the temporary PIN (single-use)
		unset( $meta['remote_login_pin'], $meta['remote_login_pin_issued'], $meta['remote_login_pin_expires'] );
		$wpdb->update(
			$table_contacts,
			array( 'meta' => maybe_serialize( $meta ) ),
			array( 'id' => $contact_id ),
			array( '%s' ),
			array( '%d' )
		);

		return $contact;
	}


	/**
	 * GET /remote/config — Public. Returns site info, form definition, and field definitions.
	 */
	function rest_remote_config( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled on this site.' ), 403 );
		}

		$formName = sanitize_text_field( $options['remoteConnectForm'] ?? 'Register' );
		$form     = null;
		$fieldDefs = array();

			if ( is_array( $options['forms'][ $formName ] ?? null ) && is_string( $options['forms'][ $formName ]['fields'] ?? '' ) ) {
				$formDef = $options['forms'][ $formName ];
			$form = array(
				'name'         => $formName,
				'instructions' => stripslashes( $formDef['instructions'] ?? '' ),
				'terms'        => stripslashes( $formDef['terms'] ?? '' ),
				'termsUrl'     => stripslashes( $formDef['termsUrl'] ?? '' ),
				'unconfirmed'  => stripslashes( $formDef['unconfirmed'] ?? '' ),
			);

			// Build field definitions from the form's field list
			$fieldNames = array_map( 'trim', explode( '|', stripslashes( $formDef['fields'] ?? '' ) ) );
			foreach ( $fieldNames as $fname ) {
				if ( empty( $fname ) ) continue;
				$fdef = array( 'name' => $fname, 'type' => 'text' );
				if ( is_array( $options['fields'][ $fname ] ?? null ) ) {
					$f = $options['fields'][ $fname ];
					$fdef['type']         = $f['type'] ?? 'text';
					$fdef['instructions'] = stripslashes( $f['instructions'] ?? '' );
					$fdef['placeholder']  = stripslashes( $f['placeholder'] ?? '' );
					$fdef['required']     = \VWS_Connect_Registration::required( $f );
					if ( ! empty( $f['options'] ) ) {
						$fdef['options'] = array_map( 'trim', explode( '|', stripslashes( $f['options'] ) ) );
					}
				}
				$fieldDefs[] = $fdef;
				}
			}

			$service_urls = array();
			if ( ! empty( $options['p_videowhisper_support_terms_of_use'] ) ) {
				$u = get_permalink( intval( $options['p_videowhisper_support_terms_of_use'] ) );
				if ( $u ) $service_urls['terms_of_use'] = $u;
			}
			if ( ! empty( $options['p_videowhisper_support_privacy_policy'] ) ) {
				$u = get_permalink( intval( $options['p_videowhisper_support_privacy_policy'] ) );
				if ( $u ) $service_urls['privacy_policy'] = $u;
			}

			$result = array(
				'site_name' => get_bloginfo( 'name' ),
				'site_url'  => home_url(),
				'form'      => $form,
				'fields'    => $fieldDefs,
				'urls'      => $service_urls,
				'enforce_referrer_match'  => ! empty( $options['remoteEnforceReferrerMatch'] ),
				'require_https_referrer'  => ! empty( $options['remoteRequireHTTPSReferrer'] ),
			);

		return self::remoteResponse( $result, 200 );
	}


	/**
	 * POST /remote/register — Create contact + submit form fields. Sends email PIN.
	 */
	function rest_remote_register( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled.' ), 403 );
		}

		// Rate limit: total requests per IP per hour (counts every attempt, including validation failures)
		$ip     = self::get_ip_address();
		$ipHash = md5( $ip );

		$reqKey   = 'vws_rc_req_' . $ipHash;
		$reqLimit = intval( $options['remoteConnectRequestRateLimit'] ?? 30 );
		$reqCount = intval( get_transient( $reqKey ) );
		if ( $reqLimit > 0 && $reqCount >= $reqLimit ) {
			return self::remoteResponse( array( 'error' => 'Registration requests rate limit exceeded. Please wait before retrying.' ), 429 );
		}
		set_transient( $reqKey, $reqCount + 1, HOUR_IN_SECONDS );

		// Rate limit: successful new registrations per IP per hour (only counted on actual contact creation)
		$regKey   = 'vws_rc_reg_' . $ipHash;
		$regLimit = intval( $options['remoteConnectRateLimit'] ?? 5 );
		$regCount = intval( get_transient( $regKey ) );
		if ( $regLimit > 0 && $regCount >= $regLimit ) {
			return self::remoteResponse( array( 'error' => 'Registrations rate limit exceeded for this IP. Please try again later.' ), 429 );
		}
		// $regCount is incremented only after a new contact is successfully inserted — see below.

		if ( strlen( $request->get_body() ) > 262144 ) {
			return self::remoteResponse( array( 'error' => __( 'The registration form submission is too large.', 'live-support-tickets' ) ), 413 );
		}
		$params = $request->is_json_content_type() ? $request->get_json_params() : $request->get_body_params();
		$params = is_array( $params ) ? $params : array();
		$product_error = \VWS_Lifecycle_Connection::validate_product( $params );
		if ( $product_error ) {
			return $product_error;
		}
		$name   = is_string( $params['name'] ?? null ) ? sanitize_text_field( $params['name'] ) : '';
		$email  = is_string( $params['email'] ?? null ) ? sanitize_email( $params['email'] ) : '';
		$formName = sanitize_text_field( $options['remoteConnectForm'] ?? 'Register' );
		$contact_only = \VWS_Lifecycle_Connection::requested( $params );
		$clientSiteUrl = is_string( $params['client_site_url'] ?? null ) ? esc_url_raw( $params['client_site_url'] ) : '';

		// Capture referral URL from HTTP header
		$referrerUrl = '';
		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$referrerUrl = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		} elseif ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
			$referrerUrl = esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) );
		}

		// Enforce HTTPS referrer if required
		if ( ! empty( $options['remoteRequireHTTPSReferrer'] ) && $referrerUrl ) {
			if ( strpos( $referrerUrl, 'https://' ) !== 0 ) {
				return self::remoteResponse( array( 'error' => 'Requests must originate from an HTTPS site.' ), 403 );
			}
		}

		// Enforce referrer matches client_site_url if required
		if ( ! empty( $options['remoteEnforceReferrerMatch'] ) && $clientSiteUrl && $referrerUrl ) {
			$clientHost  = strtolower( wp_parse_url( $clientSiteUrl, PHP_URL_HOST ) ?: '' );
			$refererHost = strtolower( wp_parse_url( $referrerUrl, PHP_URL_HOST ) ?: '' );
			if ( $clientHost && $refererHost ) {
				$clientHost  = str_replace( 'www.', '', $clientHost );
				$refererHost = str_replace( 'www.', '', $refererHost );
				if ( $clientHost !== $refererHost ) {
					return self::remoteResponse( array( 'error' => 'Referrer domain does not match the declared website URL.' ), 403 );
				}
			}
		}

		if ( ! $name || strlen( $name ) < 3 ) {
			return self::remoteResponse( array( 'error' => 'Name is required (min 3 characters).' ), 400 );
		}

		$invalid_name = self::invalidContactName( $name, $options );
		if ( $invalid_name ) {
			return self::remoteResponse( array( 'error' => $invalid_name ), 400 );
		}
		if ( ! is_email( $email ) ) {
			return self::remoteResponse( array( 'error' => 'A valid email address is required.' ), 400 );
		}

		$email_restriction = self::validateEmailRestrictions( $email, $options );
		if ( $email_restriction ) {
			return self::remoteResponse( array( 'error' => $email_restriction ), 400 );
		}

		$clientReturnUrl = is_string( $params['client_return_url'] ?? null ) ? esc_url_raw( $params['client_return_url'] ) : '';

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';

		// Check if contact already exists with this email
		$existing = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `$table_contacts` WHERE `contact` = %s AND `type` = 'email' LIMIT 1",
			$email
		) );

		if ( $existing ) {
			if ( $existing->confirmed ) {
				return self::remoteResponse( array(
					'error'      => 'This email is already registered. Use Login instead to access your account, or register with a different email address.',
					'contact_id' => intval( $existing->id ),
					'confirmed'  => true,
				), 409 );
			}
			// Not yet confirmed — resend confirmation
			$contact_id = intval( $existing->id );
			$pin = $existing->pin;
			$remoteMsg = str_replace( '{code}', $pin, $options['notifyRemoteConfirmMessage'] ?? $options['notifyConfirmMessage'] );
			$confirmUrl = '';
			if ( $clientReturnUrl ) {
				$confirmUrl = add_query_arg( 'confirmation', $pin, $clientReturnUrl );
				$remoteMsg = str_replace( '{url}', $confirmUrl, $remoteMsg );
			} else {
				$remoteMsg = str_replace( '{url}', '', $remoteMsg );
			}
			$remoteHtml = self::notificationHtmlContent( 'notifyRemoteConfirmMessage', $options, array( '{code}' => $pin, '{url}' => $confirmUrl ), $confirmUrl );
			self::notifyContact( $contact_id, $options['notifyRemoteConfirmSubject'] ?? $options['notifyConfirmSubject'], $remoteMsg, $options, true, 0, $remoteHtml, 'register' );
			return self::remoteResponse( array(
				'contact_id' => $contact_id,
				'confirmed'  => false,
				'message'    => 'Confirmation email resent. Check your inbox.',
			), 200 );
		}

		$origin = \VWS_Connect_Registration::origin( $params, $contact_only );
		if ( is_wp_error( $origin ) ) {
			return self::remoteResponse( array( 'error' => $origin->get_error_message() ), 400 );
		}
		$remote_context = self::remoteContext( $origin, array( 'endpoint' => 'remote_register' ) );
		$registration   = null;
		if ( $contact_only ) {
			$registration = \VWS_Connect_Registration::submission( $origin['client_plugin'], $params, $options );
			if ( is_wp_error( $registration ) ) {
				return $registration;
			}
			$fields = $registration['fields'];
		} else {
			$fields = \VWS_Connect_Registration::legacy_submission( $formName, $params['fields'] ?? array(), $options );
			if ( is_wp_error( $fields ) ) {
				return self::remoteResponse( array( 'error' => $fields->get_error_message() ), $fields->get_error_data()['status'] );
			}
		}

		// Pre-check: if Website field provided, check if account name already exists
		if ( ! $contact_only && ! empty( $fields['Website'] ) && is_string( $fields['Website'] ) ) {
			$checkWebsite = trim( $fields['Website'] );
			if ( substr( $checkWebsite, 0, 7 ) !== 'http://' && substr( $checkWebsite, 0, 8 ) !== 'https://' ) {
				$checkWebsite = 'https://' . $checkWebsite;
			}
			$checkDomain = wp_parse_url( $checkWebsite, PHP_URL_HOST );
			if ( $checkDomain ) {
				$checkDomain = str_replace( 'www.', '', $checkDomain );
				if ( strlen( $checkDomain ) > 32 ) $checkDomain = substr( $checkDomain, 0, 32 );
				// Check external accounts DB for existing account with this domain
				if ( ( $options['accounts_db'] ?? '' ) && ( $options['accounts_host'] ?? '' ) ) {
					$mqCheck = self::openAccountsDatabase( $options );
					if ( ! $mqCheck->connect_errno ) {
						$stmtCheck = $mqCheck->prepare( "SELECT `id`, `contactId` FROM `accounts` WHERE `name` = ?" );
						$stmtCheck->bind_param( 's', $checkDomain );
						$stmtCheck->execute();
						$existingAcct = $stmtCheck->get_result()->fetch_assoc();
						$stmtCheck->close();
						$mqCheck->close();
						if ( $existingAcct ) {
							return self::remoteResponse( array(
								'error' => 'An account already exists for domain ' . $checkDomain . '. If this is your website, use Login with the email you originally registered with, or contact support for assistance.',
							), 409 );
						}
					}
				}
			}
		}

		// Build meta
		$meta = array();
		$meta['created_ip']       = $ip;
		$meta['created_location'] = self::ip2location( $ip );
		$meta['created_by']       = 'remote_connect';
		$meta['remote_created_time'] = intval( $remote_context['time'] ?? time() );
		if ( ! empty( $remote_context['plugin'] ) ) {
			$meta['remote_created_plugin'] = sanitize_text_field( $remote_context['plugin'] );
		}
		if ( ! empty( $remote_context['site_url'] ) ) {
			$meta['remote_created_site_url'] = esc_url_raw( $remote_context['site_url'] );
		}
		if ( ! empty( $remote_context['ip'] ) ) {
			$meta['remote_created_ip'] = sanitize_text_field( $remote_context['ip'] );
		}
		if ( ! empty( $remote_context['endpoint'] ) ) {
			$meta['remote_created_endpoint'] = sanitize_text_field( $remote_context['endpoint'] );
		}
		if ( $referrerUrl )   $meta['referrer_url']    = $referrerUrl;
		$meta['client_plugin']   = $origin['client_plugin'];
		$meta['client_site_url'] = $origin['client_site_url'];

		// Save form fields
		if ( is_array( $fields ) && ! empty( $fields ) ) {
			$mFields = array();
			foreach ( $fields as $key => $value ) {
				$sKey = sanitize_text_field( $key );
				// The existing field reader accepts JSON lists as well as older comma-separated answers.
				$mFields[ $sKey ] = is_array( $value ) && preg_grep( '/,/', $value )
					? wp_json_encode( $value )
					: self::prepareFieldValueForStorage( $sKey, $value, $options );
			}
			$meta['fields'] = $mFields;
		}

		$meta['forms'] = $contact_only ? array() : array( $formName => time() );
		if ( $registration ) {
			$meta['connect_registration_form'] = $registration['name'];
		}
		$metaS = maybe_serialize( $meta );

		$pin = self::pinGenerate();
		$wpdb->insert( $table_contacts, array(
			'uid'     => 0,
			'name'    => $name,
			'contact' => $email,
			'type'    => 'email',
			'pin'     => $pin,
			'created' => time(),
			'meta'    => $metaS,
		), array( '%d', '%s', '%s', '%s', '%s', '%d', '%s' ) );
		$contact_id = $wpdb->insert_id;

		if ( ! $contact_id ) {
			return self::remoteResponse( array( 'error' => 'Failed to create contact.' ), 500 );
		}

		// Count this successful registration against the IP registration rate limit.
		set_transient( $regKey, $regCount + 1, HOUR_IN_SECONDS );

		// Update lform timestamp
		$wpdb->update( $table_contacts, array( 'lform' => time() ), array( 'id' => $contact_id ), array( '%d' ), array( '%d' ) );

		// Send confirmation email
		$remoteMsg = str_replace( '{code}', $pin, $options['notifyRemoteConfirmMessage'] ?? $options['notifyConfirmMessage'] );
		$confirmUrl = '';
		if ( $clientReturnUrl ) {
			$confirmUrl = add_query_arg( 'confirmation', $pin, $clientReturnUrl );
			$remoteMsg = str_replace( '{url}', $confirmUrl, $remoteMsg );
		} else {
			$remoteMsg = str_replace( '{url}', '', $remoteMsg );
		}
		$remoteHtml = self::notificationHtmlContent( 'notifyRemoteConfirmMessage', $options, array( '{code}' => $pin, '{url}' => $confirmUrl ), $confirmUrl );
		self::notifyContact( $contact_id, $options['notifyRemoteConfirmSubject'] ?? $options['notifyConfirmSubject'], $remoteMsg, $options, true, 0, $remoteHtml, 'register' );

		self::log( 'rest_remote_register: contact ' . $contact_id . ' created for ' . $email, 4, $options );

		return self::remoteResponse( array(
			'contact_id' => $contact_id,
			'confirmed'  => false,
			'message'    => 'Contact created. Check your email for a confirmation code.',
		), 200 );
	}


	/**
	 * POST /remote/confirm — Verify email PIN. Triggers account creation. Returns settings.
	 */
	function rest_remote_confirm( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled.' ), 403 );
		}

		$params     = $request->get_params();
		$product_error = \VWS_Lifecycle_Connection::validate_product( $params );
		if ( $product_error ) {
			return $product_error;
		}
		$contact_id = intval( $params['contact_id'] ?? 0 );
		$email      = sanitize_email( $params['email'] ?? '' );
		$pin        = trim( sanitize_text_field( $params['pin'] ?? '' ) );
		$clientSiteUrl = esc_url_raw( $params['client_site_url'] ?? '' );
		$remote_context = self::remoteContext( $params, array( 'endpoint' => 'remote_confirm' ) );

		if ( ( ! $contact_id && ! $email ) || ! $pin ) {
			return self::remoteResponse( array( 'error' => 'pin and either contact_id or email are required.' ), 400 );
		}

		// IP-based cooldown
		if ( ! self::timeTo( 'remoteConfirm_' . self::get_ip_address(), 10, $options ) ) {
			return self::remoteResponse( array( 'error' => 'Please wait before retrying.' ), 429 );
		}

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';

		// Try permanent PIN match first (contact_id+pin or email+pin)
		$contact = null;
		$usedTempPin = false;
		if ( $contact_id ) {
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE `id` = %d AND `pin` = %s LIMIT 1",
				$contact_id, $pin
			) );
			// If permanent PIN didn't match, try temporary login PIN
			if ( ! $contact ) {
				$contact = self::remoteLoginPinVerify( $contact_id, $pin );
				if ( $contact ) $usedTempPin = true;
			}
		} else {
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE `contact` = %s AND `type` = 'email' AND `pin` = %s LIMIT 1",
				$email, $pin
			) );
			// If permanent PIN didn't match, try temporary login PIN by email lookup
			if ( ! $contact ) {
				$candidate = $wpdb->get_row( $wpdb->prepare(
					"SELECT * FROM `$table_contacts` WHERE `contact` = %s AND `type` = 'email' AND `confirmed` > 0 LIMIT 1",
					$email
				) );
				if ( $candidate ) {
					$verified = self::remoteLoginPinVerify( intval( $candidate->id ), $pin );
					if ( $verified ) {
						$contact = $verified;
						$usedTempPin = true;
					}
				}
			}
			if ( $contact ) {
				$contact_id = intval( $contact->id );
			}
		}

		if ( ! $contact ) {
			return self::remoteResponse( array( 'error' => 'Contact not found or PIN incorrect.' ), 404 );
		}

		$contact_access_error = '';
		if ( ! self::contactAccessAllowed( $contact, $options, $contact_access_error ) ) {
			return self::remoteResponse( array( 'error' => $contact_access_error ), 403 );
		}

		$meta = $contact->meta ? unserialize( $contact->meta, array( 'allowed_classes' => false ) ) : array();
		if ( ! is_array( $meta ) ) $meta = array();
		if ( empty( $remote_context['plugin'] ) && ! empty( $meta['client_plugin'] ) ) {
			$remote_context['plugin'] = sanitize_text_field( $meta['client_plugin'] );
		}
		if ( empty( $remote_context['site_url'] ) && ! empty( $meta['client_site_url'] ) ) {
			$remote_context['site_url'] = esc_url_raw( $meta['client_site_url'] );
		}
		$formOutput = '';

		if ( ! $contact->confirmed ) {
			// Confirm the contact (initial registration — permanent PIN was used)
			$meta['confirmed_ip']       = self::get_ip_address();
			$meta['confirmed_location'] = self::ip2location( $meta['confirmed_ip'] );
			$metaS = maybe_serialize( $meta );

			$wpdb->update(
				$table_contacts,
				array( 'confirmed' => time(), 'meta' => $metaS ),
				array( 'id' => $contact_id ),
				array( '%d', '%s' ),
				array( '%d' )
			);

			// Run form actions (account creation, etc.)
			$formOutput = '';
			$mForms = \VWS_Lifecycle_Connection::requested( $params ) ? array() : ( $meta['forms'] ?? array() );
			foreach ( $mForms as $formName => $time ) {
				$formOutput .= self::formActions( $formName, $contact_id, $options, array( 'remote_context' => $remote_context ) );
			}

			self::log( 'rest_remote_confirm: contact #' . intval( $contact_id ) . ' confirmed.', 4, $options );
		}

		\VWS_Conversation_Status::for_contact( (int) $contact_id );

		// Optional non-streaming connections receive a site-bound read scope, never account credentials.
		if ( \VWS_Lifecycle_Connection::requested( $params ) ) { return \VWS_Lifecycle_Connection::issue( $contact, $params ); }

		// Fetch accounts for this contact
		$accounts = self::remoteGetAccounts( $contact_id, $options );

		// Issue a remote session token (replaces PIN for subsequent API calls)
		$tokenData = self::remoteTokenIssue( $contact_id, $options, $remote_context );

		$latest_account = ! empty( $accounts[0] ) && is_array( $accounts[0] ) ? $accounts[0] : array();
		self::remoteContactUsageTouch(
			$contact_id,
			$remote_context,
			$options,
			array(
				'account_id'   => intval( $latest_account['id'] ?? 0 ),
				'account_name' => sanitize_text_field( $latest_account['name'] ?? '' ),
			)
		);

		$result = array(
			'confirmed'      => true,
			'contact_id'     => $contact_id,
			'contact_pin'    => $contact->pin,
			'contact_name'   => sanitize_text_field( $contact->name ?? '' ),
			'contact_email'  => ( 'email' === ( $contact->type ?? '' ) ) ? sanitize_email( $contact->contact ?? '' ) : '',
			'accounts'       => $accounts,
			'accounts_limit' => self::contactAccountsLimit( $contact, $options ),
			'accounts_quota' => self::contactAccountsQuota( $contact, $options ),
		);

		if ( $tokenData ) {
			$result['remote_token']         = $tokenData['remote_token'];
			$result['remote_token_expires'] = $tokenData['remote_token_expires'];
		}

		// Org info from remote accounts DB.
		$org_id = intval( $contact->organizationId ?? 0 );
		if ( $org_id > 0 && ! empty( $options['accounts_db'] ) && ! empty( $options['accounts_host'] ) ) {
			$mqOrg = self::openAccountsDatabase( $options );
			if ( ! $mqOrg->connect_errno ) {
				$stmtOrg = $mqOrg->prepare(
					"SELECT o.`id`, o.`name` AS org_name, op.`name` AS plan_name, op.`properties` AS plan_properties
					 FROM `organizations` o
					 LEFT JOIN `organizationPlans` op ON o.`organizationPlanId` = op.`id`
					 WHERE o.`id` = ? LIMIT 1"
				);
				if ( $stmtOrg ) {
					$stmtOrg->bind_param( 'i', $org_id );
					$stmtOrg->execute();
					$orgRow = $stmtOrg->get_result()->fetch_assoc();
					$stmtOrg->close();
					if ( $orgRow ) {
						$orgPlanProps = json_decode( $orgRow['plan_properties'] ?? '{}', true );
						$result['organization_name']             = sanitize_text_field( $orgRow['org_name'] ?? '' );
						$result['organization_id']               = $org_id;
						$result['organization_plan_name']        = sanitize_text_field( $orgRow['plan_name'] ?? '' );
						$result['organization_plan_properties']  = is_array( $orgPlanProps ) ? $orgPlanProps : array();
					}
				}
				$mqOrg->close();
			}
		}

		// If no accounts found, provide a helpful warning
		if ( empty( $accounts ) ) {
			$warning = '';
			if ( ! empty( $formOutput ) ) {
				$warning = wp_strip_all_tags( $formOutput );
			} else {
				$warning = 'No accounts found for this contact. Account provisioning may not be configured, or the account could not be created.';
			}
			$result['warning'] = $warning;

			// Check if an account exists for the client's domain but belongs to a different contact
			$domainToCheck = '';
			if ( $clientSiteUrl ) {
				$domainToCheck = wp_parse_url( $clientSiteUrl, PHP_URL_HOST );
				if ( $domainToCheck ) $domainToCheck = str_replace( 'www.', '', $domainToCheck );
			} elseif ( ! empty( $meta['client_site_url'] ) ) {
				$domainToCheck = wp_parse_url( $meta['client_site_url'], PHP_URL_HOST );
				if ( $domainToCheck ) $domainToCheck = str_replace( 'www.', '', $domainToCheck );
			} elseif ( ! empty( $meta['fields']['Website'] ) ) {
				$ws = trim( $meta['fields']['Website'] );
				if ( substr( $ws, 0, 7 ) !== 'http://' && substr( $ws, 0, 8 ) !== 'https://' ) $ws = 'https://' . $ws;
				$domainToCheck = wp_parse_url( $ws, PHP_URL_HOST );
				if ( $domainToCheck ) $domainToCheck = str_replace( 'www.', '', $domainToCheck );
			}

			if ( $domainToCheck && ( $options['accounts_db'] ?? '' ) && ( $options['accounts_host'] ?? '' ) ) {
				if ( strlen( $domainToCheck ) > 32 ) $domainToCheck = substr( $domainToCheck, 0, 32 );
				$mqC = self::openAccountsDatabase( $options );
				if ( ! $mqC->connect_errno ) {
					$stmtC = $mqC->prepare( "SELECT `id`, `contactId` FROM `accounts` WHERE `name` = ?" );
					$stmtC->bind_param( 's', $domainToCheck );
					$stmtC->execute();
					$existAcct = $stmtC->get_result()->fetch_assoc();
					$stmtC->close();
					$mqC->close();
					if ( $existAcct && intval( $existAcct['contactId'] ) !== $contact_id ) {
						$result['warning'] = 'An account already exists for ' . $domainToCheck . ' but it belongs to a different contact. Use Request Reminder to receive a login PIN for the original registration email.';
						$result['account_exists_domain'] = $domainToCheck;
					}
				}
			}
		}

		// If exactly one account, include its settings
		if ( count( $accounts ) === 1 ) {
			$result['settings'] = self::remoteGetSettings( $accounts[0]['token'], $options );
		}

		// Include service page URLs so client plugins can display them immediately.
		$service_urls = array();
		if ( ! empty( $options['p_videowhisper_support_terms_of_use'] ) ) {
			$u = get_permalink( intval( $options['p_videowhisper_support_terms_of_use'] ) );
			if ( $u ) $service_urls['terms_of_use'] = $u;
		}
		if ( ! empty( $options['p_videowhisper_support_privacy_policy'] ) ) {
			$u = get_permalink( intval( $options['p_videowhisper_support_privacy_policy'] ) );
			if ( $u ) $service_urls['privacy_policy'] = $u;
		}
		if ( ! empty( $options['appURL'] ) ) {
			$service_urls['support'] = esc_url_raw( $options['appURL'] );
		} elseif ( ! empty( $options['p_videowhisper_support'] ) ) {
			$u = get_permalink( intval( $options['p_videowhisper_support'] ) );
			if ( $u ) $service_urls['support'] = $u;
		}
		if ( ! empty( $service_urls ) ) {
			$result['urls'] = $service_urls;
		}

		return self::remoteResponse( $result, 200 );
	}


	/**
	 * POST /remote/login — Send a login PIN to an existing contact by email.
	 */
	function rest_remote_login( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled.' ), 403 );
		}

		// Rate limit per IP
		$ip = self::get_ip_address();
		$loginIPLimit = intval( $options['remoteLoginRateLimitIP'] ?? 10 );
		$loginIPKey = 'vws_rc_login_ip_' . md5( $ip );
		$loginIPCount = intval( get_transient( $loginIPKey ) );
		if ( $loginIPLimit > 0 && $loginIPCount >= $loginIPLimit ) {
			return self::remoteResponse( array( 'error' => 'Too many login requests from this IP. Please try again later.' ), 429 );
		}

		$params = $request->get_params();
		$email  = sanitize_email( $params['email'] ?? '' );
		$clientReturnUrl = esc_url_raw( $params['client_return_url'] ?? '' );

		if ( ! is_email( $email ) ) {
			return self::remoteResponse( array( 'error' => 'A valid email address is required.' ), 400 );
		}

		// Rate limit
		if ( ! self::timeTo( 'remoteLogin_' . md5( $email ), 60, $options ) ) {
			return self::remoteResponse( array( 'error' => 'Login PIN was already sent recently. Check your email.' ), 429 );
		}

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';

		$contact = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `$table_contacts` WHERE `contact` = %s AND `type` = 'email' AND `confirmed` > 0 LIMIT 1",
			$email
		) );

		if ( ! $contact ) {
			// Don't reveal whether email exists — generic success message
			return self::remoteResponse( array( 'message' => 'If an account with that email exists, a login PIN has been sent.' ), 200 );
		}

		$contact_access_error = '';
		if ( ! self::contactAccessAllowed( $contact, $options, $contact_access_error ) ) {
			return self::remoteResponse( array( 'error' => $contact_access_error ), 403 );
		}

		$contact_id = intval( $contact->id );

		// Increment IP counter
		set_transient( $loginIPKey, $loginIPCount + 1, HOUR_IN_SECONDS );

		// Generate a temporary login PIN (do not expose the permanent contact PIN)
		$loginPin = self::remoteLoginPinIssue( $contact_id, $options );
		if ( ! $loginPin ) {
			return self::remoteResponse( array( 'error' => 'Failed to generate login PIN.' ), 500 );
		}

		$loginMsg = str_replace( '{code}', $loginPin, $options['notifyRemoteLoginMessage'] ?? $options['notifyRemoteConfirmMessage'] ?? '{code}' );
		$confirmUrl = '';
		if ( $clientReturnUrl ) {
			$confirmUrl = add_query_arg(
				array(
					'confirmation' => $loginPin,
					'email'        => $email,
				),
				$clientReturnUrl
			);
			$loginMsg = str_replace( '{url}', $confirmUrl, $loginMsg );
		} else {
			$loginMsg = str_replace( '{url}', '', $loginMsg );
		}
		$loginHtml = self::notificationHtmlContent( 'notifyRemoteLoginMessage', $options, array( '{code}' => $loginPin, '{url}' => $confirmUrl ), $confirmUrl );
		self::notifyContact( $contact_id, $options['notifyRemoteLoginSubject'] ?? __( 'Login PIN', 'live-support-tickets' ), $loginMsg, $options, true, 0, $loginHtml, 'login' );

		$expMinutes = intval( $options['remoteLoginPinExpirationMinutes'] ?? 15 );

		return self::remoteResponse( array(
			'contact_id' => $contact_id,
			'message'    => 'Login PIN has been sent to your email. It expires in ' . $expMinutes . ' minutes.',
		), 200 );
	}


	/**
	 * POST /remote/accounts — List accounts for an authenticated contact.
	 */
	function rest_remote_accounts( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled.' ), 403 );
		}

		$params       = $request->get_params();
		$contact_id   = intval( $params['contact_id'] ?? 0 );
		$pin          = trim( sanitize_text_field( $params['pin'] ?? '' ) );
		$remote_token = trim( sanitize_text_field( $params['remote_token'] ?? '' ) );
		$remote_context = self::remoteContext( $params, array( 'endpoint' => 'remote_accounts' ) );

		if ( ! $contact_id || ( ! $pin && ! $remote_token ) ) {
			return self::remoteResponse( array( 'error' => 'Authentication required.' ), 401 );
		}

		$contact = null;

		// Prefer remote_token over PIN
		if ( $remote_token ) {
			$contact = self::remoteTokenVerify( $contact_id, $remote_token );
			if ( ! $contact ) {
				return self::remoteResponse( array( 'error' => 'Remote token invalid or expired. Please request a new login PIN.', 'token_expired' => true ), 401 );
			}
		} else {
			// Legacy PIN-based auth
			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT id, confirmed FROM `$table_contacts` WHERE `id` = %d AND `pin` = %s LIMIT 1",
				$contact_id, $pin
			) );
			if ( ! $contact || ! $contact->confirmed ) {
				return self::remoteResponse( array( 'error' => 'Invalid credentials or unconfirmed contact.' ), 401 );
			}

			$contact_access_error = '';
			if ( ! self::contactAccessAllowed( $contact, $options, $contact_access_error ) ) {
				return self::remoteResponse( array( 'error' => $contact_access_error ), 403 );
			}
		}

		$accounts = self::remoteGetAccounts( $contact_id, $options );
		$latest_account = ! empty( $accounts[0] ) && is_array( $accounts[0] ) ? $accounts[0] : array();
		self::remoteContactUsageTouch(
			$contact_id,
			$remote_context,
			$options,
			array(
				'account_id'   => intval( $latest_account['id'] ?? 0 ),
				'account_name' => sanitize_text_field( $latest_account['name'] ?? '' ),
			)
		);

		return self::remoteResponse( array(
			'accounts'       => $accounts,
			'accounts_limit' => self::contactAccountsLimit( $contact, $options ),
			'accounts_quota' => self::contactAccountsQuota( $contact, $options ),
		), 200 );
	}


	/**
	 * POST /remote/account_new — Create a new account for an authenticated contact.
	 * Requires: contact_id, remote_token (or pin), website.
	 * Enforces accountsLimit.
	 */
	function rest_remote_account_new( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled.' ), 403 );
		}

		$params       = $request->get_params();
		$contact_id   = intval( $params['contact_id'] ?? 0 );
		$remote_token = trim( sanitize_text_field( $params['remote_token'] ?? '' ) );
		$pin          = trim( sanitize_text_field( $params['pin'] ?? '' ) );
		$website      = trim( sanitize_text_field( $params['website'] ?? '' ) );
		$remote_context = self::remoteContext( $params, array( 'endpoint' => 'remote_account_new' ) );

		if ( ! $contact_id || ( ! $pin && ! $remote_token ) ) {
			return self::remoteResponse( array( 'error' => 'Authentication required.' ), 401 );
		}

		// Authenticate contact
		$contact = null;
		if ( $remote_token ) {
			$contact = self::remoteTokenVerify( $contact_id, $remote_token );
			if ( ! $contact ) {
				return self::remoteResponse( array( 'error' => 'Remote token invalid or expired.', 'token_expired' => true ), 401 );
			}
		} else {
			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE `id` = %d AND `pin` = %s LIMIT 1",
				$contact_id, $pin
			) );
			if ( ! $contact || ! $contact->confirmed ) {
				return self::remoteResponse( array( 'error' => 'Invalid credentials or unconfirmed contact.' ), 401 );
			}

			$contact_access_error = '';
			if ( ! self::contactAccessAllowed( $contact, $options, $contact_access_error ) ) {
				return self::remoteResponse( array( 'error' => $contact_access_error ), 403 );
			}
		}

		if ( ! $website ) {
			return self::remoteResponse( array( 'error' => 'Website field is required.' ), 400 );
		}

		// Capture referral URL from HTTP header
		$referrerUrl = '';
		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$referrerUrl = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		} elseif ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
			$referrerUrl = esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) );
		}

		// Enforce HTTPS referrer if required
		if ( ! empty( $options['remoteRequireHTTPSReferrer'] ) && $referrerUrl ) {
			if ( strpos( $referrerUrl, 'https://' ) !== 0 ) {
				return self::remoteResponse( array( 'error' => 'Requests must originate from an HTTPS site.' ), 403 );
			}
		}

		// Enforce referrer matches website if required
		if ( ! empty( $options['remoteEnforceReferrerMatch'] ) && $website && $referrerUrl ) {
			$websiteHost = strtolower( wp_parse_url( ( strpos( $website, '://' ) === false ? 'https://' : '' ) . $website, PHP_URL_HOST ) ?: '' );
			$refererHost = strtolower( wp_parse_url( $referrerUrl, PHP_URL_HOST ) ?: '' );
			if ( $websiteHost && $refererHost ) {
				$websiteHost = str_replace( 'www.', '', $websiteHost );
				$refererHost = str_replace( 'www.', '', $refererHost );
				if ( $websiteHost !== $refererHost ) {
					return self::remoteResponse( array( 'error' => 'Website domain does not match the referrer. Account must be for the requesting site.' ), 403 );
				}
			}
		}

		// Build a minimal form structure for formAccount()
		$form = array(
			'fields' => array(
				'Website' => array( 'value' => $website ),
			),
		);

		if ( array_key_exists( 'proposed_name', $params ) ) {
			$name = apply_filters( 'vws_crm_named_account_v1', null, $params['proposed_name'], $params['client_plugin'] ?? null, $website );
			if ( ! $remote_token || ! is_string( $name ) || '' === $name ) {
				return self::remoteResponse( array( 'error' => __( 'The proposed account name must match the plugin and installation domain.', 'live-support-tickets' ) ), 400 );
			}
			try {
				$result = \VWS_Lifecycle::create_from_form( $contact_id, $form, $options, $name, $params['client_plugin'] );
			} catch ( \VWS_Lifecycle_Error $error ) {
				return self::remoteResponse( array( 'error' => $error->getMessage() ), $error->getCode() );
			}
			if ( null === $result ) {
				return self::remoteResponse( array( 'error' => __( 'Named trial accounts are unavailable with the current provider configuration.', 'live-support-tickets' ) ), 409 );
			}
		} else {
			$result = self::formAccount( $contact_id, $form, $options, array( 'remote_context' => $remote_context, 'structured' => true ) );
		}

		// formAccount returns a string — success starts with "Account created"
		if ( ! $result || ( is_string( $result ) && strpos( $result, 'Account created' ) === false ) ) {
			$response = array( 'error' => $result ?: 'Account creation failed.' );
			// If account already exists for this domain, include domain so client can offer reminder/login
			if ( is_string( $result ) && strpos( $result, 'Account already exists for domain' ) !== false ) {
				$response['account_exists_domain'] = $website;
			}
			return self::remoteResponse( $response, 400 );
		}

		// Success — return updated accounts list
		$accounts = self::remoteGetAccounts( $contact_id, $options );
		$domain_name = '';
		$website_url = $website;
		if ( $website_url && strpos( $website_url, '://' ) === false ) {
			$website_url = 'https://' . $website_url;
		}
		$domain_name = wp_parse_url( $website_url, PHP_URL_HOST );
		if ( $domain_name ) {
			$domain_name = str_replace( 'www.', '', strtolower( $domain_name ) );
		}

		$linked_account = array();
		if ( is_array( $result ) && ! empty( $result['account_id'] ) ) { foreach ( $accounts as $candidate ) { if ( (int) $candidate['id'] === $result['account_id'] ) { $linked_account = $candidate; break; } } }
		if ( $domain_name && empty( $linked_account ) ) {
			foreach ( $accounts as $candidate_account ) {
				if ( strtolower( sanitize_text_field( $candidate_account['name'] ?? '' ) ) === $domain_name ) {
					$linked_account = $candidate_account;
					break;
				}
			}
		}
		if ( empty( $linked_account ) && ! empty( $accounts[0] ) && is_array( $accounts[0] ) ) {
			$linked_account = $accounts[0];
		}

		self::remoteContactUsageTouch(
			$contact_id,
			$remote_context,
			$options,
			array(
				'account_id'   => intval( $linked_account['id'] ?? 0 ),
				'account_name' => sanitize_text_field( $linked_account['name'] ?? '' ),
			)
		);
			return self::remoteResponse( array(
				'accounts'       => $accounts,
				'accounts_limit' => self::contactAccountsLimit( $contact, $options ),
			'accounts_quota' => self::contactAccountsQuota( $contact, $options ),
				'account'        => $linked_account,
				'settings'       => ! empty( $linked_account['token'] ) ? self::remoteGetSettings( $linked_account['token'], $options ) : array(),
				'message'        => is_array( $result ) ? $result['message'] : $result,
			), 200 );
	}


	/**
	 * POST /remote/settings — Get account settings by token.
	 */
	function rest_remote_settings( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled.' ), 403 );
		}

		$params       = $request->get_params();
		$token        = sanitize_text_field( trim( $params['token'] ?? '' ) );
		$contact_id   = intval( $params['contact_id'] ?? 0 );
		$remote_token = trim( sanitize_text_field( $params['remote_token'] ?? '' ) );
		$remote_context = self::remoteContext( $params, array( 'endpoint' => 'remote_settings' ) );

		if ( ! $token ) {
			return self::remoteResponse( array( 'error' => 'Account token is required.' ), 400 );
		}

		// If remote_token provided, verify it (allows client to detect expiration on Sync)
		if ( $contact_id && $remote_token ) {
			$contact = self::remoteTokenVerify( $contact_id, $remote_token );
			if ( ! $contact ) {
				return self::remoteResponse( array( 'error' => 'Remote token expired. Please request a new login PIN.', 'token_expired' => true ), 401 );
			}
		}

		$account_access = self::accountTokenAccessAllowed( $token, $options );
		if ( ! $account_access['ok'] ) {
			return self::remoteResponse( array( 'error' => $account_access['error'] ), intval( $account_access['status'] ) );
		}

		$owner_contact_id = intval( $account_access['contact']->id ?? 0 );
		$account_name     = sanitize_text_field( $account_access['account']['name'] ?? '' );
		$account_id       = intval( $account_access['account']['id'] ?? 0 );

		self::remoteAccountUsageTouchByToken( $token, $remote_context, $owner_contact_id, $options );
		self::remoteContactUsageTouch(
			$contact_id ? $contact_id : $owner_contact_id,
			$remote_context,
			$options,
			array(
				'account_id'   => $account_id,
				'account_name' => $account_name,
			)
		);

		$settings = self::remoteGetSettings( $token, $options );
		if ( ! $settings ) {
			return self::remoteResponse( array( 'error' => 'Account not found or database not configured.' ), 404 );
		}

        $callback_fingerprints = $settings['_callback_fingerprints'] ?? array();
        $callback_hosts = array();
        if ( $contact_id && $remote_token && $contact_id === $owner_contact_id ) {
            $properties = json_decode( $account_access['account']['properties'] ?? '', true );
            foreach ( array_keys( $callback_fingerprints ) as $property ) {
                $value = $properties[ $property ] ?? '';
                $host = is_string( $value ) ? wp_parse_url( $value, PHP_URL_HOST ) : '';
                if ( is_string( $host ) && filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) $callback_hosts[ $property ] = $host;
            }
        }
        unset( $settings['_callback_fingerprints'] );
		// Also return account info for display (contact, plan)
		$account_info = self::remoteGetAccountInfo( $token, $options );

			$response = array(
				'settings'  => $settings,
                // This release logs only property names during remote/push.
                'private_callback_push' => true,
                'callback_fingerprints' => $callback_fingerprints,
                'callback_hosts' => $callback_hosts,
				'sync_time' => time(),
			);
			$service_urls = array();
			if ( ! empty( $options['p_videowhisper_support_terms_of_use'] ) ) {
				$u = get_permalink( intval( $options['p_videowhisper_support_terms_of_use'] ) );
				if ( $u ) $service_urls['terms_of_use'] = $u;
			}
			if ( ! empty( $options['p_videowhisper_support_privacy_policy'] ) ) {
				$u = get_permalink( intval( $options['p_videowhisper_support_privacy_policy'] ) );
				if ( $u ) $service_urls['privacy_policy'] = $u;
			}
			$response['urls'] = $service_urls;
			if ( $account_info ) {
				$response['account'] = $account_info;
			}

		// Include remote_token expiration info for client display
		if ( $contact_id ) {
			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$cRow = $wpdb->get_row( $wpdb->prepare(
				"SELECT `meta` FROM `$table_contacts` WHERE `id` = %d LIMIT 1",
				$contact_id
			) );
			if ( $cRow ) {
				$cMeta = $cRow->meta ? unserialize( $cRow->meta, array( 'allowed_classes' => false ) ) : array();
				if ( is_array( $cMeta ) ) {
					$response['remote_token_expires'] = intval( $cMeta['remote_token_expires'] ?? 0 );
				}
			}
		}

		return self::remoteResponse( $response, 200 );
	}


	/**
	 * POST /remote/push — Push local settings to an account's properties.
	 */
	function rest_remote_push( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled.' ), 403 );
		}

		$params     = $request->get_params();
		$token      = sanitize_text_field( trim( $params['token'] ?? '' ) );
		$properties = $params['properties'] ?? array();
		$remote_context = self::remoteContext( $params, array( 'endpoint' => 'remote_push' ) );

		if ( ! $token ) {
			return self::remoteResponse( array( 'error' => 'Account token is required.' ), 400 );
		}

		$account_access = self::accountTokenAccessAllowed( $token, $options );
		if ( ! $account_access['ok'] ) {
			return self::remoteResponse( array( 'error' => $account_access['error'] ), intval( $account_access['status'] ) );
		}
		if ( ! is_array( $properties ) || empty( $properties ) ) {
			return self::remoteResponse( array( 'error' => 'Properties object is required.' ), 400 );
		}

		if ( ! ( $options['accounts_db'] ?? '' ) || ! ( $options['accounts_host'] ?? '' ) ) {
			return self::remoteResponse( array( 'error' => 'Accounts database not configured.' ), 500 );
		}

		// Allowed properties whitelist
		$allowedKeys = array_map( 'trim', explode( '|', $options['remoteConnectAcceptProperties'] ?? 'streamUrl|notifyUrl' ) );
		// Server-owned media entitlements and endpoint discovery are never writable
		// by Remote Connect, even if a legacy administrator allowlist includes them.
		$allowedKeys = array_diff( $allowedKeys, array( 'streamingMedia', 'streamingMediaControl', 'vwlsFreeServerPilot' ) );

		$mysqli = self::openAccountsDatabase( $options );
		if ( $mysqli->connect_errno ) {
			return self::remoteResponse( array( 'error' => 'Database connection failed.' ), 500 );
		}

		$stmt = $mysqli->prepare( "SELECT * FROM `accounts` WHERE `token` = ?" );
		$stmt->bind_param( 's', $token );
		$stmt->execute();
		$account = $stmt->get_result()->fetch_assoc();
		$stmt->close();

		if ( ! $account ) {
			$mysqli->close();
			return self::remoteResponse( array( 'error' => 'Account not found.' ), 404 );
		}

		$owner_contact_id = intval( $account['contactId'] ?? 0 );

		$acctProperties = $account['properties'] ? json_decode( $account['properties'], true ) : array();
		if ( ! is_array( $acctProperties ) ) $acctProperties = array();

			$updated = array();
			$ignored = array();
			foreach ( $properties as $key => $value ) {
				$sKey = sanitize_text_field( $key );
				if ( in_array( $sKey, $allowedKeys, true ) ) {
					$acctProperties[ $sKey ] = sanitize_text_field( $value );
					$updated[ $sKey ] = $acctProperties[ $sKey ];
				} else {
					$ignored[ $sKey ] = 'Property is not accepted by Remote Connect.';
				}
			}

		if ( ! empty( $updated ) ) {
			$propsJson = wp_json_encode( $acctProperties );
			$stmtU = $mysqli->prepare( "UPDATE `accounts` SET `properties` = ? WHERE `id` = ?" );
			$accountId = $account['id'];
			$stmtU->bind_param( 'si', $propsJson, $accountId );
			$stmtU->execute();
			$stmtU->close();

			self::updateAccountsAPI( $options );
		}

		$mysqli->close();

		self::remoteAccountUsageTouchByToken( $token, $remote_context, $owner_contact_id, $options );
		if ( $owner_contact_id ) {
			self::remoteContactUsageTouch(
				$owner_contact_id,
				$remote_context,
				$options,
				array(
					'account_id'   => intval( $account['id'] ?? 0 ),
					'account_name' => sanitize_text_field( $account['name'] ?? '' ),
				)
			);
		}

			self::log( 'rest_remote_push: account ' . $account['name'] . ' updated keys: ' . wp_json_encode( array_keys( $updated ) ) . '; ignored: ' . wp_json_encode( array_keys( $ignored ) ), 4, $options );

			$response = array(
				'updated'    => $updated,
				'message'    => 'Account properties updated.',
			);

			if ( ! empty( $ignored ) ) {
				$ignored_keys = implode( ', ', array_keys( $ignored ) );
				$response['ignored'] = $ignored;
				$response['warning'] = 'Some properties were not accepted by Remote Connect: ' . $ignored_keys . '. Add them to Remote Connect accepted properties to allow updates.';
				$response['error'] = $response['warning'];
			}

			return self::remoteResponse( $response, 200 );
		}


	/**
	 * POST /remote/reminder — Send a login PIN to the contact that owns an account (by domain/account name).
	 */
	function rest_remote_reminder( \WP_REST_Request $request ) {
		$options = self::getOptions();

		if ( empty( $options['remoteConnectEnabled'] ) ) {
			return self::remoteResponse( array( 'error' => 'Remote Connect is not enabled.' ), 403 );
		}

		$params      = $request->get_params();
		$accountName = sanitize_text_field( trim( $params['account_name'] ?? '' ) );
		$clientReturnUrl = esc_url_raw( $params['client_return_url'] ?? '' );

		if ( ! $accountName ) {
			return self::remoteResponse( array( 'error' => 'account_name (domain) is required.' ), 400 );
		}

		// Rate limit per IP
		$ip = self::get_ip_address();
		$reminderIPLimit = intval( $options['remoteReminderRateLimitIP'] ?? 5 );
		$reminderIPKey   = 'vws_rc_remind_ip_' . md5( $ip );
		$reminderIPCount = intval( get_transient( $reminderIPKey ) );
		if ( $reminderIPLimit > 0 && $reminderIPCount >= $reminderIPLimit ) {
			return self::remoteResponse( array( 'error' => 'Too many reminder requests from this IP. Please try again later.' ), 429 );
		}

		// Rate limit per account name
		$reminderAcctLimit = intval( $options['remoteReminderRateLimitAccount'] ?? 3 );
		$reminderAcctKey   = 'vws_rc_remind_acct_' . md5( $accountName );
		$reminderAcctCount = intval( get_transient( $reminderAcctKey ) );
		if ( $reminderAcctLimit > 0 && $reminderAcctCount >= $reminderAcctLimit ) {
			return self::remoteResponse( array( 'error' => 'Reminder already sent for this account recently. Check the email associated with the original registration.' ), 429 );
		}

		if ( ! ( $options['accounts_db'] ?? '' ) || ! ( $options['accounts_host'] ?? '' ) ) {
			return self::remoteResponse( array( 'error' => 'Accounts database not configured.' ), 500 );
		}

		$mysqli = self::openAccountsDatabase( $options );
		if ( $mysqli->connect_errno ) {
			return self::remoteResponse( array( 'error' => 'Database connection failed.' ), 500 );
		}

		$stmt = $mysqli->prepare( "SELECT `id`, `name`, `contactId` FROM `accounts` WHERE `name` = ?" );
		$stmt->bind_param( 's', $accountName );
		$stmt->execute();
		$account = $stmt->get_result()->fetch_assoc();
		$stmt->close();
		$mysqli->close();

		if ( ! $account || ! intval( $account['contactId'] ) ) {
			// Don't reveal whether account exists
			return self::remoteResponse( array( 'message' => 'If an account exists for that domain, a login PIN has been sent to the registered email.' ), 200 );
		}

		$ownerContactId = intval( $account['contactId'] );

		// Fetch the contact
		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contact = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM `$table_contacts` WHERE `id` = %d LIMIT 1",
			$ownerContactId
		) );

		if ( ! $contact || ! $contact->confirmed ) {
			return self::remoteResponse( array( 'message' => 'If an account exists for that domain, a login PIN has been sent to the registered email.' ), 200 );
		}

		// Increment rate limit counters
		set_transient( $reminderIPKey, $reminderIPCount + 1, HOUR_IN_SECONDS );
		set_transient( $reminderAcctKey, $reminderAcctCount + 1, HOUR_IN_SECONDS );

		// Send login PIN to the account owner
		$loginMsg = str_replace( '{code}', $contact->pin, $options['notifyRemoteLoginMessage'] ?? $options['notifyRemoteConfirmMessage'] ?? '{code}' );
		$confirmUrl = '';
		if ( $clientReturnUrl ) {
			$confirmUrl = add_query_arg( 'confirmation', $contact->pin, $clientReturnUrl );
			$loginMsg = str_replace( '{url}', $confirmUrl, $loginMsg );
		} else {
			$loginMsg = str_replace( '{url}', '', $loginMsg );
		}
		$loginHtml = self::notificationHtmlContent( 'notifyRemoteLoginMessage', $options, array( '{code}' => $contact->pin, '{url}' => $confirmUrl ), $confirmUrl );
		self::notifyContact( $ownerContactId, $options['notifyRemoteLoginSubject'] ?? __( 'Account Reminder', 'live-support-tickets' ), $loginMsg, $options, true, 0, $loginHtml, 'login' );

		// Mask the email for the response
		$ownerEmail = $contact->contact;
		$maskedEmail = '';
		if ( strpos( $ownerEmail, '@' ) !== false ) {
			$parts = explode( '@', $ownerEmail );
			$local = $parts[0];
			$domain = $parts[1];
			$maskedEmail = substr( $local, 0, 2 ) . str_repeat( '*', max( 1, strlen( $local ) - 2 ) ) . '@' . $domain;
		}

		self::log( 'rest_remote_reminder: account ' . $accountName . ' → contact ' . $ownerContactId . ' notified', 4, $options );

		return self::remoteResponse( array(
			'message'      => 'A login PIN has been sent to the email associated with this account (' . $maskedEmail . '). Check your inbox.',
			'masked_email' => $maskedEmail,
		), 200 );
	}


	/**
	 * Helper: Get accounts list for a contact from external accounts DB.
	 */
	static function remoteGetAccounts( $contact_id, $options = null ) {
		if ( ! $options ) $options = self::getOptions();

		if ( ! ( $options['accounts_db'] ?? '' ) || ! ( $options['accounts_host'] ?? '' ) ) {
			return array();
		}

		$mysqli = self::openAccountsDatabase( $options );
		if ( $mysqli->connect_errno ) return array();

		$stmt = $mysqli->prepare( "SELECT a.`id`, a.`name`, a.`token`, a.`planId`, a.`created`, a.`properties`, a.`meta`, p.`name` AS plan_name, p.`properties` AS plan_properties FROM `accounts` a LEFT JOIN `plans` p ON a.`planId` = p.`id` WHERE a.`contactId` = ? ORDER BY a.`created` DESC, a.`id` DESC" );
		$cid = intval( $contact_id );
		$stmt->bind_param( 'i', $cid );
		$stmt->execute();
		$result = $stmt->get_result();

		$accounts = array();
		while ( $row = $result->fetch_assoc() ) {
			if ( self::accountIsSuspended( $row ) ) {
				continue;
			}

			$plan_props = array();
			if ( ! empty( $row['plan_properties'] ) ) {
				$plan_props = \VideoWhisper_Streaming_Properties_V1::normalize( json_decode( $row['plan_properties'], true ) );
				if ( ! is_array( $plan_props ) ) $plan_props = array();
			}

			$accounts[] = array(
				'id'              => intval( $row['id'] ),
				'name'            => $row['name'],
				'token'           => $row['token'],
				'plan_id'         => intval( $row['planId'] ),
				'plan_name'       => $row['plan_name'] ?? '',
				'lifecycle'       => \VWS_Lifecycle::summary( new \VWS_Lifecycle_Store( $mysqli ), ( new \VWS_Lifecycle_Store( $mysqli ) )->account( (int) $row['id'] ) ),
				'plan_properties' => \VideoWhisper_Streaming_Properties_V1::for_legacy_client( $plan_props ),
				'created'         => intval( $row['created'] ),
			);
		}
		$stmt->close();
		$mysqli->close();

		return $accounts;
	}


	/** Publish only operator-configured absolute HTTP links to connected clients. */
	private static function remote_service_links( array $options ): array {
		$support = $options['remoteConnectSupportURL'] ?? '';
		if ( '' === $support ) {
			$support = $options['appURL'] ?? '';
			if ( '' === $support && ! empty( $options['p_videowhisper_support'] ) ) {
				$support = get_permalink( (int) $options['p_videowhisper_support'] );
			}
		}
		$links = array();
		foreach ( array( 'planURL' => $options['remoteConnectPlanURL'] ?? '', 'supportURL' => $support ) as $key => $value ) {
			$url   = is_string( $value ) ? esc_url_raw( $value, array( 'http', 'https' ) ) : '';
			$parts = wp_parse_url( $url );
			if ( ! empty( $parts['host'] ) && in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ) {
				$links[ $key ] = $url;
			}
		}
		return $links;
	}

	static function remoteGetSettings( $token, $options = null ) {
		if ( ! $options ) $options = self::getOptions();

		if ( ! ( $options['accounts_db'] ?? '' ) || ! ( $options['accounts_host'] ?? '' ) ) {
			return null;
		}

		$mysqli = self::openAccountsDatabase( $options );
		if ( $mysqli->connect_errno ) return null;

		$stmt = $mysqli->prepare( "SELECT * FROM `accounts` WHERE `token` = ?" );
		$stmt->bind_param( 's', $token );
		$stmt->execute();
		$account = $stmt->get_result()->fetch_assoc();
		$stmt->close();

		if ( ! $account ) {
			$mysqli->close();
			return null;
		}

		$properties = $account['properties'] ? json_decode( $account['properties'], true ) : array();
		if ( ! is_array( $properties ) ) $properties = array();

		// Auto-generate PINs if missing
		$save = false;
		if ( empty( $properties['broadcastPin'] ) ) { $properties['broadcastPin'] = self::pinGenerate(); $save = true; }
		if ( empty( $properties['playbackPin'] ) )  { $properties['playbackPin']  = self::pinGenerate(); $save = true; }
		if ( $save ) {
			$stmtU = $mysqli->prepare( "UPDATE `accounts` SET `properties` = ? WHERE `id` = ?" );
			$propsJson = wp_json_encode( $properties );
			$accountId = $account['id'];
			$stmtU->bind_param( 'si', $propsJson, $accountId );
			$stmtU->execute();
			$stmtU->close();
		}

		$settings = array(
			'vwsAccount'       => $account['name'],
			'vwsToken'         => $account['token'],
			'vwsSocket'        => $options['accountsWebRTC'] ?? '',
			'videowhisperRTMP' => $options['accountsRTMP'] ?? '',
			'videowhisperHLS'  => $options['accountsHLS'] ?? '',
			'videowhisperDASH' => $options['accountsDASH'] ?? '',
			'vwsURL'           => $options['accountsAPI'] ?? '',
			'broadcastPin'     => $properties['broadcastPin'] ?? '',
			'playbackPin'      => $properties['playbackPin'] ?? '',
			'rtmpServer'       => 'videowhisper',
			'webrtcServer'     => 'videowhisper',
			'streamUrl'        => $properties['streamUrl'] ?? '',
			'notifyUrl'        => $properties['notifyUrl'] ?? '',
		);

		if ( ! empty( $options['p_videowhisper_support_accounts'] ) ) {
			$settings['accountURL'] = get_permalink( intval( $options['p_videowhisper_support_accounts'] ) );
		}
		$settings = array_merge( $settings, self::remote_service_links( $options ) );

        $settings['_callback_fingerprints'] = array();
        foreach ( array( 'loginURL', 'restreamURL', 'streamUrl', 'notifyUrl' ) as $callback_key ) {
            if ( isset( $properties[ $callback_key ] ) && is_string( $properties[ $callback_key ] ) && '' !== $properties[ $callback_key ] ) { $settings['_callback_fingerprints'][ $callback_key ] = hash( 'sha256', (string) $properties[ $callback_key ] ); }
        }

		// Include exposed account properties
		$exposeKeys = array_map( 'trim', explode( '|', $options['remoteConnectProperties'] ?? '' ) );
		foreach ( $exposeKeys as $key ) {
			if ( ! empty( $key ) && ! in_array( $key, array( 'streamingMedia', 'streamingMediaControl' ), true ) && isset( $properties[ $key ] ) ) {
				$settings[ $key ] = $properties[ $key ];
			}
		}

		// Include plan limits (matching vws_settings output)
		$plan = array();
		$planId = intval( $account['planId'] );
		if ( $planId > 0 ) {
			$stmtP = $mysqli->prepare( "SELECT `name`, `properties` FROM `plans` WHERE `id` = ?" );
			$stmtP->bind_param( 'i', $planId );
			$stmtP->execute();
			$planRow = $stmtP->get_result()->fetch_assoc();
			$stmtP->close();

			if ( $planRow ) {
				$plan = \VideoWhisper_Streaming_Properties_V1::normalize( json_decode( $planRow['properties'], true ) );
				$settings['planName'] = $planRow['name'];
				if ( is_array( $plan ) ) {
					$settings['planProperties'] = wp_json_encode( \VideoWhisper_Streaming_Properties_V1::for_legacy_client( $plan ) );
					// webrtc* keys for webcamapp
					$planKeys = array( 'bitrate' => 'webrtcVideoBitrate', 'audioBitrate' => 'webrtcAudioBitrate', 'maxWidth' => 'webrtcVideoWidth', 'maxHeight' => 'webrtcVideoHeight', 'maxFramerate' => 'webrtcVideoFramerate', 'maxConnections' => 'maxConnections' );
					foreach ( $planKeys as $pk => $sk ) {
						if ( ! empty( $plan[ $pk ] ) ) $settings[ $sk ] = $plan[ $pk ];
					}
					// max* keys for h5videochat / legacy import compatibility
					if ( ! empty( $plan['bitrate'] ) )       $settings['maxVideoBitrate']  = $plan['bitrate'];
					if ( ! empty( $plan['audioBitrate'] ) )   $settings['maxAudioBitrate']  = $plan['audioBitrate'];
					if ( ! empty( $plan['width'] ) )          $settings['maxWidth']          = $plan['width'];
					if ( ! empty( $plan['height'] ) )         $settings['maxHeight']         = $plan['height'];
					if ( ! empty( $plan['frameRate'] ) ) { $settings['maxFramerate'] = $plan['frameRate']; $settings['webrtcVideoFramerate'] = $plan['frameRate']; }
					if ( ! empty( $plan['connections'] ) )    $settings['totalConnections']  = $plan['connections'];
					if ( ! empty( $plan['totalBitrate'] ) )   $settings['totalBitrate']      = $plan['totalBitrate'];
				}
			}
		}

		if ( ! empty( $options['p_videowhisper_support_accounts'] ) ) {
			$settings['accountURL'] = get_permalink( $options['p_videowhisper_support_accounts'] );
		}
		$settings = array_merge( $settings, self::remote_service_links( $options ) );

		$settings['lifecycle'] = \VWS_Lifecycle::summary( new \VWS_Lifecycle_Store( $mysqli ), ( new \VWS_Lifecycle_Store( $mysqli ) )->account( (int) $account['id'] ) );
		$mysqli->close();
		return apply_filters( 'vws_crm_remote_account_settings_v1', $settings, $properties, is_array( $plan ?? null ) ? $plan : array() );
	}


	/**
	 * Helper: Get account information (contact, plan) for display in client admin.
	 */
	static function remoteGetAccountInfo( $token, $options = null ) {
		if ( ! $options ) $options = self::getOptions();

		if ( ! ( $options['accounts_db'] ?? '' ) || ! ( $options['accounts_host'] ?? '' ) ) {
			return null;
		}

		$mysqli = self::openAccountsDatabase( $options );
		if ( $mysqli->connect_errno ) return null;

		$stmt = $mysqli->prepare( "SELECT * FROM `accounts` WHERE `token` = ?" );
		$stmt->bind_param( 's', $token );
		$stmt->execute();
		$account = $stmt->get_result()->fetch_assoc();
		$stmt->close();

		if ( ! $account ) {
			$mysqli->close();
			return null;
		}

		$info = array(
			'name'    => $account['name'],
			'created' => $account['created'] ? gmdate( 'Y-m-d', intval( $account['created'] ) ) : '',
		);

		// Contact info
		$contactId = intval( $account['contactId'] );
		if ( $contactId > 0 ) {
			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT `name`, `contact` FROM `$table_contacts` WHERE `id` = %d LIMIT 1",
				$contactId
			) );
			if ( $contact ) {
				$info['contact_name']  = $contact->name;
				$info['contact_email'] = $contact->contact;
			}
		}

		// Plan info
		$planId = intval( $account['planId'] );
		if ( $planId > 0 ) {
			$stmtP = $mysqli->prepare( "SELECT `name`, `properties` FROM `plans` WHERE `id` = ?" );
			$stmtP->bind_param( 'i', $planId );
			$stmtP->execute();
			$planRow = $stmtP->get_result()->fetch_assoc();
			$stmtP->close();

			if ( $planRow ) {
				$info['plan_name'] = $planRow['name'];
				$plan = \VideoWhisper_Streaming_Properties_V1::normalize( json_decode( $planRow['properties'], true ) );
				if ( is_array( $plan ) ) {
					$info['plan'] = array();
					$displayKeys = array( 'bitrate' => 'Video Bitrate (kbps)', 'audioBitrate' => 'Audio Bitrate (kbps)', 'width' => 'Max Width', 'height' => 'Max Height', 'frameRate' => 'Max Framerate', 'connections' => 'Max Connections', 'totalBitrate' => 'Total Bitrate (kbps)' );
					foreach ( $displayKeys as $pk => $label ) {
						if ( ! empty( $plan[ $pk ] ) ) {
							$info['plan'][ $label ] = $plan[ $pk ];
						}
					}
				}
			}
		}

		$mysqli->close();
		return $info;
	}


	/**
	 * REST handler: Save message draft.
	 */
	static function rest_draft( $request ) {
		$params = $request->get_params();

		$contact_id = intval( $params['contact_id'] ?? 0 );
		$ticket_id  = intval( $params['ticket_id']  ?? 0 );
		$message    = sanitize_textarea_field( $params['message'] ?? '' );
		$confirm    = sanitize_text_field( $params['confirm'] ?? '' );
		$pin        = sanitize_text_field( $params['pin']     ?? '' );
		$rep        = sanitize_text_field( $params['rep']     ?? '' );

		if ( ! $contact_id || ! $ticket_id ) {
			echo json_encode( [ 'error' => true, 'info' => 'Missing parameters' ] );
			die();
		}

		$options = self::getOptions();

		global $wpdb;
		$table_contacts        = $wpdb->prefix . 'vws_contacts';
		$table_messages        = $wpdb->prefix . 'vws_messages';
		$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';

		// Validate contact access (same logic as rest_ticket)
		$contact = null;

		if ( $confirm ) {
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE id=%d AND pin=%s LIMIT 1",
				$contact_id, $confirm
			) );
		}

		if ( ! $contact && $pin ) {
			$tc = $wpdb->get_row( $wpdb->prepare(
				"SELECT ttc.* FROM `$table_ticket_contacts` ttc WHERE ttc.tid=%d AND ttc.cid=%d AND ttc.pin=%s LIMIT 1",
				$ticket_id, $contact_id, $pin
			) );
			if ( $tc ) $contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE id=%d LIMIT 1", $contact_id
			) );
		}

		if ( ! $contact && $rep ) {
			$repContact = $wpdb->get_row( $wpdb->prepare(
				"SELECT tc.* FROM `$table_contacts` tc INNER JOIN `$table_ticket_contacts` ttc ON ttc.cid=tc.id WHERE ttc.tid=%d AND ttc.pin=%s AND ttc.rep=1 LIMIT 1",
				$ticket_id, $rep
			) );
			if ( $repContact ) $contact = $repContact;
		}

		if ( ! $contact && is_user_logged_in() ) {
			$uid     = intval( get_current_user_id() );
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE id=%d AND uid=%d LIMIT 1",
				$contact_id, $uid
			) );
		}

		if ( ! $contact ) {
			echo json_encode( [ 'error' => true, 'info' => 'Access denied' ] );
			die();
		}

		// Always write the draft for the authenticated participant, never for a
		// caller-supplied contact ID. The participant must also belong to this
		// conversation before a private draft can be saved or cleared.
		$contact_id     = intval( $contact->id );
		$ticket_contact = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM `$table_ticket_contacts` WHERE tid=%d AND cid=%d LIMIT 1",
			$ticket_id,
			$contact_id
		) );
		if ( ! $ticket_contact ) {
			echo json_encode( [ 'error' => true, 'info' => 'Access denied' ] );
			die();
		}

		$autosaveDrafts  = max( 1, min( 10, intval( $options['autosaveDrafts'] ?? 3 ) ) );
		$autosaveCleanup = max( 1, intval( $options['autosaveCleanup'] ?? 90 ) );

		// Purge very old drafts (older than autosaveCleanup days)
		$cleanupTime = time() - ( $autosaveCleanup * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare(
			"DELETE FROM `$table_messages` WHERE status=-1 AND created < %d",
			$cleanupTime
		) );

		if ( $message ) {
			$wpdb->insert( $table_messages,
				[
					'tid'     => $ticket_id,
					'cid'     => $contact_id,
					'content' => $message,
					'meta'    => '',
					'created' => time(),
					'status'  => -1,
				],
				[ '%d', '%d', '%s', '%s', '%d', '%d' ]
			);

			// Keep only the newest N drafts — delete oldest above the limit
			$keepIds = $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM `$table_messages` WHERE tid=%d AND cid=%d AND status=-1 ORDER BY created DESC LIMIT %d",
				$ticket_id, $contact_id, $autosaveDrafts
			) );
			if ( ! empty( $keepIds ) ) {
				$placeholders = implode( ',', array_fill( 0, count( $keepIds ), '%d' ) );
				$args = array_merge( [ $table_messages, $ticket_id, $contact_id ], array_map( 'intval', $keepIds ) );
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Each retained integer ID supplies one generated placeholder.
				$wpdb->query( $wpdb->prepare(
					"DELETE FROM %i WHERE tid=%d AND cid=%d AND status=-1 AND id NOT IN ($placeholders)",
					$args
				) );
			}

			echo json_encode( [ 'saved' => true ] );
		} else {
			// Empty message = clear all drafts
			$wpdb->delete( $table_messages,
				[ 'tid' => $ticket_id, 'cid' => $contact_id, 'status' => -1 ],
				[ '%d', '%d', '%d' ]
			);
			echo json_encode( [ 'cleared' => true ] );
		}

		die();
	}

	static function log($message, $level = 5, $options = null)
	{
		if (!$options) $options = self::getOptions();
		
		//levels: 0 = none, 1 = error, 2 = warning, 3 = notice, 4 = info (success), 5 = debug (dev info)
		if ($options['logLevel'] >= $level) 
		{
			$logFile = $options['logPath'];

			//create folder if not exists
			if (!file_exists($logFile)) wp_mkdir_p( $logFile );
			$logFile .= '/'.gmdate('Y-m-d').'.txt';
		
			//include date and level in message and end of line
			$message = gmdate('Y-m-d H:i:s') . ' ' . self::get_ip_address() . ' [' . $level . '] ' . $message . PHP_EOL;
			@file_put_contents($logFile, $message, FILE_APPEND);

			//disable others from accessing log file for extra security
			self::attachmentFilesystem()->chmod( $logFile, 0600 );
		}
	}

	static function statusLabel($status)
	{
		$statuses = [
			0 => __('New', 'live-support-tickets'),
			1 => __('Answered', 'live-support-tickets'),
			2 => __('Closed', 'live-support-tickets'), //no updates
			3 => __('Public', 'live-support-tickets'), //no updates + public access
			4 => __('Locked', 'live-support-tickets'), //no updates + no frontend access
			5 => __('Pending', 'live-support-tickets'), //waiting for contact confirmation
			6 => __('Pending Answered', 'live-support-tickets'), //waiting for contact confirmation	
		];

		if (array_key_exists($status, $statuses)) return $statuses[$status];
		return '#' . $status;
	}

	static function statusIcon($status)
	{
		$statuses = [
			0 => 'star',
			1 => 'check',
			2 => 'lock', //can't be updated
			3 => 'announcement', //can't be updated + can be accessed without code
			4 => 'ban', //can't be updated or accessed
			5 => 'hourglass start', //waiting for contact confirmation
			6 => 'hourglass half', //waiting for contact confirmation
		];

		if (array_key_exists($status, $statuses)) return $statuses[$status];

		return 'question';
	}

	static function contactName($contact_id, $contacts)
	{
		if (!$contact_id) return __('#NotFound', 'live-support-tickets');
		if (array_key_exists($contact_id, $contacts)) return $contacts[$contact_id]['name'];
		return '#' . $contact_id;
	}


	function timeLabel($date)
	{

		//return gmdate(DATE_RFC2822, $date); //Thu, 21 Dec 2000 16:01:07 +0200

		if (!$date) return __('Never', 'live-support-tickets');

		//age
	  $diff = time() - $date;
	  $periods[] = [60, 1, '%s seconds ago', 'a second ago'];
	  $periods[] = [60*100, 60, '%s minutes ago', 'one minute ago'];
	  $periods[] = [3600*70, 3600, '%s hours ago', 'an hour ago'];
	  $periods[] = [3600*24*10, 3600*24, '%s days ago', 'yesterday'];
	  $periods[] = [3600*24*30, 3600*24*7, '%s weeks ago', 'one week ago'];
	  $periods[] = [3600*24*30*30, 3600*24*30, '%s months ago', 'last month'];
	  $periods[] = [INF, 3600*24*265, '%s years ago', 'last year'];

	  foreach ($periods as $period) {
		if ($diff > $period[0]) continue;
		$diff = floor($diff / $period[1]);
		return sprintf($diff > 1 ? $period[2] : $period[3], $diff);
	  }

	}

	static function arrayValue($array, $keys, $defaultValue)
	{
		$value = $array;

		if (!is_array($keys))
		{
			if ( isset( $value[$keys] ) ) return $value[$keys];
			else return $defaultValue;
		}
		else foreach ($keys as $key) {
			if (isset($value[$key])) {
				$value = $value[$key];
			} else {
				$value = $defaultValue;
				break;
			}
		}

		return $value;
	}

	static function updateCounters($options = null, $userID = 0, $verbose = false)
	{
		//count new tickets (frontend if $userID, otherwise backend)

		if (!$options) $options = self::getOptions();

		$htmlCode = '';

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$table_tickets = $wpdb->prefix . 'vws_tickets';
		$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';

		//frontend user tickets
		if ($userID) {
			$contactID = $wpdb->get_var( $wpdb->prepare( "SELECT `id` FROM %i WHERE uid = %d LIMIT 1", $table_contacts, $userID ) );

			$counter = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM %i t WHERE t.status = '0'
				AND EXISTS (SELECT 1 FROM %i tc WHERE tc.tid = t.id AND tc.cid = %d)",
				$table_tickets, $table_ticket_contacts, $contactID
			) );

			update_user_meta( $userID, 'vwSupport_new', $counter );
		}
		else
		{
			// Count only conversations the representative list can display.
			$counter = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM %i t
				WHERE t.status = '0'
				AND EXISTS (
					SELECT 1 FROM %i tc WHERE tc.tid = t.id
				)",
				$table_tickets, $table_ticket_contacts
			) );

			$tickets_new = get_option( 'vwSupport_new' );
			if ($tickets_new != $counter)  update_option( 'vwSupport_new', $counter );
		}


		if ( $verbose ) $htmlCode .= 'updateCounters: ' . (int) $counter;
	//	else self::log( 'updateCounters( ' . $userID . ', '  . $verbose . ') = '. $counter , 5, $options);

		return $htmlCode;
	}

	static function timeTo( $action, $expire = 60, $options = '' ) {
		// if $action was already done in last $expire, return false

		if ( ! $options ) {
			$options = self::getOptions();
		}

		$cleanNow = false;

		$ztime = time();

		$lastClean = 0;

		// saves in specific folder
		$timersPath = $options['uploadsPath'];
		if ( ! file_exists( $timersPath ) ) {
			wp_mkdir_p( $timersPath );
		}

		$timersPath .= '/_timers/';
		if ( ! file_exists( $timersPath ) ) {
			wp_mkdir_p( $timersPath );
		}

		$lastCleanFile = $timersPath . $action . '.txt';

		if ( ! file_exists( $dir = dirname( $lastCleanFile ) ) ) {
			wp_mkdir_p( $dir );
		} elseif ( file_exists( $lastCleanFile ) ) {
			$lastClean = file_get_contents( $lastCleanFile );
		}

		if ( ! $lastClean ) {
			$cleanNow = true;
		} elseif ( $ztime - $lastClean > $expire ) {
			$cleanNow = true;
		}

		if ( $cleanNow ) {
			file_put_contents( $lastCleanFile, $ztime );
		}

			return $cleanNow;

	}


	static function fields( $fieldList = '', $options = null, $contact_id = 0, $prefills = [] )
	{
		if ( !$fieldList ) return [];

		if (!$options) $options = self::getOptions();

		$fields = [];
		if (!is_array($options['fields'])) return [];

		$contactFields = false;
		if ($contact_id) //load values
		{
			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';

			$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table_contacts, $contact_id ) );

			if ($contact)
			{
			if ($contact->meta) $meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
			if (is_array($meta)) if (array_key_exists('fields', $meta)) $contactFields = $meta['fields'];
			if (!is_array($contactFields)) $contactFields = false;
			}

		}

		$fieldNames = explode('|', trim($fieldList) );
		if (!is_array($fieldNames)) return [];
		foreach ($fieldNames as $key => $fieldName ) $fieldNames[ $key ] = trim($fieldName); //trim

		foreach ($options['fields'] as $fieldName => $field )
		if ( in_array( $fieldName, $fieldNames ) )
		{
			$field['name'] = trim($fieldName);
			if (isset($field['options']))
			{
				$fieldOptions = explode('|', stripslashes($field['options']) );
				if (!is_array($fieldOptions)) unset($field['options']);
				else
				{
					$sOptions = [];

					foreach ($fieldOptions as $option)
					{
						$sOptions[] = ['key'=> trim($option), 'value' => trim($option), 'text' => trim($option) ];
					}
					$field['options'] = $sOptions;
				}
			}

			if (isset($field['instructions'])) $field['instructions'] = trim( stripslashes( $field['instructions'] ) );
			if (isset($field['placeholder'])) $field['placeholder'] = trim( stripslashes( $field['placeholder'] ) );

			//value
			$field['value'] = '';
			if ($contactFields && array_key_exists($field['name'], $contactFields) ) $field['value'] = self::prepareFieldValueForForm( $field['name'], $contactFields[ $field['name'] ], $options );

			// Apply URL prefills (override contact meta values)
			if ( ! empty( $prefills ) && array_key_exists( $field['name'], $prefills ) ) $field['value'] = self::prepareFieldValueForForm( $field['name'], $prefills[ $field['name'] ], $options );

			$fields[ trim($fieldName) ] = $field;
		}

		return $fields;
	}

	static function form( $formName, $options = null, $contact_id = 0, $confirmed = false, $prefills = [] )
	{
		if (!$options) $options = self::getOptions();
		//self::log( 'form( ' . $formName . ',' . $contact_id . ',' . $confirmed, 5, $options)

		$form = false;
		if ( is_array( $options['forms'] ) )
		{
			if ( array_key_exists( $formName, $options['forms'] ) )
			{
			$form = $options['forms'][ $formName ];

			$form['fields'] = self::fields( stripslashes($form['fields']), $options, $contact_id, $prefills ); //expand fields
			$form['instructions'] = stripslashes( $form['instructions'] ?? '' );
			$form['unconfirmed'] = stripslashes( $form['unconfirmed'] ?? '' );

			if (!$confirmed) $form['instructions'] .= ( $form['unconfirmed'] ?? false ) ? ' ' . stripslashes( $form['unconfirmed'] ) : '';

			$form['terms'] = stripslashes( $form['terms'] ?? '' );
			$form['termsUrl'] = stripslashes( $form['termsUrl'] ?? '' );

			$form['gtag'] = stripslashes( $form['gtag'] ?? '' );
			$form['gtagView'] = stripslashes( $form['gtagView'] ?? '' );

			$form['done'] = stripslashes( $form['done'] ?? '' );
			$form['doneUrl'] = stripslashes( $form['doneUrl'] ?? '' );

			$form['filled'] = 0;
			if ($contact_id) {
				//check if form was filled previously from contact meta, forms
				global $wpdb;
				$table_contacts = $wpdb->prefix . 'vws_contacts';
				$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table_contacts, $contact_id ) );
				if ($contact->meta) $meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
				if (is_array($meta)) if (array_key_exists('forms', $meta)) if (array_key_exists($formName, $meta['forms'])) $form['filled'] = 1;
			}

			}
		}

		return $form;
	}

	static function formActions($formName, $contact_id, $options, $context = array())
	{
		//actions to perform on contact confirmation or form submission

		if (!$options) $options = self::getOptions();
		self::log( 'formActions( ' . $formName . ',' . $contact_id . ')', 5, $options);

		$output = '';

		$form = false;
		if ( is_array( $options['forms'] ) )
		{
			if ( array_key_exists( $formName, $options['forms'] ) )
			$form = $options['forms'][ $formName ];
			$actionsParam = stripslashes($form['actions'] ?? '');
			if ($actionsParam)
			{
				$actions = explode('|', $actionsParam);
				if (is_array($actions))
				{
				
				$form['fields'] = self::fields( stripslashes($form['fields']), $options, $contact_id ); //expand fields

					foreach ($actions as $action)
					{
						$action = trim($action);
						if ($action == 'account') $output .= self::formAccount($contact_id, $form, $options, $context);
					}

				}

			}
		}

		return $output;
	}

	/**
	 * Call only the administrator-configured Accounts API, with no redirect of credentials.
	 * Private streaming networks are supported, so the saved host is the destination policy.
	 */
	/** Read the separately configured streaming database; filter values always use mysqli bindings. */
	public static function accountListing( $accounts_db, $contact_id, $organization_id, $search, $sort, $order, $offset, $limit, $matching_contact_ids = array(), int $plan_id = 0 )
	{
		try {
		$sort = in_array( $sort, array( 'created', 'lastAccess' ), true ) ? $sort : 'created';
		$order = 'ASC' === $order ? 'ASC' : 'DESC';
		$offset = max( 0, (int) $offset );
		$limit = max( 1, min( 100, (int) $limit ) );
		$where = array(); $parameters = array(); $types = '';
		if ( $contact_id ) {
			$where[] = 'accounts.contactId = ?'; $parameters[] = absint( $contact_id ); $types .= 'i';
		} elseif ( $organization_id ) {
			$where[] = 'accounts.organizationId = ?'; $parameters[] = absint( $organization_id ); $types .= 'i';
		}
		if ( $plan_id > 0 ) {
			$where[] = 'accounts.planId = ?'; $parameters[] = $plan_id; $types .= 'i';
		}
		if ( '' !== $search ) {
			$search_conditions = array( 'accounts.name LIKE ?', 'accounts.token LIKE ?' );
			$like = '%' . addcslashes( $search, '_%\\' ) . '%';
			$parameters[] = $like; $parameters[] = $like; $types .= 'ss';
			$matching_contact_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $matching_contact_ids ) ) ) );
			if ( $matching_contact_ids ) {
				$search_conditions[] = 'accounts.contactId IN (' . implode( ',', array_fill( 0, count( $matching_contact_ids ), '?' ) ) . ')';
				foreach ( $matching_contact_ids as $matching_contact_id ) {
					$parameters[] = $matching_contact_id; $types .= 'i';
				}
			}
			$where[] = '(' . implode( ' OR ', $search_conditions ) . ')';
		}
		$filter = $where ? ' WHERE ' . implode( ' AND ', $where ) : '';
		$count = $accounts_db->prepare( 'SELECT COUNT(*) AS total FROM accounts' . $filter );
		if ( ! $count ) return array( 'rows' => false, 'total' => 0 );
		if ( $parameters ) $count->bind_param( $types, ...$parameters );
		$count->execute(); $result = $count->get_result();
		$total = $result ? (int) ( $result->fetch_assoc()['total'] ?? 0 ) : 0;
		$count->close();
		// Only the fixed sort/direction maps above form SQL syntax; pagination is bound too.
		$query = $accounts_db->prepare( 'SELECT accounts.*, plans.name AS plan_name FROM accounts LEFT JOIN plans ON accounts.planId = plans.id' . $filter . " ORDER BY accounts.`$sort` $order, accounts.id $order LIMIT ? OFFSET ?" );
		if ( ! $query ) return array( 'rows' => false, 'total' => $total );
		$parameters[] = $limit; $parameters[] = $offset; $types .= 'ii';
		$query->bind_param( $types, ...$parameters );
		$query->execute(); $rows = $query->get_result(); $query->close();
		return array( 'rows' => $rows, 'total' => $total );
		} catch ( \mysqli_sql_exception $error ) {
			return array( 'rows' => false, 'total' => 0 );
		}
	}

	static function updateAccountProperties( $accounts_db, $account_id, $properties )
	{
		try {
		$account_id = absint( $account_id );
		$encoded = wp_json_encode( $properties );
		if ( ! $account_id || false === $encoded ) return false;
		$before = \VWS_Service_Notifications::account_snapshot( $accounts_db, $account_id );
		$statement = $accounts_db->prepare( 'UPDATE accounts SET properties = ? WHERE id = ?' );
		if ( ! $statement ) return false;
		$statement->bind_param( 'si', $encoded, $account_id );
		$updated = $statement->execute();
		$statement->close();
		if ( $updated ) { \VWS_Service_Notifications::emit_account( $accounts_db, $account_id, $before ); }
		return $updated;
		} catch ( \mysqli_sql_exception $error ) {
			return false;
		}
	}

	static function requestAccountsAPI( $endpoint, $parameters, $options )
	{
		$base = untrailingslashit( trim( (string) ( $options['accountsAPI'] ?? '' ) ) );
		$parts = wp_parse_url( $base );
		if ( ! in_array( $endpoint, array( 'update-accounts', 'status' ), true ) || ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return esc_html__( 'Configure a valid Accounts API base URL in plugin settings.', 'live-support-tickets' );
		}
		$response = wp_remote_get( add_query_arg( $parameters, $base . '/' . $endpoint ), array(
			'timeout' => 5,
			'redirection' => 0,
			'sslverify' => ! empty( $options['apiSSL'] ),
			'limit_response_size' => 1048576,
		) );
		// Transport messages can contain a credential-bearing URL; never return or log them.
		if ( is_wp_error( $response ) ) {
			return esc_html__( 'Accounts API request failed. Check the configured server URL and TLS settings.', 'live-support-tickets' );
		}
		$status = wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			/* translators: %d: HTTP status code returned by the Accounts API. */
			return esc_html( sprintf( __( 'Accounts API returned HTTP %d.', 'live-support-tickets' ), $status ) );
		}
		return esc_html( wp_remote_retrieve_body( $response ) );
	}

	static function updateAccountsAPI( $options = null )
	{
		if ( ! $options ) $options = self::getOptions();
		return self::requestAccountsAPI( 'update-accounts', array( 'apikey' => trim( (string) ( $options['accountsAPIkey'] ?? '' ) ) ), $options );
	}

	static function statusAccountsAPI( $token, $options = null )
	{
		if ( ! $options ) $options = self::getOptions();
		$parameters = $token ? array( 'token' => trim( (string) $token ) ) : array( 'apikey' => trim( (string) ( $options['accountsAPIkey'] ?? '' ) ) );
		return self::requestAccountsAPI( 'status', $parameters, $options );
	}

	/**
	 * Ensure a contact has an organization, creating one if needed.
	 * Returns the organizationId (0 if organizations table doesn't exist).
	 */
	static function ensureContactOrganization($contact_id, $contact_name, $mysqli, $wpdb, $table_contacts, $options)
	{
		$tableCheck = $mysqli->query("SHOW TABLES LIKE 'organizations'");
		if (!$tableCheck || $tableCheck->num_rows === 0) return 0;

		$contactRow = $wpdb->get_row($wpdb->prepare("SELECT organizationId FROM `$table_contacts` WHERE id = %d", $contact_id));
		$organizationId = intval($contactRow->organizationId ?? 0);

		if (!$organizationId) {
			$orgName = $mysqli->real_escape_string($contact_name);
			$defaultOrgPlanId = intval($options['defaultOrganizationPlanId'] ?? 1);
			$mysqli->query("INSERT INTO organizations (name, organizationPlanId, properties, meta) VALUES ('$orgName', $defaultOrgPlanId, '{}', '')");
			$organizationId = intval($mysqli->insert_id);
			if ($organizationId) {
				$wpdb->query($wpdb->prepare("UPDATE `$table_contacts` SET `organizationId` = %d WHERE id = %d", $organizationId, $contact_id));
			}
		}

		return $organizationId;
	}

	static function formAccount($contact_id, $form, $options, $context = array())
	{
		if (!$options) $options = self::getOptions();
		self::log( 'formAccount( ' . $contact_id . ')', 5, $options);
		if ( ! empty( $options['accounts_host'] ) && ! empty( $options['accounts_db'] ) ) {
			try {
				$trial = \VWS_Lifecycle::create_from_form( (int) $contact_id, $form, $options );
				if ( null !== $trial ) { return ! empty( $context['structured'] ) ? $trial : $trial['message']; }
			} catch ( \VWS_Lifecycle_Error $e ) { return $e->getMessage(); }
		}

		$remote_context = array();
		if ( is_array( $context ) && ! empty( $context['remote_context'] ) && is_array( $context['remote_context'] ) ) {
			$remote_context = self::remoteContext( array(), $context['remote_context'] );
		}

		$website = '';
		$domain = '';

		if (array_key_exists('Website', $form['fields'])) {
			$website = trim($form['fields']['Website']['value']);
		
			// Ensure URL starts with http:// or https:// so parse_url works
			if (substr($website, 0, 7) !== "http://" && substr($website, 0, 8) !== "https://") {
				$website = "https://" . $website;
			}
		
			if ($website) {
				$domain = wp_parse_url($website, PHP_URL_HOST);
				if ($domain) $domain = str_replace('www.', '', $domain);
			}
		
			// Trim domain if longer than 32 chars
			if (strlen($domain) > 32) $domain = substr($domain, 0, 32);
		}

		if (!$domain) 
		{
			self::log( 'formAccount ' . $contact_id . '- No domain: ' . $website, 3, $options);
		
			//generate a domain name to use as account name 
			$domain = 'A' . $contact_id . '-' . self::pinGenerate();
		}

		if (!$domain) 	return 'No domain provided for seting up a new account.';
		

		if ($options['accounts_host'] && $options['accounts_db'])
		{
			//get contact info
			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table_contacts, $contact_id ) );

			//get contact meta
			if ($contact->meta) $metaC = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
			if (!is_array($metaC)) $metaC = [];
	
			//connect to remote accounts_host mysql
			$mysqli = self::openAccountsDatabase( $options );
			if ($mysqli->connect_errno) return false;

			try {
				$token = 'vws-' . preg_replace("/[^a-zA-Z0-9\-_.]/", '', $domain) . '-' . $contact_id . '-'. self::pinGenerate();
				if (array_key_exists('Solution', $form['fields'])) $solution = trim( (string) self::prepareFieldValueForStorage( 'Solution', $form['fields']['Solution']['value'] ?? '', $options ) );
				if (array_key_exists('How Did You Find Us', $form['fields'])) $from = trim( (string) self::prepareFieldValueForStorage( 'How Did You Find Us', $form['fields']['How Did You Find Us']['value'] ?? '', $options ) );

				$meta = [];
				$meta['domain'] = $domain;
				$meta['contactName'] = $contact->name;
				$meta['contact'] = $contact->contact;
				$meta['contactType'] = $contact->type;
				$meta['IP'] = self::get_ip_address();

				foreach ($form['fields'] as $field)
				{
					$field_name = sanitize_text_field( $field['name'] ?? '' );
					if ( ! $field_name ) continue;
					$meta[ $field_name ] = self::prepareFieldValueForStorage( $field_name, $field['value'] ?? '', $options );
				}

				$metaJ = wp_json_encode( $meta );
				if ( false === $metaJ ) { return __( 'Account details could not be encoded. Review the form and retry.', 'live-support-tickets' ); }

				$quota_store = new \VWS_Lifecycle_Store( $mysqli );
				$admission = \VWS_Account_Quota::create_legacy( $quota_store, (int) $contact_id, $domain, $token, $metaJ, static function () use ( $contact_id, $contact, $mysqli, $wpdb, $table_contacts, $options ) {
					return self::ensureContactOrganization( $contact_id, $contact->name, $mysqli, $wpdb, $table_contacts, $options );
				} );
				$account = $admission['account'];
				if ( $admission['created'] ) {
				$created_account_id = (int) $account['id'];
				//log error if insert failed
				if ($mysqli->error) self::log( 'formAccount: account insert failed.', 1, $options);
				else self::log( 'formAccount: account created for contact #' . intval( $contact_id ), 4, $options);

				// Notify after the shared quota check and successful account insert.
				list( $account_text, $account_html ) = self::accountNotificationContent( $options, $token );
				self::notifyContact( $contact_id, $options['notifyAccountSubject'] . ' ' . $domain, $account_text, $options, true, 0, $account_html, 'account' );
				
				//get updated list of accounts for this contact_id from sql
				$sqlS = "SELECT * FROM `accounts` WHERE `contactId` = '$contact_id'";
				$accounts = $mysqli->query( $sqlS );
				$mAccounts = [];
				while ($account = $accounts->fetch_assoc())
				{
					$mAccounts[$account['name']] = $account['token'];
				}
				$metaC['accounts'] = $mAccounts;
				$metaS = maybe_serialize($metaC);
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET `meta` = %s WHERE `id` = %d", $table_contacts, $metaS, $contact_id ) );

				// Queue notifications only for services used by this account's plan.
				\VWS_Service_Notifications::emit_account( $mysqli, (int) $created_account_id, array( 'keys' => array() ) );
				if ( \VWS_Service_Notifications::legacy_streaming_create( $mysqli, (int) $created_account_id ) ) { self::updateAccountsAPI( $options ); }

				if ( ! empty( $remote_context ) ) {
					self::remoteAccountUsageTouchByToken(
						$token,
						$remote_context,
						$contact_id,
						$options,
						array(
							'mark_created' => true,
							'mark_linked'  => true,
						)
					);
				}

				return 'Account created (' . $domain . ') with token: ' . $token . '.';
			}
			else
			{
				$link_update = false;
				if ( empty( $account['contactId'] ) || (int) $account['contactId'] !== (int) $contact_id ) {
					return __( 'An existing account uses this domain. Ask support to review ownership before linking it.', 'live-support-tickets' );
				}

				if ( ! empty( $remote_context ) ) {
					self::remoteAccountUsageTouchByToken(
						$account['token'] ?? '',
						$remote_context,
						$contact_id,
						$options,
						array(
							'mark_linked' => $link_update,
						)
					);
				}
				
				self::log( 'formAccount account already exists for domain: ' . $domain, 3, $options);

				return 'Account already exists for domain: ' . $domain . ' Contact support if you lost your token.';
			}

			} catch ( \VWS_Lifecycle_Error $error ) { return $error->getMessage();
			} finally { $mysqli->close(); }
		} else 
		{
			self::log( 'formAccount - host not configured ', 3, $options);
			return 'Accounts host not configured, yet.';
		}
	}

	static function departments($content_id = 0, $creator_id = 0, $site_id = 0, $options = null, $department_id = 0, $prefills = [])
	{
		if (!$options) $options = self::getOptions();

		$departments = [];

		if ( is_array( $options['departments'] ) )
		foreach ($options['departments'] as $id => $department)
		{
			if (
				( !$content_id && !$creator_id && $department['type'] == 0 ) || //site support
				( $content_id && !$creator_id && $department['type'] == 1 ) ||  //report to site
				( $content_id && $creator_id && $department['type'] == 2 ) ||  //content owner
				( !$content_id && $creator_id && $department['type'] == 3 ) //contact user
			 )
			 {
				 $department['value'] = $id;
				 $department['text'] = stripslashes( $department['text'] );
				 $department['key'] = stripslashes( $department['text'] );
				
				 if ( isset($department['fields']) ) $department['fields'] = self::fields( stripslashes($department['fields']), $options, 0, $prefills );

				 if ( isset($department['instructions']) ) $department['instructions'] = stripslashes( $department['instructions'] );
				
				 $departments[] = $department;

				 if ($department_id == $id) return $department;
			 }
		}

		if ($department_id) return [ 'value' => $department_id, 'text' => 'Any', 'key' => 'None', 'type' => 0 ];
		if (!count($departments)) return [ [ 'value' => 1, 'text' => 'General', 'key' => 'General', 'type' => 0 ] ];

		return $departments;
	}

	static function departmentName($department_id, $options = null)
	{
		if (!$options) $options = self::getOptions();

		$department = self::departments(0, 0, 0, $options, $department_id);
		return $department['text'] ?? "#$department_id: Department Not Found";
	}

	static function ticketDepartmentMeta( $ticket, $options = null ) {
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$ticket = is_object( $ticket ) ? $ticket : (object) array();
		$departmentMeta = self::departments(
			intval( $ticket->content ?? 0 ),
			intval( $ticket->creator ?? 0 ),
			intval( $ticket->site ?? 0 ),
			$options,
			intval( $ticket->department ?? 0 )
		);

		if ( ! empty( $ticket->creator ) ) {
			$creator = get_userdata( intval( $ticket->creator ) );
			if ( $creator ) {
				$departmentMeta['creator'] = $creator->display_name;
			}
		}

		if ( ! empty( $ticket->content ) ) {
			$content = get_post( intval( $ticket->content ) );
			if ( $content ) {
				$departmentMeta['content'] = $content->post_title;
				$departmentMeta['url']     = get_permalink( intval( $ticket->content ) );
			}
		}

		return $departmentMeta;
	}

	static function ticketDepartmentOptions( $ticket, $options = null ) {
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$ticket = is_object( $ticket ) ? $ticket : (object) array();

		return self::departments(
			intval( $ticket->content ?? 0 ),
			intval( $ticket->creator ?? 0 ),
			intval( $ticket->site ?? 0 ),
			$options
		);
	}

	static function site_manager_crm_context_default() {
		return "When writing support messages, use the support wiki and agentic-first content as needed to understand context.\nWrite messages in markdown because the videowhisper_support app renders markdown.\nPrefer linking or referring to user-facing pages, products, or site sections instead of internal wiki pages when communicating with participants.\nIf a participant writes in another language, answer in that language when possible, mention that the reply was AI translated, and note that the original documentation is in English.";
	}

	static function site_manager_crm_context( $options = null ) {
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$context = sanitize_textarea_field( (string) ( $options['crmContext'] ?? '' ) );
		if ( '' === trim( $context ) ) {
			$context = self::site_manager_crm_context_default();
		}

		return $context;
	}

	static function translations()
	{
		$options  = self::getOptions();
		$ttl_h    = intval( $options['cacheTranslationsTTL'] ?? 24 );
		// Transient key includes installed plugin version so a plugin update auto-busts the cache.
		$ver_slug = substr( md5( get_option( 'vwSupport_db_version', 'x' ) . ':' . VWLS_VERSION ), 0, 8 );
		$tr_key   = 'vws_translations_' . $ver_slug;
		if ( $ttl_h > 0 ) {
			$cached = get_transient( $tr_key );
			if ( $cached !== false ) return $cached;
		}

		$text = [
			'Open Conversation' => __('Open Conversation', 'live-support-tickets'),
			'Add Contact'	=> __('Add Contact', 'live-support-tickets'),
			'Remove Contact'	=> __('Remove Contact', 'live-support-tickets'),
			'Contact Name'	=> __('Contact Name', 'live-support-tickets'),
			'Contact'	=> __('Contact', 'live-support-tickets'),
			'Contact Type'	=> __('Contact Type', 'live-support-tickets'),
			'Email'	=> __('Email', 'live-support-tickets'),
			'Contact Role'	=> __('Contact Role', 'live-support-tickets'),
			'Upload'	=> __('Upload', 'live-support-tickets'),
			'Insert Recording' => __('Insert Recording', 'live-support-tickets'),
			'Unsupported email provider' => __('Unsupported email provider', 'live-support-tickets'),
			'Email address contains too many dots.' => __('Email address contains too many dots.', 'live-support-tickets'),
			'Name contains a restricted word.' => __('Name contains a restricted word.', 'live-support-tickets'),
		];

		$text['Send'] =  __('Send', 'live-support-tickets');
		$text['Conversation tools'] = __( 'Conversation tools', 'live-support-tickets' );
		$text['Find in conversation'] = __( 'Find in conversation', 'live-support-tickets' );
		$text['Attachments'] = __( 'Attachments', 'live-support-tickets' );
		$text['Marked unread'] = __( 'Marked unread', 'live-support-tickets' );
		$text['Mark unread'] = __( 'Mark unread', 'live-support-tickets' );
		$text['Unpin'] = __( 'Unpin', 'live-support-tickets' );
		$text['Pin'] = __( 'Pin', 'live-support-tickets' );
		$text['Unsnooze'] = __( 'Unsnooze', 'live-support-tickets' );
		$text['Snooze for one hour'] = __( 'Snooze for one hour', 'live-support-tickets' );
		$text['Notification preferences'] = __( 'Notification preferences', 'live-support-tickets' );
		$text['Search messages'] = __( 'Search messages', 'live-support-tickets' );
		$text['No matching messages.'] = __( 'No matching messages.', 'live-support-tickets' );
		$text['No attachments in this conversation.'] = __( 'No attachments in this conversation.', 'live-support-tickets' );
		$text['Attachment'] = __( 'Attachment', 'live-support-tickets' );
		$text['Media'] = __( 'Media', 'live-support-tickets' );
		$text['Unread messages'] = __( 'Unread messages', 'live-support-tickets' );
		$text['Inbox view'] = __( 'Inbox view', 'live-support-tickets' );
		$text['Inbox'] = __( 'Inbox', 'live-support-tickets' );
		$text['Unread'] = __( 'Unread', 'live-support-tickets' );
		$text['Snoozed'] = __( 'Snoozed', 'live-support-tickets' );
		$text['Pinned'] = __( 'Pinned', 'live-support-tickets' );
		$text['All conversations'] = __( 'All conversations', 'live-support-tickets' );
		$text['Could not save conversation preferences.'] = __( 'Could not save conversation preferences.', 'live-support-tickets' );
		$text['Sent'] = __( 'Sent', 'live-support-tickets' );
		$text['Read by another participant'] = __( 'Read by another participant', 'live-support-tickets' );
		$text['Send Message'] =  __('Send Message', 'live-support-tickets');
		$text['Write your message here'] =  __('Write your message here', 'live-support-tickets');
		$text['Emoticons'] =  __('Emoticons', 'live-support-tickets');
		$text['Nevermind'] =  __('Nevermind', 'live-support-tickets');
		$text['All'] =  __('All', 'live-support-tickets');
		$text['New'] =  __('New', 'live-support-tickets');
		$text['Pending'] =  __('Pending', 'live-support-tickets');
		$text['Answered'] =  __('Answered', 'live-support-tickets');
		$text['Pending Answered'] =  __('Pending Answered', 'live-support-tickets');
		$text['Closed'] =  __('Closed', 'live-support-tickets');
		$text['Public'] =  __('Public', 'live-support-tickets');
		$text['Locked'] =  __('Locked', 'live-support-tickets');
		$text['Status'] =  __('Status', 'live-support-tickets');
		$text['Created'] =  __('Created', 'live-support-tickets');
		$text['Updated'] =  __('Updated', 'live-support-tickets');

		$text = array_merge( $text, \VWS_Conversation_Drafts::labels() );
		if ( $ttl_h > 0 ) set_transient( $tr_key, $text, $ttl_h * HOUR_IN_SECONDS );
		wp_cache_set( 'vws_translations', $text, 'vws' ); // in-memory only for this request
		return $text;

	}

	static function language2flag($lang)
			 {
				 $flags = [ 'en-us'=>'us', 'en-gb'=>'gb', 'pt-br'=> 'br', 'pt-pt' => 'pt','zh'=>'cn', 'ja' => 'jp', 'el' => 'gr', 'da' => 'dk', 'en' => 'us',  'ko'=>'kr', 'nb'=>'no'];
				 if ( array_key_exists($lang, $flags ) ) return $flags[ $lang ];
				 return $lang;
			 }

	/**
	 * Normalize a configured support-app language code without deciding whether
	 * that code is available for this installation.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	static function languageCodeNormalize( $language ) {
		$language = strtolower( trim( sanitize_text_field( (string) $language ) ) );
		$language = sanitize_key( str_replace( '_', '-', $language ) );
		if ( in_array( $language, array( 'no', 'nn' ), true ) ) {
			return 'nb';
		}
		return $language;
	}

	/**
	 * Return the language configuration used by the support app and external
	 * integrations. Generic `en` is deliberately not accepted: the support
	 * app uses a regional English code such as `en-us` or `en-gb`.
	 *
	 * @param array|null $options Plugin options.
	 * @return array
	 */
	static function languageConfiguration( $options = null ) {
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$configured_languages = get_option( 'VWdeepLlangs', array() );
		$configured_languages = is_array( $configured_languages ) ? $configured_languages : array();
		$languages            = array();

		foreach ( $configured_languages as $code => $label ) {
			$code = self::languageCodeNormalize( $code );
			if ( ! $code || 'en' === $code ) {
				continue;
			}
			$languages[ $code ] = sanitize_text_field( (string) $label );
		}

		if ( empty( $languages ) ) {
			$languages['en-us'] = 'English US';
		}

		$default_language = self::languageCodeNormalize( $options['languageDefault'] ?? '' );
		if ( ! $default_language || 'en' === $default_language || ! array_key_exists( $default_language, $languages ) ) {
			$default_language = array_key_exists( 'en-us', $languages ) ? 'en-us' : (string) array_key_first( $languages );
		}

		$available_languages = array();
		foreach ( $languages as $code => $label ) {
			$available_languages[] = array(
				'code'  => $code,
				'label' => $label,
				'flag'  => self::language2flag( $code ),
			);
		}

		return array(
			'default_language'    => $default_language,
			'available_languages' => $available_languages,
			'available_codes'     => array_keys( $languages ),
		);
	}

	/**
	 * Resolve a caller-supplied language to a configured support-app language.
	 * Missing, generic, and unrecognized values use the configured default.
	 *
	 * @param string     $language Requested language code.
	 * @param array|null $options Plugin options.
	 * @return array
	 */
	static function languageResolve( $language, $options = null ) {
		$configuration = self::languageConfiguration( $options );
		$requested     = self::languageCodeNormalize( $language );
		$is_valid      = $requested && 'en' !== $requested && in_array( $requested, $configuration['available_codes'], true );
		$resolved      = $is_valid ? $requested : $configuration['default_language'];

		return array(
			'language'          => $resolved,
			'flag'              => self::language2flag( $resolved ),
			'requested_language' => $requested,
			'default_language'  => $configuration['default_language'],
			'used_default'      => ! $is_valid,
			'available_codes'   => $configuration['available_codes'],
		);
	}
	
	static function languageField($userID, $options)
	{
		$configuration = self::languageConfiguration( $options );
		$langs         = array();
		foreach ( $configuration['available_languages'] as $language ) {
			$langs[] = array(
				'value' => $language['code'],
				'flag'  => $language['flag'],
				'key'   => $language['code'],
				'text'  => $language['label'],
			);
		}
		
				$h5v_language = '';
			 	if ($userID) $h5v_language = get_user_meta( $userID, 'h5v_language', true );
			$h5v_language = self::languageResolve( $h5v_language, $options )['language'];

	 			return [
	 			'name'        => 'h5v_language',
				'description' => __( 'My Language', 'live-support-tickets' ),
				'details'     => __( 'Language you will be using in conversations and target for translations.', 'live-support-tickets' ),
				'type'        => 'dropdown',
				'value'       => $h5v_language,
				'flag'		  => self::language2flag($h5v_language),
				'options'     => $langs,	 			
	 			];


	}

		static function csvStringToArray( $value ) {
			if ( is_array( $value ) ) {
				return array_values(
					array_filter(
						array_map(
							static function( $item ) {
								return trim( sanitize_text_field( (string) $item ) );
							},
							$value
						)
					)
				);
			}

			if ( ! is_string( $value ) || $value === '' ) {
				return [];
			}

			$items = preg_split( '/[\r\n,]+/', $value );

			return array_values(
				array_filter(
					array_map(
						static function( $item ) {
							return trim( sanitize_text_field( $item ) );
						},
						$items
					)
				)
			);
		}

		static function unsupportedEmailProviders( $options = null ) {
			if ( ! $options ) {
				$options = self::getOptions();
			}

			return array_map( 'strtolower', self::csvStringToArray( $options['emailsUnsupported'] ?? '' ) );
		}

		static function restrictedContactNameWords( $options = null ) {
			if ( ! $options ) {
				$options = self::getOptions();
			}

			return array_values( array_unique( array_map( 'strtolower', self::csvStringToArray( $options['contactNameRestrictedWords'] ?? '' ) ) ) );
		}

		static function emailMaxDots( $options = null ) {
			if ( ! $options ) {
				$options = self::getOptions();
			}

			return max( 0, intval( $options['emailMaxDots'] ?? 0 ) );
		}

		static function validateEmailRestrictions( $email, $options = null ) {
			if ( ! $options ) {
				$options = self::getOptions();
			}

			$email = strtolower( trim( (string) $email ) );
			if ( $email === '' ) {
				return false;
			}

			$email_domain = strtolower( substr( strrchr( $email, '@' ), 1 ) ?: '' );
			if ( $email_domain && in_array( $email_domain, self::unsupportedEmailProviders( $options ), true ) ) {
				return __( 'Unsupported email provider.', 'live-support-tickets' ) . ' ' . $email_domain;
			}

			$email_max_dots = self::emailMaxDots( $options );
			if ( $email_max_dots > 0 && substr_count( $email, '.' ) > $email_max_dots ) {
				return sprintf(
					/* translators: %d: maximum allowed number of dots in email address */
					__( 'Email address contains too many dots. Maximum allowed: %d.', 'live-support-tickets' ),
					$email_max_dots
				);
			}

			return false;
		}


	function vws_contact_option()
	{
		$contact_id = intval( $_POST['contact_id'] ?? 0 );
		$confirm    = sanitize_text_field( wp_unslash( $_POST['confirm'] ?? '' ) );
		$pin        = sanitize_text_field( wp_unslash( $_POST['pin']     ?? '' ) );
		$name       = sanitize_key( wp_unslash( $_POST['name']  ?? '' ) );
		$value      = sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) );

		$allowed_options = [ 'vws_mode' ];

		if ( ! $contact_id || ! in_array( $name, $allowed_options, true ) || ! in_array( $value, array( 'auto', 'light', 'dark', 'system' ), true ) ) {
			echo json_encode( [ 'error' => true, 'info' => 'Invalid parameters' ] );
			die();
		}

		global $wpdb;
		$table_contacts        = $wpdb->prefix . 'vws_contacts';
		$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';

		$contact = null;

		if ( $confirm ) {
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE id=%d AND pin=%s LIMIT 1",
				$contact_id, $confirm
			) );
		}

		if ( ! $contact && $pin ) {
			$tc = $wpdb->get_row( $wpdb->prepare(
				"SELECT ttc.* FROM `$table_ticket_contacts` ttc WHERE ttc.cid=%d AND ttc.pin=%s LIMIT 1",
				$contact_id, $pin
			) );
			if ( $tc ) $contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE id=%d LIMIT 1", $contact_id
			) );
		}

		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! $contact && is_user_logged_in() && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			$uid     = intval( get_current_user_id() );
			$contact = $wpdb->get_row( $wpdb->prepare(
				"SELECT * FROM `$table_contacts` WHERE id=%d AND uid=%d LIMIT 1",
				$contact_id, $uid
			) );
		}

		if ( ! $contact ) {
			echo json_encode( [ 'error' => true, 'info' => 'Access denied' ] );
			die();
		}

		// Save to contact meta
		$meta = self::dataUnserialize(  $contact->meta );
		if ( ! is_array( $meta ) ) $meta = [];
		$meta[ $name ] = $value;
		$wpdb->update( $table_contacts, [ 'meta' => maybe_serialize( $meta ) ], [ 'id' => $contact_id ], [ '%s' ], [ '%d' ] );

		// Also save to WP user meta if this contact is a registered user
		if ( $contact->uid ) update_user_meta( intval( $contact->uid ), $name, $value );

		echo json_encode( [ 'saved' => true ] );
		die();
	}

	/**
	 * Return the current cache salt (integer). All salted transient keys incorporate this
	 * value so that incrementing it instantly invalidates all guest config caches without
	 * needing to enumerate and delete individual keys.
	 */
	static function getCacheSalt() {
		return intval( get_option( 'vws_cache_salt', 0 ) );
	}

	/**
	 * Increment the cache salt (invalidates all guest config caches) and delete the
	 * named translation / language-list transients so they are rebuilt on next request.
	 * Called on settings save and from the Performance tab "Clear All Caches" button.
	 */
	static function clearAllCaches( $options = null ) {
		// Increment salt — guest config transients that embed the old salt are orphaned.
		update_option( 'vws_cache_salt', self::getCacheSalt() + 1, false );
		// Delete specific named transients (translations, language list).
		delete_transient( 'vws_translations' );
		delete_transient( 'vws_lang_list' );
		// Flush in-memory object cache entries.
		wp_cache_delete( 'vws_translations', 'vws' );
		wp_cache_delete( 'vws_lang_options', 'vws' );
	}

	function vws_app()
			{
				//admin-ajax : retrieve logged in user session info, nonce, contact, app config

				$options = self::getOptions();

				//niche
				$site_id = intval( $_POST['site_id'] ?? 0 );
				$content_id = intval( $_POST['content_id'] ?? 0 );
				$creator_id = intval( $_POST['creator_id'] ?? 0 );

				//target
				$form = sanitize_text_field( wp_unslash( $_POST['form'] ?? '' ) ); //form name
				$department_name = sanitize_text_field( wp_unslash( $_POST['department'] ?? '' ) ); //department name
				$lead_token = sanitize_text_field( wp_unslash( $_POST['lead'] ?? '' ) );
				$lead_payload = self::lead_form_app_payload( $lead_token );
				if ( $lead_payload ) {
					$form = $lead_payload['form_name'];
					if ( ! $department_name && ! empty( $lead_payload['department_id'] ) ) {
						$department_name = '';
					}
				}

				//field prefills from URL params
				$prefills_raw = $_POST['prefills'] ?? '';
				$prefills = [];
				if ( $prefills_raw ) {
					$decoded = json_decode( wp_unslash( $prefills_raw ), true );
					if ( is_array( $decoded ) ) {
						foreach ( $decoded as $k => $v ) {
							$prefills[ sanitize_text_field( $k ) ] = sanitize_text_field( $v );
						}
					}
				}

				//ticket
				$ticket_id = intval( $_POST['ticket_id'] ?? 0 );

				$contact_id = 0;
				$contact_confirmed = false;

				// output clean
				if ( ob_get_level() > 0 ) ob_clean();

				// --- Guest fast path ---
				// For anonymous (non-logged-in) visitors the config is the same for everyone
				// with identical context/form params. Return a cached config + fresh nonce
				// to skip translations, departments, languageField, permalink, and form processing.
				$guest_ttl_min = intval( $options['cacheGuestTTL'] ?? 30 );
				if ( ! $lead_payload && ! is_user_logged_in() && $guest_ttl_min > 0 ) {
					$cache_salt      = self::getCacheSalt();
					$guest_cache_key = 'vws_gc_' . $cache_salt . '_' . md5( "$site_id|$content_id|$creator_id|$form|$department_name|" . wp_json_encode( $prefills ) );
					$cached_config   = get_transient( $guest_cache_key );
					if ( $cached_config !== false ) {
						echo json_encode( [
							'session' => [ 'login' => 0, 'nonce' => wp_create_nonce( 'wp_rest' ) ],
							'config'  => $cached_config,
						] );
						die();
					}
				}

				$result = [];

				//current user language
				$h5v_language = '';
				if ( is_user_logged_in() ) $h5v_language = get_user_meta( get_current_user_id(), 'h5v_language', true );
				$h5v_language = self::languageResolve( $h5v_language, $options )['language'];
				$h5v_flag     = self::language2flag( $h5v_language );

				$userID = get_current_user_id();

				$emailsUnsupported = self::unsupportedEmailProviders( $options );
				$restrictedNameWords = self::restrictedContactNameWords( $options );


				// Apply defaultMode setting — FansPaysite integration overrides with per-user theme preference.
				$defaultMode     = $options['defaultMode'] ?? 'auto';
				$configDarkMode  = false;
				$configClassName = '';

				if ( ! empty( $options['fanspaysiteIntegration'] ) && function_exists( 'fanspaysite_get_current_theme_mode' ) ) {
					// Use the visitor's FansPaysite mode preference (user meta → cookie → site default).
					// 'auto' is left as false here; the client resolves it via html[data-theme] observation.
					$fpsMode = fanspaysite_get_current_theme_mode();
					if ( $fpsMode === 'dark' ) { $configDarkMode = true; $configClassName = 'inverted'; }
				} elseif ( $defaultMode === 'dark' ) {
					$configDarkMode  = true;
					$configClassName = 'inverted';
				}

				$config = [
					'ticketUpdateInterval' => 15000,
					'autosaveInterval'     => intval( $options['autosaveInterval'] ?? 10 ) * 1000, // ms
					'autosaveDrafts'       => intval( $options['autosaveDrafts']   ?? 3 ),
					'perPage'              => intval( $options['perPage'] ?? 10 ),
					'text' => self::translations(),
					'darkMode' => $configDarkMode,
					'className' => $configClassName,
					'backgroundColor' => '#EEEEEE', //#333333
					'site_id' => $site_id,
					'content_id' => $content_id,
					'creator_id' => $creator_id,
					'termsURL' => ( $options['p_videowhisper_support_terms'] ?? false ) ? get_permalink($options['p_videowhisper_support_terms']) : get_site_url(), 
					'multilanguage'    =>  $options['multilanguage'] ? true : false,
					'translations' 	   => ( $options['translations'] == 'all' ? true : ( $options['translations'] == 'registered' ? is_user_logged_in() : false )  ),
					'languages'    	   => self::languageField($userID, $options),
					'language' => $h5v_language,
					'flag' => $h5v_flag,
					'serverURL2'	   => plugins_url('live-support-tickets/server/'), //fast server
					'emailsUnsupported' => $emailsUnsupported,
					'emailMaxDots' => self::emailMaxDots( $options ),
					'restrictedContactNameWords' => $restrictedNameWords,
					'registerConversation' => ($options['registerConversation'] ?? false) ? true : false,
					'recaptcha' => self::recaptchaClientConfig( $options ),
					'siteAdmin' =>   ( $userID && user_can( $userID, 'manage_options' ) ? true : false ),
				];

				$config['departments'] = self::departments($content_id, $creator_id, $site_id, $options, 0, $prefills);

				$default = absint( $options['departmentDefaultGeneral'] ?? 0 );
				if ( 1 === count( $config['departments'] ) || in_array( $default, array_map( 'intval', array_column( $config['departments'], 'value' ) ), true ) ) {
					$config['departmentDefault'] = \VWS_Support_Departments::pick( $options, $config['departments'] )['value'];
				}

				foreach ($config['departments'] as $department)
				{
					if ($department['text'] == $department_name)
					{
						$config['departmentDefault'] = $department['value'];
						break;
					}
				}

				//context
				$context = [];
				if ($creator_id)
				{
					$creator = get_userdata($creator_id);
					if ($creator) $context['creator'] = $creator->display_name;
				}

				if ($content_id)
				{
					$content = get_post($content_id);
					if ($content)
					{
						$context['content'] = $content->post_title;
						$context['url'] = get_permalink( $content_id );
					}
				}

				$config['context'] = $context;

				if (is_user_logged_in())
				{
				$current_user = wp_get_current_user();
				$uid = intval($current_user->ID);
				$email = sanitize_email($current_user->user_email);

				global $wpdb;
				$table_contacts = $wpdb->prefix . 'vws_contacts';

					$session = ['login' => 1, 'nonce' => wp_create_nonce( 'wp_rest' ) ];

// Two indexed lookups instead of one OR query (uid and contact each have their own index)
				$contact = $wpdb->get_row( $wpdb->prepare(
					"SELECT * FROM `$table_contacts` WHERE `uid` = %d LIMIT 1", $uid
				) );
				if ( ! $contact ) {
					$contact = $wpdb->get_row( $wpdb->prepare(
						"SELECT * FROM `$table_contacts` WHERE `contact` = %s LIMIT 1", $email
					) );
				}

						if ($contact)
						{
							$result['contact'] = [ 'id' => intval($contact->id), 'uid'=>$uid,  'name' => $contact->name, 'contact' => $contact->contact, 'type' => $contact->type, 'confirmed' => intval($contact->confirmed), 'pin' => $contact->pin ];

							if (!$contact->uid) //update contact if not assigned to current user but email matches current loggend in user
							{
							$wpdb->update( $table_contacts, array( 'uid' => $uid ), array( 'id' => $contact->id ), array( '%d' ), array( '%d' ) );
							}
							
							$contact_id = intval($contact->id);
							if ($contact->confirmed) {
								$contact_confirmed = true;
								if ( (int) $contact->uid === $uid ) {
								\VWS_Conversation_Status::for_contact( (int) $contact->id );
								}
							}
						}
						else //create contact for current logged in user
						{

							$name = $current_user->display_name;
							$email = $current_user->user_email;
							$type = 'email';
							$pin = self::pinGenerate();

								$meta = [];
								$meta['created_ip'] = self::get_ip_address();
								$meta['created_location'] = self::ip2location($meta['created_ip']);
								$meta['created_by'] = 'login';
								$metaS = maybe_serialize($meta);

							$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `uid`, `name`, `contact`, `type`, `pin`, `created`, `meta`, `confirmed` ) VALUES ( %d, %s, %s, %s, %s, %d, %s, %d )", $table_contacts, $uid, $name, $email, $type, $pin, time(), $metaS, time() ) );
							$contact_id = $wpdb->insert_id;

							if ($contact_id)
							{
								$result['contact'] = [ 'id' => intval($contact_id), 'uid'=> $uid,  'name' => $name, 'contact' => $email, 'type' => 'email', 'confirmed' => time(), 'pin' => $pin ];
								$url = add_query_arg( [ 'contact' => $contact_id, 'confirm' => $pin ], $options['appURL'] ) . '#vws';

								$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table_contacts, $contact_id ) );

								// maybe option to also confirm/notify members
								// self::notifyContact($contact_id, $options['notifyConfirmSubject'], $options['notifyConfirmMessage'] . ' ' . $url);

								$contact_confirmed = true;

							}else $result['error'] = __( 'The contact could not be saved. Please try again later.', 'live-support-tickets' );

						//end create contact
						}

						if ($options['micropayments'] && class_exists( 'VWpaidMembership' ) )
						{
							if ($ticket_id) {
								$table_tickets = $wpdb->prefix . 'vws_tickets';
								$ticket =  $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d LIMIT 1", $table_tickets, $ticket_id ) );
								$isRep = self::isRepresentative( $contact, $ticket );
								if (!$creator_id) $creator_id = $ticket->creator; //creator for existing ticket
							}else $isRep = self::isRepresentative( $contact, null );

							if (!$isRep) //only non represenatives get costs
							if ( ($creator_id && $options['micropayments'] == 'users') || ($options['micropayments'] == 'all') ) //paid mode
							{
						
								//get custom creator cost from user meta, if set
								$conversationCost = get_user_meta( $creator_id, 'vwSupport_conversation_cost', true);
								if ($conversationCost) $costCoversation = floatval($conversationCost);
								else $costCoversation = floatval($options['micropaymentsConversation']);
								$config['costConversation'] = $costCoversation;

								//get custom creator cost from user meta, if set
								$messageCost = get_user_meta( $creator_id, 'vwSupport_message_cost', true);
								if ($messageCost) $costMessage = floatval($messageCost);
								else $costMessage = floatval($options['micropaymentsMessage']);
								$config['costMessage'] = $costMessage;

								$config['costCurrency'] = \VWpaidMembership::option( 'currency' );
								$config['costBalance'] = \VWpaidMembership::balance();
								$result['balance'] = $config['costBalance'];
							}

					    }

						}else
						{
							$session = ['login' => 0, 'nonce' => wp_create_nonce( 'wp_rest' )];

							//microPayments integration
							if ($options['micropayments'] && class_exists( 'VWpaidMembership' ) )
							if ( ($creator_id && $options['micropayments'] == 'users') || ($options['micropayments'] == 'all') ) //paid mode
							self::errorExit('Login is required to open paid conversations.');
					 }

				$result['session'] = $session;

				// Include saved user mode preference so React can restore it on load
				if ( isset( $contact ) && $contact ) {
					$contactMeta = self::dataUnserialize(  $contact->meta );
					if ( is_array( $contactMeta ) && isset( $contactMeta['vws_mode'] ) ) {
						$config['userMode'] = sanitize_text_field( $contactMeta['vws_mode'] );
					} elseif ( $contact->uid ) {
						$savedMode = get_user_meta( intval( $contact->uid ), 'vws_mode', true );
						if ( $savedMode ) $config['userMode'] = sanitize_text_field( $savedMode );
					}
				}

				$config[ 'form' ] = $lead_payload ? $lead_payload['form'] : ( $form ? self::form( $form, $options, $contact_id, $contact_confimed, $prefills ) : false );
				if ( $lead_payload ) {
					$config['departmentDefault'] = absint( $lead_payload['department_id'] );
					$result['lead'] = $lead_payload;
				}

				$config['gtag'] = ! empty( $options['gtagDisabled'] ) ? [] : [
					'contactView'      => $options['gtagContactView'] ?? '',
					'contactNew'       => $options['gtagContactNew'] ?? '',
					'contactConfirm'   => $options['gtagContactConfirm'] ?? '',
					'message'          => $options['gtagMessage'] ?? '',
					'conversation'     => $options['gtagConversation'] ?? '',
					'conversationView' => $options['gtagConversationView'] ?? '',
				];

				// Store guest config in transient (only for anonymous visitors; TTL from settings).
				if ( ! $lead_payload && ! is_user_logged_in() && $guest_ttl_min > 0 ) {
					$cache_salt      = self::getCacheSalt();
					$guest_cache_key = 'vws_gc_' . $cache_salt . '_' . md5( "$site_id|$content_id|$creator_id|$form|$department_name|" . wp_json_encode( $prefills ) );
					set_transient( $guest_cache_key, $config, $guest_ttl_min * MINUTE_IN_SECONDS );
				}

				$result['config'] = $config;

				echo json_encode( $result );
				die();
		}

	static function messageNotifyPreview($message, $type = 'email')
	{
		//preview of message in notification
		$preview = $message;

		$words = 100;
		if ($type != 'email') $words = 20;

		$preview = wp_strip_all_tags($preview);
		$preview = trim($preview);

		$preview = wp_trim_words( $preview , $words, '...' );

		return $preview;
	}

	static function emailNotificationMailer( $options = null )
	{
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$mailer = sanitize_key( (string) ( $options['notifyEmailMailer'] ?? '' ) );
		if ( ! in_array( $mailer, array( 'wp_mail', 'postmark', 'brevo' ), true ) ) {
			$mailer = ! empty( $options['postmarkUseNotifications'] ) ? 'postmark' : 'wp_mail';
		}

		return $mailer;
	}

	static function emailNotificationTag( $tag = 'notify' )
	{
		$tag = sanitize_key( (string) $tag );
		return '' !== $tag ? $tag : 'notify';
	}

	static function postmarkSendEmail( $to, $subject, $text_body, $html_body = '', $options = null, $force = false, $tag = 'notify' )
	{
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$to = sanitize_email( $to );
		$subject = sanitize_text_field( (string) $subject );
		$text_body = (string) $text_body;
		$html_body = (string) $html_body;
		$token = trim( (string) ( $options['postmarkServerToken'] ?? '' ) );
		$from = trim( (string) ( $options['postmarkFromAddress'] ?? '' ) );
		$tag = self::emailNotificationTag( $tag );

		if ( ! $force && 'postmark' !== self::emailNotificationMailer( $options ) ) {
			return new \WP_Error( 'postmark_disabled', 'PostMark is disabled for notifications.' );
		}
		if ( ! is_email( $to ) ) {
			return new \WP_Error( 'postmark_invalid_to', 'Invalid PostMark recipient email address.' );
		}
		if ( '' === $token ) {
			return new \WP_Error( 'postmark_missing_token', 'PostMark Server API token is missing.' );
		}
		if ( '' === $from ) {
			return new \WP_Error( 'postmark_missing_from', 'PostMark From address is missing.' );
		}
		if ( '' === $text_body && '' !== $html_body ) {
			$text_body = wp_strip_all_tags( $html_body );
		}
		if ( '' === $text_body && '' === $html_body ) {
			return new \WP_Error( 'postmark_missing_body', 'PostMark TextBody or HtmlBody is required.' );
		}

		$payload = array(
			'From' => $from,
			'To' => $to,
			'Subject' => $subject,
			'TextBody' => $text_body,
			'MessageStream' => 'outbound',
			'Tag' => $tag,
		);
		if ( '' !== $html_body ) {
			$payload['HtmlBody'] = $html_body;
		}

		$response = wp_remote_post(
			'https://api.postmarkapp.com/email',
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept' => 'application/json',
					'Content-Type' => 'application/json',
					'X-Postmark-Server-Token' => $token,
				),
				'body' => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = intval( wp_remote_retrieve_response_code( $response ) );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ( is_array( $body ) && ! empty( $body['ErrorCode'] ) ) ) {
			$message = is_array( $body ) && ! empty( $body['Message'] ) ? sanitize_text_field( $body['Message'] ) : 'PostMark API request failed.';
			return new \WP_Error( 'postmark_api_error', $message . ' HTTP ' . $code );
		}

		return true;
	}

	static function brevoSendEmail( $to, $subject, $text_body, $html_body = '', $options = null, $force = false, $tag = 'notify' )
	{
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$to = sanitize_email( $to );
		$subject = sanitize_text_field( (string) $subject );
		$text_body = (string) $text_body;
		$html_body = (string) $html_body;
		$api_key = trim( (string) ( $options['brevoApiKey'] ?? '' ) );
		$sender_name = trim( sanitize_text_field( (string) ( $options['brevoSenderName'] ?? '' ) ) );
		$sender_email = sanitize_email( (string) ( $options['brevoSenderEmail'] ?? '' ) );
		$tag = self::emailNotificationTag( $tag );

		if ( ! $force && 'brevo' !== self::emailNotificationMailer( $options ) ) {
			return new \WP_Error( 'brevo_disabled', 'Brevo is disabled for notifications.' );
		}
		if ( ! is_email( $to ) ) {
			return new \WP_Error( 'brevo_invalid_to', 'Invalid Brevo recipient email address.' );
		}
		if ( '' === $api_key ) {
			return new \WP_Error( 'brevo_missing_api_key', 'Brevo API key is missing.' );
		}
		if ( '' === $sender_name ) {
			return new \WP_Error( 'brevo_missing_sender_name', 'Brevo sender name is missing.' );
		}
		if ( ! is_email( $sender_email ) ) {
			return new \WP_Error( 'brevo_missing_sender_email', 'Brevo sender email is missing or invalid.' );
		}
		if ( '' === $text_body && '' !== $html_body ) {
			$text_body = wp_strip_all_tags( $html_body );
		}
		if ( '' === $text_body && '' === $html_body ) {
			return new \WP_Error( 'brevo_missing_body', 'Brevo textContent or htmlContent is required.' );
		}

		$payload = array(
			'sender' => array(
				'name' => $sender_name,
				'email' => $sender_email,
			),
			'to' => array(
				array(
					'email' => $to,
				),
			),
			'subject' => $subject,
			'tags' => array( $tag ),
		);
		if ( '' !== trim( $html_body ) ) {
			$payload['htmlContent'] = $html_body;
		} else {
			$payload['textContent'] = $text_body;
		}

		$response = wp_remote_post(
			'https://api.brevo.com/v3/smtp/email',
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept' => 'application/json',
					'Content-Type' => 'application/json',
					'api-key' => $api_key,
				),
				'body' => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = intval( wp_remote_retrieve_response_code( $response ) );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$message = 'Brevo API request failed.';
			if ( is_array( $body ) ) {
				if ( ! empty( $body['message'] ) ) {
					$message = sanitize_text_field( $body['message'] );
				} elseif ( ! empty( $body['code'] ) ) {
					$message = sanitize_text_field( $body['code'] );
				}
			}
			return new \WP_Error( 'brevo_api_error', $message . ' HTTP ' . $code );
		}

		return true;
	}

	/** Render the two account notification bodies. Older text templates append the token. */
	public static function accountNotificationContent( array $options, string $token ): array {
		$downloads_url = \VWS_Lifecycle_Connection_Support::downloads_url();
		$copy          = array(
			'Sign in to VideoWhisper Downloads to review and download VideoWhisper Updater. Install and connect the Updater on your site to access Pro plugins included with your plan or trial.' => __( 'Sign in to VideoWhisper Downloads to review and download VideoWhisper Updater. Install and connect the Updater on your site to access Pro plugins included with your plan or trial.', 'live-support-tickets' ),
			'Open VideoWhisper Downloads' => __( 'Open VideoWhisper Downloads', 'live-support-tickets' ),
		);
		$template      = (string) $options['notifyAccountMessage'];
		$text          = strtr( $template, $copy + array( '{item}' => $token, '{downloads_url}' => esc_url_raw( $downloads_url ) ) );
		if ( ! str_contains( $template, '{item}' ) ) {
			$text .= ' ' . $token;
		}
		$html = self::notificationHtmlContent( 'notifyAccountMessage', $options, array_map( 'esc_html', $copy ) + array( '{item}' => esc_html( $token ), '{downloads_url}' => esc_url( $downloads_url ) ) );
		return array( $text, $html );
	}

	static function notificationHtmlContent( $message_key, $options, $replace = array(), $fallback_url = '' )
	{
		if ( empty( $options['notifyIncludeHtml'] ) ) {
			return '';
		}

		$html_key = $message_key . 'Html';
		$html = (string) ( $options[ $html_key ] ?? '' );
		if ( '' === trim( $html ) ) {
			return '';
		}

		$has_url_placeholder = false !== strpos( $html, '{url}' );
		$html = strtr( $html, $replace );
		if ( $fallback_url && ! $has_url_placeholder ) {
			$html .= '<p><a href="' . esc_url( $fallback_url ) . '">' . esc_html( $fallback_url ) . '</a></p>';
		}

		return wp_kses_post( $html );
	}

	static function notifyContact($contact_id, $subject, $content, $options = null, $always = false, $item_id = 0, $html_content = '', $tag = 'notify', $ticket_id = 0, &$suppressed = null)
	{
		//notifies a contact
		if (!$options) $options = self::getOptions();
		$tag = self::emailNotificationTag( $tag );
		$suppressed = false;

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';

		$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table_contacts, $contact_id ) );

		if ($contact)
		{
			if ( 'email' === $contact->type && in_array( $tag, array( 'message', 'conversation', 'notify', 'invite', 'remind', 'form-invite', 'account' ), true ) ) {
				$destination = apply_filters( 'vws_crm_email_destination_v1', $contact->contact, $contact, (int) $ticket_id );
				if ( ! is_string( $destination ) || '' === $destination ) {
					$suppressed = true;
					return;
				}
				$contact->contact = $destination;
			}
			$meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
			if (!is_array($meta)) $meta = [];

			$lastKey = 'lastNotification';
			if ($item_id) $lastKey .= $item_id;

			//contact cooldown
			if (!$always) if ($options['notifyCooldownContact']) if ( array_key_exists($lastKey, $meta) ) if ( time() - $meta[$lastKey] < $options['notifyCooldownContact'] ) 
			{
				self::log( 'notifyContact Cooldown #' . $contact_id . ' item='. $item_id . ' / ' . $subject, 3, $options );
				return 'Cooldown. Try again in ' . ( $options['notifyCooldownContact'] - ( time() - $meta['lastNotification'] ) ) . ' seconds.';
			}


			$cooldown = -1;
			if ( array_key_exists($lastKey, $meta) ) $cooldown =  time() - $meta[$lastKey];

			if ($contact->type == 'email') if (!is_email($contact->contact))  
			{
				self::log( 'notifyContact Invalid Email for #' . $contact_id , 1, $options );
				return 'Invalid email address.';
			}

			//replace placeholders
			$replace = [ '{name}' => $contact->name, '{contact}' => $contact->contact, '{type}'=> $contact->type, '{item}' => $item_id ];
			$subject = strtr($subject, $replace);
			$content = strtr($content, $replace);
			$html_content = strtr( (string) $html_content, $replace );

			if ($contact->type == 'email') if ($options['notifyEmail'])
			{
				$footer = strtr($options['notifyMessageFooter'], $replace);
				if ($footer) $content .= "\n\n" . $footer;
				if ( ! empty( $options['notifyIncludeHtml'] ) && '' !== trim( $html_content ) ) {
					$footer_html = strtr( (string) ( $options['notifyMessageFooterHtml'] ?? '' ), $replace );
					if ( $footer_html ) {
						$html_content .= "\n" . $footer_html;
					}
					$html_content = wp_kses_post( $html_content );
				} else {
					$html_content = '';
				}

				$mailer = self::emailNotificationMailer( $options );
				if ( 'postmark' === $mailer ) {
					$mailer_result = self::postmarkSendEmail( $contact->contact, $subject, $content, $html_content, $options, false, $tag );
					$sent = true === $mailer_result;
					if ( ! $sent ) {
						$mailer_error = is_wp_error( $mailer_result ) ? $mailer_result->get_error_message() : (string) $mailer_result;
					}
				} elseif ( 'brevo' === $mailer ) {
					$mailer_result = self::brevoSendEmail( $contact->contact, $subject, $content, $html_content, $options, false, $tag );
					$sent = true === $mailer_result;
					if ( ! $sent ) {
						$mailer_error = is_wp_error( $mailer_result ) ? $mailer_result->get_error_message() : (string) $mailer_result;
					}
				} else {
					$headers = array();
					$mail_content = $content;
					if ( '' !== trim( $html_content ) ) {
						$mail_content = $html_content;
						$headers[] = 'Content-Type: text/html; charset=UTF-8';
					}
					$sent = wp_mail( $contact->contact, $subject, $mail_content, $headers );
				}

				//

				if ($sent)
				{

				if (array_key_exists('notifications', $meta)) $meta['notifications']++; else $meta['notifications'] = 1;
				$meta[$lastKey] = time();
				$meta['lastNotification'] = $meta[$lastKey];
				$meta['lastSender'] = $mailer;
				if ($item_id) $meta['lastSender' . $item_id] = $mailer;

				self::log( 'notifyContact #' . $contact_id . ' / ' . $subject . ' / notifications=' . $meta['notifications'] . ' / cooldown=' .$cooldown , 4, $options );

				//clean metas for other expired notifications (starting with lastNotification), if older than time() - $options['notifyCooldownContact']
				foreach ($meta as $key => $value)
				{
					if ( strpos($key, 'lastNotification') === 0 ) if ( time() - $value > $options['notifyCooldownContact'] ) unset($meta[$key]);
				}

				$metaS = maybe_serialize($meta);

				//update meta
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET meta=%s WHERE id=%d", $table_contacts, $metaS, $contact_id ) );

				//log any sql error
				if ($wpdb->last_error) self::log( 'notifyContact: activity database write failed.', 1, $options );

				return;
				} 
				else  
				{
					$system = 'postmark' === $mailer ? 'PostMark' : ( 'brevo' === $mailer ? 'Brevo' : 'wp_mail' );
					$error_message = ! empty( $mailer_error ) ? ': ' . $mailer_error : '';
					self::log( 'notifyContact Failed ' . $system . ' to #' . $contact_id . ' / ' . $subject . $error_message , 1, $options );
					return 'Failed ' . $system . $error_message;
				}
			}
		}

		return 'Contact not found #' . $contact_id;
	}

	/**
	 * Notify authorized participants after delivery of a conversation message.
	 *
	 * @param array $result Notification result from previous filters.
	 * @param array $args Message context.
	 * @return array
	 */
	public static function notify_conversation_participants( $result, $args ) {
		$result = is_array( $result ) ? $result : array();
		$args   = is_array( $args ) ? $args : array();

		if ( ! empty( $args['draft'] ) ) {
			$result['skipped'] = 'draft';
			return $result;
		}

		$ticket_id         = intval( $args['conversation_id'] ?? 0 );
		$sender_contact_id = intval( $args['sender_contact_id'] ?? 0 );
		$message           = sanitize_textarea_field( (string) ( $args['message'] ?? '' ) );

		if ( ! $ticket_id || ! $sender_contact_id || '' === $message ) {
			$result['error'] = 'missing_message_context';
			return $result;
		}

		$options = self::getOptions();

		global $wpdb;
		$table_contacts        = $wpdb->prefix . 'vws_contacts';
		$table_tickets         = $wpdb->prefix . 'vws_tickets';
		$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';

		$ticket = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table_tickets, $ticket_id ) );
		$sender = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table_contacts, $sender_contact_id ) );
		if ( ! $ticket || ! $sender ) {
			$result['error'] = 'ticket_or_sender_not_found';
			return $result;
		}

		$ticket_contacts = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE tid = %d AND cid != %d',
				$table_ticket_contacts,
				$ticket_id,
				$sender_contact_id
			)
		);

		$sent   = array();
		$errors = array();
		foreach ( (array) $ticket_contacts as $tc ) {
			$url = add_query_arg(
				array(
					'ticket'  => $ticket_id,
					'contact' => intval( $tc->cid ),
					'code'    => sanitize_text_field( (string) $tc->pin ),
				),
				$options['appURL'] ?? site_url( '/' )
			) . '#vws';

			$replace = array(
				'{sender}'     => $sender->name ?? '{unknown}',
				'{department}' => self::departmentName( intval( $ticket->department ), $options ),
				'{preview}'    => self::messageNotifyPreview( $message, $sender->type ?? 'email' ),
				'{url}'        => $url,
			);
			$subject = strtr( $options['notifyTicketSubject'] ?? __( 'New support message', 'live-support-tickets' ), $replace );
			$content = strtr( ( $options['notifyTicketMessage'] ?? __( 'A new message was posted:', 'live-support-tickets' ) ) . " \n" . $url, $replace );
			$html = self::notificationHtmlContent( 'notifyTicketMessage', $options, $replace, $url );
			$notify  = self::notifyContact( intval( $tc->cid ), $subject, $content, $options, false, $ticket_id . '-' . $sender_contact_id, $html, 'message', $ticket_id, $muted );

			if ( $muted ) {
				continue;
			}
			if ( $notify ) {
				$errors[] = array(
					'contact_id' => intval( $tc->cid ),
					'error'      => sanitize_text_field( (string) $notify ),
				);
			} else {
				$sent[] = intval( $tc->cid );
			}
		}

		$result['sent_contact_ids'] = $sent;
		$result['errors']           = $errors;
		$result['notified']         = count( $sent );

		return $result;
	}
	/**
	 * Site Manager integration hook: expose safe account DB configuration.
	 *
	 * The password is intentionally never returned.
	 *
	 * @param array $config Existing config.
	 * @return array
	 */
	static function site_manager_accounts_config( $config ) {
		$config  = is_array( $config ) ? $config : array();
		$options = self::getOptions();

		$config['available'] = ! empty( $options['accounts_db'] ) && ! empty( $options['accounts_host'] );
		$config['host']      = sanitize_text_field( (string) ( $options['accounts_host'] ?? '' ) );
		$config['database']  = sanitize_text_field( (string) ( $options['accounts_db'] ?? '' ) );
		$config['port']      = intval( $options['accounts_port'] ?? 3306 );
		$config['user']      = sanitize_text_field( (string) ( $options['accounts_user'] ?? '' ) );
		$config['password_available'] = ! empty( $options['accounts_pass'] );
		$config['password']  = null;

		return $config;
	}

	/**
	 * Site Manager integration hook: add account ownership counts to contact summaries.
	 *
	 * @param array       $summary Contact summary.
	 * @param int         $contact_id CRM contact ID.
	 * @param array       $item Formatted contact item.
	 * @param object|null $row Raw contact row.
	 * @return array
	 */
	static function site_manager_contact_summary( $summary, $contact_id, $item, $row ) {
		$summary    = is_array( $summary ) ? $summary : array();
		$contact_id = intval( $contact_id );
		unset( $item, $row );

		if ( $contact_id < 1 ) {
			$summary['accounts_owned'] = null;
			return $summary;
		}

		$config = self::site_manager_accounts_config( array() );
		if ( empty( $config['available'] ) ) {
			$summary['accounts_owned'] = null;
			return $summary;
		}

		$options = self::getOptions();
		$mysqli  = @self::openAccountsDatabase( $options );

		if ( $mysqli->connect_error ) {
			$summary['accounts_owned'] = null;
			$summary['accounts_error'] = 'connection_failed';
			return $summary;
		}

		$table_check = $mysqli->query( "SHOW TABLES LIKE 'accounts'" );
		if ( ! $table_check || $table_check->num_rows < 1 ) {
			$summary['accounts_owned'] = null;
			$summary['accounts_error'] = 'accounts_table_missing';
			if ( $table_check ) {
				$table_check->free();
			}
			$mysqli->close();
			return $summary;
		}
		$table_check->free();

		$stmt = $mysqli->prepare( 'SELECT COUNT(*) AS total FROM accounts WHERE contactId = ?' );
		if ( ! $stmt ) {
			$summary['accounts_owned'] = null;
			$summary['accounts_error'] = 'prepare_failed';
			$mysqli->close();
			return $summary;
		}

		$stmt->bind_param( 'i', $contact_id );
		$stmt->execute();
		$result = $stmt->get_result();
		$row    = $result ? $result->fetch_assoc() : array();
		$summary['accounts_owned'] = intval( $row['total'] ?? 0 );

		if ( $result ) {
			$result->free();
		}
		$stmt->close();
		$mysqli->close();

		return $summary;
	}

	static function contactAnalysisPeriods() {
		return array( 7, 14, 30, 60, 90, 180, 365, 730 );
	}

	private static function contactAnalysisArray( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}

		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return array();
		}

		$decoded = json_decode( $value, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		$decoded = self::dataUnserialize(  $value );
		return is_array( $decoded ) ? $decoded : array();
	}

	private static function contactAnalysisValues( $value, $split_commas = false ) {
		if ( is_bool( $value ) ) {
			return array( $value ? 'true' : 'false' );
		}

		if ( is_array( $value ) ) {
			$values = array();
			foreach ( $value as $item ) {
				$values = array_merge( $values, self::contactAnalysisValues( $item, $split_commas ) );
			}
			return array_values( array_unique( $values ) );
		}

		if ( is_object( $value ) ) {
			return self::contactAnalysisValues( (array) $value, $split_commas );
		}

		$value = trim( wp_strip_all_tags( (string) $value ) );
		if ( '' === $value ) {
			return array();
		}

		if ( $split_commas && false !== strpos( $value, ',' ) ) {
			$values = array();
			foreach ( explode( ',', $value ) as $item ) {
				$item = trim( $item );
				if ( '' !== $item ) {
					$values[] = $item;
				}
			}
			return array_values( array_unique( $values ) );
		}

		return array( $value );
	}

	private static function contactAnalysisVisitorOs( $user_agent ) {
		$user_agent = strtolower( (string) $user_agent );
		if ( '' === $user_agent ) {
			return __( 'Unknown', 'live-support-tickets' );
		}
		if (
			false !== strpos( $user_agent, 'iphone' )
			|| false !== strpos( $user_agent, 'ipad' )
			|| false !== strpos( $user_agent, 'ipod' )
			|| ( false !== strpos( $user_agent, 'macintosh' ) && false !== strpos( $user_agent, 'mobile' ) )
		) {
			return 'iOS';
		}
		if ( false !== strpos( $user_agent, 'android' ) ) {
			return 'Android';
		}
		if ( false !== strpos( $user_agent, 'windows' ) ) {
			return 'Windows';
		}
		if ( false !== strpos( $user_agent, 'cros' ) ) {
			return 'Chrome OS';
		}
		if ( false !== strpos( $user_agent, 'macintosh' ) || false !== strpos( $user_agent, 'mac os x' ) ) {
			return 'macOS';
		}
		if ( false !== strpos( $user_agent, 'linux' ) ) {
			return 'Linux';
		}

		return __( 'Other', 'live-support-tickets' );
	}

	private static function contactAnalysisVisitorFrom( $referrer ) {
		$host = wp_parse_url( (string) $referrer, PHP_URL_HOST );
		if ( ! $host ) {
			return __( '(direct)', 'live-support-tickets' );
		}

		return preg_replace( '/^www\./i', '', strtolower( sanitize_text_field( $host ) ) );
	}

	private static function contactAnalysisVisitorTo( $landing_page ) {
		$path = wp_parse_url( (string) $landing_page, PHP_URL_PATH );
		if ( ! $path ) {
			return '/';
		}

		return '/' . ltrim( sanitize_text_field( $path ), '/' );
	}

	static function contactAnalysis( $args = array() ) {
		$args = is_array( $args ) ? $args : array();
		$allowed_days = self::contactAnalysisPeriods();
		$days = absint( $args['days'] ?? 60 );
		if ( ! in_array( $days, $allowed_days, true ) ) {
			$days = 60;
		}
		$compare = ! empty( $args['compare'] );

		$options = self::getOptions();
		$visitor_tracking_enabled = ! empty( $options['visitorTrackingEnabled'] );
		$fixed_dimensions = array(
			'remote_created_plugin' => __( 'Remote created plugin', 'live-support-tickets' ),
			'created_location'      => __( 'Created location', 'live-support-tickets' ),
			'remote_tokens_plugins' => __( 'Connected plugins (remote tokens)', 'live-support-tickets' ),
			'created_by'            => __( 'Created by', 'live-support-tickets' ),
			'lead_form'             => __( 'Lead form', 'live-support-tickets' ),
			'lead_landing'          => __( 'Lead landing page', 'live-support-tickets' ),
			'utm_source'            => __( 'UTM source', 'live-support-tickets' ),
		);
		if ( $visitor_tracking_enabled ) {
			$fixed_dimensions['visitor_device_os'] = __( 'Visitor device OS', 'live-support-tickets' );
			$fixed_dimensions['visitor_from'] = __( 'Visitor from', 'live-support-tickets' );
			$fixed_dimensions['visitor_to'] = __( 'Visitor landing page', 'live-support-tickets' );
		}

		$configured_option_fields = array();
		foreach ( (array) ( $options['fields'] ?? array() ) as $field_name => $field_definition ) {
			if ( ! is_array( $field_definition ) || empty( $field_definition['options'] ) ) {
				continue;
			}
			$field_name = sanitize_text_field( (string) $field_name );
			if ( '' !== $field_name ) {
				$configured_option_fields[ $field_name ] = true;
			}
		}

		$default_dimensions = array_keys( $fixed_dimensions );
		foreach ( array_keys( $configured_option_fields ) as $field_name ) {
			$default_dimensions[] = 'field:' . $field_name;
		}

		$dimensions = array_key_exists( 'dimensions', $args ) ? $args['dimensions'] : $default_dimensions;
		if ( is_string( $dimensions ) ) {
			$dimensions = explode( ',', $dimensions );
		}
		$dimensions = array_values(
			array_unique(
				array_filter(
					array_map(
						static function ( $dimension ) {
							$dimension = sanitize_text_field( wp_unslash( (string) $dimension ) );
							return '' !== $dimension ? $dimension : null;
						},
						(array) $dimensions
					)
				)
			)
		);

		$field_names = $args['field_names'] ?? array();
		if ( is_string( $field_names ) ) {
			$field_names = explode( ',', $field_names );
		}
		foreach ( (array) $field_names as $field_name ) {
			$field_name = sanitize_text_field( wp_unslash( (string) $field_name ) );
			if ( '' !== $field_name ) {
				$dimensions[] = 'field:' . $field_name;
			}
		}
		$dimensions = array_values( array_unique( $dimensions ) );

			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$until = time();
			$span = $days * DAY_IN_SECONDS;
			$since = $until - $span;
			$previous_since = $since - $span;
			$previous_until = $since - 1;

			$load_contacts = static function ( $range_since, $range_until ) use ( $wpdb, $table_contacts ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, created, confirmed, meta FROM `$table_contacts`
						WHERE confirmed >= %d AND confirmed <= %d
						ORDER BY confirmed DESC, id DESC",
						$range_since,
						$range_until
					)
				);

				$fields_found = array();
				$contacts = array();
				foreach ( (array) $rows as $row ) {
					$meta = self::dataUnserialize(  $row->meta );
					if ( ! is_array( $meta ) ) {
						$meta = array();
					}
					$fields = self::contactAnalysisArray( $meta['fields'] ?? array() );
					foreach ( $fields as $field_name => $field_value ) {
						$field_name = sanitize_text_field( (string) $field_name );
						if ( '' !== $field_name && self::contactAnalysisValues( $field_value, true ) ) {
							$fields_found[ $field_name ] = true;
						}
					}
					$contacts[] = array(
						'meta'   => $meta,
						'fields' => $fields,
						'created'=> intval( $row->created ),
					);
				}

				return array(
					'contacts' => $contacts,
					'fields'   => $fields_found,
				);
			};

			$current_loaded = $load_contacts( $since, $until );
			$previous_loaded = $compare ? $load_contacts( $previous_since, $previous_until ) : array(
				'contacts' => array(),
				'fields'   => array(),
			);

			$available_fields = $current_loaded['fields'] + $previous_loaded['fields'];
			$contact_meta = $current_loaded['contacts'];
			$previous_contact_meta = $previous_loaded['contacts'];
			$available_fields = array_keys( $available_fields );
			natcasesort( $available_fields );
			$available_fields = array_values( $available_fields );

		$selected = array();
		foreach ( $dimensions as $dimension ) {
			if ( isset( $fixed_dimensions[ $dimension ] ) ) {
				$selected[ $dimension ] = $fixed_dimensions[ $dimension ];
				continue;
			}
			if ( 0 === strpos( $dimension, 'field:' ) ) {
				$field_name = sanitize_text_field( substr( $dimension, 6 ) );
				if ( '' !== $field_name && in_array( $field_name, $available_fields, true ) ) {
					$selected[ 'field:' . $field_name ] = $field_name;
				}
			}
		}

			$reports = array();
			$total_contacts = count( $contact_meta );
			$previous_total_contacts = count( $previous_contact_meta );

			$acquisition_stats = static function ( $contacts ) {
				$tracked_visitors = 0;
				$total_action_minutes = 0;
				$timed_actions = 0;
				foreach ( $contacts as $contact ) {
					$acquisition = self::contactAnalysisArray( $contact['meta']['visitor_acquisition'] ?? array() );
					$first_visit_time = intval( $acquisition['first_visit_time'] ?? $acquisition['first_seen'] ?? 0 );
					if ( ! $first_visit_time ) {
						continue;
					}
					$tracked_visitors++;
					$created = intval( $contact['created'] ?? 0 );
					if ( $created >= $first_visit_time ) {
						$total_action_minutes += ( $created - $first_visit_time ) / MINUTE_IN_SECONDS;
						$timed_actions++;
					}
				}

				return array(
					'tracked_visitors' => $tracked_visitors,
					'average_time_to_action_minutes' => $timed_actions ? round( $total_action_minutes / $timed_actions, 1 ) : null,
					'timed_actions' => $timed_actions,
				);
			};

			$count_dimension = static function ( $contacts, $dimension ) {
				$counts = array();
				foreach ( $contacts as $contact ) {
					$meta = $contact['meta'];
					$values = array();
					$acquisition = self::contactAnalysisArray( $meta['visitor_acquisition'] ?? array() );
					$has_acquisition = intval( $acquisition['first_visit_time'] ?? $acquisition['first_seen'] ?? 0 ) > 0;

						if ( 'remote_tokens_plugins' === $dimension ) {
							$tokens = self::contactAnalysisArray( $meta['remote_tokens'] ?? array() );
							foreach ( $tokens as $token ) {
								$token = self::contactAnalysisArray( $token );
								$values = array_merge( $values, self::contactAnalysisValues( $token['plugin'] ?? '' ) );
							}
						} elseif ( 0 === strpos( $dimension, 'field:' ) ) {
							$field_name = substr( $dimension, 6 );
							$values = self::contactAnalysisValues( $contact['fields'][ $field_name ] ?? '', true );
						} elseif ( 'visitor_device_os' === $dimension ) {
							if ( $has_acquisition ) {
								$values = array( self::contactAnalysisVisitorOs( $acquisition['http_user_agent'] ?? $acquisition['user_agent'] ?? '' ) );
							}
						} elseif ( 'visitor_from' === $dimension ) {
							if ( $has_acquisition ) {
								$values = array( self::contactAnalysisVisitorFrom( $acquisition['referral_url'] ?? $acquisition['referrer'] ?? '' ) );
							}
						} elseif ( 'visitor_to' === $dimension ) {
							if ( $has_acquisition ) {
								$values = array( self::contactAnalysisVisitorTo( $acquisition['landing_page'] ?? '/' ) );
							}
						} else {
							$values = self::contactAnalysisValues( $meta[ $dimension ] ?? '' );
						}

						$values = array_values( array_unique( array_filter( $values, 'strlen' ) ) );
						if ( empty( $values ) ) {
							continue;
						}
						foreach ( $values as $value ) {
							if ( ! isset( $counts[ $value ] ) ) {
								$counts[ $value ] = 0;
							}
							$counts[ $value ]++;
						}
					}

				arsort( $counts, SORT_NUMERIC );
				return $counts;
			};

			$current_acquisition = $acquisition_stats( $contact_meta );
			$previous_acquisition = $compare ? $acquisition_stats( $previous_contact_meta ) : array();

			foreach ( $selected as $dimension => $label ) {
				$counts = $count_dimension( $contact_meta, $dimension );
				$previous_counts = $compare ? $count_dimension( $previous_contact_meta, $dimension ) : array();
				if ( empty( $counts ) && empty( $previous_counts ) ) {
					continue;
				}
				$occurrences = array();
				$denominator = $total_contacts;
				$previous_denominator = $previous_total_contacts;
				$values = array_values( array_unique( array_merge( array_keys( $counts ), array_keys( $previous_counts ) ) ) );
				usort(
					$values,
					static function ( $a, $b ) use ( $counts, $previous_counts ) {
						$current_delta = intval( $counts[ $b ] ?? 0 ) <=> intval( $counts[ $a ] ?? 0 );
						if ( 0 !== $current_delta ) {
							return $current_delta;
						}
						$previous_delta = intval( $previous_counts[ $b ] ?? 0 ) <=> intval( $previous_counts[ $a ] ?? 0 );
						if ( 0 !== $previous_delta ) {
							return $previous_delta;
						}
						return strnatcasecmp( (string) $a, (string) $b );
					}
				);
				foreach ( $values as $value ) {
					$count = intval( $counts[ $value ] ?? 0 );
					$previous_count = intval( $previous_counts[ $value ] ?? 0 );
					$change = $count - $previous_count;
					$occurrences[] = array(
						'value'            => (string) $value,
						'count'            => $count,
						'previous_count'   => $previous_count,
						'change'           => $change,
						'percent'          => $denominator ? round( ( $count / $denominator ) * 100, 1 ) : 0,
						'previous_percent' => $previous_denominator ? round( ( $previous_count / $previous_denominator ) * 100, 1 ) : 0,
					);
				}
				$reports[ $dimension ] = array(
					'label'                => $label,
					'unique'               => count( $counts ),
					'previous_unique'      => count( $previous_counts ),
					'denominator'          => $denominator,
					'previous_denominator' => $previous_denominator,
					'occurrences'          => $occurrences,
				);
			}

		return array(
				'days'               => $days,
				'compare'            => $compare,
				'since'              => $since,
				'since_iso'          => wp_date( DATE_ATOM, $since ),
				'until'              => $until,
				'until_iso'          => wp_date( DATE_ATOM, $until ),
				'confirmed_contacts' => $total_contacts,
				'previous_period'    => array(
					'since'              => $previous_since,
					'since_iso'          => wp_date( DATE_ATOM, $previous_since ),
					'until'              => $previous_until,
					'until_iso'          => wp_date( DATE_ATOM, $previous_until ),
					'confirmed_contacts' => $previous_total_contacts,
					'visitor_acquisition' => $previous_acquisition,
				),
				'visitor_tracking_enabled' => $visitor_tracking_enabled,
				'visitor_acquisition' => $current_acquisition,
			'selected_dimensions'=> array_keys( $selected ),
			'default_dimensions' => $default_dimensions,
			'available_dimensions' => array(
				'fixed'         => $fixed_dimensions,
				'fields'        => $available_fields,
				'option_fields' => array_keys( $configured_option_fields ),
			),
			'reports'            => $reports,
		);
	}

	static function site_manager_contact_analysis( $result, $args ) {
		unset( $result );
		return self::contactAnalysis( $args );
	}

	/**
	 * Site Manager integration hook: enrich CRM stats with external account counts.
	 *
	 * @param array $stats Existing stats.
	 * @param array $periods Period map where value is a seconds span, or 0 for total.
	 * @param array $args Context.
	 * @return array
	 */
	static function site_manager_account_stats( $stats, $periods, $args ) {
		$stats   = is_array( $stats ) ? $stats : array();
		$periods = is_array( $periods ) ? $periods : array();
		unset( $args );

		$options = self::getOptions();
		$stats['crm_context'] = self::site_manager_crm_context( $options );

		if ( empty( $options['accounts_db'] ) || empty( $options['accounts_host'] ) ) {
			return $stats;
		}

		$mysqli  = @self::openAccountsDatabase( $options );

		if ( $mysqli->connect_error ) {
			return $stats;
		}

		$table_check = $mysqli->query( "SHOW TABLES LIKE 'accounts'" );
		if ( ! $table_check || $table_check->num_rows < 1 ) {
			if ( $table_check ) {
				$table_check->free();
			}
			$mysqli->close();
			return $stats;
		}
		$table_check->free();

		$now = time();
		foreach ( $periods as $period_name => $span ) {
			$span = intval( $span );
			$count = 0;
			if ( $span > 0 ) {
				$since = $now - $span;
				$stmt = $mysqli->prepare( 'SELECT COUNT(*) AS total FROM accounts WHERE created >= ?' );
				if ( $stmt ) {
					$stmt->bind_param( 'i', $since );
					$stmt->execute();
					$row = $stmt->get_result()->fetch_assoc();
					$count = intval( $row['total'] ?? 0 );
					$stmt->close();
				}
			} else {
				$result = $mysqli->query( 'SELECT COUNT(*) AS total FROM accounts' );
				if ( $result ) {
					$row = $result->fetch_assoc();
					$count = intval( $row['total'] ?? 0 );
					$result->free();
				}
			}

			if ( isset( $stats['periods'][ $period_name ] ) && is_array( $stats['periods'][ $period_name ] ) ) {
				$stats['periods'][ $period_name ]['accounts'] = $count;
			}
		}

		$mysqli->close();

		return $stats;
	}

	/**
	 * Site Manager integration hook: expose CRM-specific instructions in site context.
	 *
	 * @param array $context Existing context.
	 * @param array $args Request options.
	 * @param array $settings Site Manager settings.
	 * @return array
	 */
	static function site_manager_mcp_site_context( $context, $args, $settings ) {
		$context  = is_array( $context ) ? $context : array();
		$options  = self::getOptions();
		unset( $args, $settings );

		$context['support_crm'] = array(
			'context' => self::site_manager_crm_context( $options ),
			'app_url' => esc_url_raw( (string) ( $options['appURL'] ?? '' ) ),
		);

		return $context;
	}

	static function get_ip_address() {
		$peer = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		if ( ! filter_var( $peer, FILTER_VALIDATE_IP ) ) return false;
		// Forwarded headers are client-controlled unless the immediate peer is explicitly trusted.
		$trusted = (array) apply_filters( 'vws_support_trusted_proxy_ips', array() );
		if ( ! in_array( $peer, $trusted, true ) ) return $peer;
		$forwarded = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && is_string( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) : '';
		$chain = array_slice( explode( ',', $forwarded ), -20 );
		$chain[] = $peer;
		foreach ( array_reverse( $chain ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( ! filter_var( $candidate, FILTER_VALIDATE_IP ) ) return $peer;
			if ( ! in_array( $candidate, $trusted, true ) ) return $candidate;
		}
		return $peer;
	}

	private static function visitorTrackingTransientKey() {
		$ip = self::get_ip_address();
		if ( ! $ip ) {
			return '';
		}

		return 'vws_visitor_' . hash_hmac( 'sha256', (string) $ip, wp_salt( 'auth' ) );
	}

	static function trackAnonymousVisitor() {
		$options = self::getOptions();
		if (
			empty( $options['visitorTrackingEnabled'] )
			|| is_user_logged_in()
			|| is_admin()
			|| is_feed()
			|| is_robots()
			|| is_trackback()
		) {
			return;
		}

		$transient_key = self::visitorTrackingTransientKey();
		if ( ! $transient_key || false !== get_transient( $transient_key ) ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$request_path = wp_parse_url( $request_uri, PHP_URL_PATH );
		$request_query = wp_parse_url( $request_uri, PHP_URL_QUERY );
		$landing_page = $request_path ? '/' . ltrim( $request_path, '/' ) : '/';
		if ( $request_query ) {
			$landing_page .= '?' . $request_query;
		}

		$acquisition = array(
			'first_visit_time' => time(),
			'http_user_agent'  => substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, 1000 ),
			'referral_url'     => esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ?? '' ) ),
			'landing_page'     => substr( sanitize_text_field( $landing_page ), 0, 2000 ),
		);
		$window_hours = max( 1, min( 8760, intval( $options['visitorTrackingWindow'] ?? 72 ) ) );
		set_transient( $transient_key, $acquisition, $window_hours * HOUR_IN_SECONDS );
	}

	static function visitorAcquisition( $options = null ) {
		if ( ! $options ) {
			$options = self::getOptions();
		}
		if ( empty( $options['visitorTrackingEnabled'] ) ) {
			return array();
		}

		$transient_key = self::visitorTrackingTransientKey();
		$acquisition = $transient_key ? get_transient( $transient_key ) : false;
		$first_visit_time = is_array( $acquisition ) ? intval( $acquisition['first_visit_time'] ?? $acquisition['first_seen'] ?? 0 ) : 0;
		if ( ! is_array( $acquisition ) || ! $first_visit_time ) {
			return array();
		}
		$window_hours = max( 1, min( 8760, intval( $options['visitorTrackingWindow'] ?? 72 ) ) );
		if ( time() - $first_visit_time > $window_hours * HOUR_IN_SECONDS ) {
			return array();
		}

		return array(
			'first_visit_time' => $first_visit_time,
			'http_user_agent'  => substr( sanitize_text_field( (string) ( $acquisition['http_user_agent'] ?? $acquisition['user_agent'] ?? '' ) ), 0, 1000 ),
			'referral_url'     => esc_url_raw( (string) ( $acquisition['referral_url'] ?? $acquisition['referrer'] ?? '' ) ),
			'landing_page'     => substr( sanitize_text_field( (string) ( $acquisition['landing_page'] ?? '/' ) ), 0, 2000 ),
		);
	}


	/**
	 * Ensures an ip address is both a valid IP and does not fall within
	 * a private network range.
	 */
	static function validate_ip( $ip ) {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) === false ) {
			return false;
		}
		return true;
	}


	static function humanSize( $value ) {
		if ( $value > 1000000000000 ) {
			return number_format( $value / 1000000000000, 2, '.', ''  ) . 't';
		}
		if ( $value > 1000000000 ) {
			return number_format( $value / 1000000000, 2, '.', '' ) . 'g';
		}
		if ( $value > 1000000 ) {
			return number_format( $value / 1000000, 2, '.', ''  ) . 'm';
		}
		if ( $value > 1000 ) {
			return number_format( $value / 1000, 2, '.', ''  ) . 'k';
		}
		return $value;
	}

	/** Restrict administrator selections to known non-executable attachment types. */
	static function attachmentAllowedTypes( $options ) {
		$supported = array( 'jpg', 'jpeg', 'png', 'gif', 'txt', 'doc', 'docx', 'pdf', 'mp4', 'mp3', 'ogg', 'opus', 'flv', 'avi', 'mpg', 'mpeg', 'webm', 'ppt', 'pptx', 'pps', 'ppsx', 'odt', 'odf', 'rtf', 'xls', 'xlsx' );
		$setting = $options['attachmentTypes'] ?? implode( ',', $supported );
		if ( ! is_string( $setting ) ) {
			return array();
		}
		$requested = array_map( 'trim', explode( ',', strtolower( $setting ) ) );
		return array_values( array_unique( array_intersect( $supported, $requested ) ) );
	}

	/** Validate the whole upload before creating a message or storing any file. */
	static function attachmentValidateUploads( $files, $options, $record_mode = '' ) {
		if ( ! is_array( $files ) || ! $files ) {
			return __( 'No attachment was received.', 'live-support-tickets' );
		}
		if ( $record_mode && count( $files ) !== 1 ) {
			return __( 'A recording must contain exactly one file.', 'live-support-tickets' );
		}
		$allowed = self::attachmentAllowedTypes( $options );
		if ( $record_mode ) {
			$allowed = array_intersect( $allowed, 'audio' === $record_mode ? array( 'mp3', 'ogg', 'opus', 'webm', 'mp4' ) : array( 'mp4', 'webm' ) );
		}
		$max = max( 0, intval( $options['attachmentMaxBytes'] ?? 0 ) );
		foreach ( $files as $file ) {
			if ( ! is_array( $file ) || ! isset( $file['name'], $file['tmp_name'], $file['error'] ) || ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] ) || ! is_scalar( $file['error'] ) || (int) $file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file( $file['tmp_name'] ) ) {
				return __( 'The attachment upload failed.', 'live-support-tickets' );
			}
			$extension = strtolower( pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) );
			if ( ! in_array( $extension, $allowed, true ) ) {
				return __( 'This attachment type is not allowed.', 'live-support-tickets' );
			}
			$size = filesize( $file['tmp_name'] );
			if ( false === $size || ( $max && $size > $max ) ) {
				return __( 'The attachment exceeds the configured size limit.', 'live-support-tickets' );
			}
		}
		return '';
	}

	static function handle_upload( $file, $destination ) {
		// ex $_FILE['myfile']

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once( ABSPATH . 'wp-admin/includes/file.php' );
		}

		$movefile = wp_handle_upload( $file, array( 'test_form' => false ) );

		if ( $movefile && ! isset( $movefile['error'] ) ) {
			if ( ! $destination ) {
				return 0;
			}
			if ( ! self::attachmentFilesystem()->move( $movefile['file'], $destination, true ) ) {
				return __( 'The uploaded file could not be moved.', 'live-support-tickets' );
			}
			return 0;
		} else {
			/*
			 * Error generated by _wp_handle_upload()
			 * @see _wp_handle_upload() in wp-admin/includes/file.php
			 */
			return $movefile['error']; // return error
		}

	}

	static function isRepresentative( $contact, $ticket = null )
	{
		//is contact representative for this ticket?
		if (!$contact) return 0;

		//ticket for creator
		if ($ticket) if ($ticket->creator) if ($contact->uid == $ticket->creator) return 1;

		//site representative
		$meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
		if ( !is_array($meta) ) return 0;
		if ( array_key_exists('representative', $meta) ) if ( $meta['representative'] ) return 2;

		return 0;
	}

	static function toCsvString(...$args) {
		// Filter out empty arguments
		$nonEmptyArgs = array_filter($args, function($value) {
			// Consider a '0' as non-empty
			return ($value === '0' || !empty($value));
		});
	
		// Convert the non-empty arguments to a CSV string
		$csvString = implode(', ', $nonEmptyArgs);

		$csvString = sanitize_text_field( $csvString );
	
		return $csvString;
	}

	static function ip2location($ip)
	{
		// Cache lookup by IP to avoid repeated remote HTTP calls.
		// The transient key is hashed so it is safe for any IPv4/IPv6 address.
		$opts      = self::getOptions();
		$ttl_d     = intval( $opts['cacheGeoTTL'] ?? 7 );
		$cache_key = 'vws_geo_local_' . md5( $ip );
		if ( $ttl_d > 0 ) {
			$cached = get_transient( $cache_key );
			if ( $cached !== false ) return $cached;
		}

		$location = '-';

		//if geoip is available use to get location
		if ( function_exists('geoip_record_by_name') )
		{
			$record = geoip_record_by_name($ip);
			if ($record) $location = self::toCsvString( $record['country_name'], $record['region'], $record['city'] );
		}

		if ( $location === '-' ) {
			//get location from geoip env variables
			if ( array_key_exists('GEOIP_COUNTRY_NAME', $_SERVER) )
				$location = self::toCsvString( sanitize_text_field( wp_unslash( $_SERVER['GEOIP_COUNTRY_NAME'] ?? '' ) ), sanitize_text_field( wp_unslash( $_SERVER['GEOIP_REGION'] ?? '' ) ), sanitize_text_field( wp_unslash( $_SERVER['GEOIP_CITY'] ?? '' ) ) );
		}

		// Use local GeoIP sources only. Do not send visitor IPs to an external service
		// without an explicit integration and its consent/retention policy.


		// Cache per TTL setting (0 = disabled)
		if ( $ttl_d > 0 ) set_transient( $cache_key, $location, $ttl_d * DAY_IN_SECONDS );
		return $location;
	}

	static function contactInfo($forContact, $contact, $options)
	{
		$info = [];
		$siteRepresentative = false;

		$meta = unserialize( $forContact->meta, array( 'allowed_classes' => false ) );
		if ( !is_array($meta) ) return 0;
		if ( array_key_exists('representative', $meta) ) if ( $meta['representative'] ) $siteRepresentative = true;

		if (!$siteRepresentative) return false;

		$contact_id = $contact->id;

		global $wpdb;

		//retrieve properties from table vws_properties for $contact->id
		if ($siteRepresentative )
		{
			$info['representative'] = true;
			$table_properties = $wpdb->prefix . 'vws_properties';
			$properties = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE cid = %d", $table_properties, $contact_id ) );
		
			$properties_array = [];
			$info['dbError'] = (bool) $wpdb->last_error;
			foreach ($properties as $property)
			{
				$properties_array[] = [ 'name' => $property->name, 'value' => $property->value, 'type' => $property->type, 'category' => $property->category, 'group' => $property->group, 'status' => $property->status, 'created' => intval($property->created), 'updated' => intval($property->updated) ];
			}

			//retrieve accounts add add to $properties_array
			if ($options['accounts_host'] && $options['accounts_db'])
			{
				//connect to remote accounts_host mysql
				$mysqli = self::openAccountsDatabase( $options );
				if ($mysqli->connect_errno) return false;
	
				//count accounts for this contact id by contactId
				$sqlS = "SELECT accounts.*, plans.name as plan_name FROM accounts LEFT JOIN plans ON accounts.planId = plans.id WHERE `contactId` = '$contact_id'";
				$accounts = $mysqli->query( $sqlS );
				
				while ($account = $accounts->fetch_assoc())
				{
					$status = 0;
					$properties = json_decode($account['properties'], true);
					if (is_array($properties)) if (array_key_exists('suspended', $properties)) if ($properties['suspended']) $status = 1;

					$properties_array[] = [ 'name' => $account['name'], 'value' => $account['token'], 'type' => 'account', 'category' => $account['plan_name'], 'group' => $options['accounts_host'], 'status' => $status, 'created' => intval($account['created']), 'updated' => 0 ];				
				}

			}

			//retrieve contact info
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$contactR = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table_contacts, $contact_id ) );

			$properties_array[] = [ 'name' => $contactR->name, 'value' => $contactR->contact, 'type' => 'Contact', 'category' => $contactR->type, 'group' => $contactR->id, 'status' => ( $contactR->confirmed ? 0 : 1 ) , 'created' => intval($contactR->created), 'updated' => intval($contactR->laccess) ];

			$info['properties'] = $properties_array;

			//retrieve fields from $contact->meta
			$meta = unserialize( $contactR->meta, array( 'allowed_classes' => false ) );
			if (is_array($meta)) 
			{
				if (array_key_exists('fields', $meta)) $info['fields'] = $meta['fields'];

				//add meta fields to properties
				foreach ($meta as $key => $value)
				{
					if (!is_array($value)) $info['fields']['_' . $key] = esc_html($value);

					//if (strstr($key, '_ip')) $info['fields']['_' . $key] .= ' ' . self::ip2location( $value );
				}

				if (array_key_exists('accounts', $meta)) $info['accounts'] = $meta['accounts'];
				if (array_key_exists('forms', $meta)) $info['forms'] = $meta['forms'];
			}

			//count tickets this contact is part of
			$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
			$count = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS `count` FROM %i WHERE cid=%d", $table_ticket_contacts, $contact_id ) );
			$info['ticketCount'] = $count->count;
		}

		return $info;
	}

	static function messageInfo($forContact, $message, $msg, $options)
	{

		$info = [];
		$siteRepresentative = false;
		$showAdminMeta = current_user_can( 'administrator' ) || current_user_can( 'manage_options' );

		$meta = unserialize( $forContact->meta, array( 'allowed_classes' => false ) );
		if ( is_array($meta) ) if ( array_key_exists('representative', $meta) ) if ( $meta['representative'] ) $siteRepresentative = true;

		if (!$siteRepresentative && !$showAdminMeta) return false;

		$meta = unserialize( $message->meta, array( 'allowed_classes' => false ) );
		if (is_array($meta)) 
			foreach ($meta as $key => $value)
			{
				if ( is_string( $key ) && preg_match( '/\Ac[0-9]+-[a-zA-Z0-9]*_read(?:_(?:ip|location))?\z/', $key ) ) {
					continue; // Legacy polling metadata is not evidence of a read.
				}

				if (
					! $showAdminMeta &&
					in_array(
						$key,
						array( 'last_edit_note', 'last_edit_time', 'last_edit_by', 'last_edit_by_id', 'edit_count', 'edit_original_content', 'edit_last_previous' ),
						true
					)
				) {
					continue;
				}

				if (!is_array($value)) $info['_' . $key] = esc_html($value);
			}

			if (is_array($msg)) foreach ($msg as $key => $value) if (!is_array($value)) $info[$key] = esc_html($value);

		return $info;
	}

	static function errorExit( $error )
	{
	   self::log( 'errorExit : ' . self::get_ip_address() . ' ' .  $error  , 2 );
   	   echo json_encode(  [ 'error' => true, 'info' => $error, 'created' => false ] );
	   die();
	}

	static function micropaymentsEarn($ticket, $options)
	{
		//pay creator (request target) when answering

		$ticket_id = $ticket->id;

		$ratio = floatval( $options['micropaymentsRatio'] );
		if (!$ratio) return; //no earnings

		if ($ticket->meta) $meta = unserialize( $ticket->meta, array( 'allowed_classes' => false ) );
		if (!is_array($meta)) $meta = [];

		$conversationURL = add_query_arg( [ 'ticket' => $ticket_id ], $options['appURL'] ) . '#vws'; //generic - no contact access

		global $wpdb;
		$table_tickets = $wpdb->prefix . 'vws_tickets';
		$table_messages = $wpdb->prefix . 'vws_messages';
		$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';

		if ($options['micropaymentsShare'] ?? false)
		{
			//get all representative contacts
			$resultsC = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d AND rep<>'0'", $table_ticket_contacts, $ticket_id ) ); //add AND status='0' if confirmation is implemented
			$repCount = count($resultsC);
		}
	
		if ( isset( $meta['micropayments_cost'] ) && !isset($meta['micropayments_earned']) ) //earn
		{
			//creator gets paid for answered conversation
			$earning = floatval( $meta['micropayments_cost']) * $ratio;

			if ($options['micropaymentsShare'] ?? false)
			{

			$splitEarning = floor( $earning / $repCount, 2);
			$meta['micropayments_earning_split'] = $splitEarning;
			$meta['micropayments_earning_repcount'] = $repCount;
			$meta['micropayments_earning_reps'] = [];

			if ($repCount) foreach ($resultsC as $rC)
			{
				\VWpaidMembership::transaction( 'support_conversation_answered', $rC->cid, $splitEarning  , 'Conversation answered <a href="' . $conversationURL . '">#' . $ticket_id . '</a>' );
				$meta['micropayments_earning_reps'][] = $rC->cid;
			}

			}
			else 
			{
			//only pay creator
			\VWpaidMembership::transaction( 'support_conversation_answered', $ticket->creator, $earning  , 'Conversation answered <a href="' . $conversationURL . '">#' . $ticket_id . '</a>' );
			}

			$meta['micropayments_earning'] = $earning;
			$meta['micropayments_earned'] = time();

			//update meta
			$metaS = maybe_serialize($meta);
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET meta=%s WHERE id=%d", $table_tickets, $metaS, $ticket_id ) );
		}

		//earning for all answered messages (if not earned already)
		$results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d ORDER BY `created` ASC", $table_messages, $ticket_id ) );
		if ($results) foreach ($results as $r)
		{
			$message_id = $r->id;
			if ($r->meta) $meta = unserialize( $r->meta, array( 'allowed_classes' => false ) );
			if (!is_array($meta)) $meta = [];

			if ( isset( $meta['micropayments_cost'] ) && !isset($meta['micropayments_earned']) ) //earn
			{
				$conversationURL = add_query_arg( [ 'ticket' => $ticket_id ], $options['appURL'] ) . '#message' . $message_id; //generic - no contact access

				//creator gets paid for answered message
				$earning = floatval( $meta['micropayments_cost']) * $ratio;

				if ($options['micropaymentsShare'] ?? false)
				{
				$splitEarning = floor( $earning / $repCount, 2);
				$meta['micropayments_earning_split'] = $splitEarning;
				$meta['micropayments_earning_repcount'] = $repCount;
				$meta['micropayments_earning_reps'] = [];

				if ($repCount) foreach ($resultsC as $rC)
				{
					\VWpaidMembership::transaction( 'support_message_answered', $rC->cid, $splitEarning  , 'Message answered <a href="' . $conversationURL . '">#' . $ticket_id . '/' . $message_id . '</a>' );
					$meta['micropayments_earning_reps'][] = $rC->cid;
				}

				}
				else 
				{
					//only pay creator for message
					\VWpaidMembership::transaction( 'support_message_answered', $ticket->creator, $earning  , 'Message answered <a href="' . $conversationURL . '">#' . $ticket_id . '/' . $message_id . '</a>' );
				}

				$meta['micropayments_earning'] = $earning;
				$meta['micropayments_earned'] = time();

				//update meta
				$metaS = maybe_serialize($meta);
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET meta=%s WHERE id=%d", $table_messages, $metaS, $message_id ) );

			}
		}
	}

	function rest_form(\WP_REST_Request $request)
	{
		//update form

		$params = $request->get_params();

		//access params
		$contact_id = intval( self::arrayValue( $params, 'contact_id', 0 ) );
		$confirm = sanitize_text_field( self::arrayValue( $params, 'confirm', '' ) ); //contact code (for new ticket)
		$site_id = intval( self::arrayValue( $params, 'site_id', 0 ) );
		$form = sanitize_text_field( self::arrayValue( $params, 'form', '' ) ); 
		$fields = self::arrayValue( $params, 'fields', null );

	if ($contact_id && $confirm && $form )
		{
			$options = self::getOptions();

				global $wpdb;
				$table_contacts = $wpdb->prefix . 'vws_contacts';

				$info = '';
				
					$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND pin = %s LIMIT 1", $table_contacts, $contact_id, $confirm ) );

					if ($contact)
					{

					//update contact fields
					if ( is_array($fields) )
					{
						//previous fields
						if ($contact->meta) $meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
						if (!is_array($meta)) $meta = [];
						$mFields = [];
						if (array_key_exists('fields', $meta)) $mFields = $meta['fields'];

						//updated fields
						foreach ($fields as $key => $value)
						{
							$sanitized_key = sanitize_text_field( $key );
							$mFields[ $sanitized_key ] = self::prepareFieldValueForStorage( $sanitized_key, $value, $options );
						}
						$meta['fields'] = $mFields;
						//form update time
						if (array_key_exists('forms', $meta)) $mForms = $meta['forms'];
						else $mForms = [];
						$mForms[$form] = time();
						$meta['forms'] = $mForms;
							
						$metaS = maybe_serialize($meta);

						$ztime = time();

						$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta=%s, lform=%d WHERE id=%d LIMIT 1', $table_contacts, $metaS, $ztime, $contact_id ) );

						$info =  __('Contact fields updated.', 'live-support-tickets');

						//execut form actions
						$info .= self::formActions($form, $contact_id, $options);

						self::log( 'rest_form updated ' . $form . ' contact ' . $contact->name , 4, $options );
					}

					$result = [ 'form' => self::form( $form, $options, $contact_id, true ), 'info' => $info ];
					}
					else
					{
						$info = 'Invalid contact info.';
					}

		} else $info = 'Missing parameters.';

		if (!$result) $result = [ 'error' => true, 'info' => $info  ];

		echo json_encode( $result );
		die();

	}


	function rest_list(\WP_REST_Request $request)
	{
		//retrieves a list of tickets
		//ini_set( 'display_errors', 1 );


		$options = self::getOptions();

		//input
		$params = $request->get_params();
		$contact_id = intval( self::arrayValue( $params, 'contact_id', 0 ) );
		$pin = esc_sql( sanitize_text_field( self::arrayValue( $params, 'confirm', '' ) ) ); //user contact access code
		$rep = esc_sql( sanitize_text_field( self::arrayValue( $params, 'rep', '' ) ) ); //representative contact access code
		$list = esc_sql( sanitize_text_field( self::arrayValue( $params, 'list', 0 ) ) );

		//controls
		$page = max( 0, min( 1000000, intval( self::arrayValue( $params, 'page', 0 ) ) ) );
		$search = esc_sql( sanitize_text_field( self::arrayValue( $params, 'search', '' ) ) );
		$perPage = max( 1, min( 100, intval( self::arrayValue( $params, 'perPage', intval( $options['perPage'] ?? 10 ) ) ) ) );

		//sort and filters
		$sort = esc_sql( sanitize_text_field( self::arrayValue( $params, 'sort', 'status' ) ) );
		$filter_contact = intval( self::arrayValue( $params, 'filter_contact', 0 ) );
		$filter_status = intval( self::arrayValue( $params, 'filter_status', -1 ) );
		$filter_department = intval( self::arrayValue( $params, 'filter_department', 0 ) );
		$filter_older = intval( self::arrayValue( $params, 'filter_older', 0 ) );
		$filter_search = sanitize_text_field( self::arrayValue( $params, 'filter_search', '' ) );
		$filter_tag = sanitize_text_field( self::arrayValue( $params, 'filter_tag', '' ) );

		//action
		$action = esc_sql( sanitize_text_field( self::arrayValue( $params, 'action', '' ) ) );
		$selection = self::arrayValue( $params, 'selection', [] );  //array

		if (!$pin) $pin = $rep; //contact pin


		//db
		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$table_tickets = $wpdb->prefix . 'vws_tickets';
		$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
		$table_messages = $wpdb->prefix . 'vws_messages';
		$table_tags = $wpdb->prefix . 'vws_tags';
		$table_tagged = $wpdb->prefix . 'vws_tagged';

		$result = [];

		$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND pin = %s LIMIT 1", $table_contacts, $contact_id, $pin ) );

		if ($contact)
		{
			$meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
			if ( !is_array($meta) ) $meta = [];
			$uid = intval( $contact->uid ); // user ID

			$representativeAny = false;


			//pagination
			$sqlPage = "LIMIT $perPage";
			if ($page)
			{	$offset = $perPage * $page;
				$sqlPage = "LIMIT $offset, $perPage";
			}

			$sortQ = "ORDER BY `status` ASC, `updated` DESC";

			switch ($sort)
			{
				case 'status':
					$sortQ = "ORDER BY `status` ASC, `updated` DESC";
				break;

				case 'updated':
					$sortQ = "ORDER BY `updated` DESC, `status` ASC";
				break;

				case 'created':
					$sortQ = "ORDER BY `created` DESC";
				break;		
			}

			$filterQ = '';


			if ($rep)
			{
			//support
			if (! array_key_exists('representative', $meta) || !$meta['representative'] )
			{
			$result = [ 'error' => true, 'info' => 'Only representatives can access support ticket list.' ];
				echo json_encode( $result );
				die();
			}

			$sql = "FROM `$table_tickets` t,  $table_ticket_contacts tc WHERE t.id = tc.tid";
			$representativeAny = true;
		   }
		   else //regular
		   {
			   //own tickets: is ticket contact or ticket is for this owner or target creator and contact not added, yet

			   if ($uid) $sqlU = "OR (tc.id = NULL AND (t.type='2' OR t.type='3') AND t.creator = '$uid' )";
			   else $sqlU = '';
			   $sql = "FROM `$table_tickets` t,  $table_ticket_contacts tc WHERE ( (t.id = tc.tid AND tc.cid='$contact_id') $sqlU )";
		   }

		   if ($filter_contact) $filterQ .= " AND tc.`cid` = '$filter_contact'";
		   if ($filter_status >= 0) $filterQ .= " AND t.`status` = '$filter_status'";
		   if ($filter_department) $filterQ .= " AND t.`department` = '$filter_department'";
		   if ($filter_older)
		   {
			$filter_older_time = time() - $filter_older * 3600 * 24;
			$filterQ .= " AND t.`updated` < $filter_older_time";
		   }

		   //keyword search: match by part of contact name/email or conversation tag (4 chars min)
		   if ($filter_search && strlen($filter_search) >= 4)
		   {
			   $likeSearch = '%' . $wpdb->esc_like( $filter_search ) . '%';
			   $filterQ .= $wpdb->prepare(
				   " AND ( EXISTS ( SELECT 1 FROM `$table_ticket_contacts` ftc, `$table_contacts` fc WHERE ftc.tid = t.id AND ftc.cid = fc.id AND ( fc.name LIKE %s OR fc.contact LIKE %s ) )" .
				   " OR EXISTS ( SELECT 1 FROM `$table_tagged` ftg, `$table_tags` ftgs WHERE ftg.class = 'conversation' AND ftg.item = t.id AND ftg.tag = ftgs.id AND ftgs.tag LIKE %s ) )",
				   $likeSearch, $likeSearch, $likeSearch
			   );
		   }

		   //filter by exact conversation tag (e.g. clicking a tag label)
		   if ($filter_tag)
		   {
			   $filterQ .= $wpdb->prepare(
				   " AND EXISTS ( SELECT 1 FROM `$table_tagged` ftg, `$table_tags` ftgs WHERE ftg.class = 'conversation' AND ftg.item = t.id AND ftg.tag = ftgs.id AND ftgs.tag = %s )",
				   $filter_tag
			   );
		   }

		   $attention_fields = '';
		   $baseline = \VWS_Conversation_Attention::baseline();
		   if ( false !== $baseline && $contact->confirmed && self::contactAccessAllowed( $contact, $options ) ) {
			   $attention = \VWS_Conversation_Attention::table();
			   $cid = (int) $contact_id;
			   $now = time();
			   $last_seen = (int) $baseline;
			   $unread = "(COALESCE(vwa.marked,0)=1 OR EXISTS (SELECT 1 FROM `$table_messages` am WHERE am.tid=t.id AND am.status=0 AND am.cid>0 AND am.cid<>$cid AND am.id>COALESCE(vwa.seen_id,$last_seen)))";
			   $position = strpos( $sql, ' WHERE ' );
			   $sql = substr_replace( $sql, " LEFT JOIN `$attention` vwa ON vwa.contact_id=$cid AND vwa.ticket_id=tc.tid", $position, 0 );
			   // Private inbox fields are returned only for the authenticated contact.
			   $attention_fields = ", COALESCE(vwa.pinned,0) AS inbox_pinned, COALESCE(vwa.snoozed_until,0) AS inbox_snooze, $unread AS inbox_unread";
			   $sortQ = str_replace( 'ORDER BY ', 'ORDER BY inbox_pinned DESC, ', $sortQ );
			   $view = self::arrayValue( $params, 'inbox_view', 'inbox' );
			   if ( 'unread' === $view ) {
				   $filterQ .= " AND COALESCE(vwa.snoozed_until,0)<=$now AND $unread";
			   } elseif ( 'snoozed' === $view ) {
				   $filterQ .= " AND vwa.snoozed_until>$now";
			   } elseif ( 'all' !== $view ) {
				   $filterQ .= " AND COALESCE(vwa.snoozed_until,0)<=$now";
			   }
		   }

		   $sql1 = "SELECT DISTINCT(t.id), t.* $sql";
		   $sqlS = "SELECT DISTINCT(t.id), t.* $attention_fields $sql $filterQ $sortQ $sqlPage";
		   $sqlT = "SELECT COUNT(DISTINCT(t.id)) $sql $filterQ";
		   $sqlN = "SELECT COUNT(DISTINCT(t.id)) $sql AND t.status='0'";
		   $sqlP = "SELECT COUNT(DISTINCT(t.id)) $sql AND t.status='5'";

			//action process
			$actionInfo = '';
			if ($action) if (is_array($selection) )
			{
				$actionInfo = 'Action: ' . count($selection) . ' '. $action;

				foreach ($selection as $value)
				{
					$id = intval($value);

					$ticket_condition = $wpdb->prepare( ' AND t.id=%d', $id );
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Membership SQL combines fixed identifiers with integer IDs and a bound ticket ID.
					$aTicket = $wpdb->get_row( $sql1 . $ticket_condition );


					if (!$aTicket) $actionInfo .= 'Conversation not found or you do NOT have permissions to manage it: ' . $id ;
					else
					if ($action == 'closed' || $rep || $aTicket->creator == $uid ) switch ($action)
					{
						case 'open':
							$wpdb->query($wpdb->prepare( "UPDATE `$table_tickets` SET status='0' WHERE id = %d", $id ));
						break;
						case 'closed':
							$wpdb->query($wpdb->prepare( "UPDATE `$table_tickets` SET status='2' WHERE id = %d", $id ));
						break;
						case 'public':
							$wpdb->query($wpdb->prepare( "UPDATE `$table_tickets` SET status='3' WHERE id = %d", $id ));
						break;
						case 'locked':
							$wpdb->query($wpdb->prepare( "UPDATE `$table_tickets` SET status='4' WHERE id = %d", $id ));
						break;
						case 'delete':
								$wpdb->query($wpdb->prepare( "DELETE FROM `$table_messages` WHERE tid = %d", $id ));
								$wpdb->query($wpdb->prepare( "DELETE FROM `$table_ticket_contacts` WHERE tid = %d", $id ));
								\VWS_Read_Receipts::remove( $id );
								\VWS_Conversation_Attention::remove( $id );
								$wpdb->query($wpdb->prepare( "DELETE FROM `$table_tickets` WHERE id = %d", $id ));
						break;
					} else $actionInfo .= 'Action not permitted for regular contacts: ' . $id;
				}

			}

			//count totals
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Filters use fixed clauses, integer IDs and bound text search values.
			$total = $wpdb->get_var($sqlT);
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed status and the scoped membership SQL above.
			$new = $wpdb->get_var($sqlN);
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed status and the scoped membership SQL above.
			$pending = $wpdb->get_var($sqlP);

			//get tickets
			$tickets = [];

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Same bounded filters, whitelist of sort clauses and integer pagination.
			$results = $wpdb->get_results($sqlS);
			if ($results)
			{
				foreach ($results as $r)
				{

					$ticket = [];

					$tkt['id'] = intval($r->id);
					$tkt['department'] = intval($r->department);
					$tkt['department_name'] = self::departmentName($tkt['department'], $options);
					$tkt['created'] = intval($r->created);
					$tkt['created_label'] = self::timeLabel(intval($r->created));
					$tkt['updated'] = intval($r->updated);
					$tkt['updated_label'] = self::timeLabel(intval($r->updated));
					$tkt['status'] = intval($r->status);
					$tkt['status_label'] = self::statusLabel($r->status);
					$tkt['status_icon'] = self::statusIcon($r->status);
					$tkt['inbox_unread'] = ! empty( $r->inbox_unread );
					$tkt['inbox_pinned'] = ! empty( $r->inbox_pinned );
					$tkt['inbox_snoozed'] = (int) ( $r->inbox_snooze ?? 0 ) > time();

					if ( in_array( $r->type, [2, 3] ) && $r->creator == $uid ) $representativeAny = true; //target creator

					$meta = unserialize( $r->meta, array( 'allowed_classes' => false ) );
					if (!is_array($meta)) $meta = [];

					//ticket contacts
					$contacts = [];

					$resultsC = $wpdb->get_results( $wpdb->prepare( "SELECT tc.*, ttc.pin as code, ttc.rep FROM %i tc, %i ttc WHERE ttc.tid = %d AND ttc.cid = tc.id", $table_contacts, $table_ticket_contacts, $r->id ) );

					$url = '';
					$contactList = '';
					foreach ($resultsC as $rC)
					{
						$contacts[ $rC->id ] = [ 'id' => intval($rC->id), 'name' => $rC->name, 'rep' => intval($rC->rep) ];
						$contactList .= $contactList ? ', ' . $rC->name : $rC->name;

						//if contact, use contact access code
						if ($contact_id ==  $rC->id)
						{
						$url = add_query_arg( [ 'ticket' => $tkt['id'], 'contact' => $contact_id, 'code' => $rC->code ], $options['appURL'] ) . '#vws';
						$tkt['code'] = $rC->code;
						}

					}

					$tkt['contacts'] = $contacts;
					$tkt['contact_list'] = $contactList;

					$tkt['created_contact'] = self::contactName($r->creator , $contacts);

					if (!$url) //access as representative
					{
						$url = add_query_arg( [ 'ticket' => $tkt['id'], 'contact' => $contact_id, 'rep' => $pin ], $options['appURL'] ) . '#vws';
						$tkt['rep'] = $pin;
					}
					$tkt['url'] = $url;

					//count messages
					$tkt['message_count'] = intval( $wpdb->get_var( "SELECT COUNT(DISTINCT(id)) FROM `$table_messages` WHERE tid = '" . intval( $r->id ) . "' AND status = 0" ) );

					//count messages from rep table_ticket_contacts WHERE tid = '" . $r->id . "' AND rep='1'
					$tkt['message_count_rep'] = intval( $wpdb->get_var( "SELECT COUNT(DISTINCT(m.id)) FROM `$table_messages` m, $table_ticket_contacts tc WHERE m.tid = '" . intval( $r->id ) . "' AND m.status = 0 AND m.cid = tc.cid AND m.tid = tc.tid AND tc.rep='1'" ) );

					$tkt['message_count_client'] = intval( $wpdb->get_var( "SELECT COUNT(DISTINCT(m.id))
					FROM `$table_messages` m
					INNER JOIN `$table_ticket_contacts` tc ON ( m.cid = tc.cid AND m.tid = tc.tid )
					WHERE m.tid = '" . intval( $r->id ) . "' AND m.status = 0 AND tc.rep = '0'") );

					//first message (topic)
					$message = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d AND status=0 ORDER BY `created` ASC LIMIT 1", $table_messages, $r->id ) );
					if ($message)
					{
						$tkt['first_message'] = wp_trim_words($message->content, 15, '..');
						$tkt['first_contact'] = self::contactName(intval($message->cid), $contacts) ;
						$tkt['first_id'] = $message->id;
						//determine if first contact is rep
						$tkt['first_rep'] = intval( $wpdb->get_var( $wpdb->prepare( "SELECT rep FROM $table_ticket_contacts WHERE tid = %d AND cid = %d", $r->id, $message->cid ) ) );
					} else
					{
						$tkt['first_message'] = 'No messages yet in conversation #' . $r->id;
						$tkt['first_contact'] = 0;
						$tkt['first_id'] = 0;
						$tkt['first_rep'] = 0;
					}

					//last message
					$message = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d AND status=0 ORDER BY `created` DESC LIMIT 1", $table_messages, $r->id ) );
					if ($message)
					{
						$tkt['last_message'] = wp_trim_words($message->content, 15, '..');
						$tkt['last_contact'] = self::contactName(intval($message->cid), $contacts);
						$tkt['last_id'] = $message->id;
						//determine if last contact is rep 
						$tkt['last_rep'] = intval( $wpdb->get_var( "SELECT rep FROM $table_ticket_contacts WHERE tid='" . intval($r->id) . "' AND cid='" . intval($message->cid) . "'" ) );
					} else
					{
						$tkt['last_message'] = 'Warning: Missing message for ticket #' . $r->id;
						$tkt['last_contact'] = 0;
						$tkt['last_id'] = 0;
						$tkt['last_rep'] = 0;
					}

					//get conversation tags
					$tkt['tags'] = self::tagGet($r->id, 'conversation');

					$tickets[] = $tkt;
				}
					$result = [ 'total' => $total, 'pending' => $pending, 'new'=> $new, 'page' =>$page, 'perPage'=> $perPage, 'tickets' => $tickets, 'info' => $actionInfo, 'representative' => $representativeAny ];


			} else
			{
				$result = [  'total' => $total, 'pending' => $pending, 'new'=> $new, 'page' =>$page, 'perPage'=> $perPage, 'tickets' => [], 'representative' => false, 'info' => 'No conversations found.' . $actionInfo ];
			}

	}else
	{
		$result = [ 'error' => true, 'info' => 'Contact not found for provided identifiers.' ];
	}
		echo json_encode( $result );
		die();

	}

	function rest_ticket(\WP_REST_Request $request)
	{
		//create, update, access ticket

		//ini_set( 'display_errors', 1 );

		$options = self::getOptions();
		$params = $request->get_params();
		$body = $request->get_body_params();
		$uploads = $request->get_file_params();

		//access params
		$contact_id = intval( self::arrayValue( $params, 'contact_id', 0 ) );
		$confirm = sanitize_text_field( self::arrayValue( $params, 'confirm', '' ) ); //contact code (for new ticket)
		$pin = sanitize_text_field( self::arrayValue( $params, 'pin', '' ) ); //access code
		$rep = sanitize_text_field( self::arrayValue( $params, 'rep', '' ) ); //representative access code

		if ($rep == 'undefined') $rep = '';

		//niche
		$site_id = intval( self::arrayValue( $params, 'site_id', 0 ) );
		$content_id = intval( self::arrayValue( $params, 'content_id', 0 ) );
		$creator_id = intval( self::arrayValue( $params, 'creator_id', 0 ) );

		//submit
		$message             = sanitize_textarea_field( self::arrayValue( $params, 'message', '' ) );
		$language_resolution = self::languageResolve( self::arrayValue( $params, 'language', '' ), $options );
		$language            = $language_resolution['language'];
		$flag                = $language_resolution['flag'];
		$mentionUser =  sanitize_text_field( self::arrayValue( $params, 'mentionUser', '' ) );
		$mentionMessage =  intval( self::arrayValue( $params, 'mentionMessage', '' ) );

		$ticket_id = intval( self::arrayValue( $params, 'ticket_id', 0 ) );
		$department_id = intval( self::arrayValue( $params, 'department_id', 0 ) );

		$fields = (array) json_decode( sanitize_textarea_field( self::arrayValue( $params, 'fields', null ) ) ); // encoded as JSON for rest_ticket (FormData for files)

		$recordMode = sanitize_text_field( $body['recordMode'] ?? false );
		$recordDuration = sanitize_text_field( $body['recordDuration'] ?? 0 );

		$uploadMode = sanitize_text_field( $body['uploadMode'] ?? false );
		$filesCount = intval( $body['filesCount'] ?? 0 );

		$cansLoaded = 'false' !== sanitize_text_field( $body['cansLoaded'] ?? 'false' );

		//serverAction : can, user_option
		$action = sanitize_text_field( $body['action'] ?? false );
		$canMessage = sanitize_textarea_field( $body['canMessage'] ?? false );
		$canTitle = sanitize_textarea_field( $body['canTitle'] ?? false );


		$result = [];


	if ($contact_id && ($pin || $confirm || $rep))
		{

			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$table_tickets = $wpdb->prefix . 'vws_tickets';
			$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
			$table_messages = $wpdb->prefix . 'vws_messages';
			$table_cans = $wpdb->prefix . 'vws_cans';

			$info = '';

			if (!$ticket_id && $confirm) //new after contact confirmation
			{
				//create new ticket with contact confirmation code
				$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND pin = %s LIMIT 1", $table_contacts, $contact_id, $confirm ) );

				if ($contact)
				{
						//create a new conversation (ticket)
						$meta = [];
						$meta['created_contact'] = $contact_id;
						$meta['created_ip'] = self::get_ip_address();
						$meta['created_location'] = self::ip2location($meta['created_ip']);
						$meta['created_time'] = time();
						$meta['created_by'] = 'rest_ticket/new_after_contact_confirmation';
						$visitor_acquisition = self::visitorAcquisition( $options );
						if ( $visitor_acquisition ) {
							$meta['visitor_acquisition'] = $visitor_acquisition;
						}

						$department = \VWS_Support_Departments::pick( $options, self::departments( $content_id, $creator_id, $site_id, $options ), (int) $department_id );
						$department_id = (int) $department['value'];
						$type = $department['type'];

					//fields 
					if ( is_array($fields) )
					{
						$mFields = [];
						foreach ($fields as $key => $value)
						{
							$sanitized_key = sanitize_text_field( $key );
							$mFields[ $sanitized_key ] = self::prepareFieldValueForStorage( $sanitized_key, $value, $options );
						}
						$meta['fields'] = $mFields;
					} else $meta['no_fields'] = 1;

					//microPayments integration
					$microPayments = 0;
					if ($options['micropayments'] && class_exists( '\VWpaidMembership' ) )
					if ( ($creator_id && $options['micropayments'] == 'users') || ($options['micropayments'] == 'all') ) //paid mode
					{
						$userID = get_current_user_id();
						if (!$userID) self::errorExit( 'Login is required to request paid conversations.' );

						$balance = \VWpaidMembership::balance( $userID );
						$costCoversation = floatval($options['micropaymentsConversation']);

						//get custom creator cost from user meta, if set
						$conversationCost = get_user_meta( $creator_id, 'vwSupport_conversation_cost', true);
						if ($conversationCost) $costCoversation = floatval($conversationCost);

						$currency = \VWpaidMembership::option( 'currency' );
						if ( $balance < $costCoversation ) self::errorExit( 'Your balance is not sufficient to request a paid conversation: ' . $balance . $currency . ' < ' . $costCoversation . $currency );

						$meta['micropayments_cost']	= $costCoversation;
						$meta['micropayments_userID'] = $userID ;
						$microPayments = 1; //do transactions
					}

					$metaS = maybe_serialize($meta);

					$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `department`, `created`, `meta`, `status`, `type`, `site`, `content`, `creator`) VALUES ( %d, %d, %s, %d, %d, %d, %d, %d )", $table_tickets, $department_id, time(), $metaS, 0, $type, $site_id, $content_id, $creator_id ) );
					$ticket_id = $wpdb->insert_id;
					if ( $ticket_id )
					{
						$info .= ' Conversation was created.';
						$result = array_merge( $result, ['conversationOpen' => 	$ticket_id ] );

					}

					//add contact to ticket
					if ($ticket_id)
					{

						$pin = self::pinGenerate();
						$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `tid`, `cid`, `pin`, `rep` ) VALUES ( %d, %d, %s, %d )", $table_ticket_contacts, $ticket_id, $contact_id, $pin, ( $rep ? 1 : 0 ) ) );
						$ticket_contact_id = $wpdb->insert_id;

					    $url = add_query_arg( [ 'ticket' => $ticket_id, 'contact' => $contact_id, 'code' => $pin ], $options['appURL'] ) . '#vws';

						$subject = $options['notifyTicketSubject'];
						$messageNotify = $options['notifyTicketMessage'] . " \n" . $url;
						$replace = [ '{sender}' => $contact->name ?? '{unknown}', '{department}' => self::departmentName($department_id, $options), '{preview}' => self::messageNotifyPreview($message, $contact->type), '{url}' => $url ];
						$subject = strtr($subject, $replace);
						$messageNotify = strtr($messageNotify, $replace);
						$messageHtml = self::notificationHtmlContent( 'notifyTicketMessage', $options, $replace, $url );
						self::notifyContact($contact_id, $subject, $messageNotify, $options, true, $ticket_id, $messageHtml, 'conversation', $ticket_id ); //always notify new contact

						// Access links are returned only in the authenticated ticket fields.

						self::updateCounters($options);

						if ($microPayments) //transaction
						{
							$conversationURL = add_query_arg( [ 'ticket' => $ticket_id ], $options['appURL'] ) . '#vws'; //generic - no contact access

							//pay
							\VWpaidMembership::transaction( 'support_conversation', $userID, - $costCoversation, 'Conversation request <a href="' . $conversationURL . '">#' . $ticket_id . '</a>'  );

							$balance = \VWpaidMembership::balance();
						}

					}else $result = [ 'error' => true, 'info' => 'Error creating new ticket!' ];

					//add creator to ticket, if ticket is for owner or creator
					if ($creator_id && ($type == 2 || $type == 3) )
					{
						$creator = get_userdata($creator_id);
						if ($creator)
						{
							$creatorContact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE uid = %d LIMIT 1", $table_contacts, $creator_id ) );

							if (!$creatorContact)
							{
								//maybe setup contact for creator - not required for listing
							}

							if ($creatorContact)
							{
							//add content owner/creator contact to ticket (if exists)
							$pinCreator = self::pinGenerate();
							$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `tid`, `cid`, `pin`, `rep` ) VALUES ( %d, %d, %s, %d )", $table_ticket_contacts, $ticket_id, $creatorContact->id, $pinCreator, 0 ) );

							// notify owner/creator
							$url = add_query_arg( [ 'ticket' => $ticket_id, 'contact' =>  $creatorContact->id , 'code' => $pinCreator ], $options['appURL'] ) . '#vws';

							$subject = $options['notifyTicketSubject'];
							$messageNotify = $options['notifyTicketMessage'] . " \n" . $url;
							$replace = [ '{sender}' => $contact->name ?? '{unknown}', '{department}' => self::departmentName($department_id, $options), '{preview}' => self::messageNotifyPreview($message, $contact->type), '{url}' => $url ];
							$subject = strtr($subject, $replace);
							$messageNotify = strtr($messageNotify, $replace);
							$messageHtml = self::notificationHtmlContent( 'notifyTicketMessage', $options, $replace, $url );
							self::notifyContact($creatorContact->id, $subject, $messageNotify, $options, false, $ticket_id . '-' . $creatorContact->id, $messageHtml, 'conversation', $ticket_id ); //notify creator of own message to have access link
							}

							self::updateCounters($options, $creator_id);
						}

					};


				}else $result = [ 'error' => true, 'info' => 'Contact not found!' ];
			}

			// A confirmation code alone can open a new ticket but cannot access an existing one.
			if ( $ticket_id && ! $pin && ! $rep ) {
				echo wp_json_encode( array( 'error' => true, 'info' => __( 'Ticket access code required.', 'live-support-tickets' ) ) );
				die();
			}

			if ($ticket_id && $pin && !$rep ) //access based on access code
			{
				$ticket_contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE tid = %d AND cid = %d AND pin = %s LIMIT 1", $table_ticket_contacts, $ticket_id, $contact_id, $pin ) );

				if (!$ticket_contact)
				{
					$result = [ 'error' => true, 'info' => 'Fail: Incorrect access code!' ];
					echo json_encode( $result );
					die();
				}

				$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d LIMIT 1", $table_contacts, $contact_id ) );
				if (!$contact)
				{
					$result = [ 'error' => true, 'info' => 'Fail: Missing contact!' ];
					echo json_encode( $result );
					die();
				}

				if ( $confirm && !$contact->confirmed && !$rep)
				{
					//confirm contact (except for representative)
					$meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
					if (!is_array($meta)) $meta = [];
					$meta['confirmed_by'] = 'rest_ticket';
					$meta['confirmed_ip'] = self::get_ip_address();
					$meta['confirmed_location']	= self::ip2location($meta['confirmed_ip']);

					$metaS = maybe_serialize($meta);

					$wpdb->query( $wpdb->prepare( "UPDATE %i SET confirmed=%d, meta=%s WHERE id=%d AND pin=%s LIMIT 1", $table_contacts, 1, $metaS, $contact_id, $confirm ) );

					//reload contact
					$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d LIMIT 1", $table_contacts, $contact_id ) );
				}

				if (!$contact->confirmed)
				{

					$result = [ 'error' => true, 'info' => 'Fail: Contact not confirmed!' ];
					echo json_encode( $result );
					die();
				}

				//update last access time
				$ztime = time();
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET laccess=%d WHERE id=%d", $table_contacts, $ztime, $contact_id ) );
			}

			if ($ticket_id && $rep ) //access based on rep code (no in contact list, yet)
			{
				$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND pin = %s LIMIT 1", $table_contacts, $contact_id, $rep ) );
				if (!$contact)
				{
					$result = [ 'error' => true, 'info' => 'Fail: Missing representative contact!' ];
					echo json_encode( $result );
					die();
				}
			}

			if ($ticket_id)
			{
				//find ticket
				$ticket =  $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d  LIMIT 1", $table_tickets, $ticket_id ) );
				if (!$ticket)
				{

					$result = [ 'error' => true, 'info' => 'Fail: Missing ticket!' ];
					echo json_encode( $result );
					die();
				}

				// A contact PIN alone is not representative authority for this ticket.
				if ( $rep && ! self::isRepresentative( $contact, $ticket ) ) {
					echo wp_json_encode( array( 'error' => true, 'info' => __( 'Representative access denied.', 'live-support-tickets' ) ) );
					die();
				}

				if ( $uploadMode || $recordMode ) {
					if ( $uploadMode && $recordMode ) {
						self::errorExit( __( 'Choose either an attachment or a recording.', 'live-support-tickets' ) );
					}
					if ( $uploadMode && $filesCount > 0 && count( $uploads ) !== $filesCount ) {
						self::errorExit( __( 'Some attachments were not received. Please try again.', 'live-support-tickets' ) );
					}
					if ( $recordMode && ! in_array( $recordMode, array( 'audio', 'video' ), true ) ) {
						self::errorExit( __( 'Invalid recording type.', 'live-support-tickets' ) );
					}
					$upload_error = self::attachmentValidateUploads( $uploads, $options, $recordMode );
					if ( $upload_error ) {
						self::errorExit( $upload_error );
					}
				}

				// A verified participant activates every eligible conversation, not only this one.
				if ( ! $rep && $contact->confirmed ) {
					\VWS_Conversation_Status::for_contact( (int) $contact->id );
					$ticket = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_tickets` WHERE id=%d LIMIT 1", $ticket_id ) );
				}

				$departmentMeta    = self::ticketDepartmentMeta( $ticket, $options );
				$departmentOptions = self::ticketDepartmentOptions( $ticket, $options );

				if ($recordMode && !$message) 
				{
					$message = ucwords($recordMode) . ' ' . $recordDuration;
				}

				if ($uploadMode && !$message) 
				{
					// Build message from filenames of allowed-extension files
					$_allowedMsg = self::attachmentAllowedTypes( $options );
					$_fnames = [];
					if ( $uploads ) foreach ( $uploads as $_f ) {
						$_fn = sanitize_file_name( $_f['name'] ?? '' );
						if ( $_fn && in_array( strtolower( pathinfo( $_fn, PATHINFO_EXTENSION ) ), $_allowedMsg ) ) $_fnames[] = $_fn;
					}
					if ( $_fnames ) $message = 'Upload: ' . implode( ', ', $_fnames );
				}

				//is this contact representative for this ticket (admin or target creator)
				$isRep = self::isRepresentative($contact, $ticket);




				//serverAction in ticket.jsx
				if ($action) switch ($action)
				{
					case 'contact_remove':
					$contactRemoveID = intval( $body['contactRemoveID'] ?? 0 );

					if ($contactRemoveID)
					{
						//first check if contact has any messages in ticket
						$contactRemove = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d AND cid = %d LIMIT 1", $table_messages, $ticket_id, $contactRemoveID ) );

						if ($contactRemove)
						{
							$result = array_merge( $result, ['error'=>true, 'info'=> __('Contact participated with messages in this conversation. Cannot remove.', 'live-support-tickets'), 'contactRemoveComplete' => true ] );
						} else
						{
						//remove contact from ticket
						$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE tid=%d AND cid = %d LIMIT 1", $table_ticket_contacts, $ticket_id, $contactRemoveID ) );
						\VWS_Read_Receipts::remove( $ticket_id, $contactRemoveID );
						\VWS_Conversation_Attention::remove( $ticket_id, $contactRemoveID );

						$result = array_merge( $result, ['info'=> __('Contact was removed from conversation.', 'live-support-tickets') , 'contactRemoveComplete' => true ] );
						}
					}
					break;

					case 'tag_add':
					$tagAdd = trim(sanitize_text_field( $body['tag'] ?? '' ));
					$tagAdd = substr($tagAdd, 0, 64);

					if ($tagAdd)
					{

						$tags = self::tagGet($ticket_id, 'conversation');
						if ( array_key_exists($tagAdd, $tags) ) 
						{
							$result = array_merge( $result, ['error'=>true, 'info'=> __('Tag already exists.', 'live-support-tickets') .' '. $tagAdd, 'tagAddComplete' => true ] );
						} else
						{
							self::tagSet($tagAdd, $ticket_id, 'conversation');
							$result = array_merge( $result, ['info'=> __('Conversation was tagged.', 'live-support-tickets') . ' (' . $tagAdd . ')', 'tagAddComplete' => true ] );
						}
					} else $result = array_merge( $result, ['error'=>true, 'info'=> __('Empty tag.', 'live-support-tickets'), 'tagAddComplete' => true ] );
					break;

					case 'tag_remove':
						$tagAdd = trim(sanitize_text_field( $body['tag'] ?? '' ));
						$tagAdd = substr($tagAdd, 0, 64);

						$tags = self::tagGet($ticket_id, 'conversation');

						if ( !array_key_exists($tagAdd, $tags) ) 
						{
							$result = array_merge( $result, ['error'=>true, 'info'=> __('Tag not found.', 'live-support-tickets') . ' '. $tagAdd, 'tagAddComplete' => true ] );
						} else
						{
							self::tagRemove($tagAdd, $ticket_id, 'conversation');
							$result = array_merge( $result, ['info'=> __('Tag removed.', 'live-support-tickets')  . ' (' . $tagAdd . ')', 'tagAddComplete' => true ] );
						}
	
						break;

					case 'department_update':
						$departmentUpdateID = intval( $body['departmentUpdateID'] ?? ( $body['department_id'] ?? 0 ) );

						if ( ! $isRep || ( ! current_user_can( 'administrator' ) && ! current_user_can( 'manage_options' ) ) ) {
							$result = array_merge( $result, [ 'error' => true, 'info' => __( 'Only admins can edit conversation departments.', 'live-support-tickets' ), 'departmentUpdateComplete' => true ] );
							break;
						}

						$departmentAllowed = false;
						foreach ( $departmentOptions as $departmentOption ) {
							if ( intval( $departmentOption['value'] ?? 0 ) === $departmentUpdateID ) {
								$departmentAllowed = $departmentOption;
								break;
							}
						}

						if ( ! $departmentUpdateID || ! $departmentAllowed ) {
							$result = array_merge( $result, [ 'error' => true, 'info' => __( 'Selected department is not available for this conversation.', 'live-support-tickets' ), 'departmentUpdateComplete' => true ] );
							break;
						}

						$wpdb->update(
							$table_tickets,
							array(
								'department' => $departmentUpdateID,
								'updated'    => time(),
							),
							array( 'id' => $ticket_id ),
							array( '%d', '%d' ),
							array( '%d' )
						);

						$ticket->department = $departmentUpdateID;
						$departmentMeta     = self::ticketDepartmentMeta( $ticket, $options );
						$departmentOptions  = self::ticketDepartmentOptions( $ticket, $options );

						$result = array_merge( $result, [ 'info' => __( 'Conversation department updated.', 'live-support-tickets' ), 'departmentUpdateComplete' => true ] );
						break;

					case 'contact_add':
					//add contact to ticket

					$contactAddName = sanitize_text_field( $body['contactName'] ?? '' );
					$contactAddContact = sanitize_text_field( $body['contactContact'] ?? '' );
					$contactAddType = sanitize_text_field( $body['contactType'] ?? 'email' );
					$contactAddRole = sanitize_text_field( $body['contactRole'] ?? 'client' );
					$contactAddRep = 0;

					$contactAdd_id = 0;

				
					$invalid = $contactAddName ? self::invalidContactName($contactAddName, $options) : false;
					if ( $invalid ) 
					{
						$result = array_merge( $result, ['error'=>true, 'info'=> $invalid, 'contactAddComplete' => true ] );
						break;
					}	

					//if email is invalid - do not proceed
					if ($contactAddType == 'email') if (!is_email($contactAddContact)) 
					{
						$result = array_merge( $result, ['error'=>true, 'info'=> __('Invalid email address.', 'live-support-tickets'), 'contactAddComplete' => true ] );
						break;
					}

					$emailRestriction = self::validateEmailRestrictions( $contactAddContact, $options );
					if ( $emailRestriction )
					{
						$result = array_merge( $result, ['error'=>true, 'info'=> $emailRestriction, 'contactAddComplete' => true ] );
						break;
					}
	

					if ($contactAddContact)
					{
						//first check if contact exists
						$contactAdd = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE contact = %s AND type = %s LIMIT 1", $table_contacts, $contactAddContact, $contactAddType ) );

						$args[] = '';
						if (!$contactAdd)
						{
							//create new contact to add
							if (!$contactAddName) $contactAddName = $contactAddContact;

							$meta = [];
							$meta['created_ip'] = self::get_ip_address();
							//$meta['created_location'] = self::ip2location($meta['created_ip']);
							$meta['created_by'] = 'rest_ticket/contact_add';
							$meta['added_by'] = $contact->name;
							$meta['added_by_id'] = $contact->id;
							$metaS = maybe_serialize($meta);

							$pin = self::pinGenerate();

							$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `uid`, `name`, `contact`, `type`, `pin`, `created`, `meta` ) VALUES ( %d, %s, %s, %s, %s, %d, %s )", $table_contacts, 0, $contactAddName, $contactAddContact, $contactAddType, $pin, time(), $metaS ) );
							$contactAdd_id = $wpdb->insert_id;
							if (!$contactAdd_id) self::log( 'rest_ticket: contact database write failed.', 1, $options );
							else
							{
								$args = [ 'contact' => $contactAdd_id, 'confirm' => $pin];

							}
						} else 
						{
							$contactAdd_id = $contactAdd->id;
							$args[ 'contact'] = $contactAdd_id;
						}

						//add contact to ticket
						if ($contactAdd_id)
						{
							$meta = [];
							$meta['added_ip'] = self::get_ip_address();
							$meta['added_by'] = $contact->name;
							$meta['added_time'] = time();
							$metaS = maybe_serialize($meta);

							$pin = self::pinGenerate();
							$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `tid`, `cid`, `pin`, `rep`, `status`, `meta` ) VALUES ( %d, %d, %s, %d, %d, %s )", $table_ticket_contacts, $ticket_id, $contactAdd_id, $pin, $contactAddRep, 1, $metaS ) );
							$ticket_contact_id = $wpdb->insert_id;
							if (!$ticket_contact_id) self::log( 'rest_ticket: membership database write failed.', 1, $options );

							// notify contact
							$args['ticket'] = $ticket_id;
							$args['code'] = $pin;
							$args['invitation'] = 1;
							$url = add_query_arg( $args, $options['appURL'] ) . '#vws';
							$addHtml = self::notificationHtmlContent( 'notifyAddMessage', $options, array( '{url}' => $url ), $url );
							self::notifyContact($contactAdd_id, $options['notifyAddSubject'], $options['notifyAddMessage'] ." \n" . $url, $options, true, $ticket_id, $addHtml, 'conversation', $ticket_id );

							$result = array_merge( $result, ['info'=> __('Contact was added to conversation.', 'live-support-tickets'), 'contactAddComplete' => true ] );
						}
						else 
						{
							$result = array_merge( $result, ['error'=>true, 'info'=>'Could not add contact!', 'contactAddComplete' => true ] );
						}


					}
					break;

					case 'can':
						//canMessage for later ussage
						if ($canMessage)
						{
							//insert canMessage in table cans (contact_id, title, message)
							$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `cid`, `title`, `message` ) VALUES ( %d, %s, %s )", $table_cans, $contact_id, $canTitle, $canMessage ) );
		
						}
					break;

					case 'message_edit':
						$messageEditID   = intval( $body['messageEditID'] ?? 0 );
						$messageEditText = sanitize_textarea_field( $body['messageEditText'] ?? '' );

						if ( ! $isRep || ( ! current_user_can( 'administrator' ) && ! current_user_can( 'manage_options' ) ) ) {
							$result = array_merge( $result, [ 'error' => true, 'info' => __( 'Only admins can edit messages.', 'live-support-tickets' ), 'messageEditComplete' => true ] );
							break;
						}

						if ( ! $messageEditID || '' === trim( $messageEditText ) ) {
							$result = array_merge( $result, [ 'error' => true, 'info' => __( 'Message edit is empty.', 'live-support-tickets' ), 'messageEditComplete' => true ] );
							break;
						}

						$messageRow = $wpdb->get_row(
							$wpdb->prepare(
								"SELECT * FROM `$table_messages` WHERE id=%d AND tid=%d AND status=0 LIMIT 1",
								$messageEditID,
								$ticket_id
							)
						);

						if ( ! $messageRow ) {
							$result = array_merge( $result, [ 'error' => true, 'info' => __( 'Message was not found.', 'live-support-tickets' ), 'messageEditComplete' => true ] );
							break;
						}

						if ( intval( $messageRow->cid ) !== intval( $contact_id ) ) {
							$result = array_merge( $result, [ 'error' => true, 'info' => __( 'Only own messages can be edited.', 'live-support-tickets' ), 'messageEditComplete' => true ] );
							break;
						}

						$editMeta = self::dataUnserialize(  $messageRow->meta );
						if ( ! is_array( $editMeta ) ) {
							$editMeta = [];
						}

						if ( ! isset( $editMeta['edit_original_content'] ) ) {
							$editMeta['edit_original_content'] = $messageRow->content;
						}

						$editTime                         = time();
						$editMeta['edit_last_previous']   = $messageRow->content;
						$editMeta['last_edit_time']       = $editTime;
						$editMeta['last_edit_by']         = $contact->name;
						$editMeta['last_edit_by_id']      = intval( $contact_id );
						$editMeta['edit_count']           = intval( $editMeta['edit_count'] ?? 0 ) + 1;
						$editMeta['last_edit_note']       = sprintf(
							/* translators: 1: editor name, 2: editor contact id, 3: edit date/time */
							__( 'Last edited by %1$s (#%2$d) on %3$s.', 'live-support-tickets' ),
							$contact->name,
							intval( $contact_id ),
							date_i18n( 'Y-m-d H:i:s', $editTime )
						);

						$updated = $wpdb->update(
							$table_messages,
							[ 'content' => $messageEditText, 'meta' => maybe_serialize( $editMeta ) ],
							[ 'id' => $messageEditID, 'tid' => $ticket_id ],
							[ '%s', '%s' ],
							[ '%d', '%d' ]
						);

						if ( false === $updated ) {
							$result = array_merge( $result, [ 'error' => true, 'info' => __( 'Message edit could not be saved.', 'live-support-tickets' ), 'messageEditComplete' => true ] );
						} else {
							$result = array_merge( $result, [ 'info' => __( 'Message was edited.', 'live-support-tickets' ), 'messageEditComplete' => true ] );
						}
					break;

					case 'user_option':
						$name = sanitize_text_field( $body['name'] ?? false );
						$value = sanitize_textarea_field( $body['value'] ?? false );
						if ($name && $contact->uid) if ( in_array($name, ['h5v_language'] ) ) 
						{
							update_user_meta( $contact->uid, $name, $value);
						}
					break;

				}
			
				//new message (post)
				if ($message)
				{

					$meta = [];

					//microPayments integration
					$microPayments = 0;
					if ( !$isRep && !$rep && $options['micropayments'] && class_exists( 'VWpaidMembership' ) )
					if ( ( ($creator_id || $ticket->creator) && $options['micropayments'] == 'users') || ($options['micropayments'] == 'all') ) //paid mode
					{
						$costMessage = floatval($options['micropaymentsMessage']);

						//get custom creator cost from user meta, if set
						$messageCost = get_user_meta( $creator_id, 'vwSupport_message_cost', true);
						if ($messageCost) $costMessage = floatval($messageCost);

						$userID = get_current_user_id();
						if (!$userID) self::errorExit( 'Login is required to post a new paid message.' );

						$balance = \VWpaidMembership::balance( $userID );
						$currency = \VWpaidMembership::option( 'currency' );
						if ( $balance < $costMessage ) self::errorExit( 'Your balance is not sufficient to post a new paid message: ' . $balance . $currency . ' < ' . $costMessage . $currency);

						$meta['micropayments_cost']	= $costMessage;
						$meta['micropayments_userID'] = $userID ;
						$microPayments = 1; //do transactions
					}

					// Store all message media directly in private storage.
					$stored_attachment_keys = array();
					if ( $uploadMode || $recordMode ) {
						if ( $uploadMode ) $meta['files'] = array();
						foreach ( $uploads as $file ) {
							$stored = self::attachmentStoreUpload( $file );
							if ( is_wp_error( $stored ) ) {
								foreach ( $stored_attachment_keys as $stored_key ) {
									$stored_path = self::attachmentPrivatePath( $stored_key );
									if ( $stored_path ) wp_delete_file( $stored_path );
								}
								self::errorExit( $stored->get_error_message() );
							}
							$stored_attachment_keys[] = $stored['key'];
							$item = array( '_private_key' => $stored['key'], 'file_name' => $stored['name'], 'file_size' => self::humanSize( $stored['size'] ) );
							if ( $recordMode ) {
								$item['kind'] = $recordMode;
								$meta['_private_recording'] = $item;
							} else {
								$extension = strtolower( pathinfo( $stored['name'], PATHINFO_EXTENSION ) );
								$item['kind'] = in_array( $extension, array( 'jpg', 'jpeg', 'png', 'gif' ), true ) ? 'picture' : ( in_array( $extension, array( 'mp4', 'webm' ), true ) ? 'video' : ( in_array( $extension, array( 'mp3', 'ogg', 'opus' ), true ) ? 'audio' : 'file' ) );
								$meta['files'][] = $item;
							}
						}
						$result = array_merge( $result, $recordMode ? array( 'recorderComplete' => true ) : array( 'uploadComplete' => true ) );
					}

					if ($options['multilanguage'])
					{
					$meta['language'] = $language;
					$meta['flag'] = $flag;
					}

					if ($mentionUser || $mentionMessage)
					{
						$meta['mentionUser'] = $mentionUser;
						$meta['mentionMessage'] = $mentionMessage;
					}

					$meta['ip'] = self::get_ip_address();
					$meta['location'] = self::ip2location($meta['ip']);
					
					// Handle special characters in location (e.g., "Lübeck")
					if (!empty($meta['location'])) {
						$meta['location'] = wp_strip_all_tags($meta['location']);
					}

					$metaS = maybe_serialize($meta);

					$ztime = time();

					$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `tid`, `cid`, `content`,  `meta`, `created` ) VALUES ( %d, %d, %s, %s, %d )", $table_messages, $ticket_id, $contact_id, $message, $metaS, $ztime ) );
					$ticket_message_id = $wpdb->insert_id ?? 0;
					if (!$ticket_message_id)
					{
						foreach ( $stored_attachment_keys as $stored_key ) {
							$stored_path = self::attachmentPrivatePath( $stored_key );
							if ( $stored_path ) wp_delete_file( $stored_path );
						}
						$info .= ' Error: Message could not be sent.';
						// Keep database diagnostics out of browser responses.
						
						self::log( 'rest_ticket: message database write failed.', 1, $options );

					}
					else
					{
						$info .= ' Message was sent.';

						$result = array_merge( $result, ['messageSent' => 	$ticket_message_id ] );

						// Clear any draft for this contact + ticket
						$wpdb->delete( $table_messages,
							[ 'tid' => $ticket_id, 'cid' => $contact_id, 'status' => -1 ],
							[ '%d', '%d', '%d' ]
						);

						//ticket update time
						$wpdb->query( $wpdb->prepare( "UPDATE %i SET updated=%d WHERE id=%d", $table_tickets, $ztime, $ticket_id ) );

						//contact last message time
						$wpdb->query( $wpdb->prepare( "UPDATE %i SET lmessage=%d WHERE id=%d", $table_contacts, $ztime, $contact_id ) );

						if ($microPayments) //transactions
						{
							$conversationURL = add_query_arg( [ 'ticket' => $ticket_id ], $options['appURL'] ) . '#message' . $ticket_message_id ; //generic - no contact access

							//pay
							\VWpaidMembership::transaction( 'support_message', $userID, - $costMessage, 'New inquiry in conversation <a href="' . $conversationURL . '">#' . $ticket_id . '/' . $ticket_message_id . '</a>'  );

							$balance = \VWpaidMembership::balance();
						}

						//add representative contact if missing, only when participated in ticket
						if ($rep)
						{
							$ticket_contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d AND cid=%d AND rep='1' LIMIT 1", $table_ticket_contacts, $ticket_id, $contact_id ) );
							if (!$ticket_contact)
							{
								$pin = self::pinGenerate();
								$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `tid`, `cid`, `pin`, `rep` ) VALUES ( %d, %d, %s, %d )", $table_ticket_contacts, $ticket_id, $contact_id, $pin, 1 ) );
								$ticket_contact_id = $wpdb->insert_id;
								if ( $ticket_contact_id ) {
									$ticket_contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d AND cid=%d AND rep='1' LIMIT 1", $table_ticket_contacts, $ticket_id, $contact_id ) );
								}

							}
						}

							    //update ticket status after answer
							    $sqlU = '';
								$tMeta = unserialize( $ticket->meta, array( 'allowed_classes' => false ) );
								if (!is_array($tMeta)) $tMeta = [];
								
								//set answered if new and, accessed as rep or representative for ticket
								if ( $ticket->status == 0 && ( $rep || $isRep ) )
								{

									$tMeta['answered'] = time();
									$tMeta['answeredContact'] = $contact_id;
									$tMeta['answeredRep'] = $rep;
									$tMeta['answeredIsRep'] = $isRep;
									$metaS = maybe_serialize($tMeta);


									$sqlU = $wpdb->prepare("UPDATE `$table_tickets` SET status=%d, meta=%s WHERE id=%d", 1, $metaS, $ticket_id);
									if ( $options['micropayments'] && $ticket->creator && class_exists( 'VWpaidMembership' ) )
									{
										self::micropaymentsEarn( $ticket, $options ); //pay creator
										$balance = \VWpaidMembership::balance();
									}

									//new reply by rep
									self::tagSet('new', $ticket_id, 'conversation');

								}

								//set pending answered
								if ( in_array( (int) $ticket->status, array( 5, 6 ), true ) && ( $rep || $isRep ) )
								{

									$tMeta['answered'] = time();
									$tMeta['answeredContact'] = $contact_id;
									$tMeta['answeredRep'] = $rep;
									$tMeta['answeredIsRep'] = $isRep;
									$metaS = maybe_serialize($tMeta);
									$reply_status = \VWS_Conversation_Status::has_confirmed_participant( (int) $ticket_id ) ? 1 : 6;
									$sqlU = $wpdb->prepare("UPDATE `$table_tickets` SET status=%d, meta=%s WHERE id=%d", $reply_status, $metaS, $ticket_id);

									//no payment for unconfimed tickets
	
								}

								//set back to new if other contact messaged again
								if ( $ticket->status == 1 && !$rep && !$isRep ) 
								{
									$tMeta['opened'] = time();
									$tMeta['openedContact'] = $contact_id;		
									$metaS = maybe_serialize($tMeta);
	
									$sqlU = $wpdb->prepare("UPDATE `$table_tickets` SET status=%d, meta=%s WHERE id=%d", 0, $metaS, $ticket_id);

								}

								if ($sqlU)
								{
									// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The fixed update variants above bind status, metadata and the ticket ID.
									$wpdb->query( $sqlU );
									self::updateCounters($options);
								}

						//notify other contacts
						$ticket_contacts = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d AND cid != %d", $table_ticket_contacts, $ticket_id, $contact_id ) );
						if ($ticket_contacts) foreach ($ticket_contacts as $tc)
						{
							$contactID = $tc->cid;
							$pin = $tc->pin;

							if ( true === apply_filters( 'vws_crm_reply_notification_handled_v1', false, (int) $ticket_id, (int) $contactID, (int) $ticket_message_id, $params ) ) {
								continue;
							}

							$url = add_query_arg( [ 'ticket' => $ticket_id, 'contact' => $contactID, 'code' => $pin ], $options['appURL'] ) . '#vws';

							$subject = $options['notifyTicketSubject'];
							$messageNotify = $options['notifyTicketMessage'] . " \n" . $url;
							$replace = [ '{sender}' => $contact->name ?? '{unknown}', '{department}' => self::departmentName($ticket->department, $options), '{preview}' => self::messageNotifyPreview($message, $contact->type), '{url}' => $url ];
							$subject = strtr($subject, $replace);
							$messageNotify = strtr($messageNotify, $replace);
							$messageHtml = self::notificationHtmlContent( 'notifyTicketMessage', $options, $replace, $url );
							self::notifyContact($contactID, $subject, $messageNotify, $options, false, $ticket_id . '-' . $contact->id, $messageHtml, 'message', $ticket_id ); //notify other contacts of new message from $contact
						}

						//reload ticket after posting new message
						$ticket =  $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id=%d LIMIT 1", $table_tickets, $ticket_id ) );
					}
				}

				//ticket data

				//ticket contact list
				$resultsC = $wpdb->get_results( $wpdb->prepare( "SELECT tc.id, tc.name, ttc.rep FROM %i tc, %i ttc WHERE ttc.tid = %d AND ttc.cid = tc.id", $table_contacts, $table_ticket_contacts, $ticket_id ) );

				$contacts = [];
				foreach ($resultsC as $rC)
				{
					$contacts[ $rC->id ] = [ 'id' => intval($rC->id), 'name' => $rC->name, 'rep' => intval($rC->rep), 'info' => self::contactInfo( $contact, $rC, $options )];
				}

				//if current contact is not representative or admin, tag ticket & contact opened
				if (!$isRep && !current_user_can('administrator'))
				{
					//get ticket tags ($tag=>$time array) and add opened tag if not already present
					$tags = self::tagGet($ticket_id, 'conversation');
					if (!array_key_exists('opened', $tags)) 
					{
						self::tagSet('opened', $ticket_id, 'conversation');
					}

					//remove new reply tag
					if ( array_key_exists('new', $tags) ) self::tagRemove('new', $ticket_id, 'conversation'); //remove new tag

					//also tag contact for opening a conversation page
					$tags = self::tagGet($contact_id, 'contact');
					if (!array_key_exists('opened', $tags)) 
					{
						self::tagSet('opened', $contact_id, 'contact');
					}

				}

				if ( \VWS_Conversation_Attention::eligible( $contact, $ticket, $options ) ) {
					$result['attention'] = \VWS_Conversation_Attention::summary( $ticket_id, $contact_id );
					$result['attentionEndpoint'] = rest_url( 'video-live-support/v1/conversation-attention' );
				}
				$delivery = apply_filters( 'vws_crm_reply_delivery_v1', array(), (int) $ticket_id, $contact, $isRep || current_user_can( 'manage_options' ) || ! empty( $contacts[ $contact_id ]['rep'] ), $contacts );
				if ( $delivery ) {
					$result['replyDelivery'] = $delivery;
				}

				$receipt_visibility = \VWS_Read_Receipts::visibility( $options['readReceiptVisibility'] ?? '' );
				$receipt_staff = $isRep || ! empty( $contacts[ $contact_id ]['rep'] ) || current_user_can( 'manage_options' );
				$can_view_receipts = \VWS_Read_Receipts::ready() && 'none' !== $receipt_visibility
					&& ! empty( $contact->confirmed ) && ( $receipt_staff || 'all' === $receipt_visibility )
					&& self::contactAccessAllowed( $contact, $options );
				$read_ids = $can_view_receipts ? \VWS_Read_Receipts::read_ids( $ticket_id ) : array();
				if ( \VWS_Read_Receipts::can_record( $contact, $ticket, $pin, $rep, $options ) ) {
					$result['readReceiptEndpoint'] = rest_url( 'video-live-support/v1/read-receipts' );
				}

				//ticket messages list
				$messages = [];

				$results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE tid=%d AND status=0 ORDER BY `created` ASC", $table_messages, $ticket_id ) );
				if ($results) foreach ($results as $r)
				{
					$msg = [];
					$msg['ID'] = intval($r->id);
					$msg['contactID'] = intval($r->cid);
					$msg['contactName'] = self::contactName( $msg['contactID'], $contacts);
					$msg['time'] = intval($r->created);
					$msg['text'] = html_entity_decode($r->content);

					$meta = unserialize( $r->meta, array( 'allowed_classes' => false ) );
					if (!is_array($meta)) $meta = [];

					if ($options['multilanguage'])
					{
					if ($meta['flag'] ?? false) $msg['flag'] = $meta['flag'];
					if ($meta['language'] ?? false) $msg['language'] = $meta['language'];
					}

					if ($meta['video'] ?? false) $msg['video'] = $meta['video'];
					if ($meta['audio'] ?? false) $msg['audio'] = $meta['audio'];
					if ($meta['picture'] ?? false) $msg['picture'] = $meta['picture'];
					if ( ! empty( $meta['files'] ) && is_array( $meta['files'] ) ) {
						$msg['files'] = array();
						foreach ( $meta['files'] as $file_index => $file_meta ) {
							if ( ! is_array( $file_meta ) ) continue;
							if ( ! empty( $file_meta['_private_key'] ) ) {
								$msg['files'][] = array( 'private_index' => (int) $file_index, 'file_name' => sanitize_file_name( $file_meta['file_name'] ?? '' ), 'file_size' => sanitize_text_field( $file_meta['file_size'] ?? '' ), 'kind' => sanitize_key( $file_meta['kind'] ?? 'file' ) );
							} else {
								$msg['files'][] = $file_meta;
							}
						}
					}
					if ( ! empty( $meta['_private_recording']['_private_key'] ) ) {
						$msg['privateRecording'] = array( 'private_index' => -1, 'file_name' => sanitize_file_name( $meta['_private_recording']['file_name'] ?? '' ), 'kind' => sanitize_key( $meta['_private_recording']['kind'] ?? '' ) );
					}
					if ( ! empty( $meta['_attachment_removed'] ) ) $msg['attachmentRemoved'] = true;
					if ( ! empty( $msg['privateRecording'] ) || ! empty( $msg['files'] ) ) {
						$msg['attachmentEndpoint'] = rest_url( 'video-live-support/v1/attachment' );
					}

					if ($meta['mentionUser'] ?? false) $msg['mentionUser'] = $meta['mentionUser'];
					if ($meta['mentionMessage'] ?? false) 
					{
						// A mention may only preview a message in this conversation.
						$mentionMessage = $wpdb->get_row( $wpdb->prepare( "SELECT id,content FROM `$table_messages` WHERE id=%d AND tid=%d AND status=0 LIMIT 1", $meta['mentionMessage'], $ticket_id ) );
						if ( $mentionMessage ) {
							$msg['mentionMessage'] = (int) $mentionMessage->id;
							$msg['mentionMessageText'] = substr( $mentionMessage->content, 0, 50 );
						}
					}
					
					$msg['info'] = self::messageInfo( $contact, $r, $msg, $options );

					if ( $can_view_receipts && ( $msg['contactID'] === $contact_id || ( $receipt_staff && ! empty( $contacts[ $msg['contactID'] ]['rep'] ) ) ) ) {
						$msg['readReceipt'] = isset( $read_ids[ $msg['ID'] ] ) ? 'read' : 'sent';
					}
					$messages[] = $msg;

				}

				//canned messages
				if ($canMessage || !$cansLoaded)
				{
					//load cans
					$cans = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE cid=%d ORDER BY id DESC", $table_cans, $contact_id ) );
					$canMessages = [];
					$canMessages[] = [ 'key' => 'Nevermind',  'text' => 'Nevermind', 'value' => '' ];

					foreach ($cans as $can)
					{
						$canMessages[] = [ 'key' => $can->title,  'text' => $can->title, 'value' => $can->message ];
					}

					//add to $result 
					//$result = [ ...$result,  'cans' => $canMessages, 'canComplete' => true  ];
					$result = array_merge($result, ['cans' => $canMessages, 'canComplete' => true ] );
				}

				// Drafts are private working copies. Never include them in the shared
				// message list; return only the authenticated participant's own drafts
				// so the composer can restore one for review and manual sending.
				$autosaveDraftLimit = intval( $options['autosaveDrafts'] ?? 3 );
				$draftRows = $wpdb->get_results( $wpdb->prepare(
					"SELECT content, created FROM `$table_messages` WHERE tid=%d AND cid=%d AND status=-1 ORDER BY created DESC LIMIT %d",
					$ticket_id, intval( $contact->id ), $autosaveDraftLimit
				) );
				if ( ! empty( $draftRows ) ) {
					$drafts = [];
					foreach ( $draftRows as $row ) {
						$drafts[] = [ 'message' => html_entity_decode( $row->content ), 'created' => intval( $row->created ) ];
					}
					$result['drafts'] = $drafts;
				}

				//ticket access info
				$accessContact = ['id' => intval($contact->id), 'name' => $contact->name, 'contact' => $contact->contact, 'type' => $contact->type ];

				if ($rep) $accessURL = add_query_arg( [ 'ticket' => $ticket_id, 'contact' => $contact_id, 'rep' => $rep ], $options['appURL'] ) . '#vws';
				else $accessURL = add_query_arg( [ 'ticket' => $ticket_id, 'contact' => $contact_id, 'code' => $pin ], $options['appURL'] ) . '#vws';

				$tmeta = array();
				if (isset($ticket) && $ticket->meta) $tmeta = unserialize( $ticket->meta, array( 'allowed_classes' => false ) );
				if (!is_array($tmeta)) $tmeta = [];
				$tmeta['access_time'] = time();

				$representative = self::isRepresentative($contact, $ticket);

				//valid ticket data
				//$result =[ ...$result,  'ticket_id' => intval($ticket_id), 'ticket_status' => self::statusLabel($ticket->status), 'contact_id' => intval($contact_id), 'pin' => $pin, 'representative' => $representative, 'contact' => $accessContact, 'url' => $accessURL, 'departmentMeta'=> $departmentMeta, 'meta' => $tmeta, 'contacts' => $contacts, 'cansLoaded' => $cansLoaded,  'messages' => $messages ] ;
				$result = array_merge($result, [ 'ticket_id' => intval($ticket_id), 'ticket_status' => self::statusLabel($ticket->status), 'contact_id' => intval($contact_id), 'pin' => $pin, 'representative' => $representative, 'contact' => $accessContact, 'url' => $accessURL, 'departmentMeta'=> $departmentMeta, 'departmentOptions' => $departmentOptions, 'meta' => $tmeta, 'contacts' => $contacts, 'cansLoaded' => $cansLoaded,  'messages' => $messages ] );


				if (isset($balance)) $result['balance'] = $balance; //update balance if defined

				//ticket tags
				$result['tags'] = self::tagGet($ticket_id, 'conversation');


				// Never return raw SQL, metadata or private diagnostics to the app.

				if ($info) $result['info'] = $info;


			}//end if ticket

		}else $result = [ 'error' => true, 'info' => 'Error: Ticket access parameters missing!' ];

		if (!$result) $result = [ 'error' => true, 'info' => $info . ' Error:'  ];

		echo json_encode( $result );
		die();
	}

	function rest_contact_confirm(\WP_REST_Request $request)
	{
		$params = $request->get_params();

		$contact_id = intval( $params['contact_id'] ?? 0 );
		$pin = trim( sanitize_text_field( $params['confirm'] ?? '' ) );
		$ticket = intval( $params['ticket'] ?? 0 );
		$resend = ! empty( $params['resend'] );

		//resend confirmation email: only contact_id is known (user has not received the code, yet)
		if ($contact_id && $resend)
		{
			$options = self::getOptions();
			$ip = self::get_ip_address();

			//cooldown to prevent abuse from IP
			if (!self::timeTo('confirm_resend' . str_replace('.','_', $ip), 60, $options))
			{
				$result = [ 'confirmed' => false, 'found' => true, 'info' => __('Cooldown: Please wait a bit before requesting another confirmation email.', 'live-support-tickets') ];
				echo json_encode( $result );
				die();
			}

			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';

			$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE id = %d LIMIT 1", $contact_id ) );

			if (!$contact) $result = [ 'confirmed' => false, 'found' => false, 'info' => __('Contact is not available. Retry using the link from email notification or try registering with a different email provider!', 'live-support-tickets') ];
			elseif ($contact->confirmed) $result = [ 'confirmed' => true, 'found' => true, 'info' => __('This contact was already confirmed.', 'live-support-tickets') ];
			else
			{
				$args = [ 'contact' => $contact->id, 'confirm' => $contact->pin ];
				$url = add_query_arg( $args, $options['appURL'] ) . '#vws';

				$subject = $options['notifyConfirmSubject'];
				$messageNotify = $options['notifyConfirmMessage'] . " \n" . $url;
				$replace = [ '{code}' => $contact->pin ];
				$subject = strtr( $subject, $replace );
				$messageNotify = strtr( $messageNotify, $replace );
				$confirmHtml = self::notificationHtmlContent( 'notifyConfirmMessage', $options, array( '{code}' => $contact->pin, '{url}' => $url ), $url );

				$notifyError = self::notifyContact( $contact->id, $subject, $messageNotify, $options, false, 0, $confirmHtml, 'confirm' );

				if ($notifyError) $result = [ 'confirmed' => false, 'found' => true, 'info' => $notifyError ];
				else $result = [ 'confirmed' => false, 'found' => true, 'resent' => true, 'info' => __('Confirmation email resent. Please check your Inbox (and Spam/Updates folders).', 'live-support-tickets') ];
			}

			echo json_encode( $result );
			die();
		}

		if ($contact_id && $pin)
		{
			$options = self::getOptions();

			$ip = self::get_ip_address();

			//cooldown to prevent abuse from IP
			if (!self::timeTo('confirm' . str_replace('.','_', $ip), 10, $options))
			{
				$result = [ 'error' => true, 'confirmed' => false, 'found' => true, 'info' => 'Cooldown: Please wait a few seconds before trying confirmation again.' ];
				echo json_encode( $result );
				die();
			}

			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
			$table_tickets = $wpdb->prefix . 'vws_tickets';

			$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND pin = %s LIMIT 1", $table_contacts, $contact_id, $pin ) );

			if ($contact)
			{	//found: set confirmed & return

				 $registerInfo = '';
				 $mForms = [];

				if ( !$contact->confirmed )
				{
					$meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
					if (!is_array($meta)) $meta = [];
					$meta['confirmed_ip'] = self::get_ip_address();
					$meta['confirmed_location']	= self::ip2location($meta['confirmed_ip']);

					if (array_key_exists('forms', $meta)) $mForms = $meta['forms'];
					else $mForms = [];

					$metaS = maybe_serialize($meta);

				$wpdb->query( $wpdb->prepare( "UPDATE %i SET confirmed = %d, meta = %s WHERE id = %d AND pin = %s LIMIT 1", $table_contacts, time(), $metaS, $contact_id, $pin ) );
			
				//form actions on confirm, for all forms
				$formOutput = '';
				foreach ($mForms as $formName => $time) $formOutput .= self::formActions($formName, $contact_id, $options);
				$registerInfo .= $formOutput;

				 if ( $options['registerUser'] && 'email' === $contact->type && is_email( $contact->contact ) )
				 {
					 $username = sanitize_user( $contact->name );
					 $random_password = wp_generate_password( 10, false );
					 $user_id = wp_create_user( $username, $random_password, $contact->contact );

					 if ($user_id)
					 {
						 update_user_meta( $user_id, 'videowhisper_ip_register', self::get_ip_address() ); // registration ip
						 update_user_meta( $user_id, 'created_by', 'live-support-tickets/contact_confirm' ); // for troubleshooting registration origin

						 if ( empty( $options['disablePasswordRecoveryNotifications'] ) ) {
						 	wp_new_user_notification($user_id, null, 'user');
						 }
						 $creds = array(
							 'user_login'    => $username,
							 'user_password' => $random_password,
							 'remember'      => true
						 );
						 $user = wp_signon( $creds, is_ssl() ); //causes incorrect nonce?
						 wp_set_current_user($user_id);

						 $registerInfo = ' An user account was created. Check your email for login details.';
					 } else 
					 {
						$registerInfo = ' Failed creating new user: ' . ( $user_id->get_error_message() ?? 'Error' );
						self::log('rest_contact_confirm' . ' Failed creating new user: ' . ( $user_id->get_error_message() ?? 'Error' ), 1, $options );
					 }
				 }

				 //
				}

				\VWS_Conversation_Status::for_contact( (int) $contact_id );

				$session = ['login' => 1, 'nonce' => wp_create_nonce( 'wp_rest' ) ]; //update nonce

				$result =[ 'confirmed' => true, 'contact' => ['id' => intval($contact->id), 'name' => $contact->name, 'contact' => $contact->contact , 'type' => $contact->type, 'confirmed' => true ], 'info' => 'Contact was confirmed.' . $registerInfo, 'session' => $session ];

				if ($ticket) 
				{
					//check if contact is in ticket
					$ticketContact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE tid = %d AND cid = %d LIMIT 1", $table_ticket_contacts, $ticket, $contact_id ) );
					
					//if found and ticket status is 5 set to 0
					if ($ticketContact)
					{
						// Statuses were reconciled for all eligible conversations above.

						$result['ticket'] = $ticket;
						$result['pin'] = $ticketContact->pin;
					}

				}

				if (count($mForms)) {
					$result['forms'] = $mForms;

					foreach ($mForms as $formName => $time) {
						if ( array_key_exists( $formName, $options['forms'] ) )
						{
						$form = $options['forms'][ $formName ];
						if ($form['gtag']) $result['gtag'][$formName] = stripslashes($form['gtag']);
						}
					}
				}


				// Confirmation responses must not expose the SQL containing access codes.
				
				if ($contact->confirmed) $result[ 'info' ] =  __('This contact was already confirmed.', 'live-support-tickets');

			} 
			else
			{
				$debug = 'Contact confirmation rejected.';

				//check if contact exists
				$contactE = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d LIMIT 1", $table_contacts, $contact_id ) );

				//special results if contact exists or not
				if ($contactE) $result = [ 'confirmed' => false, 'found' => true, 'info' => 'Contact could not be confirmed because confirmation code is incorrect. Review and fill code or try using the link from email notification!' ];
				else $result = [ 'confirmed' => false, 'found' => false, 'info' => 'Contact is not available. Retry using the link from email notification or try registering with a different email provider!' ];

				self::log('rest_contact_confirm ' . $debug, 1, $options);
			}
		} else	$result = [ 'confirmed' => false, 'info' => 'Confirmation parameters missing!' ];

		echo json_encode( $result );
		die();
	}

	static function invalidContactName($name, $options = null)
	{
		if ( ! $options ) {
			$options = self::getOptions();
		}

		$restricted_words = self::restrictedContactNameWords( $options );
		$forbiddenText = array_unique( array_merge( array('admin', 'administrator'), $restricted_words ) );

		$forbiddenNames = array_unique( array_merge( $restricted_words, array('admin', 'administrator', 'root', 'webmaster', 'hostmaster', 'postmaster', 'info', 'support', 'contact', 'help', 'service', 'sales', 'billing', 'abuse', 'noc', 'security', 'web', 'www', 'ftp', 'mail', 'smtp', 'pop', 'imap', 'admincp', 'cpanel', 'whm', 'webmail', 'ssl', 'dns', 'api', 'dev', 'demo', 'test', 'stage', 'staging', 'local', 'localhost', 'example', 'invalid', 'unknown', 'anonymous', 'guest', 'user', 'customer', 'client', 'member', 'subscriber', 'register', 'login', 'logout', 'password', 'forgot', 'reset', 'change', 'profile', 'account', 'edit', 'update', 'delete', 'remove', 'block', 'ban', 'spam', 'abuse', 'violation', 'fraud', 'scam', 'phish', 'malware', 'virus', 'trojan', 'worm', 'spyware', 'adware', 'ransomware', 'hacker', 'cracker', 'attacker', 'intruder', 'exploit', 'vulnerability', 'security', 'secure', 'safe', 'danger', 'warning', 'alert', 'emergency', 'urgent', 'important', 'critical', 'fatal', 'error', 'problem', 'issue', 'bug', 'defect', 'fault', 'failure', 'down', 'offline', 'unavailable', 'maintenance', 'upgrade', 'update', 'new', 'fresh', 'latest', 'current', 'modern', 'future', 'next', 'upcoming', 'coming', 'soon', 'later', 'tomorrow', 'today', 'now', 'immediate', 'urgent', 'quick', 'fast', 'speedy', 'rapid', 'swift', 'express', 'instant', 'sudden', 'abrupt', 'unexpected', 'surprise', 'shock', 'jolt') ) );

		$name = trim( (string) $name );
		$lower_name = strtolower( $name );

		if ( in_array( $lower_name, $forbiddenNames, true ) ) return 'Invalid Name - Forbidden name: ' . $name;

		foreach ( $forbiddenText as $text ) {
			if ( $text !== '' && strpos( $lower_name, $text ) !== false ) {
				return 'Invalid Name - Forbidden text: ' . $text;
			}
		}

		if ( !validate_username( $name )) return 'Invalid Name: Invalid WP username.';

		//check if already in use for a WP user, either as login or display name or nickname
		$user = get_user_by( 'login', $name);
		if ($user) return 'Username is already in use: ' . $name;
		$user = get_user_by( 'slug', $name);
		if ($user) return 'Username is already in use as slug: ' . $name;
		$user = get_user_by( 'nicename', $name);
		if ($user) return 'Username is already in use as nickname: ' . $name;

		return false;
	}

	static function recaptchaEnabled( $options ) {
		return ! empty( $options['recaptchaEnabled'] );
	}

	static function recaptchaMinimumScore() {
		return 0.3;
	}

	static function recaptchaClientConfig( $options ) {
		if ( ! self::recaptchaEnabled( $options ) ) {
			return false;
		}

		$site_key = sanitize_text_field( $options['recaptchaSite'] ?? '' );
		if ( ! $site_key ) {
			return false;
		}

		return array(
			'enabled' => true,
			'siteKey' => $site_key,
			'action'  => 'contact_new',
		);
	}

	static function verifyRecaptchaV3( $token, $expected_action, $options ) {
		if ( ! self::recaptchaEnabled( $options ) ) {
			return array(
				'success' => true,
				'skipped' => true,
				'score'   => null,
				'action'  => '',
			);
		}

		$site_key   = sanitize_text_field( $options['recaptchaSite'] ?? '' );
		$secret_key = sanitize_text_field( $options['recaptchaSecret'] ?? '' );
		$token      = sanitize_text_field( (string) $token );
		$min_score  = self::recaptchaMinimumScore();

		if ( ! $site_key || ! $secret_key ) {
			return new \WP_Error( 'recaptcha_config_missing', __( 'Google reCAPTCHA is enabled but not fully configured.', 'live-support-tickets' ) );
		}

		if ( ! $token ) {
			return new \WP_Error( 'recaptcha_token_missing', __( 'Google reCAPTCHA token is missing. Please retry with JavaScript enabled.', 'live-support-tickets' ) );
		}

		$response = wp_remote_post(
			'https://www.google.com/recaptcha/api/siteverify',
			array(
				'timeout' => 10,
				'body'    => array(
					'secret'   => $secret_key,
					'response' => $token,
					'remoteip' => self::get_ip_address(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'recaptcha_request_failed', __( 'Google reCAPTCHA verification request failed. Please retry.', 'live-support-tickets' ) );
		}

		$body   = wp_remote_retrieve_body( $response );
		$result = json_decode( $body, true );

		if ( ! is_array( $result ) ) {
			return new \WP_Error( 'recaptcha_invalid_response', __( 'Google reCAPTCHA verification returned an invalid response.', 'live-support-tickets' ) );
		}

		$success = ! empty( $result['success'] );
		$action  = sanitize_text_field( $result['action'] ?? '' );
		$score   = isset( $result['score'] ) ? floatval( $result['score'] ) : 0.0;

		if ( ! $success ) {
			return new \WP_Error( 'recaptcha_failed', __( 'Google reCAPTCHA verification failed. Please retry.', 'live-support-tickets' ) );
		}

		if ( $expected_action && $action !== $expected_action ) {
			return new \WP_Error( 'recaptcha_action_mismatch', __( 'Google reCAPTCHA action mismatch. Please retry.', 'live-support-tickets' ) );
		}

		if ( $score < $min_score ) {
			return new \WP_Error(
				'recaptcha_low_score',
				sprintf(
					/* translators: %s: score value returned by Google reCAPTCHA */
					__( 'Google reCAPTCHA v3 failed. Score: %s. Privacy shields or script blocking may prevent verification. Please retry with Google scripts allowed for this site.', 'live-support-tickets' ),
					number_format_i18n( $score, 2 )
				)
			);
		}

		return array(
			'success'     => true,
			'skipped'     => false,
			'score'       => $score,
			'action'      => $action,
			'error_codes' => $result['error-codes'] ?? array(),
		);
	}

	function rest_contact_new(\WP_REST_Request $request)
		{
			$params = $request->get_params();

			$name = sanitize_text_field( $params['name'] ?? '' );
			$email = sanitize_email( $params['email'] ?? '' );
			$lead_token = sanitize_text_field( $params['lead_token'] ?? '' );
			$type = 'email';

			//niche: new ticket target
			$content_id = intval( $params['content_id'] ?? 0 );
			$creator_id = intval( $params['creator_id'] ?? 0 );
			$site_id = intval( $params['site_id'] ?? 0);

			//target
			$form = sanitize_text_field( $params['form'] ?? '');
			$department = sanitize_text_field( $params['department'] ?? '');

			//form fields
			$fields = self::arrayValue( $params, 'fields', null );

			//message
			$department_id = sanitize_text_field( $params['department_id'] ?? 0 );
			$message = sanitize_textarea_field( $params['message'] ?? '' );
			$recaptcha_token = sanitize_text_field( $params['recaptcha_token'] ?? '' );

			$options             = self::getOptions();
			$language_resolution = self::languageResolve( $params['language'] ?? '', $options );
			$language            = $language_resolution['language'];
			$flag                = $language_resolution['flag'];

			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$table_tickets = $wpdb->prefix . 'vws_tickets';
			$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
			$table_messages = $wpdb->prefix . 'vws_messages';

			if ($name && $email)
			{
			$recaptcha = self::verifyRecaptchaV3( $recaptcha_token, 'contact_new', $options );
			if ( is_wp_error( $recaptcha ) ) {
				self::errorExit( $recaptcha->get_error_message() );
			}
			
			$invalid = self::invalidContactName($name, $options);
			if ( $invalid ) self::errorExit( $invalid );

			if ($type == 'email')  //check if email belongs to existing user
			{
			
			//if invalid email return error
			if (!is_email($email)) self::errorExit('Invalid email address.');

			$emailRestriction = self::validateEmailRestrictions( $email, $options );
			if ( $emailRestriction ) self::errorExit( $emailRestriction );

			$user = get_user_by( 'email', $email);
			if ($user) 
			{
				//check if user has contact and send a notification
				$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE contact = %s AND type = %s LIMIT 1", $table_contacts, $email, 'email' ) );
				if ($contact)
				{
				//notify existing contact
				$args = [ 'contact' => $contact->id, 'confirm' => $contact->pin ];

				if ($form) $args['form'] = urlencode( $form );
				if ($department) $args['department'] = urlencode( $department );

				$url = add_query_arg( $args , $options['appURL'] ) . '#vws';
		 
				$subject = $options['notifyConfirmSubject'];
				$messageNotify = $options['notifyConfirmMessage'] . " \n" . $url;
				$replace = [ '{code}' => $args['confirm'] ];
				$subject = strtr($subject, $replace);
				$messageNotify = strtr($messageNotify, $replace);
				$confirmHtml = self::notificationHtmlContent( 'notifyConfirmMessage', $options, array( '{code}' => $args['confirm'], '{url}' => $url ), $url );

				$notifyError = self::notifyContact($contact->id, $subject, $messageNotify, $options, false, 0, $confirmHtml, 'confirm');

				self::errorExit($email . ': This email is already registered. Login or check your email for access link and use it to proceed. Check Spam folder if not found. Register with a different email if your current mail server does not receive notification for any reason.' . ( $notifyError ? ' Notify Error: ' . $notifyError : ' Notification email was re-sent.') );
				}
				else self::errorExit( $email . ': Email address belongs to registered user without contact details. Please login to contact or try with a different email.');
			}

			}

			//check if contact exists 
			$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE contact = %s AND type = %s LIMIT 1", $table_contacts, $email, $type ) );

			$args = [];

			if ($contact)
			{
				//notify existing contact
				$args = [ 'contact' => $contact->id, 'confirm' => $contact->pin ];

				if ($form) $args['form'] = urlencode( $form );
				if ($department) $args['department'] = urlencode( $department );

				$url = add_query_arg( $args , $options['appURL'] ) . '#vws';


				$subject = $options['notifyConfirmSubject'];
				$messageNotify = $options['notifyConfirmMessage'] . " \n" . $url;
				$replace = [ '{code}' => $args['confirm'] ];
				$subject = strtr($subject, $replace);
				$messageNotify = strtr($messageNotify, $replace);
				$confirmHtml = self::notificationHtmlContent( 'notifyConfirmMessage', $options, array( '{code}' => $args['confirm'], '{url}' => $url ), $url );

				$notifyError = self::notifyContact($contact->id, $subject, $messageNotify, $options, false, 0, $confirmHtml, 'confirm');

				self::errorExit('This email is already registered. Check your email for access link and use it to proceed. Check Spam folder if not found. Register with a different email if your current mail server does not receive notification for any reason.' . ( $notifyError ? ' Notify Error: ' . $notifyError : ' Notification email was re-sent.') );

				self::log('rest_contact_new: already registered ' . $contact->id . ' ' . $contact->name . ' ' . $contact->contact, 2, $options);
			}


			$meta = [];
			$meta['created_ip'] = self::get_ip_address();
			$meta['created_location'] = self::ip2location($meta['created_ip']);
			$meta['created_by'] = 'rest_contact_new';
			$visitor_acquisition = self::visitorAcquisition( $options );
			if ( $visitor_acquisition ) {
				$meta['visitor_acquisition'] = $visitor_acquisition;
			}
			if ( empty( $recaptcha['skipped'] ) ) {
				$meta['recaptcha_score'] = floatval( $recaptcha['score'] ?? 0 );
				$meta['recaptcha_action'] = sanitize_text_field( $recaptcha['action'] ?? 'contact_new' );
				$meta['recaptcha_time'] = time();
			}

			if ($department) $meta['created_department'] = $department;

			if ($department_id)
			{
				$meta['created_depId'] = $department_id;
				$departmentA = self::departments(0, 0, 0, $options, $department_id);
				$meta['created_depName'] = $departmentA['text'];
			}

			//fields
			if ( is_array($fields) )
			{
				$mFields = [];
				foreach ($fields as $key => $value)
				{
					$sanitized_key = sanitize_text_field( $key );
					$mFields[ $sanitized_key ] = self::prepareFieldValueForStorage( $sanitized_key, $value, $options );
				}
				$meta['fields'] = $mFields;
			}

			if ($form) $meta['forms'] = [ $form => time() ];

			$metaS = maybe_serialize($meta);

			$uid = get_current_user_id();
			$pin = self::pinGenerate();

			$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `uid`, `name`, `contact`, `type`, `pin`, `created`, `meta` ) VALUES ( %d, %s, %s, %s, %s, %d, %s )", $table_contacts, $uid, $name, $email, $type, $pin, time(), $metaS ) );
			$contact_id = $wpdb->insert_id;
			if ( $contact_id && $lead_token ) self::lead_form_mark_contact( $lead_token, $contact_id );
			$error = __( 'The contact could not be saved. Please try again later.', 'live-support-tickets' );
			}
			else
			{
				$contact_id = 0;
				$error = 'Invalid name and/or email.';
			}

			if ($contact_id)
			{

				$args = [ 'contact' => $contact_id, 'confirm' => $pin];
				if ($content_id) $args['content'] = $content_id;
				if ($creator_id) $args['creator'] = $creator_id;
				if ($site_id) $args['site'] = $site_id;

				if ($form) $args['form'] = urlencode( $form );
				if ($department) $args['department'] = urlencode( $department );
				
				$result = ['created' => true, 'info' =>  __('Please check your Inbox for confirmation email with link to proceed further. Check Spam folder if not found. Register with a different email if your current mail server does not receive notification for any reason.', 'live-support-tickets') , 'contact' => intval($contact_id)];


				if (is_array($fields)) //form update if includes fields
				{
					$ztime = time();
					$wpdb->query( $wpdb->prepare( "UPDATE %i SET lform=%d WHERE id = %d LIMIT 1", $table_contacts, $ztime, $contact_id ) );
				}
				
			}
			else 
			{
				$result = ['created' => false, 'info' => $error ];
				self::log('rest_contact_new: ' . $error, 2, $options);
			}

			if ($options['registerConversation']) 
			if ( $message && ( $department_id || ! empty( $options['departmentDefaultGeneral'] ) ) )
			{

				//create a new ticket/conversation 
				$meta = [];
				$meta['created_contact'] = $contact_id;
				$meta['created_ip'] = self::get_ip_address();
				$meta['created_location'] = self::ip2location($meta['created_ip']);
				$meta['created_time'] = time();
				$meta['created_by'] = 'rest_contact_new/registerConversation';
				$visitor_acquisition = self::visitorAcquisition( $options );
				if ( $visitor_acquisition ) {
					$meta['visitor_acquisition'] = $visitor_acquisition;
				}

				$department = \VWS_Support_Departments::pick( $options, self::departments( 0, 0, 0, $options ), (int) $department_id );
				$department_id = (int) $department['value'];
				$type = $department['type'];

				//also include fields in conversation meta
				if ( is_array($fields) )
				{
					$mFields = [];
					foreach ($fields as $key => $value)
					{
						$sanitized_key = sanitize_text_field( $key );
						$mFields[ $sanitized_key ] = self::prepareFieldValueForStorage( $sanitized_key, $value, $options );
					}
					$meta['fields'] = $mFields;
				}

				$metaS = maybe_serialize($meta);

				//type: 0 open 1 answered 2 closed 3 public 4 locked 5 pending
				$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `department`, `created`, `meta`, `status`, `type`, `site`, `content`, `creator`) VALUES ( %d, %d, %s, %d, %d, %d, %d, %d )", $table_tickets, $department_id, time(), $metaS, 5, $type, $site_id, $content_id, $creator_id ) );
				$ticket_id = $wpdb->insert_id;

				if (!$ticket_id) {
				self::log( 'rest_contact_new: database write failed.', 1, $options );
				return;
				}
				else
				{
					
					$args['ticket'] = $ticket_id;
					$result = array_merge( $result, ['ticket' => $ticket_id ] );
				}

				//add target contact to ticket and generate access pin
				$pin = self::pinGenerate();
				$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `tid`, `cid`, `pin`, `rep` ) VALUES ( %d, %d, %s, %d )", $table_ticket_contacts, $ticket_id, $contact_id, $pin, 0 ) );
				$ticket_contact_id = $wpdb->insert_id;

				if (!$ticket_contact_id) {
					self::log( 'rest_contact_new: database write failed.', 1, $options );
				}
				else $args['code'] = $pin;
				// code only in email (not confirmed, yet)

				//add message
				$meta = [];
				if ($options['multilanguage'])
				{
				$meta['language'] = $language;
				$meta['flag'] = $flag;
				}
				$metaS = maybe_serialize($meta);
				$ztime = time();

				$wpdb->query( $wpdb->prepare( "INSERT INTO %i ( `tid`, `cid`, `content`,  `meta`, `created` ) VALUES ( %d, %d, %s, %s, %d )", $table_messages, $ticket_id, $contact_id, $message, $metaS, $ztime ) );

				self::log('rest_contact_new & new conversation: ' . "contact=$contact_id name=$name department=$department_id ticket=$ticket_id", 4, $options);

			} else self::log( 'rest_contact_new: no conversation message for contact #' . intval( $contact_id ), 4, $options );
			

			//notify at end
			if ($contact_id)
			{
						$url = add_query_arg( $args , $options['appURL'] ) . '#vws';

						$subject = $options['notifyConfirmSubject'];
						$messageNotify = $options['notifyConfirmMessage'] . " \n" . $url;
						$replace = [ '{code}' =>  $args['confirm'] ];
						$subject = strtr($subject, $replace);
						$messageNotify = strtr($messageNotify, $replace);
						$confirmHtml = self::notificationHtmlContent( 'notifyConfirmMessage', $options, array( '{code}' => $args['confirm'], '{url}' => $url ), $url );

						self::notifyContact($contact_id, $subject, $messageNotify, $options, true, 0, $confirmHtml, 'register');
			}

			echo json_encode( $result );
			die();
		}


//trait
}
