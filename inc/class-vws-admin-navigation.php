<?php
/**
 * Shared CRM navigation for the sidebar, toolbar, and page tabs.
 *
 * @package LiveSupportTickets
 */

namespace VideoWhisper\LiveSupport;

defined( 'ABSPATH' ) || exit;

final class Admin_Navigation {
	/** Keep every existing page slug and capability check registered with WordPress. */
	public static function sections( array $options ): array {
		$sections = array();
		if ( current_user_can( 'manage_options' ) ) {
			$sections['conversations'] = array( __( 'Conversations', 'live-support-tickets' ), array(
				'vw-support-conversations'    => __( 'Inbox', 'live-support-tickets' ),
				'vw-support-conversation-new' => __( 'New conversation', 'live-support-tickets' ),
				'vws-conversation-drafts'     => __( 'Drafts', 'live-support-tickets' ),
				'vw-support-ticket-admin'     => __( 'Tickets', 'live-support-tickets' ),
				'vw-support-cans'             => __( 'Saved replies', 'live-support-tickets' ),
				'vw-support-stats'            => __( 'Statistics', 'live-support-tickets' ),
			) );
			$sections['contacts'] = array( __( 'Contacts & Organizations', 'live-support-tickets' ), array(
				'vw-support-contacts'        => __( 'Contacts', 'live-support-tickets' ),
				'vw-support-contact-analyst' => __( 'Contact analysis', 'live-support-tickets' ),
				'vw-support-invite'          => __( 'Invite', 'live-support-tickets' ),
				'vw-support-form-invite'     => __( 'Form invite', 'live-support-tickets' ),
				'vw-support-lead-forms'      => __( 'Lead forms', 'live-support-tickets' ),
			) );
			$sections['distribution'] = array( __( 'Downloads', 'live-support-tickets' ), array(
				'vw-support-downloads' => __( 'Downloads', 'live-support-tickets' ),
			) );
			if ( ! empty( $options['accounts_db'] ) ) {
				$sections['contacts'][1]['vw-support-organizations'] = __( 'Organizations', 'live-support-tickets' );
				$sections['contacts'][1]['vw-support-organization-plans'] = __( 'Organization plans', 'live-support-tickets' );
				$sections['accounts'] = array( __( 'Accounts', 'live-support-tickets' ), array(
					'vw-support-accounts'      => __( 'Accounts', 'live-support-tickets' ),
					'vw-support-plans'         => __( 'Account plans', 'live-support-tickets' ),
					'vw-support-account-stats' => __( 'Account statistics', 'live-support-tickets' ),
					'vws-lifecycle'            => __( 'Trial lifecycle', 'live-support-tickets' ),
				) );
			}
			$sections['settings'] = array( __( 'Settings', 'live-support-tickets' ), array(
				'vw-support'               => __( 'Settings', 'live-support-tickets' ),
				'vw-support-properties'    => __( 'Properties', 'live-support-tickets' ),
				'vws-server-sync'          => __( 'Server sync', 'live-support-tickets' ),
				'vw-support-documentation' => __( 'Documentation', 'live-support-tickets' ),
			) );
			if ( ! empty( $options['accountsAPI'] ) ) {
				$sections['settings'][1]['vw-support-status'] = __( 'Server status', 'live-support-tickets' );
			}
			if ( ! isset( $sections['accounts'] ) ) {
				$sections['settings'][1] += array(
					'vws-lifecycle'     => __( 'Trial lifecycle', 'live-support-tickets' ),
				);
			}
		}
		if ( current_user_can( 'edit_pages' ) ) {
			$sections['wiki'] = array( __( 'Wiki', 'live-support-tickets' ), array(
				'vw-support-wiki'             => __( 'Browse Wiki', 'live-support-tickets' ),
				'edit.php?post_type=vws_wiki' => __( 'Edit Wiki', 'live-support-tickets' ),
			) );
		}
		/**
		 * Add navigation for an existing CRM admin page. This never registers a page.
		 *
		 * @param array $sections Section ID to label and page-slug/label map.
		 */
		return apply_filters( 'vws_support_admin_navigation', $sections );
	}

	private static function url( string $slug ): string {
		return admin_url( 'edit.php?post_type=vws_wiki' === $slug ? $slug : add_query_arg( 'page', $slug, 'admin.php' ) );
	}

