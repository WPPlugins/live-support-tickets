<?php
/**
 * Durable lifecycle authority in the configured external accounts database.
 *
 * @package LiveSupportTickets
 */

defined( 'ABSPATH' ) || exit;

/** Every operation uses one explicit connection; schema setup never activates enforcement. */
class VWS_Lifecycle_Store {
	const TABLES = array(
		'config'     => 'vws_lifecycle_config',
		'records'    => 'vws_lifecycle_records',
		'domains'    => 'vws_lifecycle_domains',
		'operations' => 'vws_lifecycle_operations',
		'outbox'     => 'vws_lifecycle_outbox',
		'budgets'    => 'vws_lifecycle_budgets',
		'sites'      => 'vws_lifecycle_sites',
		'controls'   => 'vws_lifecycle_controls',
	);
	private mysqli $db;
	private bool $transaction = false;

	public function __construct( mysqli $db ) {
		$this->db = $db;
	}

	/** Open only the administrator-configured account database; no request destination. */
	public static function connect() {
		$options = VWliveSupport::getOptions();
		try {
			if ( empty( $options['accounts_host'] ) || empty( $options['accounts_db'] ) ) {
				throw new RuntimeException( 'No account database.' );
			}
			// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_init -- Administrator-configured external accounts database; all values use prepared statements.
			$db = mysqli_init();
			$db->options( MYSQLI_OPT_CONNECT_TIMEOUT, 5 );
			$db->options( MYSQLI_OPT_READ_TIMEOUT, 10 );
			$db->real_connect( $options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], (int) ( $options['accounts_port'] ?? 3306 ) );
			if ( $db->connect_errno || ! $db->set_charset( 'utf8mb4' ) ) {
				throw new RuntimeException( 'Account database unavailable.' );
			}
			return new self( $db );
		} catch ( Throwable $e ) {
			throw new VWS_Lifecycle_Error( __( 'The account database is unavailable. No lifecycle changes were made.', 'live-support-tickets' ), 'lifecycle_database', 503 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
	}

	public function close() {
		$this->db->close();
	}

	/** Fixed identifiers only; callers cannot select arbitrary tables. */
	public static function table( $kind ) {
		if ( ! isset( self::TABLES[ $kind ] ) ) {
			throw new LogicException( 'Unknown lifecycle table.' );
		}
		return self::TABLES[ $kind ];
	}

	/** Prepared values, bounded caller queries; raw driver diagnostics are discarded. */
	public function query( string $sql, string $types = '', array $values = array() ) {
		$stmt = null;
		try {
			$stmt = $this->db->prepare( $sql );
			if ( ! $stmt || ( $types && ! $stmt->bind_param( $types, ...$values ) ) || ! $stmt->execute() ) {
				throw new RuntimeException( 'Account query failed.' );
			}
			$result = $stmt->get_result();
			$rows   = $result instanceof mysqli_result ? $result->fetch_all( MYSQLI_ASSOC ) : array();
			return array(
				'rows'      => $rows,
				'affected'  => (int) $stmt->affected_rows,
				'insert_id' => (int) $stmt->insert_id,
			);
		} catch ( Throwable $e ) {
			$number   = (int) ( $stmt ? $stmt->errno : $this->db->errno );
			$conflict = in_array( $number, array( 1062, 1205, 1213 ), true ) || in_array( (int) $e->getCode(), array( 1062, 1205, 1213 ), true );
			throw new VWS_Lifecycle_Error( $conflict ? __( 'This account or domain changed. Reload and retry.', 'live-support-tickets' ) : __( 'The lifecycle database operation could not be completed.', 'live-support-tickets' ), $conflict ? 'lifecycle_conflict' : 'lifecycle_database', $conflict ? 409 : 503 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		} finally {
			if ( $stmt ) {
				$stmt->close();
			}
		}
	}

	/** One external DB transaction; WordPress message/outbox convergence uses durable receipts. */
	public function transaction( callable $callback ) {
		if ( $this->transaction ) {
			throw new LogicException( 'Nested lifecycle transaction.' );
		}
		$this->transaction = true;
		try {
			if ( ! $this->db->begin_transaction() ) {
				throw new RuntimeException( 'Lifecycle transaction unavailable.' );
			}
			$result = $callback( $this );
			if ( ! $this->db->commit() ) {
				throw new RuntimeException( 'Lifecycle commit unavailable.' );
			}
			return $result;
		} catch ( Throwable $e ) {
			$this->db->rollback();
			if ( $e instanceof VWS_Lifecycle_Error ) {
				throw $e;
			}
			throw new VWS_Lifecycle_Error( __( 'The lifecycle operation was rolled back. Reload before retrying.', 'live-support-tickets' ), 'lifecycle_transaction', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		} finally {
			$this->transaction = false;
		}
	}

	/** Sorted contact/domain scopes prevent parallel quota or claim races. */
	public function locks( array $scopes, callable $callback ) {
		$scopes = array_values( array_unique( $scopes ) );
		sort( $scopes, SORT_STRING );
		$held = array();
		$db   = $this->query( 'SELECT DATABASE() AS name' )['rows'][0]['name'];
		try {
			foreach ( $scopes as $scope ) {
				if ( ! is_string( $scope ) || strlen( $scope ) > 512 ) {
					throw new LogicException( 'Invalid lifecycle lock scope.' );
				}
				$key = 'vws_lc_' . substr( hash( 'sha256', $db . '|' . $scope ), 0, 57 );
				$row = $this->query( 'SELECT GET_LOCK(?,2) AS acquired', 's', array( $key ) )['rows'][0];
				if ( '1' !== (string) $row['acquired'] ) {
					throw new VWS_Lifecycle_Error( __( 'This lifecycle operation is busy. Please retry.', 'live-support-tickets' ), 'lifecycle_busy', 409 );
				}
				$held[] = $key;
			}
			return $callback( $this );
		} finally {
			foreach ( array_reverse( $held ) as $key ) {
				$this->query( 'SELECT RELEASE_LOCK(?)', 's', array( $key ) );
			}
		}
	}

	/** Only an explicit native preparation step or isolated fixture calls schema setup. */
	public function prepare_schema() {
		$ddl = array(
			'CREATE TABLE IF NOT EXISTS vws_lifecycle_controls (account_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,contact_id BIGINT UNSIGNED NOT NULL,paused TINYINT NOT NULL DEFAULT 0,revision BIGINT UNSIGNED NOT NULL DEFAULT 1,updated BIGINT NOT NULL,KEY lifecycle_control_contact(contact_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			'CREATE TABLE IF NOT EXISTS vws_lifecycle_config (id TINYINT UNSIGNED NOT NULL PRIMARY KEY,version INT NOT NULL DEFAULT 1,enabled TINYINT NOT NULL DEFAULT 0,cutover BIGINT NOT NULL DEFAULT 0,settings LONGTEXT NOT NULL,revision BIGINT UNSIGNED NOT NULL DEFAULT 1,updated BIGINT NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			'CREATE TABLE IF NOT EXISTS vws_lifecycle_records (object_kind VARCHAR(16) NOT NULL,object_id BIGINT UNSIGNED NOT NULL,plan_id BIGINT UNSIGNED NOT NULL,contact_id BIGINT UNSIGNED NOT NULL,state VARCHAR(24) NOT NULL,pause_reason VARCHAR(32) NOT NULL DEFAULT "",starts_at BIGINT NOT NULL DEFAULT 0,expires_at BIGINT NOT NULL DEFAULT 0,renewed_at BIGINT NOT NULL DEFAULT 0,renewals INT UNSIGNED NOT NULL DEFAULT 0,verified_at BIGINT NOT NULL DEFAULT 0,self_paused TINYINT NOT NULL DEFAULT 0,domain VARBINARY(253) NOT NULL DEFAULT "",policy LONGTEXT NOT NULL,details LONGTEXT NOT NULL,revision BIGINT UNSIGNED NOT NULL DEFAULT 1,created BIGINT NOT NULL,updated BIGINT NOT NULL,PRIMARY KEY(object_kind,object_id),KEY lifecycle_state(state,expires_at),KEY lifecycle_contact(contact_id),KEY lifecycle_plan(plan_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			'CREATE TABLE IF NOT EXISTS vws_lifecycle_domains (domain VARBINARY(253) NOT NULL PRIMARY KEY,account_id BIGINT UNSIGNED NOT NULL,contact_id BIGINT UNSIGNED NOT NULL,verified_at BIGINT NOT NULL,created BIGINT NOT NULL,evidence LONGTEXT NULL,KEY lifecycle_domain_account(account_id),KEY lifecycle_domain_contact(contact_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			'CREATE TABLE IF NOT EXISTS vws_lifecycle_operations (request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,operation VARCHAR(24) NOT NULL,object_kind VARCHAR(16) NOT NULL,object_id BIGINT UNSIGNED NOT NULL,contact_id BIGINT UNSIGNED NOT NULL,input_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,state VARCHAR(16) NOT NULL,result LONGTEXT NOT NULL,created BIGINT NOT NULL,updated BIGINT NOT NULL,KEY lifecycle_operation_object(object_kind,object_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			'CREATE TABLE IF NOT EXISTS vws_lifecycle_outbox (event_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,object_kind VARCHAR(16) NOT NULL,object_id BIGINT UNSIGNED NOT NULL,revision BIGINT UNSIGNED NOT NULL,contact_id BIGINT UNSIGNED NOT NULL,kind VARCHAR(24) NOT NULL,state VARCHAR(16) NOT NULL,deadline BIGINT NOT NULL DEFAULT 0,next_at BIGINT NOT NULL,attempts INT UNSIGNED NOT NULL DEFAULT 0,claimed_at BIGINT NOT NULL DEFAULT 0,sent_at BIGINT NOT NULL DEFAULT 0,payload LONGTEXT NOT NULL,created BIGINT NOT NULL,KEY lifecycle_outbox_state(state,next_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			'CREATE TABLE IF NOT EXISTS vws_lifecycle_budgets (kind VARCHAR(24) NOT NULL,day DATE NOT NULL,used INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(kind,day)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
			'CREATE TABLE IF NOT EXISTS vws_lifecycle_sites (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,domain VARBINARY(253) NOT NULL,contact_id BIGINT UNSIGNED NOT NULL,plugin VARCHAR(100) NOT NULL,site_url VARCHAR(2048) NOT NULL,consented_at BIGINT NOT NULL,verified_at BIGINT NOT NULL,meta LONGTEXT NOT NULL,UNIQUE KEY lifecycle_site(domain,plugin),KEY lifecycle_site_contact(contact_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
		);
		foreach ( $ddl as $sql ) {
			$this->query( $sql );
		}
		foreach ( array(
			'domain'         => 'VARCHAR(253) NOT NULL DEFAULT ""',
			'lastActivityAt' => 'BIGINT NOT NULL DEFAULT 0',
		) as $column => $type ) {
			$found = $this->query( "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='accounts' AND COLUMN_NAME=?", 's', array( $column ) )['rows'];
			if ( ! $found ) {
				// Fixed map only. A second native preparation may have added the column meanwhile.
				try {
					$this->query( 'ALTER TABLE accounts ADD COLUMN `' . $column . '` ' . $type );
				} catch ( VWS_Lifecycle_Error $e ) {
					if ( ! $this->query( "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='accounts' AND COLUMN_NAME=?", 's', array( $column ) )['rows'] ) {
						throw $e;
					}
				}
			}
		}
		$evidence_column = $this->query( "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vws_lifecycle_domains' AND COLUMN_NAME='evidence'" )['rows'];
		if ( ! $evidence_column ) {
			$this->query( 'ALTER TABLE vws_lifecycle_domains ADD COLUMN evidence LONGTEXT NULL' ); }
		$engine = $this->query( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', 's', array( 'accounts' ) )['rows'][0]['ENGINE'] ?? '';
		if ( 'InnoDB' !== $engine ) {
			throw new VWS_Lifecycle_Error( __( 'The accounts table requires a reviewed InnoDB migration before trial preparation. Existing data was retained.', 'live-support-tickets' ), 'lifecycle_engine', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		foreach ( array_values( self::TABLES ) as $table ) {
			$this->require_innodb( $table ); }
		$this->query( 'INSERT IGNORE INTO vws_lifecycle_config (id,version,enabled,cutover,settings,revision,updated) VALUES (1,1,0,0,?,1,UNIX_TIMESTAMP())', 's', array( '{}' ) );
	}

	/** Mutating legacy/optional tables must participate in the same durable transaction. */
	public function require_innodb( string $table ) {
		if ( ! in_array( $table, array_merge( array( 'accounts', 'organizations' ), array_values( self::TABLES ) ), true ) ) {
			throw new LogicException( 'Invalid transactional table.' ); }
		$engine = $this->query( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', 's', array( $table ) )['rows'][0]['ENGINE'] ?? '';
		if ( 'InnoDB' !== $engine ) {
			throw new VWS_Lifecycle_Error( __( 'The lifecycle operation requires InnoDB tables. Ask an administrator to review database preparation; existing data was retained.', 'live-support-tickets' ), 'lifecycle_engine', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
	}

	/** Clock authority is the account DB, never a client-supplied timestamp. */
	public function now() {
		return (int) $this->query( 'SELECT UNIX_TIMESTAMP() AS now' )['rows'][0]['now'];
	}

	/** Reading an unprepared system remains disabled; it does not create storage. */
	public function config() {
		$found = $this->query( 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', 's', array( self::table( 'config' ) ) )['rows'];
		if ( ! $found ) {
			return array(
				'version'  => 1,
				'enabled'  => false,
				'bonus_only' => false,
				'prepared' => false,
				'cutover'  => 0,
				'settings' => array(),
				'revision' => 0,
			);
		}
		$row = $this->query( 'SELECT * FROM vws_lifecycle_config WHERE id=1' )['rows'][0] ?? array();
		if ( ! $row ) {
			return array(
				'version'  => 1,
				'enabled'  => false,
				'bonus_only' => false,
				'prepared' => false,
				'cutover'  => 0,
				'settings' => array(),
				'revision' => 0,
			); }
		$settings = json_decode( $row['settings'] ?? '{}', true );
		if ( ! is_array( $settings ) || (int) ( $row['version'] ?? 0 ) !== 1 || ! in_array( (string) ( $row['enabled'] ?? '' ), array( '0', '1' ), true ) ) {
			throw new VWS_Lifecycle_Error( __( 'Lifecycle configuration needs administrator review.', 'live-support-tickets' ), 'lifecycle_config', 503 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		return array(
			'version'  => 1,
			'enabled'  => '1' === (string) $row['enabled'],
			'bonus_only' => '0' === (string) $row['enabled'] && true === ( $settings['connect_bonus_only'] ?? false ),
			'prepared' => true,
			'cutover'  => (int) $row['cutover'],
			'settings' => $settings,
			'revision' => (int) $row['revision'],
		);
	}

	/** Retrieve an enrollment; only internal operations may request the row lock. */
	public function record( string $kind, int $id, bool $lock = false ) {
		if ( ! in_array( $kind, array( 'account', 'organization' ), true ) || $id < 1 ) {
			throw new VWS_Lifecycle_Error( __( 'Invalid lifecycle object.', 'live-support-tickets' ), 'lifecycle_object' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		$row = $this->query( 'SELECT * FROM vws_lifecycle_records WHERE object_kind=? AND object_id=?' . ( $lock ? ' FOR UPDATE' : '' ), 'si', array( $kind, $id ) )['rows'][0] ?? null;
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'object_id', 'plan_id', 'contact_id', 'starts_at', 'expires_at', 'renewed_at', 'renewals', 'verified_at', 'revision', 'created', 'updated' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$row['version']     = 1;
		$row['self_paused'] = '1' === (string) $row['self_paused'];
		$row['policy']      = json_decode( $row['policy'], true );
		$row['details']     = json_decode( $row['details'], true );
		if ( is_wp_error( VWS_Lifecycle_Policy::snapshot( $row['policy'] ) ) || ! is_array( $row['details'] ) ) {
			throw new VWS_Lifecycle_Error( __( 'This trial record needs administrator review.', 'live-support-tickets' ), 'lifecycle_record', 503 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		if ( 'account' === $kind ) {
			$activity                = $this->query( 'SELECT lastActivityAt FROM accounts WHERE id=?', 'i', array( $id ) )['rows'][0] ?? array();
			$row['last_activity_at'] = (int) ( $activity['lastActivityAt'] ?? 0 );
		}
		return $row;
	}

	/** Account ownership is always checked against the authoritative row, never form metadata. */
	public function account( int $id, int $contact_id = 0, bool $lock = false ) {
		$row = $this->query( 'SELECT a.*,p.id AS native_plan_id,p.properties AS plan_properties,p.name AS plan_name FROM accounts a LEFT JOIN plans p ON p.id=a.planId WHERE a.id=?' . ( $lock ? ' FOR UPDATE' : '' ), 'i', array( $id ) )['rows'][0] ?? null;
		if ( ! $row || ( $contact_id && (int) $row['contactId'] !== $contact_id ) ) {
			throw new VWS_Lifecycle_Error( __( 'Account access denied.', 'live-support-tickets' ), 'lifecycle_owner', 403 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		$row['properties']      = json_decode( $row['properties'] ?: '{}', true );
		$row['plan_properties'] = VideoWhisper_Streaming_Properties_V1::normalize( json_decode( $row['plan_properties'] ?: '{}', true ) );
		if ( ! is_array( $row['properties'] ) || ! is_array( $row['plan_properties'] ) ) {
			throw new VWS_Lifecycle_Error( __( 'Account properties need administrator review.', 'live-support-tickets' ), 'lifecycle_properties', 503 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		return $row;
	}

	/** Load only records covered by the current enrollment or customer bonus policy. */
	public function enforced_record( int $account_id, array $config, ?array $record = null ): ?array {
		if ( ! $config['enabled'] && empty( $config['bonus_only'] ) ) {
			return null;
		}
		$record = $record ?? $this->record( 'account', $account_id );
		return $config['enabled'] || ! empty( $record['details']['connect_bonus'] ) ? $record : null;
	}

	public function status( array $account, ?array $record = null, ?array $config = null, ?bool $self_override = null ) {
		$config = $config ?? $this->config();
		$record = $this->enforced_record( (int) $account['id'], $config, $record );
		if ( $record && (int) $record['contact_id'] !== (int) $account['contactId'] ) {
			return array(
				'contract'           => 1,
				'state'              => 'unavailable',
				'reason'             => 'ownership_changed',
				'enforced'           => true,
				'due_at'             => 0,
				'remaining_seconds'  => null,
				'renewable'          => false,
				'renewals_remaining' => 0,
			); }
		$other = VWliveSupport::accountIsSuspended(
			array(
				'properties' => wp_json_encode( $account['properties'] ),
				'meta'       => $account['meta'] ?? '',
			)
		);
		if ( ! $other && ( $self_override ?? ( $config['prepared'] && $this->self_paused( (int) $account['id'], (int) $account['contactId'] ) ) ) ) {
			return array(
				'contract'           => 1,
				'state'              => 'paused',
				'reason'             => 'self_paused',
				'enforced'           => true,
				'due_at'             => 0,
				'remaining_seconds'  => null,
				'renewable'          => false,
				'renewals_remaining' => 0,
			); }

		return VWS_Lifecycle_Policy::evaluate( $record, $record['policy'] ?? VWS_Lifecycle_Policy::defaults(), $this->now(), (int) $account['planId'], $config['enabled'] || null !== $record, $other );
	}

	/** A policy snapshot is immutable until explicit administrator re-enrollment. */
	public function save_record( array $record, int $expected_revision ) {
		$values  = array( $record['state'], $record['pause_reason'], (int) $record['expires_at'], (int) $record['renewed_at'], (int) $record['renewals'], (int) $record['verified_at'], (int) $record['self_paused'], wp_json_encode( $record['details'] ), $record['object_kind'], (int) $record['object_id'], $expected_revision );
		$changed = $this->query( 'UPDATE vws_lifecycle_records SET state=?,pause_reason=?,expires_at=?,renewed_at=?,renewals=?,verified_at=?,self_paused=?,details=?,revision=revision+1,updated=UNIX_TIMESTAMP() WHERE object_kind=? AND object_id=? AND revision=?', 'ssiiiiissii', $values );
		if ( 1 !== $changed['affected'] ) {
			throw new VWS_Lifecycle_Error( __( 'This trial changed. Reload before continuing.', 'live-support-tickets' ), 'lifecycle_conflict', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		return $this->record( $record['object_kind'], (int) $record['object_id'] );
	}

	/** Durable history/claim prevents suspend/recreate from restarting a free trial. */
	public function enroll( int $account_id, array $policy, string $domain, bool $verified, string $attestation = '' ) {
		$account    = $this->account( $account_id );
		$normalized = VWS_Lifecycle_Policy::domain( $domain );
		if ( is_wp_error( $normalized ) || empty( $policy['enabled'] ) || ! $this->config()['enabled'] ) {
			throw new VWS_Lifecycle_Error( __( 'Trial enrollment is disabled or the domain is invalid.', 'live-support-tickets' ), 'lifecycle_disabled', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		return $this->locks(
			array( 'contact:' . $account['contactId'], 'domain:' . $normalized ),
			function () use ( $account, $policy, $normalized, $verified, $attestation ) {
				return $this->transaction(
					function () use ( $account, $policy, $normalized, $verified, $attestation ) {
						$current = $this->account( (int) $account['id'], (int) $account['contactId'], true );
						if ( (int) $current['planId'] !== (int) $account['planId'] || $this->record( 'account', (int) $account['id'], true ) ) {
								throw new VWS_Lifecycle_Error( __( 'This account already has trial history or its plan changed. Review it before enrollment.', 'live-support-tickets' ), 'lifecycle_history', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
						}
						if ( $verified ) {
							$this->claim( $normalized, (int) $account['id'], (int) $account['contactId'], $attestation ); }
						$now = $this->now();
						$this->query( 'INSERT INTO vws_lifecycle_records (object_kind,object_id,plan_id,contact_id,state,starts_at,expires_at,verified_at,domain,policy,details,created,updated) VALUES ("account",?,?,?,?,?,?,?,?,?,?,?,?)', 'iiisiiisssii', array( (int) $account['id'], (int) $account['planId'], (int) $account['contactId'], $verified ? 'active' : 'verification_required', $now, $now + $policy['initial_days'] * VWS_Lifecycle_Policy::DAY, $verified ? $now : 0, $normalized, wp_json_encode( $policy ), wp_json_encode( array( 'attestation' => $attestation ) ), $now, $now ) );
						$this->query( 'UPDATE accounts SET domain=? WHERE id=?', 'si', array( $normalized, (int) $account['id'] ) );
						return $this->record( 'account', (int) $account['id'] );
					}
				);
			}
		);
	}

	/** Must be called under the contact/domain locks and a transaction. */
	public function claim( string $domain, int $account_id, int $contact_id, string $evidence = '', bool $project = false ) {
		$existing = $this->query( 'SELECT * FROM vws_lifecycle_domains WHERE domain=? FOR UPDATE', 's', array( $domain ) )['rows'][0] ?? null;
		if ( $existing && ( (int) $existing['contact_id'] !== $contact_id || ( ! $project && (int) $existing['account_id'] !== $account_id ) ) ) {
			throw new VWS_Lifecycle_Error( __( 'This domain already has account history. Use the existing account or ask support to review ownership.', 'live-support-tickets' ), 'lifecycle_domain_claim', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		if ( $existing && $project && (int) $existing['account_id'] !== $account_id ) {
			$this->account( (int) $existing['account_id'], $contact_id );
		}
		if ( ! $existing ) {
			$this->query(
				'INSERT INTO vws_lifecycle_domains (domain,account_id,contact_id,verified_at,created,evidence) VALUES (?,?,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP(),?)',
				'siis',
				array(
					$domain,
					$account_id,
					$contact_id,
					wp_json_encode(
						array(
							'method'            => $evidence,
							'administrator_uid' => get_current_user_id(),
						)
					),
				)
			);
		}
	}

	/** Pending records do not reserve foreign domains or consume their trial period. */
	public function verify( int $account_id, int $contact_id, string $domain, string $proof ) {
		return $this->locks(
			array( 'contact:' . $contact_id, 'domain:' . $domain ),
			function () use ( $account_id, $contact_id, $domain, $proof ) {
				return $this->transaction( function () use ( $account_id, $contact_id, $domain, $proof ) {
					return $this->verify_proven_account( $account_id, $contact_id, $domain, $proof );
				} );
			}
		);
	}

	/** Caller holds the domain/contact locks and the account transaction after site proof. */
	public function verify_proven_account( int $account_id, int $contact_id, string $domain, string $proof ) {
		$account = $this->account( $account_id, $contact_id, true );
		$record = $this->record( 'account', $account_id, true );
		if ( ! $record || $record['contact_id'] !== $contact_id || $domain !== $record['domain'] || (int) $account['planId'] !== $record['plan_id'] || ! $this->config()['enabled'] ) {
			throw new VWS_Lifecycle_Error( __( 'The trial or domain changed. Reload before verification.', 'live-support-tickets' ), 'lifecycle_conflict', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		$project = $record['details']['project_plugin'] ?? null;
		if ( is_string( $project ) && '' !== $project ) {
			$existing = $this->existing_domain_project( $domain, $contact_id, $account['name'], $project );
			if ( (int) ( $existing['id'] ?? 0 ) !== $account_id ) {
				throw new VWS_Lifecycle_Error( __( 'The trial project changed. Reload before verification.', 'live-support-tickets' ), 'lifecycle_conflict', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
			}
		}
		$this->claim( $domain, $account_id, $contact_id, $proof, ! empty( $project ) );
		if ( $record['verified_at'] ) return $record;

		$now = $this->now();
		$record['verified_at'] = $now;
		$record['expires_at'] = $now + $record['policy']['initial_days'] * VWS_Lifecycle_Policy::DAY;
		$record['renewed_at'] = $now;
		$record['state'] = 'active';
		$record['details']['proof'] = $proof;
		return $this->save_record( $record, $record['revision'] );
	}

	/** Compatibility count of this contact's active free and trial projects. */
	public function free_count( int $contact_id, int $free_plan ) {
		return array_sum( VWS_Account_Quota::counts( $this, array( $contact_id ), $free_plan ) );
	}

	/** Exactly-once trial mutation. WordPress conversation completion retries this same receipt. */
	public function mutate( int $account_id, int $contact_id, string $operation, string $request_id, array $input, bool $administrator = false ) {
		if ( $contact_id < 1 || ! in_array( $operation, array( 'renew', 'pause', 'resume' ), true ) || ! preg_match( '/\A[a-f0-9-]{36}\z/', $request_id ) ) {
			throw new VWS_Lifecycle_Error( __( 'Invalid lifecycle request. Reload the form.', 'live-support-tickets' ), 'lifecycle_request' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		if ( 'renew' !== $operation ) {
			return $this->control( $account_id, $contact_id, $operation, $request_id, $input, $administrator ); }
		$key            = hash( 'sha256', $contact_id . '|' . $request_id );
		$identity_input = $input;
		unset( $identity_input['free_limit'] );
		$hash = hash( 'sha256', wp_json_encode( array( $account_id, $operation, $administrator, $identity_input ) ) );
		$quota_identity = VWS_Account_Quota::identity( $contact_id );
		return $this->locks(
			VWS_Account_Quota::scopes( $quota_identity, array( 'account:' . $account_id ) ),
			function () use ( $account_id, $contact_id, $operation, $key, $hash, $input, $administrator, $quota_identity ) {
				return $this->transaction(
					function () use ( $account_id, $contact_id, $operation, $key, $hash, $input, $administrator, $quota_identity ) {
						VWS_Account_Quota::unchanged( $quota_identity );
						$a     = $this->account( $account_id, $contact_id, true );
						$prior = $this->query( 'SELECT * FROM vws_lifecycle_operations WHERE request_key=? FOR UPDATE', 's', array( $key ) )['rows'][0] ?? null;
						if ( $prior ) {
							if ( ! hash_equals( $prior['input_hash'], $hash ) ) {
								throw new VWS_Lifecycle_Error( __( 'This request identifier was already used for another change.', 'live-support-tickets' ), 'lifecycle_replay', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
							return array(
								'key'      => $key,
								'record'   => json_decode( $prior['result'], true ),
								'replayed' => true,
							);
						}
						if ( ! $this->config()['enabled'] ) {
							throw new VWS_Lifecycle_Error( __( 'Trial actions are not enabled.', 'live-support-tickets' ), 'lifecycle_disabled', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
						$r = $this->record( 'account', $account_id, true );
						if ( ! empty( $r['details']['connect_bonus'] ) ) {
							throw new VWS_Lifecycle_Error( __( 'Bonus plans are one-time offers and cannot be renewed.', 'live-support-tickets' ), 'lifecycle_bonus_renew', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
						}
						if ( ! $r || $r['contact_id'] !== $contact_id || $r['plan_id'] !== (int) $a['planId'] || $this->self_paused( $account_id, $contact_id ) || VWliveSupport::accountIsSuspended(
							array(
								'properties' => wp_json_encode( $a['properties'] ),
								'meta'       => $a['meta'] ?? '',
							)
						) ) {
							throw new VWS_Lifecycle_Error( __( 'This action cannot change an independent suspension or a paid plan.', 'live-support-tickets' ), 'lifecycle_plan', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
						if ( 'renew' === $operation ) {
							$next = VWS_Lifecycle_Policy::renewal( $r, $r['policy'], $this->now(), (int) $a['planId'], $administrator, $input['days'] ?? null );
							if ( is_wp_error( $next ) ) {
								throw new VWS_Lifecycle_Error( $next->get_error_message(), 'lifecycle_renewal', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
							if ( ! $administrator ) { VWS_Account_Quota::admit( $this, $contact_id, $input['free_limit'] ?? $r['policy']['free_limit'], $account_id ); }
							$r = $next;
						}
						$r['details']['last_action'] = array(
							'operation'     => $operation,
							'administrator' => $administrator,
							'input'         => $input,
							'at'            => $this->now(),
						);
						$r                           = $this->save_record( $r, $r['revision'] );
						$this->query( 'INSERT INTO vws_lifecycle_operations (request_key,operation,object_kind,object_id,contact_id,input_hash,state,result,created,updated) VALUES (?, ?,"account",?,?,?,"committed",?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())', 'ssiiss', array( $key, $operation, $account_id, $contact_id, $hash, wp_json_encode( $r ) ) );
						return array(
							'key'      => $key,
							'record'   => $r,
							'replayed' => false,
						);
					}
				);
			}
		);
	}

	/** Check the established domain owner before resolving an optional product-specific account. */
	private function existing_domain_project( string $domain, int $contact_id, ?string $preferred_name, ?string $plugin ): ?array {
		$claim = $this->query( 'SELECT account_id,contact_id FROM vws_lifecycle_domains WHERE domain=? FOR UPDATE', 's', array( $domain ) )['rows'][0] ?? null;
		if ( $claim ) {
			if ( (int) $claim['contact_id'] !== $contact_id ) {
				throw new VWS_Lifecycle_Error( __( 'This domain needs an ownership review. Contact support or use the existing account.', 'live-support-tickets' ), 'lifecycle_domain_claim', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
			}
			$anchor = $this->account( (int) $claim['account_id'], $contact_id );
			if ( null === $preferred_name ) return $anchor;
		}

		$existing = $this->query( 'SELECT a.id,a.contactId,a.domain,r.object_id AS enrollment,r.verified_at FROM accounts a LEFT JOIN vws_lifecycle_records r ON r.object_kind="account" AND r.object_id=a.id WHERE a.domain=? OR BINARY a.name=BINARY ? LIMIT 101', 'ss', array( $domain, $domain ) )['rows'];
		if ( count( $existing ) > 100 ) {
			throw new VWS_Lifecycle_Error( __( 'This domain needs an administrator ownership review.', 'live-support-tickets' ), 'lifecycle_domain_review', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		foreach ( $existing as $account ) {
			if ( (int) $account['contactId'] === $contact_id ) {
				if ( null === $preferred_name ) return $this->account( (int) $account['id'], $contact_id );
				continue;
			}
			if ( ! $account['enrollment'] || $account['verified_at'] ) {
				throw new VWS_Lifecycle_Error( __( 'An existing account may use this domain. Contact support to review it.', 'live-support-tickets' ), 'lifecycle_domain_review', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
			}
		}

		$legacy = $this->query( 'SELECT a.id,a.contactId,a.name,a.meta,a.properties FROM accounts a LEFT JOIN vws_lifecycle_records r ON r.object_kind="account" AND r.object_id=a.id WHERE a.domain="" AND r.object_id IS NULL ORDER BY a.id LIMIT 5001' )['rows'];
		if ( count( $legacy ) > 5000 ) {
			throw new VWS_Lifecycle_Error( __( 'Review and index legacy account domains before accepting more trial registrations.', 'live-support-tickets' ), 'lifecycle_domain_inventory', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		}
		foreach ( $legacy as $old ) {
			if ( null !== $preferred_name && (int) $old['contactId'] === $contact_id ) continue;
			$meta = json_decode( $old['meta'] ?: '{}', true );
			$props = json_decode( $old['properties'] ?: '{}', true );
			foreach ( array( $meta['domain'] ?? '', $old['name'], $props['loginURL'] ?? '' ) as $hint ) {
				if ( VWS_Lifecycle_Policy::domain( $hint ) === $domain ) {
					throw new VWS_Lifecycle_Error( __( 'A legacy account may use this domain. Contact support to verify and reuse its history.', 'live-support-tickets' ), 'lifecycle_domain_review', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
				}
			}
		}

		if ( null === $preferred_name ) return null;
		$prefix = preg_replace( '/^videowhisper-/', '', $plugin ?? '' );
		$names = $plugin ? array( $prefix . '.' . $domain, $prefix . '.www.' . $domain ) : array( $preferred_name, $preferred_name );
		$matches = $this->query( 'SELECT a.id,a.contactId,a.domain FROM accounts a LEFT JOIN vws_lifecycle_records r ON r.object_kind="account" AND r.object_id=a.id WHERE a.name IN (?,?) OR (a.domain=? AND r.contact_id=? AND JSON_VALID(r.details) AND JSON_UNQUOTE(JSON_EXTRACT(r.details, "$.project_plugin"))=?) LIMIT 3 FOR UPDATE', 'sssis', array( $names[0], $names[1], $domain, $contact_id, $plugin ?? '' ) )['rows'];
		if ( ! $matches ) return null;
		if ( 1 === count( $matches ) && $domain === $matches[0]['domain'] && (int) $matches[0]['contactId'] === $contact_id ) {
			return $this->account( (int) $matches[0]['id'], $contact_id );
		}
		throw new VWS_Lifecycle_Error( __( 'That account name is already in use. Review your accounts or contact support.', 'live-support-tickets' ), 'lifecycle_name', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
	}

	/** Creation is serialized by owner and domain. Unverified requests never get a domain claim. */
	public function create( int $contact_id, int $organization_id, string $domain, int $plan_id, array $policy, int $limit, ?string $preferred_name = null, ?string $project_plugin = null ) {
		if ( ! $this->config()['enabled'] ) {
			throw new VWS_Lifecycle_Error( __( 'Trial registration is not active.', 'live-support-tickets' ), 'lifecycle_disabled', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		$quota_identity = VWS_Account_Quota::identity( $contact_id );
		if ( ! $organization_id && ! $quota_identity['organization_id'] ) {
			$this->locks(
				VWS_Account_Quota::scopes( $quota_identity ),
				function () use ( $quota_identity, $contact_id ) {
					global $wpdb;
					VWS_Account_Quota::unchanged( $quota_identity );
					$contact = VWS_Lifecycle::contact( $contact_id );
					VWliveSupport::ensureContactOrganization( $contact_id, $contact->name, $this->db, $wpdb, $wpdb->prefix . 'vws_contacts', VWliveSupport::getOptions() );
				}
			);
			$quota_identity = VWS_Account_Quota::identity( $contact_id );
			$organization_id = $quota_identity['organization_id'];
		}
		return $this->locks(
			VWS_Account_Quota::scopes( $quota_identity, array( 'domain:' . $domain ) ),
			function () use ( $contact_id, $organization_id, $domain, $plan_id, $policy, $limit, $quota_identity, $preferred_name, $project_plugin ) {
				return $this->transaction(
					function () use ( $contact_id, $organization_id, $domain, $plan_id, $policy, $limit, $quota_identity, $preferred_name, $project_plugin ) {
						VWS_Account_Quota::unchanged( $quota_identity );
						if ( $organization_id !== $quota_identity['organization_id'] ) { throw new VWS_Lifecycle_Error( __( 'Organization membership changed. Reload before continuing.', 'live-support-tickets' ), 'lifecycle_quota_changed', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
						$config = $this->config();
						$plan = VWS_Account_Quota::registration_plan( $this, $organization_id, $config );
						$current_policy = VWS_Lifecycle_Policy::from_properties( $plan['properties'] );
						if ( ! $config['enabled'] || $plan['id'] !== $plan_id || $current_policy !== $policy || ( ! $policy['enabled'] && ! $plan['organization_override'] ) ) {
							throw new VWS_Lifecycle_Error( __( 'Registration policy changed. Reload before creating an account.', 'live-support-tickets' ), 'lifecycle_quota_changed', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
						}
						$reused = $this->existing_domain_project( $domain, $contact_id, $preferred_name, $project_plugin );
						if ( $reused ) return $reused;

						VWS_Account_Quota::admit( $this, $contact_id, $limit );
						$now     = $this->now();
						$name    = strlen( $domain ) > 180 ? substr( $domain, 0, 165 ) . '-' . substr( hash( 'sha256', $domain ), 0, 12 ) : $domain;
						$name   .= '-p' . $contact_id;
						if ( null !== $preferred_name ) $name = $preferred_name;
						$token   = 'vws-' . $name . '-' . $contact_id . '-' . bin2hex( random_bytes( 16 ) );
						$created = $this->query( 'INSERT INTO accounts (name,token,properties,planId,meta,contactId,organizationId,created,domain) VALUES (?,?,"{}",?,"{}",?,?,?,?)', 'ssiiiis', array( $name, $token, $plan_id, $contact_id, $organization_id, $now, $domain ) );
						$id      = $created['insert_id'];
						if ( $policy['enabled'] ) {
							$details = $project_plugin ? array( 'project_plugin' => $project_plugin ) : array();
							$this->query( 'INSERT INTO vws_lifecycle_records (object_kind,object_id,plan_id,contact_id,state,starts_at,expires_at,verified_at,domain,policy,details,created,updated) VALUES ("account",?,?,?,"verification_required",?,?,0,?,?,?,?,?)', 'iiiiisssii', array( $id, $plan_id, $contact_id, $now, $now + $policy['initial_days'] * VWS_Lifecycle_Policy::DAY, $domain, wp_json_encode( $policy ), wp_json_encode( (object) $details ), $now, $now ) );
						}
						return $this->account( $id, $contact_id ) + array( 'newly_created' => true );
					}
				);
			}
		);
	}

	/** Settings use an explicit revision precondition; preparing/upgrading never enables them. */
	public function configure( array $settings, int $revision, bool $enabled ) {
		return $this->locks( array( 'bonus-policy' ), function () use ( $settings, $revision, $enabled ) {
			if ( ! $enabled && true !== ( $settings['connect_bonus_only'] ?? false ) && $this->query( 'SELECT r.object_id FROM vws_lifecycle_records r INNER JOIN accounts a ON a.id=r.object_id AND a.planId=r.plan_id WHERE r.object_kind="account" AND CASE WHEN JSON_VALID(r.details) THEN JSON_EXTRACT(r.details,\'$.connect_bonus\') IS NOT NULL ELSE FALSE END LIMIT 1' )['rows'] ) {
				throw new VWS_Lifecycle_Error( __( 'Resolve active or suspended bonus enrollments before turning off trial enforcement.', 'live-support-tickets' ), 'lifecycle_bonus_disable', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
			}
			return $this->configure_reviewed( $settings, $revision, $enabled );
		} );
	}

	private function configure_reviewed( array $settings, int $revision, bool $enabled ) {
		$change = $this->query( 'UPDATE vws_lifecycle_config SET settings=?,enabled=?,cutover=IF(cutover=0 AND ?=1,UNIX_TIMESTAMP(),cutover),revision=revision+1,updated=UNIX_TIMESTAMP() WHERE id=1 AND revision=?', 'siii', array( wp_json_encode( $settings ), (int) $enabled, (int) $enabled, $revision ) );
		if ( 1 !== $change['affected'] ) {
			throw new VWS_Lifecycle_Error( __( 'Lifecycle settings changed. Reload and review before saving.', 'live-support-tickets' ), 'lifecycle_conflict', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		return $this->config();
	}


	/** Update one organization while holding its plan revision and transaction. */
	public function update_organization( int $id, int $expected_plan, int $new_plan, string $name, string $properties, string $meta, array|bool $operation_input = array() ): array {
		$this->require_innodb( 'organizations' );
		return $this->locks( array( 'organization:' . $id ), function () use ( $id, $expected_plan, $new_plan, $name, $properties, $meta, $operation_input ) {
			return $this->transaction( function () use ( $id, $expected_plan, $new_plan, $name, $properties, $meta, $operation_input ) {
				$current = $this->query( 'SELECT organizationPlanId FROM organizations WHERE id=? FOR UPDATE', 'i', array( $id ) )['rows'][0] ?? null;
				$next    = $this->query( 'SELECT id,name,properties FROM organizationPlans WHERE id=?', 'i', array( $new_plan ) )['rows'][0] ?? null;
				if ( ! $current || (int) $current['organizationPlanId'] !== $expected_plan || ( $new_plan && ! $next ) ) {
					throw new VWS_Lifecycle_Error( __( 'The organization or selected plan changed. Reload before saving.', 'live-support-tickets' ), 'lifecycle_conflict', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
				}
				$result = array( 'changed' => array(), 'skipped' => 0 );
				if ( $new_plan !== $expected_plan && $next ) {
					$result = apply_filters( 'vws_crm_organization_related_account_updates_v1', $result, $this, $id, $next, $operation_input );
				}
				$this->query( 'UPDATE organizations SET name=?,organizationPlanId=?,properties=?,meta=? WHERE id=?', 'sissi', array( $name, $new_plan, $properties, $meta, $id ) );
				return $result;
			} );
		} );
	}

	public function queue( array $record, string $kind, int $deadline ) {
		$key = hash( 'sha256', $record['object_kind'] . '|' . $record['object_id'] . '|' . $record['revision'] . '|' . $kind . '|' . $deadline );
		$this->query( 'INSERT IGNORE INTO vws_lifecycle_outbox (event_key,object_kind,object_id,revision,contact_id,kind,state,deadline,next_at,payload,created) VALUES (?,?,?,?,?,?,"pending",?,UNIX_TIMESTAMP(),"{}",UNIX_TIMESTAMP())', 'ssiiisi', array( $key, $record['object_kind'], $record['object_id'], $record['revision'], $record['contact_id'], $kind, $deadline ) );
		return $key;
	}

	/** The organization fallback is the same configured Default used for new organizations. */
	public function default_organization_plan() {
		$options = VWliveSupport::getOptions();
		$id = $options['defaultOrganizationPlanId'] ?? 1;
		if ( ! ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) || (int) $id < 1 || (int) $id > 2147483647 ) { return null; }
		$plan = $this->query( 'SELECT id,name,properties FROM organizationPlans WHERE id=?', 'i', array( (int) $id ) )['rows'][0] ?? null;
		$props = $plan ? json_decode( $plan['properties'] ?: '{}', true ) : null;
		if ( ! is_array( $props ) || ( array_key_exists( 'vws_trial_enabled', $props ) && ! in_array( $props['vws_trial_enabled'], array( false, 0, '0' ), true ) ) ) { return null; }
		return $plan;
	}

	/** Resolve expiry immediately without a page-load write or a streaming-account pause. */
	public function organization_plan( int $organization_id ) {
		$row = $this->query( 'SELECT organizationPlanId FROM organizations WHERE id=?', 'i', array( $organization_id ) )['rows'][0] ?? null;
		if ( ! $row ) { return null; }
		$id = (int) $row['organizationPlanId'];
		$config = $this->config();
		$record = $config['enabled'] ? $this->record( 'organization', $organization_id ) : null;
		if ( $record && $record['plan_id'] === $id ) {
			$status = VWS_Lifecycle_Policy::evaluate( $record, $record['policy'], $this->now(), $id, true );
			if ( 'paused' === $status['state'] && 'trial_expired' === $status['reason'] ) {
				$default = $this->default_organization_plan();
				if ( $default && (int) $default['id'] !== $id ) { return $default; }
				return array( 'id' => 0, 'name' => __( 'Default organization plan needs review', 'live-support-tickets' ), 'properties' => '{}' );
			}
			if ( in_array( $status['state'], array( 'unavailable', 'verification_required' ), true ) ) {
				return array( 'id' => 0, 'name' => __( 'Organization trial needs review', 'live-support-tickets' ), 'properties' => '{}' );
			}
		}
		return $this->query( 'SELECT id,name,properties FROM organizationPlans WHERE id=?', 'i', array( $id ) )['rows'][0] ?? null;
	}

	/** A bounded worker transition retains trial history and never replaces a later paid plan. */
	public function expire_organization_trials( int $limit = 50 ) {
		if ( ! $this->config()['enabled'] ) { return 0; }
		$this->require_innodb( 'organizations' );
		$rows = $this->query( 'SELECT r.object_id FROM vws_lifecycle_records r INNER JOIN organizations o ON o.id=r.object_id AND o.organizationPlanId=r.plan_id WHERE r.object_kind="organization" AND r.expires_at<=UNIX_TIMESTAMP() ORDER BY r.expires_at,r.object_id LIMIT ?', 'i', array( min( 100, max( 1, $limit ) ) ) )['rows'];
		$count = 0;
		foreach ( $rows as $row ) {
			$id = (int) $row['object_id'];
			$count += $this->locks( array( 'organization:' . $id ), function () use ( $id ) {
				return $this->transaction( function () use ( $id ) {
					if ( ! $this->config()['enabled'] ) { return 0; }
					$org = $this->query( 'SELECT organizationPlanId FROM organizations WHERE id=? FOR UPDATE', 'i', array( $id ) )['rows'][0] ?? null;
					$record = $this->record( 'organization', $id, true );
					if ( ! $org || ! $record || (int) $org['organizationPlanId'] !== $record['plan_id'] ) { return 0; }
					$status = VWS_Lifecycle_Policy::evaluate( $record, $record['policy'], $this->now(), $record['plan_id'], true );
					if ( 'paused' !== $status['state'] || 'trial_expired' !== $status['reason'] ) { return 0; }
					$default = $this->default_organization_plan();
					if ( ! $default || (int) $default['id'] === $record['plan_id'] ) { throw new VWS_Lifecycle_Error( __( 'Configure a non-trial Default organization plan before processing trial expiry.', 'live-support-tickets' ), 'lifecycle_organization', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
					$changed = $this->query( 'UPDATE organizations SET organizationPlanId=? WHERE id=? AND organizationPlanId=?', 'iii', array( (int) $default['id'], $id, $record['plan_id'] ) );
					if ( 1 !== $changed['affected'] ) { throw new VWS_Lifecycle_Error( __( 'The organization plan changed. Retry after review.', 'live-support-tickets' ), 'lifecycle_conflict', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
					$record['state'] = 'expired';
					$record['pause_reason'] = 'organization_trial_expired';
					$record['details']['default_restored'] = array( 'plan_id' => (int) $default['id'], 'at' => $this->now() );
					$this->save_record( $record, $record['revision'] );
					return 1;
				} );
			} );
		}
		return $count;
	}

	/** Notify only existing reviewed service adapters after an external DB commit. Periodic refresh remains the fallback. */
	public function notify_services( int $account_id, array $before = array( 'keys' => array() ) ) {
		if ( ! $this->config()['prepared'] ) {
			return; }
		VWS_Service_Notifications::emit_account( $this->db, $account_id, $before );
		if ( VWS_Service_Notifications::legacy_streaming_create( $this->db, $account_id ) ) {
			VWliveSupport::updateAccountsAPI(); }
	}   /** Explicit owner pause is independent of trial clocks, manual/billing reasons and later paid upgrades. */
	private function control( int $account_id, int $contact_id, string $operation, string $request_id, array $input, bool $administrator ) {
		$key      = hash( 'sha256', $contact_id . '|' . $request_id );
		$identity = $input;
		unset( $identity['free_limit'] );
		$hash = hash( 'sha256', wp_json_encode( array( $account_id, $operation, $administrator, $identity ) ) );
		$quota_identity = VWS_Account_Quota::identity( $contact_id );
		return $this->locks(
			VWS_Account_Quota::scopes( $quota_identity, array( 'account:' . $account_id ) ),
			function () use ( $account_id, $contact_id, $operation, $input, $key, $hash, $administrator, $quota_identity ) {
				return $this->transaction(
					function () use ( $account_id, $contact_id, $operation, $input, $key, $hash, $administrator, $quota_identity ) {
						VWS_Account_Quota::unchanged( $quota_identity );
						$a     = $this->account( $account_id, $contact_id, true );
						$prior = $this->query( 'SELECT input_hash,result FROM vws_lifecycle_operations WHERE request_key=? FOR UPDATE', 's', array( $key ) )['rows'][0] ?? null;
						if ( $prior ) {
							if ( ! hash_equals( $prior['input_hash'], $hash ) ) {
										throw new VWS_Lifecycle_Error( __( 'This request identifier was already used for another change.', 'live-support-tickets' ), 'lifecycle_replay', 409 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
							} return array(
								'key'      => $key,
								'record'   => json_decode( $prior['result'], true ),
								'replayed' => true,
							); }
						$config = $this->config();
						if ( 'pause' === $operation && ! $config['enabled'] ) {
							throw new VWS_Lifecycle_Error( __( 'New account pauses are not enabled.', 'live-support-tickets' ), 'lifecycle_disabled', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
						$r = $this->record( 'account', $account_id, true );
						if ( $r && $r['contact_id'] !== $contact_id ) {
							throw new VWS_Lifecycle_Error( __( 'Account ownership history needs administrator review.', 'live-support-tickets' ), 'lifecycle_owner', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
						$paused = 'pause' === $operation;
						$this->self_paused( $account_id, $contact_id );
						if ( $r ) {
							$r['self_paused'] = false; }
						$status    = $this->status( $a, $r, $config, $paused );
						$free_plan = VWS_Account_Quota::free_plan( $this, $config );
						if ( ! $administrator && 'resume' === $operation && VWS_Account_Quota::non_premium( $a, $free_plan, $r ) && ! in_array( $status['state'], array( 'paused', 'unavailable' ), true ) ) {
							VWS_Account_Quota::admit( $this, $contact_id, $input['free_limit'] ?? 3, $account_id );
						}
						$this->query( 'INSERT INTO vws_lifecycle_controls (account_id,contact_id,paused,revision,updated) VALUES (?,?,?,1,UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE paused=VALUES(paused),revision=revision+1,updated=UNIX_TIMESTAMP()', 'iii', array( $account_id, $contact_id, (int) $paused ) );
						$details = array(
							'last_action' => array(
								'operation'     => $operation,
								'administrator' => $administrator,
								'at'            => $this->now(),
								'input'         => $input,
							),
						);
						if ( $r ) {
							$r['state']        = $status['state'];
							$r['pause_reason'] = $status['reason'];
							$r['details']      = array_replace( $r['details'], $details );
							$result            = $this->save_record( $r, $r['revision'] ); } else {
										$result = array(
											'object_kind' => 'account',
											'object_id'   => $account_id,
											'contact_id'  => $contact_id,
											'state'       => $status['state'],
											'details'     => $details,
										); }
							$this->query( 'INSERT INTO vws_lifecycle_operations (request_key,operation,object_kind,object_id,contact_id,input_hash,state,result,created,updated) VALUES (?, ?,"account",?,?,?,"committed",?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())', 'ssiiss', array( $key, $operation, $account_id, $contact_id, $hash, wp_json_encode( $result ) ) );
							return array(
								'key'      => $key,
								'record'   => $result,
								'replayed' => false,
							);
					}
				);
			}
		);
	}

	/** Independent manual control survives trial rollback and unrelated account-property edits. */
	public function self_paused( int $account_id, int $contact_id ) {
		$row = $this->query( 'SELECT contact_id,paused FROM vws_lifecycle_controls WHERE account_id=?', 'i', array( $account_id ) )['rows'][0] ?? null;
		if ( $row && ( (int) $row['contact_id'] !== $contact_id || ! in_array( (string) $row['paused'], array( '0', '1' ), true ) ) ) {
			throw new VWS_Lifecycle_Error( __( 'Account ownership history needs administrator review.', 'live-support-tickets' ), 'lifecycle_owner', 409 ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain text for escaped HTML or structured REST errors.
		return $row && '1' === (string) $row['paused'];
	}
}
