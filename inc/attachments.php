<?php
namespace VideoWhisper\LiveSupport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Private attachment storage. Paths supplied by clients are never accepted. */
trait Attachments {
	/** This storage is local and already checked to be outside public roots. */
	static function attachmentFilesystem() {
		if ( ! class_exists( '\\WP_Filesystem_Direct' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}
		return new \WP_Filesystem_Direct( false );
	}
	static function attachmentPrivateRoot( $create = false ) {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$home = get_home_path();
		$root = apply_filters( 'vwls_attachment_storage_directory', dirname( untrailingslashit( $home ) ) . '/vw-support-attachments/site-' . get_current_blog_id() );
		if ( ! is_string( $root ) || '' === $root || is_link( $root ) ) {
			return false;
		}
		if ( $create && ! is_dir( $root ) && ! wp_mkdir_p( $root ) ) {
			return false;
		}
		$real = realpath( $root );
		if ( ! $real || ! is_dir( $real ) ) {
			return false;
		}
		$uploads = wp_get_upload_dir();
		$document_root = isset( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ? wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) : '';
		$public = array( ABSPATH, $home, $uploads['basedir'] ?? '', $document_root );
		$normalized = trailingslashit( wp_normalize_path( $real ) );
		foreach ( $public as $path ) {
			$public_real = $path ? realpath( $path ) : false;
			if ( $public_real && strpos( $normalized, trailingslashit( wp_normalize_path( $public_real ) ) ) === 0 ) {
				return false;
			}
		}
		return $real;
	}

	/** Store directly outside web roots, including WordPress's intermediate upload. */
	static function attachmentStoreUpload( $file ) {
		$root = self::attachmentPrivateRoot( true );
		if ( ! $root || ! wp_is_writable( $root ) ) {
			return new \WP_Error( 'vws_private_storage', __( 'Private attachment storage is not writable outside the web root.', 'live-support-tickets' ) );
		}
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$directory = static function ( $upload ) use ( $root ) {
			$upload['path'] = $root;
			$upload['basedir'] = $root;
			$upload['url'] = '';
			$upload['baseurl'] = '';
			$upload['subdir'] = '';
			return $upload;
		};
		add_filter( 'upload_dir', $directory );
		try {
			$result = wp_handle_upload( $file, array(
				'test_form' => false,
				'unique_filename_callback' => static function ( $dir, $name, $ext ) {
					return bin2hex( random_bytes( 24 ) ) . strtolower( $ext );
				},
			) );
		} finally {
			remove_filter( 'upload_dir', $directory );
		}
		if ( ! is_array( $result ) || isset( $result['error'] ) || empty( $result['file'] ) ) {
			return new \WP_Error( 'vws_attachment_upload', __( 'The attachment could not be stored.', 'live-support-tickets' ) );
		}
		$key = basename( $result['file'] );
		$path = self::attachmentPrivatePath( $key );
		if ( ! $path ) {
			return new \WP_Error( 'vws_attachment_upload', __( 'The attachment could not be stored.', 'live-support-tickets' ) );
		}
		if ( ! self::attachmentFilesystem()->chmod( $path, 0600 ) ) {
			wp_delete_file( $path );
			return new \WP_Error( 'vws_attachment_upload', __( 'The attachment could not be protected.', 'live-support-tickets' ) );
		}
		return array( 'key' => $key, 'size' => filesize( $path ), 'name' => sanitize_file_name( $file['name'] ) );
	}

	/** Resolve only server-generated keys, rejecting traversal and symlinks. */
	static function attachmentPrivatePath( $key ) {
		if ( ! is_string( $key ) || ! preg_match( '/\A[a-f0-9]{48}\.[a-z0-9]{1,8}\z/', $key ) ) {
			return false;
		}
		$root = self::attachmentPrivateRoot();
		if ( ! $root ) {
			return false;
		}
		$path = $root . DIRECTORY_SEPARATOR . $key;
		if ( is_link( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		$real = realpath( $path );
		return $real && dirname( $real ) === $root ? $real : false;
	}

	/** Inventory referenced private files without treating repeated references as extra files. */
	static function attachmentPrivateInventory( $ticket_id = 0 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'vws_messages';
		$result = array( 'files' => 0, 'bytes' => 0, 'complete' => true, 'tickets' => array() );
		$seen = array();
		$last_id = 0;
		$scanned = 0;
		do {
			if ( $ticket_id ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,tid,meta FROM `$table` WHERE id>%d AND tid=%d AND meta LIKE %s ORDER BY id LIMIT 500", $last_id, $ticket_id, '%' . $wpdb->esc_like( '_private_key' ) . '%' ) );
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,tid,meta FROM `$table` WHERE id>%d AND meta LIKE %s ORDER BY id LIMIT 500", $last_id, '%' . $wpdb->esc_like( '_private_key' ) . '%' ) );
			}
			if ( ! is_array( $rows ) || $wpdb->last_error ) {
				$result['complete'] = false;
				break;
			}
			foreach ( $rows as $row ) {
				$last_id = (int) $row->id;
				if ( ++$scanned > 100000 ) {
					$result['complete'] = false;
					return $result;
				}
				$meta = self::accessDecodeArray( $row->meta );
				$items = isset( $meta['files'] ) && is_array( $meta['files'] ) ? $meta['files'] : array();
				if ( isset( $meta['_private_recording'] ) && is_array( $meta['_private_recording'] ) ) $items[] = $meta['_private_recording'];
				foreach ( $items as $item ) {
					$key = is_array( $item ) && is_string( $item['_private_key'] ?? null ) ? $item['_private_key'] : '';
					if ( ! $key ) continue;
					$path = self::attachmentPrivatePath( $key );
					if ( ! $path ) {
						$result['complete'] = false;
						continue;
					}
					$result['tickets'][ (int) $row->tid ] = true;
					if ( isset( $seen[ $key ] ) ) continue;
					$size = filesize( $path );
					if ( false === $size ) {
						$result['complete'] = false;
						continue;
					}
					$seen[ $key ] = true;
					$result['files']++;
					$result['bytes'] += $size;
				}
			}
		} while ( count( $rows ) === 500 );
		return $result;
	}

	static function attachmentCombinedInventory( $root, $ticket_id = 0 ) {
		$legacy = self::attachmentInventory( $root, $ticket_id );
		$private = self::attachmentPrivateInventory( $ticket_id );
		return array(
			'files' => $legacy['files'] + $private['files'],
			'bytes' => $legacy['bytes'] + $private['bytes'],
			'complete' => $legacy['complete'] && $private['complete'],
			'tickets' => $legacy['tickets'] + $private['tickets'],
		);
	}

	/** Resolve a legacy URL only when it belongs to the selected ticket's upload tree. */
	static function attachmentLegacyPath( $url, $ticket_id, $options ) {
		if ( ! is_string( $url ) || empty( $options['uploadsPath'] ) || ! is_string( $options['uploadsPath'] ) || is_link( $options['uploadsPath'] ) ) return false;
		$root = realpath( $options['uploadsPath'] );
		if ( ! $root || ! is_dir( $root ) ) return false;
		$base = trailingslashit( self::path2url( $root ) );
		if ( strpos( $url, $base ) !== 0 ) return false;
		$relative = substr( $url, strlen( $base ) );
		if ( ! preg_match( '/\A([1-9][0-9]*)\/([1-9][0-9]*)\/([^\/\\\\]+)\z/u', $relative, $matches ) || (int) $matches[1] !== (int) $ticket_id || in_array( $matches[3], array( '.', '..' ), true ) ) return false;
		$path = $root . DIRECTORY_SEPARATOR . $relative;
		if ( is_link( $path ) || is_link( dirname( $path ) ) || is_link( dirname( dirname( $path ) ) ) ) return false;
		$real = realpath( $path );
		if ( ! $real || ! is_file( $real ) || ! is_readable( $real ) || strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $root ) ) ) !== 0 ) return false;
		$stat = stat( $real );
		return $stat && (int) $stat['nlink'] === 1 ? $real : false;
	}

