<?php
/**
 * Durable private staff conversation drafts.
 *
 * @package LiveSupportTickets
 */
defined( 'ABSPATH' ) || exit;
/** Owns private drafts, revision checks and explicit native publication. */
class VWS_Conversation_Drafts {
	const SCHEMA = '1';
	public static function labels() {
		return array(
			'Administrator access is required.'       => __( 'Administrator access is required.', 'live-support-tickets' ),
			'Back to support'                         => __( 'Back to support', 'live-support-tickets' ),
			'Conversation Drafts'                     => __( 'Conversation Drafts', 'live-support-tickets' ),
			'Could not complete the draft operation.' => __( 'Could not complete the draft operation.', 'live-support-tickets' ),
			'Department ID (optional)'                => __( 'Department ID (optional)', 'live-support-tickets' ),
			'Discard unsaved draft edits?'            => __( 'Discard unsaved draft edits?', 'live-support-tickets' ),
			'Draft list'                              => __( 'Draft list', 'live-support-tickets' ),
			'Draft message'                           => __( 'Draft message', 'live-support-tickets' ),
			'Draft published. Review the notification receipt below.' => __( 'Draft published. Review the notification receipt below.', 'live-support-tickets' ),
			'Draft reply'                             => __( 'Draft reply', 'live-support-tickets' ),
			'Draft saved. No notification was sent.'  => __( 'Draft saved. No notification was sent.', 'live-support-tickets' ),
			'Existing conversation ID (optional)'     => __( 'Existing conversation ID (optional)', 'live-support-tickets' ),
			'Message'                                 => __( 'Message', 'live-support-tickets' ),
			'New draft'                               => __( 'New draft', 'live-support-tickets' ),
			'Next page'                               => __( 'Next page', 'live-support-tickets' ),
			'No drafts found.'                        => __( 'No drafts found.', 'live-support-tickets' ),
			'Notification receipt'                    => __( 'Notification receipt', 'live-support-tickets' ),
			'Previous page'                           => __( 'Previous page', 'live-support-tickets' ),
			'Private staff drafts send no message or notification until you explicitly send them. Pending conversations retain their current status while a draft is edited.' => __( 'Private staff drafts send no message or notification until you explicitly send them. Pending conversations retain their current status while a draft is edited.', 'live-support-tickets' ),
			'Recipient'                               => __( 'Recipient', 'live-support-tickets' ),
			'Recipient contact ID'                    => __( 'Recipient contact ID', 'live-support-tickets' ),
			'Recipient email (when no contact ID)'    => __( 'Recipient email (when no contact ID)', 'live-support-tickets' ),
			'Recipient name'                          => __( 'Recipient name', 'live-support-tickets' ),
			'Reload saved draft'                      => __( 'Reload saved draft', 'live-support-tickets' ),
			'Save changes before sending. Send uses the saved revision shown when this page opened.' => __( 'Save changes before sending. Send uses the saved revision shown when this page opened.', 'live-support-tickets' ),
			'Save draft'                              => __( 'Save draft', 'live-support-tickets' ),
			'Send saved draft'                        => __( 'Send saved draft', 'live-support-tickets' ),
			'Send this saved draft and notify the conversation recipients?' => __( 'Send this saved draft and notify the conversation recipients?', 'live-support-tickets' ),
			'Sent receipts'                           => __( 'Sent receipts', 'live-support-tickets' ),
			'This draft was sent. Its receipt is retained; sending it again does not create another message or notification.' => __( 'This draft was sent. Its receipt is retained; sending it again does not create another message or notification.', 'live-support-tickets' ),
			'Your session changed. Reopen the draft with your current administrator session.' => __( 'Your session changed. Reopen the draft with your current administrator session.', 'live-support-tickets' ),
		);
	}
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vws_conversation_drafts'; }
	public static function boot() {
		self::install();
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action(
			'admin_menu',
			static function () {
				add_submenu_page( 'vw-support', __( 'Conversation Drafts', 'live-support-tickets' ), __( 'Conversation Drafts', 'live-support-tickets' ), 'manage_options', 'vws-conversation-drafts', array( __CLASS__, 'admin' ) );
			}
		);
		add_action( 'admin_post_vws_conversation_draft', array( __CLASS__, 'post' ) );
	}
	public static function install() {
		if ( get_option( 'vws_conversation_drafts_schema' ) === self::SCHEMA ) {
			return; }
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $t (
 id bigint unsigned NOT NULL AUTO_INCREMENT,
 request_key char(64) NOT NULL,
 initial_hash char(64) NOT NULL,
 author_uid bigint unsigned NOT NULL,
 recipient bigint unsigned NOT NULL,
 tid bigint unsigned NOT NULL DEFAULT 0,
 department bigint unsigned NOT NULL,
 content longtext NOT NULL,
 meta longtext NOT NULL,
 state varchar(16) NOT NULL DEFAULT 'draft',
 revision bigint unsigned NOT NULL DEFAULT 1,
 message_id bigint unsigned NOT NULL DEFAULT 0,
 notification_state varchar(16) NOT NULL DEFAULT 'none',
 created bigint unsigned NOT NULL,
 updated bigint unsigned NOT NULL,
 PRIMARY KEY  (id),
 UNIQUE KEY request_key (request_key),
 KEY state_updated (state,updated),
 KEY tid (tid)
) ENGINE=InnoDB $charset;"
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ) {
			update_option( 'vws_conversation_drafts_schema', self::SCHEMA, false ); }
	}
	private static function fail( $message, $code = 400 ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Native HTML handlers escape messages; REST/Pro handlers serialize plain JSON. The code is an integer, not output.
		throw new VWS_Conversation_Draft_Error( $message, $code ); }
	public static function guard() {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			self::fail( __( 'Administrator access is required for staff conversation drafts.', 'live-support-tickets' ), 403 ); } }
	public static function text( $in, $key, $max = 20000 ) {
		$v = $in[ $key ] ?? '';
		if ( ! is_string( $v ) || strlen( $v ) > $max ) {
			self::fail( __( 'Invalid or oversized draft text.', 'live-support-tickets' ) ); }
		return sanitize_textarea_field( $v );
	}
	public static function number( $in, $key, $fallback = 0 ) {
		$v = $in[ $key ] ?? $fallback;
		if ( '' === $v ) {
			$v = $fallback; }
		if ( ! is_int( $v ) && ( ! is_string( $v ) || ! preg_match( '/\A[0-9]{1,12}\z/', $v ) ) ) {
			self::fail( __( 'Invalid draft identifier or revision.', 'live-support-tickets' ) ); }
		if ( (int) $v < 0 ) {
			self::fail( __( 'Invalid draft identifier or revision.', 'live-support-tickets' ) );
		} return (int) $v;
	}
	private static function contact( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT id,name,contact,confirmed,uid,type FROM %i WHERE id=%d AND type=%s', $wpdb->prefix . 'vws_contacts', $id, 'email' ), ARRAY_A ); }
	private static function recipient( $args ) {
		global $wpdb;
		$id = self::number( $args, 'contact_id' );
		if ( $id ) {
			$c = self::contact( $id );
			if ( ! $c ) {
				self::fail( __( 'CRM recipient not found.', 'live-support-tickets' ), 404 );
			} return $c; }
		$email = self::text( $args, 'contact_email', 254 );
		if ( ! is_email( $email ) || strlen( $email ) > 64 ) {
			self::fail( __( 'Choose a CRM recipient or a valid email address.', 'live-support-tickets' ) ); }
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM %i WHERE type=%s AND LOWER(contact)=LOWER(%s) LIMIT 2', $wpdb->prefix . 'vws_contacts', 'email', $email ), ARRAY_A );
		if ( count( $rows ) > 1 ) {
			self::fail( __( 'More than one CRM contact has this email. Choose the exact contact ID.', 'live-support-tickets' ), 409 ); }
		if ( $rows ) {
			return self::contact( (int) $rows[0]['id'] ); }
		$name = self::text( $args, 'contact_name', 64 );
		if ( ! $wpdb->insert(
			$wpdb->prefix . 'vws_contacts',
			array(
				'uid'       => 0,
				'name'      => $name ? $name : $email,
				'contact'   => $email,
				'type'      => 'email',
				'pin'       => VWliveSupport::pinGenerate(),
				'confirmed' => 0,
				'created'   => time(),
				'meta'      => maybe_serialize( array( 'created_by' => 'staff_draft' ) ),
			)
		) ) {
			self::fail( __( 'Could not save the draft recipient.', 'live-support-tickets' ), 500 ); }
		return self::contact( (int) $wpdb->insert_id );
	}
	private static function department( $id ) {
		$options = VWliveSupport::getOptions();
		$departments = isset( $options['departments'] ) && is_array( $options['departments'] ) ? $options['departments'] : array();
		$ids = array();
		foreach ( $departments as $key => $department ) {
			if ( is_array( $department ) && ( is_int( $key ) || ( is_string( $key ) && preg_match( '/\A[0-9]{1,12}\z/', $key ) ) ) && (int) $key > 0 ) {
				$ids[] = (int) $key;
			}
		}
		if ( $id && in_array( (int) $id, $ids, true ) ) { return (int) $id; }
		if ( ! $id && $ids ) { return min( $ids ); }
		self::fail( __( 'Choose an existing CRM department.', 'live-support-tickets' ) );
	}
	private static function existing( $tid, $recipient, $lock = false ) {
		if ( ! $tid ) {
			return null;
		} global $wpdb;
		$t      = $lock ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', $wpdb->prefix . 'vws_tickets', $tid ), ARRAY_A ) : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $wpdb->prefix . 'vws_tickets', $tid ), ARRAY_A );
		$member = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE tid=%d AND cid=%d AND rep=0 LIMIT 1', $wpdb->prefix . 'vws_ticket_contacts', $tid, $recipient ) );
		if ( ! $t || ! $member || in_array( (int) $t['status'], array( 2, 4 ), true ) ) {
			self::fail( __( 'Choose an open conversation containing this recipient.', 'live-support-tickets' ), 409 );
		} return $t;
	}
	private static function raw( $id, $lock = false ) {
		global $wpdb;
		$row = $lock ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', self::table(), $id ), ARRAY_A ) : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', self::table(), $id ), ARRAY_A );
		if ( ! $row ) {
			self::fail( __( 'Conversation draft not found.', 'live-support-tickets' ), 404 );
		} return $row;
	}
	private static function output( $row ) {
		$c   = self::contact( (int) $row['recipient'] );
		$out = array();
		foreach ( array( 'id', 'author_uid', 'recipient', 'tid', 'department', 'revision', 'message_id', 'created', 'updated' ) as $k ) {
			$out[ $k ] = (int) $row[ $k ]; }
		$out['message']            = $row['content'];
		$out['state']              = $row['state'];
		$out['notification_state'] = $row['notification_state'];
		$meta                      = json_decode( $row['meta'], true );
		$out['meta']               = is_array( $meta ) ? $meta : array();
		$out['contact']            = $c ? array_intersect_key( $c, array_flip( array( 'id', 'name', 'contact', 'confirmed' ) ) ) : null;
		$out['edit_url']           = admin_url( 'admin.php?page=vws-conversation-drafts&draft=' . $out['id'] );
		return $out;
	}
	public static function get( $id ) {
		self::guard();
		return self::output( self::raw( $id ) ); }
	public static function listing( $args = array() ) {
		self::guard();
		global $wpdb;
		$state = self::text( $args, 'state', 10 );
		$state = $state ? $state : 'draft';
		if ( ! in_array( $state, array( 'draft', 'sent' ), true ) ) {
			self::fail( __( 'Invalid draft state.', 'live-support-tickets' ) ); }
		$page  = max( 1, self::number( $args, 'page', 1 ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE state=%s', self::table(), $state ) );
		$pages = max( 1, (int) ceil( $total / 10 ) );
		$page  = min( $page, $pages );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE state=%s ORDER BY updated DESC,id DESC LIMIT 10 OFFSET %d', self::table(), $state, ( $page - 1 ) * 10 ), ARRAY_A );
		return array(
			'items' => array_map( array( __CLASS__, 'output' ), $rows ),
			'total' => $total,
			'page'  => $page,
			'pages' => $pages,
		);
	}
	/**
	 * Save a private draft. Only native billing PHP callers use the shared job namespace.
	 * REST and Pro adapters always use the default actor-bound request namespace.
	 *
	 * @param array $args Validated draft fields.
	 * @param string $request_scope Internal request namespace: user or billing-job.
	 * @return array Saved draft or the existing idempotent receipt.
	 */
	public static function create( $args, $request_scope = 'user' ) {
		self::guard();
		if ( ! in_array( $request_scope, array( 'user', 'billing-job' ), true ) ) {
			self::fail( __( 'Unsupported draft request namespace.', 'live-support-tickets' ) ); }
		self::transactional();
		global $wpdb;
		$lock = 'vws_staff_draft_' . md5( self::table() );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			self::fail( __( 'Draft creation is busy. Retry the same request key.', 'live-support-tickets' ), 409 ); }
		try {
			if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
				self::fail( __( 'Could not start draft creation.', 'live-support-tickets' ), 500 ); }
			try {
				$result = self::create_locked( $args, $request_scope );
				if ( false === $wpdb->query( 'COMMIT' ) ) {
					self::fail( __( 'Draft creation outcome is uncertain. Retry the same request key.', 'live-support-tickets' ), 503 );
				} return $result; } catch ( Throwable $e ) {
				$wpdb->query( 'ROLLBACK' );
				throw $e; }
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); }
	}
	private static function create_locked( $args, $request_scope ) {
		self::guard();
		global $wpdb;
		$message = self::text( $args, 'message' );
		if ( '' === trim( $message ) ) {
			self::fail( __( 'Draft message is required.', 'live-support-tickets' ) ); }
		$key = self::text( $args, 'request_key', 100 );
		if ( ! preg_match( '/\A[A-Za-z0-9-]{12,100}\z/', $key ) ) {
			self::fail( __( 'Provide a unique draft request key.', 'live-support-tickets' ) ); }
		$initial = hash( 'sha256', wp_json_encode( $args ) );
		$owner   = 'billing-job' === $request_scope ? 'billing-job' : (string) get_current_user_id();
		$key     = hash( 'sha256', $owner . ':' . $key );
		$old     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE request_key=%s', self::table(), $key ), ARRAY_A );
		if ( $old ) {
			if ( ! hash_equals( $old['initial_hash'], $initial ) ) {
				self::fail( __( 'The draft request key was already used for different content.', 'live-support-tickets' ), 409 );
			} return self::output( $old ); }
		$recipient  = self::recipient( $args );
		$tid        = self::number( $args, 'conversation_id' );
		$ticket     = self::existing( $tid, (int) $recipient['id'] );
		$department = self::department( $ticket ? (int) $ticket['department'] : self::number( $args, 'department' ) );
		$language   = VWliveSupport::languageResolve( self::text( $args, 'language', 20 ), VWliveSupport::getOptions() );
		$meta       = array(
			'language' => $language['language'],
			'flag'     => $language['flag'],
			'source'   => self::text( $args, 'source', 400 ),
		);
		$ok         = $wpdb->insert(
			self::table(),
			array(
				'request_key'  => $key,
				'initial_hash' => $initial,
				'author_uid'   => get_current_user_id(),
				'recipient'    => $recipient['id'],
				'tid'          => $tid,
				'department'   => $department,
				'content'      => $message,
				'meta'         => wp_json_encode( $meta ),
				'created'      => time(),
				'updated'      => time(),
			)
		);
		if ( ! $ok ) {
			$old = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE request_key=%s', self::table(), $key ), ARRAY_A );
			if ( $old && hash_equals( $old['initial_hash'], $initial ) ) {
				return self::output( $old );
			} self::fail( __( 'Conversation draft could not be saved.', 'live-support-tickets' ), 409 ); }
		return self::get( (int) $wpdb->insert_id );
	}
	public static function update( $id, $args ) {
		self::guard();
		global $wpdb;
		$row      = self::raw( $id );
		$revision = self::number( $args, 'expected_revision' );
		$message  = self::text( $args, 'message' );
		if ( '' === trim( $message ) ) {
			self::fail( __( 'Draft message is required.', 'live-support-tickets' ) ); }
		if ( 'draft' !== $row['state'] || (int) $row['revision'] !== $revision ) {
			self::fail( __( 'The draft changed or was already sent. Reload before editing.', 'live-support-tickets' ), 409 ); }
		$ok = $wpdb->query( $wpdb->prepare( "UPDATE %i SET content=%s,updated=%d,revision=revision+1 WHERE id=%d AND revision=%d AND state='draft'", self::table(), $message, time(), $id, $revision ) );
		if ( 1 !== $ok ) {
			self::fail( __( 'The draft changed. Reload before editing.', 'live-support-tickets' ), 409 );
		} return self::get( $id );
	}
	private static function actor_contact() {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE uid=%d AND type=%s ORDER BY id LIMIT 1', $wpdb->prefix . 'vws_contacts', get_current_user_id(), 'email' ) );
		if ( $id ) {
			return (int) $id;
		} $u = wp_get_current_user();
		if ( ! $wpdb->insert(
			$wpdb->prefix . 'vws_contacts',
			array(
				'uid'       => $u->ID,
				'name'      => $u->display_name,
				'contact'   => $u->user_email,
				'type'      => 'email',
				'pin'       => VWliveSupport::pinGenerate(),
				'confirmed' => time(),
				'created'   => time(),
				'meta'      => maybe_serialize(
					array(
						'representative' => true,
						'created_by'     => 'staff_draft_sender',
					)
				),
			)
		) ) {
			self::fail( __( 'Could not identify the sending administrator.', 'live-support-tickets' ), 500 );
		} return (int) $wpdb->insert_id;
	}
	private static function transactional() {
		global $wpdb;
		$tables  = array( self::table(), $wpdb->prefix . 'vws_tickets', $wpdb->prefix . 'vws_messages', $wpdb->prefix . 'vws_ticket_contacts', $wpdb->prefix . 'vws_contacts' );
		$marks   = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
		$engines = $wpdb->get_col( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s,%s,%s,%s)', $tables[0], $tables[1], $tables[2], $tables[3], $tables[4] ) );
		if ( count( $engines ) !== count( $tables ) || array_filter( $engines, static fn( $e ) => strtolower( $e ) !== 'innodb' ) ) {
			self::fail( __( 'Draft sending requires transactional CRM tables. Ask the site administrator to review database storage.', 'live-support-tickets' ), 409 ); }
	}
	public static function publish( $id, $revision ) {
		self::guard();
		self::transactional();
		global $wpdb;
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			self::fail( __( 'Could not start draft publication.', 'live-support-tickets' ), 500 ); }
		try {
			$row = self::raw( $id, true );
			if ( 'sent' === $row['state'] ) {
				$wpdb->query( 'ROLLBACK' );
				return self::output( $row ); }
			if ( (int) $row['revision'] !== (int) $revision ) {
				self::fail( __( 'The draft changed. Reload and review before sending.', 'live-support-tickets' ), 409 ); }
			$recipient = self::contact( (int) $row['recipient'] );
			if ( ! $recipient ) {
				self::fail( __( 'CRM recipient not found.', 'live-support-tickets' ), 404 ); }
			$sender = self::actor_contact();
			if ( $sender === (int) $recipient['id'] ) {
				self::fail( __( 'Choose a different recipient for this staff message.', 'live-support-tickets' ) ); }
			$tid    = (int) $row['tid'];
			$ticket = self::existing( $tid, (int) $recipient['id'], true );
			$status = ! empty( $recipient['confirmed'] ) || ( $tid && VWS_Conversation_Status::has_confirmed_participant( $tid ) ) ? 1 : 6;
			if ( ! $tid ) {
				if ( ! $wpdb->insert(
					$wpdb->prefix . 'vws_tickets',
					array(
						'department' => self::department( (int) $row['department'] ),
						'type'       => 0,
						'site'       => 0,
						'content'    => 0,
						'creator'    => 0,
						'created'    => time(),
						'updated'    => time(),
						'status'     => $status,
						'meta'       => maybe_serialize(
							array(
								'created_by' => 'staff_draft',
								'draft_id'   => (int) $id,
							)
						),
					)
				) ) {
					self::fail( __( 'Could not create the conversation.', 'live-support-tickets' ), 500 );
				} $tid = (int) $wpdb->insert_id; }
			foreach ( array( array( (int) $recipient['id'], 0 ), array( $sender, 1 ) ) as $member ) {
				$found = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE tid=%d AND cid=%d LIMIT 1', $wpdb->prefix . 'vws_ticket_contacts', $tid, $member[0] ) );
				if ( ! $found && ! $wpdb->insert(
					$wpdb->prefix . 'vws_ticket_contacts',
					array(
						'tid'    => $tid,
						'cid'    => $member[0],
						'rep'    => $member[1],
						'pin'    => VWliveSupport::pinGenerate(),
						'status' => 0,
						'meta'   => '',
					)
				) ) {
					self::fail( __( 'Could not save conversation membership.', 'live-support-tickets' ), 500 ); }
			}
			$meta = json_decode( $row['meta'], true );
			$meta = is_array( $meta ) ? $meta : array();
			if ( ! $wpdb->insert(
				$wpdb->prefix . 'vws_messages',
				array(
					'tid'     => $tid,
					'cid'     => $sender,
					'content' => $row['content'],
					'meta'    => maybe_serialize( $meta ),
					'created' => time(),
					'status'  => 0,
				)
			) ) {
				self::fail( __( 'Could not send the draft message.', 'live-support-tickets' ), 500 );
			} $mid = (int) $wpdb->insert_id;
			if ( false === $wpdb->update(
				$wpdb->prefix . 'vws_tickets',
				array(
					'updated' => time(),
					'status'  => $status,
				),
				array( 'id' => $tid )
			) || false === $wpdb->update( $wpdb->prefix . 'vws_contacts', array( 'lmessage' => time() ), array( 'id' => $sender ) ) ) {
				self::fail( __( 'Could not update the conversation.', 'live-support-tickets' ), 500 ); }
			if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET tid=%d,message_id=%d,state='sent',notification_state='pending',updated=%d,revision=revision+1 WHERE id=%d AND state='draft' AND revision=%d", self::table(), $tid, $mid, time(), $id, $revision ) ) ) {
				self::fail( __( 'The draft changed before sending.', 'live-support-tickets' ), 409 ); }
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				self::fail( __( 'Publication outcome is uncertain. Review the draft receipt before trying again.', 'live-support-tickets' ), 503 ); }
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw $e; }
		// Only committed publication can claim one notification attempt; duplicate sends return the receipt above.
		if ( 1 === $wpdb->query( $wpdb->prepare( "UPDATE %i SET notification_state='sending' WHERE id=%d AND notification_state='pending'", self::table(), $id ) ) ) {
			try {
				$result = VWliveSupport::site_manager_notify_message(
					array(),
					array(
						'conversation_id'   => $tid,
						'message_id'        => $mid,
						'sender_contact_id' => $sender,
						'message'           => $row['content'],
						'draft'             => false,
					)
				);
				$state  = ! empty( $result['errors'] ) || ! empty( $result['error'] ) ? 'failed' : 'sent';
			} catch ( Throwable $e ) {
				$state = 'unknown'; }
			$wpdb->update( self::table(), array( 'notification_state' => $state ), array( 'id' => $id ) );
		}
		return self::get( $id );
	}
	public static function routes() {
		register_rest_route(
			'vws-conversations/v1',
			'/drafts',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( __CLASS__, 'native_permission' ),
					'callback'            => static fn( $r ) => self::rest( 'list', $r ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'native_permission' ),
					'callback'            => static fn( $r ) => self::rest( 'create', $r ),
				),
			)
		);
		register_rest_route(
			'vws-conversations/v1',
			'/drafts/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => array( __CLASS__, 'native_permission' ),
					'callback'            => static fn( $r ) => self::rest( 'get', $r ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => array( __CLASS__, 'native_permission' ),
					'callback'            => static fn( $r ) => self::rest( 'update', $r ),
				),
			)
		);
		register_rest_route(
			'vws-conversations/v1',
			'/drafts/(?P<id>\d+)/send',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'native_permission' ),
				'callback'            => static fn( $r ) => self::rest( 'send', $r ),
			)
		);
	}
	public static function native_permission( $request ) {
		if ( ! current_user_can( 'manage_options' ) || ! get_current_user_id() || (int) wp_validate_auth_cookie( '', 'logged_in' ) !== get_current_user_id() || ! wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ), 'wp_rest' ) ) {
			return new WP_Error( 'vws_draft_forbidden', __( 'Use a signed-in administrator session to manage staff drafts.', 'live-support-tickets' ), array( 'status' => 403 ) );
		} return true;
	}
	public static function rest( $op, $r ) {
		try {
			$in = $r->get_json_params();
			$in = is_array( $in ) ? $in : $r->get_params();
			$id = self::number( $r->get_params(), 'id' );
			switch ( $op ) {
				case 'list':
					$result = self::listing( $in );
					break;
				case 'create':
					$result = self::create( $in );
					break;
				case 'get':
					$result = self::get( $id );
					break;
				case 'update':
					$result = self::update( $id, $in );
					break;
				default:
					$result = self::publish( $id, self::number( $in, 'expected_revision' ) ); }
			$response = new WP_REST_Response( $result );
			$response->header( 'Cache-Control', 'private, no-store' );
			return $response;
		} catch ( VWS_Conversation_Draft_Error $e ) {
			return new WP_Error( 'vws_draft_error', $e->getMessage(), array( 'status' => $e->getCode() ? $e->getCode() : 400 ) );
		} catch ( Throwable $e ) {
			return new WP_Error( 'vws_draft_failed', __( 'Draft operation failed. Review the current saved draft before retrying.', 'live-support-tickets' ), array( 'status' => 500 ) ); }
	}
	public static function post() {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Administrator access is required for staff conversation drafts.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'vws_conversation_draft' );
		$in = wp_unslash( $_POST );
		$id = 0;
		try {
			$id = self::number( $in, 'id' );
			if ( ! in_array( $in['operation'] ?? '', array( 'save', 'send' ), true ) ) {
				self::fail( __( 'Unknown draft operation.', 'live-support-tickets' ) );
			} if ( ( $in['operation'] ?? '' ) === 'send' ) {
				if ( self::text( $in, 'message' ) !== self::get( $id )['message'] ) {
					self::fail( __( 'Save your changes before sending this draft.', 'live-support-tickets' ), 409 );
				} self::publish( $id, self::number( $in, 'expected_revision' ) );
			} elseif ( $id ) {
				self::update( $id, $in );
			} else {
				$row = self::create( $in );
				$id  = $row['id']; }
		} catch ( VWS_Conversation_Draft_Error $e ) {
			set_transient( 'vws_draft_notice_' . get_current_user_id(), $e->getMessage(), 60 ); } catch ( Throwable $e ) {
			set_transient( 'vws_draft_notice_' . get_current_user_id(), __( 'Draft operation failed. Review the current saved draft before retrying.', 'live-support-tickets' ), 60 ); }
			wp_safe_redirect( admin_url( 'admin.php?page=vws-conversation-drafts&draft=' . $id ) );
			exit;
	}
	public static function admin() {
		self::guard();
		$id = isset( $_GET['draft'] ) && is_string( $_GET['draft'] ) ? absint( $_GET['draft'] ) : 0;
		echo '<div class="wrap"><h1>' . esc_html__( 'Conversation Drafts', 'live-support-tickets' ) . '</h1><p>' . esc_html__( 'Private staff drafts send no message or notification until you explicitly send them. Pending conversations retain their current status while a draft is edited.', 'live-support-tickets' ) . '</p><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=vws-conversation-drafts' ) ) . '">' . esc_html__( 'Draft list', 'live-support-tickets' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=vws-conversation-drafts&new=1' ) ) . '">' . esc_html__( 'New draft', 'live-support-tickets' ) . '</a></p>';
		$notice = get_transient( 'vws_draft_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'vws_draft_notice_' . get_current_user_id() );
			echo '<p class="notice notice-error">' . esc_html( $notice ) . '</p>'; }
		try {
			if ( $id || isset( $_GET['new'] ) ) {
				$d = $id ? self::get( $id ) : null;
				if ( $d ) {
					echo '<p>' . esc_html( $d['contact']['name'] ?? '' ) . ' / ' . esc_html( $d['contact']['contact'] ?? '' ) . '</p>'; }
				if ( $d && 'sent' === $d['state'] ) {
					echo '<p>' . esc_html__( 'This draft was sent. Its receipt is retained; sending it again does not create another message or notification.', 'live-support-tickets' ) . '</p><p>' . esc_html( $d['notification_state'] ) . '</p><pre style="white-space:pre-wrap">' . esc_html( $d['message'] ) . '</pre>'; } else {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					wp_nonce_field( 'vws_conversation_draft' );
					foreach ( array(
						'action'            => 'vws_conversation_draft',
						'id'                => $id,
						'expected_revision' => $d['revision'] ?? 0,
						'request_key'       => wp_generate_uuid4(),
					) as $k => $v ) {
						echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">'; }
					if ( ! $d ) {
						foreach ( array(
							'contact_id'      => __( 'Recipient contact ID', 'live-support-tickets' ),
							'contact_email'   => __( 'Recipient email (when no contact ID)', 'live-support-tickets' ),
							'contact_name'    => __( 'Recipient name', 'live-support-tickets' ),
							'conversation_id' => __( 'Existing conversation ID (optional)', 'live-support-tickets' ),
							'department'      => __( 'Department ID (optional)', 'live-support-tickets' ),
						) as $k => $label ) {
							echo '<p><label>' . esc_html( $label ) . '<br><input class="regular-text" name="' . esc_attr( $k ) . '"></label></p>'; }
					}
					echo '<p><label>' . esc_html__( 'Draft message', 'live-support-tickets' ) . '<br><textarea class="large-text" name="message" rows="12">' . esc_textarea( $d['message'] ?? '' ) . '</textarea></label></p><button class="button button-primary" name="operation" value="save">' . esc_html__( 'Save draft', 'live-support-tickets' ) . '</button>';
					if ( $d ) {
						echo ' <button class="button" name="operation" value="send">' . esc_html__( 'Send saved draft', 'live-support-tickets' ) . '</button><p>' . esc_html__( 'Save changes before sending. Send uses the saved revision shown when this page opened.', 'live-support-tickets' ) . '</p>';
					} echo '</form>'; }
			} else {
				$list = self::listing( array( 'page' => isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1 ) );
				echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Recipient', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Message', 'live-support-tickets' ) . '</th></tr></thead><tbody>';
				foreach ( $list['items'] as $d ) {
					echo '<tr><td><a href="' . esc_url( $d['edit_url'] ) . '">' . esc_html( $d['contact']['name'] ?? '' ) . '</a></td><td>' . esc_html( mb_substr( $d['message'], 0, 180 ) ) . '</td></tr>';
				} echo '</tbody></table>';
				foreach ( array(
					-1 => __( 'Previous page', 'live-support-tickets' ),
					1  => __( 'Next page', 'live-support-tickets' ),
				) as $delta => $label ) {
					$n = $list['page'] + $delta;
					if ( $n > 0 && $n <= $list['pages'] ) {
						echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=vws-conversation-drafts&paged=' . $n ) ) . '">' . esc_html( $label ) . '</a> '; }
				}
			}
		} catch ( VWS_Conversation_Draft_Error $e ) {
			echo '<p>' . esc_html( $e->getMessage() ) . '</p>';
		} echo '</div>';
	}
}