	public static function toolbar( \WP_Admin_Bar $bar, array $options, int $unread ): void {
		$sections = self::sections( $options );
		if ( ! $sections ) {
			return;
		}
		if ( ! $bar->get_node( 'videowhisper' ) ) {
			$bar->add_node( array( 'id' => 'videowhisper', 'title' => '👁 VideoWhisper', 'href' => self::url( 'vw-support' ) ) );
		}
		$root = 'videowhisper-support';
		$badge = $unread && current_user_can( 'manage_options' ) ? ' <span class="ab-label update-count">+' . $unread . '</span>' : '';
		$bar->add_node( array( 'parent' => 'videowhisper', 'id' => $root, 'title' => esc_html__( 'Support CRM', 'live-support-tickets' ) . $badge, 'href' => self::url( 'vw-support' ) ) );
		foreach ( $sections as $id => list( $label, $pages ) ) {
			if ( ! $pages ) {
				continue;
			}
			$group = $root . '-' . $id;
			$section_badge = 'conversations' === $id ? $badge : '';
			$bar->add_node( array( 'parent' => $root, 'id' => $group, 'title' => esc_html( $label ) . $section_badge, 'href' => self::url( array_key_first( $pages ) ) ) );
			if ( count( $pages ) > 1 ) {
				foreach ( $pages as $slug => $page_label ) {
					$bar->add_node( array( 'parent' => $group, 'id' => $root . '-page-' . sanitize_key( $slug ), 'title' => esc_html( $page_label ), 'href' => self::url( $slug ) ) );
				}
			}
		}
	}

	/** Organize the rendered menu without removing registered routes or changing their permissions. */
	public static function organize( array $options ): void {
		global $submenu;
		if ( empty( $submenu['vw-support'] ) ) {
			return;
		}
		$items = array_column( $submenu['vw-support'], null, 2 );
		$ordered = array();
		$secondary = array();
		$tabs = array();
		foreach ( self::sections( $options ) as list( $title, $pages ) ) {
			$pages = array_intersect_key( $pages, $items );
			if ( ! $pages ) {
				continue;
			}
			$lead = array_key_first( $pages );
			foreach ( $pages as $slug => $label ) {
				$item = $items[ $slug ];
				if ( $slug === $lead ) {
					$badge = 'vw-support-conversations' === $lead && preg_match( '/<span class="awaiting-mod">[0-9]+<\/span>/', $item[0], $match ) ? $match[0] : '';
					$item[0] = esc_html( $title ) . $badge;
				} else {
					$secondary[ $slug ] = $lead;
				}
				$ordered[ $slug ] = $item;
				$tabs[ $slug ]    = array( $title, $pages );
			}
		}
		$submenu['vw-support'] = array_values( $ordered + $items );

		add_filter( 'submenu_file', static function ( $file ) use ( $secondary ) {
			return is_string( $file ) ? ( $secondary[ $file ] ?? $file ) : $file;
		} );
		add_action( 'admin_head', static function () use ( $secondary ) {
			$selectors = array();
			foreach ( array_keys( $secondary ) as $slug ) {
				// Keep the core registrations visible in browsers without :has() support.
				if ( preg_match( '/\A[a-z0-9-]+\z/', $slug ) ) {
					$selectors[] = '#toplevel_page_vw-support li:has(>a[href="admin.php?page=' . esc_attr( $slug ) . '"])';
				} elseif ( 'edit.php?post_type=vws_wiki' === $slug ) {
					$selectors[] = '#toplevel_page_vw-support li:has(>a[href="edit.php?post_type=vws_wiki"])';
				}
			}
			if ( $selectors ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Selectors use fixed text and allowlisted, escaped slugs.
				echo '<style>' . implode( ',', $selectors ) . '{display:none}</style>';
			}
		} );
		add_action( 'in_admin_header', static function () use ( $tabs ) {
			global $plugin_page, $pagenow, $typenow;
			$current = $plugin_page ?? ( 'edit.php' === $pagenow && 'vws_wiki' === $typenow ? 'edit.php?post_type=vws_wiki' : '' );
			if ( ! isset( $tabs[ $current ] ) || count( $tabs[ $current ][1] ) < 2 ) {
				return;
			}
			list( $title, $pages ) = $tabs[ $current ];
			echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr( $title ) . '">';
			foreach ( $pages as $slug => $label ) {
				echo '<a href="' . esc_url( self::url( $slug ) ) . '" class="nav-tab' . ( $slug === $current ? ' nav-tab-active" aria-current="page"' : '"' ) . '>' . esc_html( $label ) . '</a>';
			}
			echo '</nav>';
		} );
	}
}