	/** Migrate one ticket atomically; retain verified originals in private backup storage. */
	static function attachmentMigrateTicket( $ticket_id ) {
		global $wpdb;
		$ticket_id = absint( $ticket_id );
		$table = $wpdb->prefix . 'vws_messages';
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		if ( ! $ticket_id || 'INNODB' !== strtoupper( (string) $engine ) ) return new \WP_Error( 'vws_migrate_engine', __( 'Migration requires a transactional messages table.', 'live-support-tickets' ) );
		$root = self::attachmentPrivateRoot( true );
		if ( ! $root || ! wp_is_writable( $root ) ) return new \WP_Error( 'vws_migrate_root', __( 'Private attachment storage is not writable outside the web root.', 'live-support-tickets' ) );
		$backup_dir = $root . '/backups';
		if ( is_link( $backup_dir ) || ( ! is_dir( $backup_dir ) && ! wp_mkdir_p( $backup_dir ) ) || dirname( (string) realpath( $backup_dir ) ) !== $root || ! wp_is_writable( $backup_dir ) ) return new \WP_Error( 'vws_migrate_backup', __( 'The private attachment backup directory is unavailable.', 'live-support-tickets' ) );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) return new \WP_Error( 'vws_migrate_db', __( 'Could not start the migration transaction.', 'live-support-tickets' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,meta FROM `$table` WHERE tid=%d ORDER BY id LIMIT 1001 FOR UPDATE", $ticket_id ) );
		if ( ! is_array( $rows ) || $wpdb->last_error || count( $rows ) > 1000 ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'vws_migrate_rows', __( 'The ticket could not be scanned or exceeds the migration message limit.', 'live-support-tickets' ) );
		}
		$options = self::getOptions();
		$sources = array();
		$updates = array();
		$error = '';
		$register = static function ( $url ) use ( &$sources, $ticket_id, $options, &$error ) {
			$path = self::attachmentLegacyPath( $url, $ticket_id, $options );
			if ( ! $path ) return false;
			if ( ! isset( $sources[ $path ] ) ) {
				$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
				if ( ! preg_match( '/\A[a-z0-9]{1,8}\z/', $extension ) ) {
					$error = __( 'A legacy attachment has an unsupported filename.', 'live-support-tickets' );
					return false;
				}
				$sources[ $path ] = array( 'key' => bin2hex( random_bytes( 24 ) ) . '.' . $extension, 'url' => $url, 'size' => filesize( $path ) );
			}
			return $sources[ $path ];
		};
		foreach ( $rows as $row ) {
			$meta = self::accessDecodeArray( $row->meta );
			$changed = false;
			if ( isset( $meta['files'] ) && is_array( $meta['files'] ) ) {
				foreach ( $meta['files'] as &$item ) {
					if ( ! is_array( $item ) || ! empty( $item['_private_key'] ) || empty( $item['file_url'] ) ) continue;
					foreach ( array( 'picture', 'video', 'audio' ) as $alias ) {
						if ( ! empty( $item[ $alias ] ) && $item[ $alias ] !== $item['file_url'] ) $error = __( 'An attachment has different media references and needs manual review.', 'live-support-tickets' );
					}
					$source = $register( $item['file_url'] );
					if ( ! $source ) continue;
					$ext = strtolower( pathinfo( $source['key'], PATHINFO_EXTENSION ) );
					$item['kind'] = in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif' ), true ) ? 'picture' : ( in_array( $ext, array( 'mp4', 'webm' ), true ) ? 'video' : ( in_array( $ext, array( 'mp3', 'ogg', 'opus' ), true ) ? 'audio' : 'file' ) );
					$item['_private_key'] = $source['key'];
					unset( $item['file_url'], $item['picture'], $item['video'], $item['audio'] );
					$changed = true;
				}
				unset( $item );
			}
			foreach ( array( 'audio', 'video', 'picture' ) as $kind ) {
				if ( empty( $meta[ $kind ] ) || ! is_string( $meta[ $kind ] ) ) continue;
				$source = $register( $meta[ $kind ] );
				if ( ! $source ) continue;
				if ( ! empty( $meta['_private_recording'] ) ) { $error = __( 'A message has multiple recordings and needs manual review.', 'live-support-tickets' ); break; }
				$meta['_private_recording'] = array( '_private_key' => $source['key'], 'kind' => $kind, 'file_name' => sanitize_file_name( basename( $source['url'] ) ) );
				unset( $meta[ $kind ] );
				$changed = true;
			}
			if ( $changed ) {
				$meta['_attachment_migration'] = array( 'time' => time(), 'user_id' => get_current_user_id() );
				$updates[] = array( 'id' => (int) $row->id, 'old' => $row->meta, 'new' => maybe_serialize( $meta ) );
			}
		}
		$total_bytes = array_sum( array_column( $sources, 'size' ) );
		if ( count( $sources ) > 100 || $total_bytes > 536870912 ) $error = __( 'The ticket exceeds the per-run migration limit of 100 files or 512 MB.', 'live-support-tickets' );
		foreach ( $sources as $source ) {
			$like = '%' . $wpdb->esc_like( $source['url'] ) . '%';
			$references = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table` WHERE (tid<>%d AND meta LIKE %s) OR content LIKE %s", $ticket_id, $like, $like ) );
			if ( $wpdb->last_error || (int) $references > 0 ) $error = __( 'A legacy file is referenced elsewhere and needs manual review.', 'live-support-tickets' );
			foreach ( $rows as $row ) {
				$after = $row->meta;
				foreach ( $updates as $update ) if ( $update['id'] === (int) $row->id ) { $after = $update['new']; break; }
				if ( strpos( (string) $after, $source['url'] ) !== false ) $error = __( 'A legacy file has an unsupported reference and needs manual review.', 'live-support-tickets' );
			}
		}
		if ( $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'vws_migrate_review', $error );
		}
		$copies = array();
		foreach ( $sources as $path => $source ) {
			$backup = $backup_dir . '/' . $source['key'];
			$private = $root . '/' . $source['key'];
			$hash = hash_file( 'sha256', $path );
			if ( ! $hash || file_exists( $backup ) || file_exists( $private ) || ! copy( $path, $backup ) || ! self::attachmentFilesystem()->chmod( $backup, 0600 ) || hash_file( 'sha256', $backup ) !== $hash || ! copy( $backup, $private ) || ! self::attachmentFilesystem()->chmod( $private, 0600 ) || hash_file( 'sha256', $private ) !== $hash ) {
				if ( file_exists( $private ) ) wp_delete_file( $private );
				$error = __( 'A private attachment or backup could not be verified.', 'live-support-tickets' );
				break;
			}
			$manifest = wp_json_encode( array( 'ticket_id' => $ticket_id, 'original_path' => $path, 'sha256' => $hash, 'time' => time(), 'user_id' => get_current_user_id() ) );
			if ( ! $manifest || false === file_put_contents( $backup . '.json', $manifest, LOCK_EX ) || ! self::attachmentFilesystem()->chmod( $backup . '.json', 0600 ) ) {
				wp_delete_file( $private );
				$error = __( 'The private backup record could not be written.', 'live-support-tickets' );
				break;
			}
			$copies[] = array( 'source' => $path, 'backup' => $backup, 'private' => $private, 'hash' => $hash, 'url' => $source['url'] );
		}
		if ( ! $error ) foreach ( $updates as $update ) {
			if ( 1 !== $wpdb->update( $table, array( 'meta' => $update['new'] ), array( 'id' => $update['id'], 'meta' => $update['old'] ), array( '%s' ), array( '%d', '%s' ) ) ) {
				$error = __( 'Message metadata changed during migration.', 'live-support-tickets' );
				break;
			}
		}
		if ( ! $error && false === $wpdb->query( 'COMMIT' ) ) $error = __( 'The migration transaction could not be confirmed. Private copies and backups were retained for review.', 'live-support-tickets' );
		if ( $error ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'vws_migrate_failed', $error );
		}
		// Commit references before removing public originals: a crash must not break messages.
		foreach ( $copies as $copy ) {
			$like = '%' . $wpdb->esc_like( $copy['url'] ) . '%';
			$references = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table` WHERE meta LIKE %s OR content LIKE %s", $like, $like ) );
			if ( $wpdb->last_error || (int) $references > 0 || ! is_file( $copy['source'] ) || hash_file( 'sha256', $copy['source'] ) !== $copy['hash'] || ! self::attachmentFilesystem()->delete( $copy['source'], false, 'f' ) ) {
				return new \WP_Error( 'vws_migrate_cleanup', __( 'Messages were migrated, but a public original changed or could not be removed. Review legacy storage; the private backup was retained.', 'live-support-tickets' ) );
			}
		}
		return count( $copies );
	}

	/** Remove references first; delete a private file only if no message still refers to it. */
	static function attachmentRemoveTicket( $ticket_id ) {
		global $wpdb;
		$ticket_id = absint( $ticket_id );
		$table = $wpdb->prefix . 'vws_messages';
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
		if ( ! $ticket_id || 'INNODB' !== strtoupper( (string) $engine ) ) return new \WP_Error( 'vws_remove_engine', __( 'Attachment removal requires a transactional messages table.', 'live-support-tickets' ) );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) return new \WP_Error( 'vws_remove_db', __( 'Could not start the removal transaction.', 'live-support-tickets' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,meta FROM `$table` WHERE tid=%d ORDER BY id LIMIT 1001 FOR UPDATE", $ticket_id ) );
		if ( ! is_array( $rows ) || $wpdb->last_error || count( $rows ) > 1000 ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'vws_remove_rows', __( 'The ticket could not be scanned or exceeds the removal message limit.', 'live-support-tickets' ) );
		}
		$keys = array();
		$updated = 0;
		foreach ( $rows as $row ) {
			$meta = self::accessDecodeArray( $row->meta );
			$changed = 0;
			if ( isset( $meta['files'] ) && is_array( $meta['files'] ) ) {
				foreach ( $meta['files'] as $index => $item ) {
					$key = is_array( $item ) && is_string( $item['_private_key'] ?? null ) ? $item['_private_key'] : '';
					if ( ! $key || ! preg_match( '/\A[a-f0-9]{48}\.[a-z0-9]{1,8}\z/', $key ) ) continue;
					$keys[ $key ] = true;
					unset( $meta['files'][ $index ] );
					$changed++;
				}
				$meta['files'] = array_values( $meta['files'] );
			}
			$recording = $meta['_private_recording'] ?? null;
			$key = is_array( $recording ) && is_string( $recording['_private_key'] ?? null ) ? $recording['_private_key'] : '';
			if ( $key && preg_match( '/\A[a-f0-9]{48}\.[a-z0-9]{1,8}\z/', $key ) ) {
				$keys[ $key ] = true;
				unset( $meta['_private_recording'] );
				$changed++;
			}
			if ( ! $changed ) continue;
			$meta['_attachment_removed'] = array( 'time' => time(), 'user_id' => get_current_user_id(), 'count' => $changed );
			if ( 1 !== $wpdb->update( $table, array( 'meta' => maybe_serialize( $meta ) ), array( 'id' => (int) $row->id, 'meta' => $row->meta ), array( '%s' ), array( '%d', '%s' ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new \WP_Error( 'vws_remove_changed', __( 'Message metadata changed during attachment removal.', 'live-support-tickets' ) );
			}
			$updated++;
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'vws_remove_commit', __( 'The removal transaction could not be committed.', 'live-support-tickets' ) );
		}
		$deleted = 0;
		$retained = 0;
		foreach ( array_keys( $keys ) as $key ) {
			$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table` WHERE meta LIKE %s", '%' . $wpdb->esc_like( $key ) . '%' ) );
			$path = self::attachmentPrivatePath( $key );
			if ( $wpdb->last_error || (int) $count > 0 || ( $path && ! self::attachmentFilesystem()->delete( $path, false, 'f' ) ) ) {
				$retained++;
			} elseif ( $path ) {
				$deleted++;
			}
		}
		return array( 'messages' => $updated, 'deleted' => $deleted, 'retained' => $retained );
	}

	/** Retry public-copy cleanup using verified migration manifests and backups. */
	static function attachmentCleanupTicket( $ticket_id ) {
		global $wpdb;
		$ticket_id = absint( $ticket_id );
		$root = self::attachmentPrivateRoot();
		$backup_dir = $root ? $root . '/backups' : '';
		if ( ! $ticket_id || ! $backup_dir || is_link( $backup_dir ) || ! is_dir( $backup_dir ) || dirname( (string) realpath( $backup_dir ) ) !== $root ) return new \WP_Error( 'vws_cleanup_root', __( 'The private backup directory is unavailable.', 'live-support-tickets' ) );
		$options = self::getOptions();
		$table = $wpdb->prefix . 'vws_messages';
		$removed = 0;
		$review = 0;
		$scanned = 0;
		try {
			foreach ( new \DirectoryIterator( $backup_dir ) as $manifest_file ) {
				if ( $manifest_file->isDot() || $manifest_file->isLink() || ! $manifest_file->isFile() || ! preg_match( '/\A([a-f0-9]{48}\.[a-z0-9]{1,8})\.json\z/', $manifest_file->getFilename(), $match ) ) continue;
				if ( ++$scanned > 100000 ) return new \WP_Error( 'vws_cleanup_limit', __( 'The backup scan limit was reached; review remaining files manually.', 'live-support-tickets' ) );
				if ( $manifest_file->getSize() > 4096 ) { $review++; continue; }
				$manifest = json_decode( file_get_contents( $manifest_file->getPathname() ), true );
				if ( ! is_array( $manifest ) || (int) ( $manifest['ticket_id'] ?? 0 ) !== $ticket_id ) continue;
				$source = $manifest['original_path'] ?? '';
				$hash = $manifest['sha256'] ?? '';
				$backup = $backup_dir . '/' . $match[1];
				if ( ! is_string( $source ) || ! is_string( $hash ) || ! preg_match( '/\A[a-f0-9]{64}\z/', $hash ) || is_link( $backup ) || ! is_file( $backup ) || hash_file( 'sha256', $backup ) !== $hash ) { $review++; continue; }
				if ( ! file_exists( $source ) ) continue;
				$url = self::path2url( $source );
				if ( self::attachmentLegacyPath( $url, $ticket_id, $options ) !== $source || hash_file( 'sha256', $source ) !== $hash ) { $review++; continue; }
				$like = '%' . $wpdb->esc_like( $url ) . '%';
				$references = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table` WHERE meta LIKE %s OR content LIKE %s", $like, $like ) );
				if ( $wpdb->last_error || (int) $references > 0 || ! self::attachmentFilesystem()->delete( $source, false, 'f' ) ) { $review++; continue; }
				$removed++;
			}
		} catch ( \Throwable $exception ) {
			return new \WP_Error( 'vws_cleanup_scan', __( 'The private backup directory could not be scanned.', 'live-support-tickets' ) );
		}
		return array( 'removed' => $removed, 'review' => $review );
	}

	/** Stream one message attachment after checking the current ticket proof. */
	function rest_attachment( \WP_REST_Request $request ) {
		global $wpdb;
		$contact_raw = $request->get_param( 'contact_id' );
		$ticket_raw = $request->get_param( 'ticket_id' );
		$message_raw = $request->get_param( 'message_id' );
		$contact_id = is_scalar( $contact_raw ) && ctype_digit( (string) $contact_raw ) ? (int) $contact_raw : 0;
		$ticket_id  = is_scalar( $ticket_raw ) && ctype_digit( (string) $ticket_raw ) ? (int) $ticket_raw : 0;
		$message_id = is_scalar( $message_raw ) && ctype_digit( (string) $message_raw ) ? (int) $message_raw : 0;
		$index_raw  = $request->get_param( 'index' );
		$pin        = $request->get_param( 'pin' );
		$rep        = $request->get_param( 'rep' );
		if ( ! $contact_id || ! $ticket_id || ! $message_id || ! is_scalar( $index_raw ) || ! preg_match( '/\A(?:-1|[0-9]{1,5})\z/', (string) $index_raw ) || ! is_string( $pin ) || ! is_string( $rep ) ) {
			return new \WP_Error( 'vws_attachment_denied', __( 'Attachment access denied.', 'live-support-tickets' ), array( 'status' => 403 ) );
		}
		$index = (int) $index_raw;
		$contacts = $wpdb->prefix . 'vws_contacts';
		$tickets = $wpdb->prefix . 'vws_tickets';
		$members = $wpdb->prefix . 'vws_ticket_contacts';
		$messages = $wpdb->prefix . 'vws_messages';
		$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$contacts` WHERE id=%d", $contact_id ) );
		$ticket = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$tickets` WHERE id=%d", $ticket_id ) );
		$authorized = false;
		if ( $contact && $ticket && self::contactAccessAllowed( $contact, self::getOptions() ) ) {
			if ( '' !== $rep ) {
				$authorized = ! empty( $contact->pin ) && hash_equals( (string) $contact->pin, $rep ) && self::isRepresentative( $contact, $ticket );
			} elseif ( '' !== $pin && ! empty( $contact->confirmed ) ) {
				$member = $wpdb->get_row( $wpdb->prepare( "SELECT pin FROM `$members` WHERE tid=%d AND cid=%d AND pin=%s LIMIT 1", $ticket_id, $contact_id, $pin ) );
				$authorized = $member && ! empty( $member->pin ) && hash_equals( (string) $member->pin, $pin );
			}
		}
		if ( ! $authorized ) {
			return new \WP_Error( 'vws_attachment_denied', __( 'Attachment access denied.', 'live-support-tickets' ), array( 'status' => 403 ) );
		}
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT meta FROM `$messages` WHERE id=%d AND tid=%d AND status=0", $message_id, $ticket_id ) );
		$meta = $row ? self::accessDecodeArray( $row->meta ) : array();
		$files = isset( $meta['files'] ) && is_array( $meta['files'] ) ? $meta['files'] : array();
		$item = -1 === $index ? ( $meta['_private_recording'] ?? null ) : ( $files[ $index ] ?? null );
		$key = is_array( $item ) ? ( $item['_private_key'] ?? '' ) : '';
		$path = self::attachmentPrivatePath( $key );
		if ( ! $path ) {
			return new \WP_Error( 'vws_attachment_missing', __( 'Attachment not found.', 'live-support-tickets' ), array( 'status' => 404 ) );
		}
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$inline_types = array( 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'opus' => 'audio/ogg' );
		$mime = $inline_types[ $ext ] ?? 'application/octet-stream';
		if ( 'webm' === $ext && 'audio' === ( $item['kind'] ?? '' ) ) $mime = 'audio/webm';
		if ( 'mp4' === $ext && 'audio' === ( $item['kind'] ?? '' ) ) $mime = 'audio/mp4';
		$name = sanitize_file_name( (string) ( $item['file_name'] ?? 'attachment' ) );
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Security-Policy: sandbox' );
		header( 'Content-Disposition: attachment; filename="' . str_replace( array( '"', "\r", "\n" ), '', $name ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream the authorized private attachment with bounded memory.
		readfile( $path );
		exit;
	}
}
