<?php
namespace VideoWhisper\LiveSupport;

if ( ! defined( 'ABSPATH' ) )
{
	exit; // Exit if accessed directly
}

require_once __DIR__ . '/class-vws-service-notifications.php';

trait Options {
	// define and edit settings


static function settings_link( $links ) {
	$settings_link = '<a href="admin.php?page=vw-support">' . __( 'Settings', 'live-support-tickets' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}

// admin menus
function admin_bar_menu( $wp_admin_bar )
{
	if ( ! is_user_logged_in() )
	{
		return;
	}

	$options = self::getOptions();

	//admin/editor menus
	if ( current_user_can( 'editor' ) || current_user_can( 'administrator' ) )
	{

		// find VideoWhisper menu
		$nodes = $wp_admin_bar->get_nodes();
		if ( ! $nodes )
		{
			$nodes = array();
		}
		$found = 0;
		foreach ( $nodes as $node )
		{
			if ( $node->title == 'VideoWhisper' )
			{
				$found = 1;
			}
		}

		if ( ! $found )
		{
			$wp_admin_bar->add_node(
				array(
					'id'    => 'videowhisper',
					'title' => '👁 VideoWhisper',
					'href'  => admin_url( 'plugin-install.php?s=videowhisper&tab=search&type=term' ),
				)
			);

			// more VideoWhisper menus

			$wp_admin_bar->add_node(
				array(
					'parent' => 'videowhisper',
					'id'     => 'videowhisper-add',
					'title'  => __( 'Add Plugins', 'live-support-tickets' ),
					'href'   => admin_url( 'plugin-install.php?s=videowhisper&tab=search&type=term' ),
				)
			);

			$wp_admin_bar->add_node(
				array(
					'parent' => 'videowhisper',
					'id'     => 'videowhisper-contact',
					'title'  => __( 'Contact', 'live-support-tickets' ),
					'href'   => 'https://consult.videowhisper.com/',
				)
			);
		} //!found


		$menu_id = 'videowhisper-support';

		if ( self::timeTo( 'backendCount', 60, $options ) ) self::updateCounters($options);
		$tickets_admin = intval( get_option('vwSupport_new') );


		$wp_admin_bar->add_node(
			array(
				'parent' => 'videowhisper',
				'id'     => $menu_id,
				'title'  => $tickets_admin ? '💬 ' . 'Contact Support CRM' . ' <span class="ab-label update-count">+' . $tickets_admin . '</span> ' : '💬 ' . 'Contact Support CRM',
				'href'   => admin_url( 'admin.php?page=vw-support' ),
			)
		);

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-conversations',
			'title'  => $tickets_admin ? '💬 ' . __( 'Conversations', 'live-support-tickets' ) . ' <span class="ab-label update-count">+' . $tickets_admin . '</span>' : '💬 ' . __( 'Conversations', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-conversations' ),
		)
	);

$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-contacts',
			'title'  => '👤 ' . __( 'Contacts', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-contacts' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-conversation-new',
			'title'  => '💬 ' . __( 'New Conversation', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-conversation-new' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-invite',
			'title'  => '📧 ' . __( 'Invite', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-invite' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-form-invite',
			'title'  => '📝 ' . __( 'Form Invite', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-form-invite' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-pages',
			'title'  => '📄 ' . __( 'Setup Pages', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support&tab=pages' ),
		)
	);


	if ($options['accounts_db'] ?? false)
	{
	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-accounts',
			'title'  => '👤 ' . __( 'Accounts', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-accounts' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-downloads',
			'title'  => '⬇️ ' . __( 'Downloads', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-downloads' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-plans',
			'title'  => '💳 ' . __( 'Account Plans', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-plans' ),
		)
	);
	}

	if ($options['accountsAPI'] ?? false)
	{
	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-status',
			'title'  => '📊 ' . __( 'Account Status', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-status' ),
		)
	);
	}	

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-settings',
			'title'  => '🔧 ' . __( 'Settings', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support' ),
		)
	);


	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-documentation',
			'title'  => '📙 ' . __( 'Documentation', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-documentation' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => $menu_id,
			'id'     => $menu_id . '-wiki',
			'title'  => '📚 ' . __( 'Wiki', 'live-support-tickets' ),
			'href'   => admin_url( 'admin.php?page=vw-support-wiki' ),
		)
	);

	}

	//user menus

	$current_user = wp_get_current_user();
	$my_account_menu_id    = 'vwsupport_my_account';
	$my_account_menu_added = false;
	$howdy_menu_label      = trim( $options['howdyMenuLabel'] ?? 'Support' );
	if ( ! $howdy_menu_label ) {
		$howdy_menu_label = 'Support';
	}

	$tickets_admin = 0;
	if ( current_user_can( 'editor' ) || current_user_can( 'administrator' ) ) {
		if ( self::timeTo( 'backendCount', 60, $options ) ) {
			self::updateCounters( $options );
		}
		$tickets_admin = intval( get_option( 'vwSupport_new' ) );
	}

	$tickets_new = 0;
	if ( $options['p_videowhisper_support_conversations'] ?? false ) {
		if ( self::timeTo( 'frontendCount' . $current_user->ID, 120, $options ) ) {
			self::updateCounters( $options, $current_user->ID );
		}
		$tickets_new = intval( get_user_meta( $current_user->ID, 'vwSupport_new', true ) );
	}

	$howdy_tickets_new = $tickets_admin + $tickets_new;
	$add_my_account_menu = function () use ( $wp_admin_bar, $my_account_menu_id, $howdy_menu_label, $howdy_tickets_new, &$my_account_menu_added ) {
		if ( $my_account_menu_added ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'parent' => 'my-account',
				'id'     => $my_account_menu_id,
				'title'  => sanitize_text_field( $howdy_menu_label ) . ( $howdy_tickets_new ? ' <span class="count alert">' . $howdy_tickets_new . '</span>' : '' ),
				'href'   => false,
			)
		);
		$my_account_menu_added = true;
	};

	// user
	if ( $options['p_videowhisper_support_conversations'] ?? false )  //if (self::rolesUser( $options['rolesCreator'], $current_user ) )
	{
		if ( current_user_can( 'editor' ) || current_user_can( 'administrator' ) )
		{
		$add_my_account_menu();
		$wp_admin_bar->add_node(
			array(
				'parent' => $my_account_menu_id,
				'id'     => 'videowhisper_support_conversations',
				'title'  => $tickets_admin ? '💬 ' . __( 'Support', 'live-support-tickets' ) . ' <span class="count alert">' . $tickets_admin . '</span>' : '💬 ' . __( 'Support', 'live-support-tickets' ),
				'href'   => admin_url( 'admin.php?page=vw-support-conversations' ),
			)
		);
		}
		
			$add_my_account_menu();
			$wp_admin_bar->add_node(
				array(
					'parent' => $my_account_menu_id,
					'id'     => 'videowhisper_user_conversations',
					'title'  => $tickets_new ? '💬 ' . __( 'My Conversations', 'live-support-tickets' ) . ' <span class="count alert">' . $tickets_new . '</span>' : '💬 ' . __( 'My Conversations', 'live-support-tickets' ),
					'href'   => get_permalink( $options['p_videowhisper_support_conversations'] ),
				)
			);
	}

	if ( ($options['accounts_db'] ?? false) && ($options['p_videowhisper_support_accounts'] ?? false))
	{
		$add_my_account_menu();
		$wp_admin_bar->add_node(
			array(
				'parent' => $my_account_menu_id,
				'id'     => 'videowhisper_support_accounts',
				'title'  => '🔒 ' . __( 'My Accounts', 'live-support-tickets' ),
				'href'   => get_permalink( $options['p_videowhisper_support_accounts'] ),
			)
		);
	}

	if ( ($options['accounts_db'] ?? false) && ($options['p_videowhisper_support_downloads'] ?? false))
	{
		$add_my_account_menu();
		$wp_admin_bar->add_node(
			array(
				'parent' => $my_account_menu_id,
				'id'     => 'videowhisper_support_downloads',
				'title'  => '⬇️ ' . __( 'Downloads', 'live-support-tickets' ),
				'href'   => get_permalink( $options['p_videowhisper_support_downloads'] ),
			)
		);
	}


}


function admin_menu()
{

	$options = self::getOptions();

	if ( self::timeTo( 'backendCount', 60, $options ) ) self::updateCounters($options);
	$tickets_new = intval( get_option('vwSupport_new') );

	add_menu_page( 'Support CRM', $tickets_new ? 'Support CRM' . '<span class="awaiting-mod">' . $tickets_new . '</span>' : 'Support CRM', 'edit_pages', 'vw-support', array( $this, 'adminLanding' ), 'dashicons-editor-help', 84 );
	add_submenu_page( 'vw-support', 'Wiki', 'Wiki', 'edit_pages', 'vw-support-wiki', array( $this, 'wiki_render_admin_browser' ) );
	add_submenu_page( 'vw-support', 'Conversations', $tickets_new ? 'Conversations' . '<span class="awaiting-mod">' . $tickets_new . '</span>' : 'Conversations', 'manage_options', 'vw-support-conversations', array( 'VWliveSupport', 'adminConversations' ) );
	add_submenu_page( 'vw-support', 'Ticket Admin', 'Ticket Admin', 'manage_options', 'vw-support-ticket-admin', array( 'VWliveSupport', 'adminTicketAdmin' ) );
	add_submenu_page( 'vw-support', 'Contacts', 'Contacts', 'manage_options', 'vw-support-contacts', array( 'VWliveSupport', 'adminContacts' ) );
	add_submenu_page( 'vw-support', 'Contact Analyst', 'Contact Analyst', 'manage_options', 'vw-support-contact-analyst', array( 'VWliveSupport', 'adminContactAnalyst' ) );
	add_submenu_page( 'vw-support', 'Cans', 'Cans', 'manage_options', 'vw-support-cans', array( 'VWliveSupport', 'adminCans' ) );
	add_submenu_page( 'vw-support', 'New Conversation', 'New Conversation', 'manage_options', 'vw-support-conversation-new', array( 'VWliveSupport', 'adminConversationNew' ) );
	add_submenu_page( 'vw-support', 'Invite', 'Invite', 'manage_options', 'vw-support-invite', array( 'VWliveSupport', 'adminInvite' ) );
	add_submenu_page( 'vw-support', 'Form Invite', 'Form Invite', 'manage_options', 'vw-support-form-invite', array( 'VWliveSupport', 'adminFormInvite' ) );
	add_submenu_page( 'vw-support', 'Properties', 'Properties', 'manage_options', 'vw-support-properties', array( 'VWliveSupport', 'adminProperties' ) );
	add_submenu_page( 'vw-support', 'Downloads', 'Downloads', 'manage_options', 'vw-support-downloads', array( 'VWliveSupport', 'adminDownloads' ) );
	add_submenu_page( 'vw-support', 'Lead Forms', 'Lead Forms', 'manage_options', 'vw-support-lead-forms', array( $this, 'adminLeadForms' ) );
	add_submenu_page( 'vw-support', 'Stats', 'Stats', 'manage_options', 'vw-support-stats', array( 'VWliveSupport', 'adminSupportStats' ) );
	if ($options['accounts_db'] ?? false)
	{
		add_submenu_page( 'vw-support', 'Organizations', 'Organizations', 'manage_options', 'vw-support-organizations', array( 'VWliveSupport', 'adminOrganizations' ) );
		add_submenu_page( 'vw-support', 'Organization Plans', 'Organization Plans', 'manage_options', 'vw-support-organization-plans', array( 'VWliveSupport', 'adminOrganizationPlans' ) );
		add_submenu_page( 'vw-support', 'Accounts', 'Accounts', 'manage_options', 'vw-support-accounts', array( 'VWliveSupport', 'adminAccounts' ) );
		add_submenu_page( 'vw-support', 'Account Plans', 'Account Plans', 'manage_options', 'vw-support-plans', array( 'VWliveSupport', 'adminPlans' ) );
		add_submenu_page( 'vw-support', 'Account Stats', 'Account Stats', 'manage_options', 'vw-support-account-stats', array( 'VWliveSupport', 'adminStats' ) );
	}
	if ($options['accountsAPI'] ?? false) add_submenu_page( 'vw-support', 'Server Status', 'Server Status', 'manage_options', 'vw-support-status', array( 'VWliveSupport', 'adminStatus' ) );

	add_submenu_page( 'vw-support', 'Documentation', 'Documentation', 'manage_options', 'vw-support-documentation', array( 'VWliveSupport', 'adminDocumentation' ) );

	$this->adminNormalizeSupportSubmenu();
}

private function adminNormalizeSupportSubmenu() {
	global $submenu;

	if ( empty( $submenu['vw-support'] ) || ! is_array( $submenu['vw-support'] ) ) {
		return;
	}

	$primary_slugs = array(
		'vw-support',
		'vw-support-wiki',
		'edit.php?post_type=vws_wiki',
	);
	$other_items = array();

	foreach ( $submenu['vw-support'] as $item ) {
		$slug = isset( $item[2] ) ? (string) $item[2] : '';
		if ( in_array( $slug, $primary_slugs, true ) ) {
			continue;
		}
		$other_items[] = $item;
	}

	$submenu['vw-support'] = array_merge(
		array(
			array(
				__( 'Settings', 'live-support-tickets' ),
				'manage_options',
				'vw-support',
				__( 'Settings', 'live-support-tickets' ),
			),
			array(
				__( 'Wiki', 'live-support-tickets' ),
				'edit_pages',
				'vw-support-wiki',
				__( 'Wiki', 'live-support-tickets' ),
			),
			array(
				__( 'Edit Wiki', 'live-support-tickets' ),
				'edit_pages',
				'edit.php?post_type=vws_wiki',
				__( 'Edit Wiki', 'live-support-tickets' ),
			),
		),
		$other_items
	);
}

function adminLanding()
{
	if ( current_user_can( 'manage_options' ) ) {
		self::adminOptions();
		return;
	}

	$this->wiki_render_admin_browser();
}

private static function adminUserLabel( $user_id ) {
	$user_id = intval( $user_id );
	if ( ! $user_id ) return __( 'Unknown', 'live-support-tickets' );

	$user = get_user_by( 'id', $user_id );
	if ( ! $user ) return '#' . $user_id;

	if ( ! empty( $user->display_name ) ) return $user->display_name;
	if ( ! empty( $user->user_login ) ) return $user->user_login;

	return '#' . $user_id;
}

private static function adminFlagTruthy( $value ) {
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

private static function adminDecodeArrayData( $raw ) {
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

private static function adminEncodeArrayData( $value ) {
	if ( ! is_array( $value ) ) {
		$value = array();
	}

	return wp_json_encode( $value, JSON_UNESCAPED_SLASHES );
}

private static function adminValidateJsonField( $raw, $field_label = null ) {
	if ( null === $field_label ) {
		$field_label = __( 'Properties', 'live-support-tickets' );
	}

	if ( ! is_string( $raw ) ) {
		return array( 'value' => '', 'error' => __( 'JSON fields must be strings.', 'live-support-tickets' ) );
	}
	$raw = trim( wp_unslash( $raw ) );
	if ( '' === $raw ) {
		return array(
			'value' => self::adminEncodeArrayData( array() ),
			'error' => '',
		);
	}

	$decoded = json_decode( $raw );
	if ( JSON_ERROR_NONE !== json_last_error() ) {
		return array(
			'value' => $raw,
			'error' => sprintf(
				/* translators: 1: field label, 2: JSON error message */
				__( '%1$s must be valid JSON. %2$s', 'live-support-tickets' ),
				$field_label,
				json_last_error_msg()
			),
		);
	}

	if ( ! is_array( $decoded ) && ! is_object( $decoded ) ) {
		return array(
			'value' => $raw,
			'error' => sprintf(
				/* translators: %s: field label */
				__( '%s must decode to a JSON object or array.', 'live-support-tickets' ),
				$field_label
			),
		);
	}

	return array(
		'value' => $raw,
		'error' => '',
	);
}

private static function adminSlugFromFilename( $filename ) {
	$filename = sanitize_file_name( (string) $filename );
	if ( ! $filename ) {
		return '';
	}

	$base = preg_replace( '/\.zip$/i', '', $filename );
	return sanitize_title( $base );
}

static function adminDownloads() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'live-support-tickets' ) );
	}

	$options = self::getOptions();
	$downloads = $options['downloadsCatalog'] ?? array();
	if ( ! is_array( $downloads ) ) $downloads = array();
	$upload_info = wp_get_upload_dir();
	$uploads_root = ! empty( $upload_info['basedir'] ) ? realpath( $upload_info['basedir'] ) : false;
	$legacy_public_files = 0;
	foreach ( $downloads as $download ) {
		if ( ! is_array( $download ) || empty( $download['access'] ) ) continue;
		$resolved_path = self::downloadResolvePath( $download );
		$stored_path = $resolved_path ? realpath( $resolved_path ) : false;
		$is_public_path = $stored_path && $uploads_root && strpos( wp_normalize_path( $stored_path ), trailingslashit( wp_normalize_path( $uploads_root ) ) ) === 0;
		$is_public_url = ! empty( $download['file_url'] ) && is_string( $download['file_url'] ) && ! empty( $upload_info['baseurl'] ) && strpos( $download['file_url'], trailingslashit( $upload_info['baseurl'] ) ) === 0;
		if ( $is_public_path || $is_public_url ) ++$legacy_public_files;
	}
	if ( $legacy_public_files ) {
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( /* translators: %d: number of restricted files in the uploads directory. */ _n( '%d access-restricted download is stored in the public uploads directory. Replace it with a privately stored upload and arrange removal of the old public copy.', '%d access-restricted downloads are stored in the public uploads directory. Replace them with privately stored uploads and arrange removal of the old public copies.', $legacy_public_files, 'live-support-tickets' ), $legacy_public_files ) ) . '</p></div>';
	}

	$message = '';
	$error = '';

	if ( isset( $_GET['action'] ) && $_GET['action'] === 'delete' && ! empty( $_GET['id'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'vw_support_delete_download' ) ) {
			$error = __( 'Invalid nonce for delete action.', 'live-support-tickets' );
		} else {
			$delete_id = sanitize_text_field( wp_unslash( $_GET['id'] ?? '' ) );
			if ( isset( $downloads[ $delete_id ] ) ) {
				unset( $downloads[ $delete_id ] );
				$options['downloadsCatalog'] = $downloads;
				update_option( 'VWsupportOptions', $options );
				$message = __( 'Download entry deleted.', 'live-support-tickets' );
			}
		}
	}

	if ( isset( $_POST['vw_support_save_download'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'vw_support_save_download' ) ) {
			$error = __( 'Invalid nonce for save action.', 'live-support-tickets' );
		} else {
			$current_user = wp_get_current_user();
			$download_id  = sanitize_text_field( wp_unslash( $_POST['download_id'] ?? '' ) );
			$existing     = $download_id && isset( $downloads[ $download_id ] ) ? $downloads[ $download_id ] : array();

			$name        = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
			$version     = sanitize_text_field( wp_unslash( $_POST['version'] ?? '' ) );
			$slug        = sanitize_title( wp_unslash( $_POST['slug'] ?? ( $existing['slug'] ?? '' ) ) );
			$description = sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) );
			$access      = sanitize_key( wp_unslash( $_POST['access'] ?? '' ) );
			$disabled    = ! empty( $_POST['disabled'] ) ? 1 : 0;
			$type        = sanitize_text_field( wp_unslash( $_POST['type'] ?? 'generic' ) );
			$wp_repository = ! empty( $_POST['wp_repository'] ) ? 1 : 0;
			$home_page   = esc_url_raw( wp_unslash( $_POST['home_page'] ?? '' ) );
			if ( ! in_array( $type, array( 'wp_plugin', 'wp_theme', 'generic' ), true ) ) {
				$type = 'generic';
			}

			if ( ! $name ) {
				$error = __( 'Name is required.', 'live-support-tickets' );
			}

			$uploaded_file          = null;
			$uploaded_original_name = '';
			if ( empty( $error ) && isset( $_FILES['download_file'] ) && ! empty( $_FILES['download_file']['name'] ) ) {
				if ( ! current_user_can( 'upload_files' ) ) {
					$error = __( 'You do not have permission to upload files.', 'live-support-tickets' );
				} else {
				$uploaded_original_name = sanitize_file_name( wp_unslash( $_FILES['download_file']['name'] ) );
				require_once ABSPATH . 'wp-admin/includes/file.php';
				$home_path = get_home_path();
				$private_dir = apply_filters( 'vwls_download_storage_directory', dirname( untrailingslashit( $home_path ) ) . '/vw-support-downloads' );
				$private_real = is_string( $private_dir ) && wp_mkdir_p( $private_dir ) ? realpath( $private_dir ) : false;
				$public_roots = array_filter( array( realpath( ABSPATH ), realpath( $home_path ), $uploads_root, ! empty( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) ) : false ) );
				foreach ( $public_roots as $public_root ) {
					if ( $private_real && strpos( trailingslashit( wp_normalize_path( $private_real ) ), trailingslashit( wp_normalize_path( $public_root ) ) ) === 0 ) $private_real = false;
				}
				if ( ! $private_real || ! wp_is_writable( $private_real ) ) {
					$error = __( 'Configure a writable download storage directory outside the public document root before uploading.', 'live-support-tickets' );
				} else {
				$private_upload_dir = static function ( $upload ) use ( $private_real ) {
					$upload['path'] = $private_real;
					$upload['basedir'] = $private_real;
					$upload['url'] = '';
					$upload['baseurl'] = '';
					$upload['subdir'] = '';
					return $upload;
				};
				add_filter( 'upload_dir', $private_upload_dir );
				try {
				$uploaded_file = wp_handle_upload(
					$_FILES['download_file'],
					array(
						'test_form' => false,
						'unique_filename_callback' => function ( $dir, $name, $ext ) {
							return 'vwsdl-' . wp_generate_password( 12, false, false ) . $ext;
						},
					)
				);
				} finally {
					remove_filter( 'upload_dir', $private_upload_dir );
				}
				if ( isset( $uploaded_file['error'] ) ) {
					$error = __( 'Upload failed: ', 'live-support-tickets' ) . sanitize_text_field( $uploaded_file['error'] );
				}
				}
				}
			}

			if ( empty( $error ) ) {
				if ( ! $download_id ) {
					$download_id = 'dl_' . wp_generate_uuid4();
				}

				$item = array(
					'id'          => $download_id,
					'name'        => $name,
					'version'     => $version,
					'slug'        => $slug,
					'description' => $description,
					'access'      => $access,
					'disabled'    => $disabled,
					'type'        => $type,
					'wp_repository' => $wp_repository,
					'home_page'   => $home_page,
					'file_url'    => $existing['file_url'] ?? '',
					'file_path'   => $existing['file_path'] ?? '',
					'file_name'   => $existing['file_name'] ?? '',
					'file_mime'   => $existing['file_mime'] ?? '',
					'file_size'   => intval( $existing['file_size'] ?? 0 ),
					'upload_time' => intval( $existing['upload_time'] ?? 0 ),
					'upload_user' => intval( $existing['upload_user'] ?? 0 ),
					'updated_time' => current_time( 'timestamp' ),
					'updated_user' => intval( $current_user->ID ),
					'count_all'   => intval( $existing['count_all'] ?? 0 ),
					'count_api'   => intval( $existing['count_api'] ?? 0 ),
					'count_web'   => intval( $existing['count_web'] ?? 0 ),
				);

				if ( is_array( $uploaded_file ) && ! empty( $uploaded_file['file'] ) ) {
					$item['file_url'] = '';
					$item['file_path'] = sanitize_text_field( wp_normalize_path( $uploaded_file['file'] ?? '' ) );
					$item['file_name'] = $uploaded_original_name ? $uploaded_original_name : sanitize_file_name( basename( $uploaded_file['file'] ?? '' ) );
					$item['file_mime'] = sanitize_text_field( $uploaded_file['type'] ?? '' );
					$item['file_size'] = ( ! empty( $item['file_path'] ) && is_readable( $item['file_path'] ) ) ? intval( filesize( $item['file_path'] ) ) : 0;
					$item['upload_time'] = current_time( 'timestamp' );
					$item['upload_user'] = intval( $current_user->ID );
				}

				if ( in_array( $type, array( 'wp_plugin', 'wp_theme' ), true ) && empty( $item['slug'] ) && ! empty( $item['file_name'] ) ) {
					$item['slug'] = self::adminSlugFromFilename( $item['file_name'] );
				}

				if ( empty( $item['file_path'] ) && empty( $item['file_url'] ) ) {
					$error = __( 'Please upload a file for this download.', 'live-support-tickets' );
				} else {
					$downloads[ $download_id ] = $item;
					$options['downloadsCatalog'] = $downloads;
					update_option( 'VWsupportOptions', $options );
					$message = __( 'Download entry saved.', 'live-support-tickets' );
					$_GET['edit'] = $download_id;
				}
			}
		}
	}

	$edit_id = sanitize_text_field( wp_unslash( $_GET['edit'] ?? '' ) );
	$edit_item = array();
	if ( $edit_id && isset( $downloads[ $edit_id ] ) ) {
		$edit_item = $downloads[ $edit_id ];
	}

	$downloads_admin_url = admin_url( 'admin.php?page=vw-support-downloads' );

	if ( ! empty( $downloads ) ) {
		uasort( $downloads, function( $a, $b ) {
			$at = intval( $a['updated_time'] ?? $a['upload_time'] ?? 0 );
			$bt = intval( $b['updated_time'] ?? $b['upload_time'] ?? 0 );
			return $bt <=> $at;
		} );
	}

	?>
	<div class="wrap">
		<h3><span class="dashicons dashicons-download"></span> Downloads / Contact Support CRM / VideoWhisper</h3>
		<p>Manage downloadable resources for clients. Access is controlled by organization plan properties, based on property key set in each item.</p>

		<?php if ( $message ) : ?>
			<div class="notice notice-success is-dismissible">
				<p><?php echo esc_html( $message ); ?></p>
				<?php if ( $edit_item ) : ?>
					<p><a class="button button-secondary" href="<?php echo esc_url( $downloads_admin_url ); ?>"><?php esc_html_e( 'Back to Create Download', 'live-support-tickets' ); ?></a></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $error ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $error ); ?></p></div>
		<?php endif; ?>

		<h4><?php echo $edit_item ? esc_html__( 'Edit Download', 'live-support-tickets' ) : esc_html__( 'Add Download', 'live-support-tickets' ); ?></h4>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( $downloads_admin_url ); ?>">
			<?php wp_nonce_field( 'vw_support_save_download' ); ?>
			<input type="hidden" name="vw_support_save_download" value="1" />
			<input type="hidden" name="download_id" value="<?php echo esc_attr( $edit_item['id'] ?? '' ); ?>" />

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="name">Name</label></th>
					<td><input type="text" class="regular-text" id="name" name="name" value="<?php echo esc_attr( $edit_item['name'] ?? '' ); ?>" required /></td>
				</tr>
				<tr>
					<th scope="row"><label for="version">Version</label></th>
					<td><input type="text" class="regular-text" id="version" name="version" value="<?php echo esc_attr( $edit_item['version'] ?? '' ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="slug">Slug</label></th>
					<td>
						<input type="text" class="regular-text" id="slug" name="slug" value="<?php echo esc_attr( $edit_item['slug'] ?? '' ); ?>" />
						<p class="description">For WP plugins/themes, this should match package folder/file slug. If empty, it is auto-derived from uploaded zip filename.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wp_repository">WP Repository</label></th>
					<td>
						<label>
							<input type="checkbox" id="wp_repository" name="wp_repository" value="1" <?php checked( ! empty( $edit_item['wp_repository'] ) ); ?> />
							Show public WordPress.org repository button for this download
						</label>
						<p class="description">Uses the slug and type to link to <code>wordpress.org/plugins/[slug]/</code> or <code>wordpress.org/themes/[slug]/</code>.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="home_page">Home Page</label></th>
					<td>
						<input type="url" class="regular-text" id="home_page" name="home_page" value="<?php echo esc_attr( $edit_item['home_page'] ?? '' ); ?>" placeholder="https://example.com/product/" />
						<p class="description">Optional public product page. Useful for Pro downloads that are not available in the WordPress.org repository.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="description">Description</label></th>
					<td><textarea id="description" name="description" rows="4" cols="60"><?php echo esc_textarea( $edit_item['description'] ?? '' ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="access">Access Property</label></th>
					<td>
						<input type="text" class="regular-text" id="access" name="access" value="<?php echo esc_attr( $edit_item['access'] ?? '' ); ?>" />
						<p class="description">Optional organization plan property key required for access. Leave empty for public download. Example protected key: <code>site-manager-pro</code> in plan properties like <code>{"site-manager-pro":2}</code>.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="disabled">Disable</label></th>
					<td>
						<label>
							<input type="checkbox" id="disabled" name="disabled" value="1" <?php checked( ! empty( $edit_item['disabled'] ) ); ?> />
							Disable this download
						</label>
						<p class="description">When disabled, this item is hidden from remote downloads API and the <code>[videowhisper_support_downloads]</code> shortcode list.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="type">Type</label></th>
					<td>
						<select id="type" name="type">
							<option value="wp_plugin" <?php selected( $edit_item['type'] ?? 'generic', 'wp_plugin' ); ?>>WP Plugin</option>
							<option value="wp_theme" <?php selected( $edit_item['type'] ?? 'generic', 'wp_theme' ); ?>>WP Theme</option>
							<option value="generic" <?php selected( $edit_item['type'] ?? 'generic', 'generic' ); ?>>Generic</option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="download_file">File</label></th>
					<td>
						<input type="file" id="download_file" name="download_file" />
						<?php if ( ! empty( $edit_item['file_name'] ) ) : ?>
							<p class="description">Current file: <strong><?php echo esc_html( $edit_item['file_name'] ); ?></strong> (served through protected endpoint)</p>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<?php submit_button( $edit_item ? __( 'Update Download', 'live-support-tickets' ) : __( 'Create Download', 'live-support-tickets' ) ); ?>
			<?php if ( $edit_item ) : ?>
				<a class="button" href="<?php echo esc_url( $downloads_admin_url ); ?>"><?php esc_html_e( 'Back to Create Download', 'live-support-tickets' ); ?></a>
			<?php endif; ?>
		</form>

		<h4>Downloads Catalog</h4>
		<table class="widefat striped">
			<thead>
				<tr>
					<th>Name</th>
					<th>Version</th>
					<th>Slug</th>
					<th>Status</th>
					<th>Type</th>
					<th>Access</th>
					<th>Downloads (All / API / Web)</th>
					<th>Links</th>
					<th>File</th>
					<th>File Meta</th>
					<th>Updated Meta</th>
					<th>Actions</th>
				</tr>
			</thead>
			<tbody>
			<?php if ( empty( $downloads ) ) : ?>
				<tr><td colspan="12">No downloads configured yet.</td></tr>
			<?php else : ?>
				<?php 
					$active_downloads = array();
					$disabled_downloads = array();
					foreach ( $downloads as $id => $item ) {
						if ( ! empty( $item['disabled'] ) ) {
							$disabled_downloads[ $id ] = $item;
						} else {
							$active_downloads[ $id ] = $item;
						}
					}
				?>
				<?php foreach ( array_merge( $active_downloads, $disabled_downloads ) as $id => $item ) : ?>
					<tr <?php if ( ! empty( $item['disabled'] ) ) echo 'style="background-color:#f8f8f8;opacity:0.7;"'; ?>>
						<td>
							<strong><?php echo esc_html( $item['name'] ?? '-' ); ?></strong>
							<?php if ( ! empty( $item['description'] ) ) : ?>
								<br><small><?php echo esc_html( $item['description'] ); ?></small>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $item['version'] ?? '-' ); ?></td>
						<td><code><?php echo esc_html( $item['slug'] ?? self::adminSlugFromFilename( $item['file_name'] ?? '' ) ); ?></code></td>
						<td>
							<?php if ( ! empty( $item['disabled'] ) ) : ?>
								<span style="color:#b32d2e;"><strong><?php esc_html_e( 'Disabled', 'live-support-tickets' ); ?></strong></span>
							<?php else : ?>
								<span style="color:#00a32a;"><?php esc_html_e( 'Active', 'live-support-tickets' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $item['type'] ?? 'generic' ); ?></td>
						<td><?php echo ! empty( $item['access'] ) ? '<code>' . esc_html( $item['access'] ) . '</code>' : '<em>' . esc_html__( 'public', 'live-support-tickets' ) . '</em>'; ?></td>
						<td>
							<?php 
								$count_all = intval( $item['count_all'] ?? 0 );
								$count_api = intval( $item['count_api'] ?? 0 );
								$count_web = intval( $item['count_web'] ?? 0 );
								echo '<strong>' . esc_html( $count_all ) . '</strong> / ' . esc_html( $count_api ) . ' / ' . esc_html( $count_web );
							?>
						</td>
						<td>
							<?php
							$repository_url = self::downloadRepositoryUrl( $item );
							$home_page_url  = self::downloadHomePageUrl( $item );
							if ( $repository_url ) {
								echo '<a href="' . esc_url( $repository_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'WP Repository', 'live-support-tickets' ) . '</a><br>';
							}
							if ( $home_page_url ) {
								echo '<a href="' . esc_url( $home_page_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Home Page', 'live-support-tickets' ) . '</a>';
							}
							if ( ! $repository_url && ! $home_page_url ) {
								echo '-';
							}
							?>
						</td>
						<td>
							<?php if ( ! empty( $item['file_name'] ) ) : ?>
								<strong><?php echo esc_html( $item['file_name'] ); ?></strong>
								<br><small><?php esc_html_e( 'Delivered through protected URL only', 'live-support-tickets' ); ?></small>
							<?php else : ?>
								-
							<?php endif; ?>
						</td>
						<td>
							<?php
							$upload_time = intval( $item['upload_time'] ?? 0 );
							$upload_user = self::adminUserLabel( $item['upload_user'] ?? 0 );
							$file_size   = self::downloadFileSizeLabel( $item );
							echo '<strong>' . esc_html__( 'File Size:', 'live-support-tickets' ) . '</strong> ' . esc_html( $file_size ) . '<br>';
							echo '<strong>' . esc_html__( 'File Date:', 'live-support-tickets' ) . '</strong> ';
							echo $upload_time ? esc_html( date_i18n( 'Y-m-d H:i:s T', $upload_time ) ) : '-';
							echo '<br><small><strong>' . esc_html__( 'Uploader:', 'live-support-tickets' ) . '</strong> ' . esc_html( $upload_user ) . '</small>';
							?>
						</td>
						<td>
							<?php
							$updated_time = intval( $item['updated_time'] ?? 0 );
							echo $updated_time ? esc_html( date_i18n( 'Y-m-d H:i:s T', $updated_time ) ) : '-';
							echo '<br><small>' . esc_html( self::adminUserLabel( $item['updated_user'] ?? 0 ) ) . '</small>';
							?>
						</td>
						<td>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=vw-support-downloads&edit=' . rawurlencode( $id ) ) ); ?>">Edit</a>
							 |
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=vw-support-downloads&action=delete&id=' . rawurlencode( $id ) ), 'vw_support_delete_download' ) ); ?>" onclick="return confirm('Delete this download entry?');">Delete</a>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}

static function adminStats()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	// display account statistics from stats table
	?>
	<div class="wrap">
	<h3><span class="dashicons dashicons-chart-bar"></span>Account Statistics / Contact Support CRM / VideoWhisper</h3>
	<?php

	$contact_id = intval( $_GET['contact_id'] ?? 0 );
	$account_id = intval( $_GET['account_id'] ?? 0 );

	echo do_shortcode( "[videowhisper_support_account_stats contact_id='$contact_id' account_id='$account_id']" );

}

static function adminSupportStats()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	global $wpdb;
	$options = self::getOptions();

	$table_contacts = $wpdb->prefix . 'vws_contacts';
	$table_tickets  = $wpdb->prefix . 'vws_tickets';
	$table_messages = $wpdb->prefix . 'vws_messages';

	$now = current_time( 'timestamp' );

	// Backward compatible support for old timeframe values
	$legacy_map = [
		'daily' => '1m',
		'weekly' => '1y',
		'monthly' => '4y',
	];

	$timeframe_raw = sanitize_text_field( wp_unslash( $_GET['timeframe'] ?? '1y' ) );
	if ( isset( $legacy_map[ $timeframe_raw ] ) ) {
		$timeframe_raw = $legacy_map[ $timeframe_raw ];
	}

	$compare = isset( $_GET['compare'] ) ? ( intval( $_GET['compare'] ) === 1 ) : true;

	$presets = [
		'wtd' => [ 'label' => 'WTD', 'bucket' => 'hourly' ],
		'1w'  => [ 'label' => __( '1 Week', 'live-support-tickets' ), 'bucket' => 'hourly' ],
		'mtd' => [ 'label' => 'MTD', 'bucket' => 'daily' ],
		'1m'  => [ 'label' => __( '1 Month', 'live-support-tickets' ), 'bucket' => 'daily' ],
		'2m'  => [ 'label' => __( '2 Months', 'live-support-tickets' ), 'bucket' => 'daily' ],
		'3m'  => [ 'label' => __( '3 Months', 'live-support-tickets' ), 'bucket' => 'daily' ],
		'6m'  => [ 'label' => __( '6 Months', 'live-support-tickets' ), 'bucket' => 'weekly' ],
		'ytd' => [ 'label' => 'YTD', 'bucket' => 'weekly' ],
		'1y'  => [ 'label' => __( '1 Year', 'live-support-tickets' ), 'bucket' => 'weekly' ],
		'2y'  => [ 'label' => __( '2 Years', 'live-support-tickets' ), 'bucket' => 'weekly' ],
		'4y'  => [ 'label' => __( '4 Years', 'live-support-tickets' ), 'bucket' => 'weekly' ],
	];

	$timeframe = isset( $presets[ $timeframe_raw ] ) ? $timeframe_raw : '1y';
	$bucket = $presets[ $timeframe ]['bucket'];

	$period_start = $now;
	switch ( $timeframe ) {
		case 'wtd':
			$period_start = strtotime( 'monday this week', $now );
			break;
		case '1w':
			$period_start = strtotime( '-1 week', $now );
			break;
		case 'mtd':
			$period_start = strtotime( gmdate( 'Y-m-01 00:00:00', $now ) );
			break;
		case '2m':
			$period_start = strtotime( '-2 months', $now );
			break;
		case '3m':
			$period_start = strtotime( '-3 months', $now );
			break;
		case '6m':
			$period_start = strtotime( '-6 months', $now );
			break;
		case 'ytd':
			$period_start = strtotime( gmdate( 'Y-01-01 00:00:00', $now ) );
			break;
		case '1y':
			$period_start = strtotime( '-1 year', $now );
			break;
		case '2y':
			$period_start = strtotime( '-2 years', $now );
			break;
		case '4y':
			$period_start = strtotime( '-4 years', $now );
			break;
		case '1m':
		default:
			$period_start = strtotime( '-1 month', $now );
			break;
	}

	if ( ! $period_start || $period_start >= $now ) {
		$period_start = strtotime( '-1 month', $now );
	}

	$step = DAY_IN_SECONDS;
	if ( 'hourly' === $bucket ) {
		$step = HOUR_IN_SECONDS;
	} elseif ( 'weekly' === $bucket ) {
		$step = WEEK_IN_SECONDS;
	}

	$bucket_floor = static function ( $timestamp, $bucket_mode ) {
		if ( 'hourly' === $bucket_mode ) {
			return intval( floor( $timestamp / HOUR_IN_SECONDS ) * HOUR_IN_SECONDS );
		}

		if ( 'daily' === $bucket_mode ) {
			return intval( floor( $timestamp / DAY_IN_SECONDS ) * DAY_IN_SECONDS );
		}

		$day_start = intval( floor( $timestamp / DAY_IN_SECONDS ) * DAY_IN_SECONDS );
		$weekday = intval( gmdate( 'N', $day_start ) );
		return $day_start - ( $weekday - 1 ) * DAY_IN_SECONDS;
	};

	$start_aligned = $bucket_floor( $period_start, $bucket );
	$end_aligned = $bucket_floor( $now, $bucket ) + $step;
	if ( $end_aligned <= $start_aligned ) {
		$end_aligned = $start_aligned + $step;
	}

	$period_span = $end_aligned - $start_aligned;
	$prev_start = $start_aligned - $period_span;
	$prev_end = $start_aligned;

	$group_expr = 'FLOOR(created / 86400) * 86400';
	if ( 'hourly' === $bucket ) {
		$group_expr = 'FLOOR(created / 3600) * 3600';
	} elseif ( 'weekly' === $bucket ) {
		$group_expr = 'FLOOR((created - 345600) / 604800) * 604800 + 345600';
	}

	$fetch_contacts = static function ( $table_name, $ts_start, $ts_end, $wpdb_obj, $group_sql ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- group expression is whitelisted
		$sql = "SELECT {$group_sql} AS grp,
		               COUNT(*) AS registrations,
		               SUM(CASE WHEN confirmed > 0 THEN 1 ELSE 0 END) AS confirmations
		        FROM {$table_name}
		        WHERE created >= %d AND created < %d
		        GROUP BY grp
		        ORDER BY grp ASC";

		return $wpdb_obj->get_results( $wpdb_obj->prepare( $sql, $ts_start, $ts_end ) );
	};

	$fetch_counts = static function ( $table_name, $ts_start, $ts_end, $wpdb_obj, $group_sql ) {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- group expression is whitelisted
		$sql = "SELECT {$group_sql} AS grp,
		               COUNT(*) AS count
		        FROM {$table_name}
		        WHERE created >= %d AND created < %d
		        GROUP BY grp
		        ORDER BY grp ASC";

		return $wpdb_obj->get_results( $wpdb_obj->prepare( $sql, $ts_start, $ts_end ) );
	};

	$current_contacts_rows = $fetch_contacts( $table_contacts, $start_aligned, $end_aligned, $wpdb, $group_expr );
	$current_tickets_rows = $fetch_counts( $table_tickets, $start_aligned, $end_aligned, $wpdb, $group_expr );
	$current_messages_rows = $fetch_counts( $table_messages, $start_aligned, $end_aligned, $wpdb, $group_expr );
	$current_accounts_rows = array();

	$previous_contacts_rows = [];
	$previous_tickets_rows = [];
	$previous_messages_rows = [];
	$previous_accounts_rows = array();
	if ( $compare ) {
		$previous_contacts_rows = $fetch_contacts( $table_contacts, $prev_start, $prev_end, $wpdb, $group_expr );
		$previous_tickets_rows = $fetch_counts( $table_tickets, $prev_start, $prev_end, $wpdb, $group_expr );
		$previous_messages_rows = $fetch_counts( $table_messages, $prev_start, $prev_end, $wpdb, $group_expr );
	}

	$accounts_available = false;
	$total_accounts_overall = 0;
	if ( ! empty( $options['accounts_db'] ) && ! empty( $options['accounts_host'] ) ) {
		$accounts_db = new \mysqli( $options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], $options['accounts_port'] );
		if ( ! $accounts_db->connect_error ) {
			$table_check = $accounts_db->query( "SHOW TABLES LIKE 'accounts'" );
			if ( $table_check && $table_check->num_rows > 0 ) {
				$accounts_available = true;

				$fetch_remote_counts = static function ( $mysqli_obj, $ts_start, $ts_end, $group_sql ) {
					$rows = array();
					$sql = "SELECT {$group_sql} AS grp, COUNT(*) AS count FROM accounts WHERE created >= ? AND created < ? GROUP BY grp ORDER BY grp ASC";
					$stmt = $mysqli_obj->prepare( $sql );
					if ( ! $stmt ) {
						return $rows;
					}

					$stmt->bind_param( 'ii', $ts_start, $ts_end );
					$stmt->execute();
					$result = $stmt->get_result();
					if ( $result ) {
						while ( $row = $result->fetch_assoc() ) {
							$rows[] = $row;
						}
						$result->free();
					}

					$stmt->close();
					return $rows;
				};

				$current_accounts_rows = $fetch_remote_counts( $accounts_db, $start_aligned, $end_aligned, $group_expr );
				if ( $compare ) {
					$previous_accounts_rows = $fetch_remote_counts( $accounts_db, $prev_start, $prev_end, $group_expr );
				}

				$total_accounts_result = $accounts_db->query( 'SELECT COUNT(*) AS total FROM accounts' );
				if ( $total_accounts_result ) {
					$total_accounts_overall = intval( $total_accounts_result->fetch_assoc()['total'] ?? 0 );
					$total_accounts_result->free();
				}
			}

			if ( $table_check ) {
				$table_check->free();
			}

			$accounts_db->close();
		}
	}

	$current_contacts_map = [];
	foreach ( $current_contacts_rows as $row ) {
		$key = intval( $row->grp );
		$current_contacts_map[ $key ] = [
			'registrations' => intval( $row->registrations ),
			'confirmations' => intval( $row->confirmations ),
		];
	}

	$current_tickets_map = [];
	foreach ( $current_tickets_rows as $row ) {
		$current_tickets_map[ intval( $row->grp ) ] = intval( $row->count );
	}

	$current_messages_map = [];
	foreach ( $current_messages_rows as $row ) {
		$current_messages_map[ intval( $row->grp ) ] = intval( $row->count );
	}

	$previous_contacts_map = [];
	foreach ( $previous_contacts_rows as $row ) {
		$key = intval( $row->grp );
		$previous_contacts_map[ $key ] = [
			'registrations' => intval( $row->registrations ),
			'confirmations' => intval( $row->confirmations ),
		];
	}

	$previous_tickets_map = [];
	foreach ( $previous_tickets_rows as $row ) {
		$previous_tickets_map[ intval( $row->grp ) ] = intval( $row->count );
	}

	$previous_messages_map = [];
	foreach ( $previous_messages_rows as $row ) {
		$previous_messages_map[ intval( $row->grp ) ] = intval( $row->count );
	}

	$current_accounts_map = array();
	foreach ( $current_accounts_rows as $row ) {
		$current_accounts_map[ intval( $row['grp'] ?? 0 ) ] = intval( $row['count'] ?? 0 );
	}

	$previous_accounts_map = array();
	foreach ( $previous_accounts_rows as $row ) {
		$previous_accounts_map[ intval( $row['grp'] ?? 0 ) ] = intval( $row['count'] ?? 0 );
	}

	$format_label = static function ( $timestamp, $bucket_mode ) {
		if ( 'hourly' === $bucket_mode ) {
			return gmdate( 'm-d H:00', $timestamp );
		}

		if ( 'daily' === $bucket_mode ) {
			return gmdate( 'Y-m-d', $timestamp );
		}

		return 'W' . gmdate( 'W', $timestamp ) . ' ' . gmdate( 'Y', $timestamp );
	};

	$labels = [];
	$data_reg = [];
	$data_conf = [];
	$data_tickets = [];
	$data_messages = [];
	$data_accounts = array();
	$data_reg_prev = [];
	$data_conf_prev = [];
	$data_tickets_prev = [];
	$data_messages_prev = [];
	$data_accounts_prev = array();

	$bucket_count = 0;
	for ( $t = $start_aligned; $t < $end_aligned; $t += $step ) {
		$bucket_count++;
		$labels[] = $format_label( $t, $bucket );

		$current_contact = $current_contacts_map[ $t ] ?? [ 'registrations' => 0, 'confirmations' => 0 ];
		$data_reg[] = intval( $current_contact['registrations'] );
		$data_conf[] = intval( $current_contact['confirmations'] );
		$data_tickets[] = intval( $current_tickets_map[ $t ] ?? 0 );
		$data_messages[] = intval( $current_messages_map[ $t ] ?? 0 );
		$data_accounts[] = intval( $current_accounts_map[ $t ] ?? 0 );
	}

	if ( $compare ) {
		for ( $i = 0; $i < $bucket_count; $i++ ) {
			$bucket_ts = $prev_start + ( $i * $step );
			$prev_contact = $previous_contacts_map[ $bucket_ts ] ?? [ 'registrations' => 0, 'confirmations' => 0 ];

			$data_reg_prev[] = intval( $prev_contact['registrations'] );
			$data_conf_prev[] = intval( $prev_contact['confirmations'] );
			$data_tickets_prev[] = intval( $previous_tickets_map[ $bucket_ts ] ?? 0 );
			$data_messages_prev[] = intval( $previous_messages_map[ $bucket_ts ] ?? 0 );
			$data_accounts_prev[] = intval( $previous_accounts_map[ $bucket_ts ] ?? 0 );
		}
	}

	$total_reg = array_sum( $data_reg );
	$total_conf = array_sum( $data_conf );
	$total_tickets = array_sum( $data_tickets );
	$total_messages = array_sum( $data_messages );
	$total_accounts = array_sum( $data_accounts );
	$total_reg_overall = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$table_contacts}" ) );
	$total_conf_overall = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$table_contacts} WHERE confirmed > 0" ) );
	$total_tickets_overall = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$table_tickets}" ) );
	$total_messages_overall = intval( $wpdb->get_var( "SELECT COUNT(*) FROM {$table_messages}" ) );

	$js_labels = wp_json_encode( $labels );
	$js_reg = wp_json_encode( $data_reg );
	$js_conf = wp_json_encode( $data_conf );
	$js_tickets = wp_json_encode( $data_tickets );
	$js_messages = wp_json_encode( $data_messages );
	$js_accounts = wp_json_encode( $data_accounts );
	$js_reg_prev = wp_json_encode( $data_reg_prev );
	$js_conf_prev = wp_json_encode( $data_conf_prev );
	$js_tickets_prev = wp_json_encode( $data_tickets_prev );
	$js_messages_prev = wp_json_encode( $data_messages_prev );
	$js_accounts_prev = wp_json_encode( $data_accounts_prev );

	if ( isset( $_GET['export'] ) && 'csv' === sanitize_text_field( wp_unslash( $_GET['export'] ?? '' ) ) ) {
		$filename = 'support-stats-' . $timeframe . '-' . gmdate( 'Ymd-His', $now ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );

		$output = fopen( 'php://output', 'w' );
		$csv_header = [ 'period', 'registrations', 'confirmations', 'conversations', 'messages' ];
		if ( $accounts_available ) {
			$csv_header[] = 'accounts';
		}
		fputcsv( $output, $csv_header );
		for ( $i = 0; $i < count( $labels ); $i++ ) {
			$row = [
				$labels[ $i ],
				intval( $data_reg[ $i ] ?? 0 ),
				intval( $data_conf[ $i ] ?? 0 ),
				intval( $data_tickets[ $i ] ?? 0 ),
				intval( $data_messages[ $i ] ?? 0 ),
			];
			if ( $accounts_available ) {
				$row[] = intval( $data_accounts[ $i ] ?? 0 );
			}
			fputcsv( $output, $row );
		}
		fclose( $output );
		exit;
	}

	$timeframe_groups = [
		__( 'Hourly', 'live-support-tickets' ) => [ 'wtd', '1w' ],
		__( 'Daily', 'live-support-tickets' ) => [ 'mtd', '1m', '2m', '3m' ],
		__( 'Weekly', 'live-support-tickets' ) => [ '6m', 'ytd', '1y', '2y', '4y' ],
	];

	$timeframe_titles = [
		'wtd' => __( 'WTD (starting Monday) - hourly', 'live-support-tickets' ),
		'1w'  => __( '1 Week - hourly', 'live-support-tickets' ),
		'mtd' => __( 'MTD', 'live-support-tickets' ),
		'1m'  => __( '1 Month - daily', 'live-support-tickets' ),
		'2m'  => __( '2 Months - daily', 'live-support-tickets' ),
		'3m'  => __( '3 Months - daily', 'live-support-tickets' ),
		'6m'  => __( '6 Months - weekly', 'live-support-tickets' ),
		'ytd' => __( 'YTD', 'live-support-tickets' ),
		'1y'  => __( '1 Year - weekly', 'live-support-tickets' ),
		'2y'  => __( '2 Years - weekly', 'live-support-tickets' ),
		'4y'  => __( '4 Years - weekly', 'live-support-tickets' ),
	];

	$current_title = $timeframe_titles[ $timeframe ] ?? $presets[ $timeframe ]['label'];

	$cards = [
		[
			'label' => __( 'Registrations', 'live-support-tickets' ),
			'value' => $total_reg,
			'icon'  => 'dashicons-businessperson',
			'color' => '#4A90D9',
			'note'  => sprintf(
				/* translators: %s: total registration count */
				__( '%s total registrations', 'live-support-tickets' ),
				number_format_i18n( $total_reg_overall )
			),
		],
		[
			'label' => __( 'Confirmations', 'live-support-tickets' ),
			'value' => $total_conf,
			'icon'  => 'dashicons-yes-alt',
			'color' => '#27AE60',
			'note'  => sprintf(
				/* translators: %s: total confirmation count */
				__( '%s total confirmations', 'live-support-tickets' ),
				number_format_i18n( $total_conf_overall )
			),
		],
		[
			'label' => __( 'Conversations', 'live-support-tickets' ),
			'value' => $total_tickets,
			'icon'  => 'dashicons-format-chat',
			'color' => '#E67E22',
			'note'  => sprintf(
				/* translators: %s: total conversation count */
				__( '%s total conversations', 'live-support-tickets' ),
				number_format_i18n( $total_tickets_overall )
			),
		],
		[
			'label' => __( 'Messages', 'live-support-tickets' ),
			'value' => $total_messages,
			'icon'  => 'dashicons-email-alt',
			'color' => '#8E44AD',
			'note'  => sprintf(
				/* translators: %s: total message count */
				__( '%s total messages', 'live-support-tickets' ),
				number_format_i18n( $total_messages_overall )
			),
		],
	];

	if ( $accounts_available ) {
		$cards[] = [
			'label' => __( 'Accounts', 'live-support-tickets' ),
			'value' => $total_accounts,
			'icon'  => 'dashicons-admin-users',
			'color' => '#16A085',
			'note'  => $total_accounts_overall ? sprintf(
				/* translators: %s: total account count */
				__( '%s total remote accounts', 'live-support-tickets' ),
				number_format_i18n( $total_accounts_overall )
			) : '',
		];
	}
	?>
	<div class="wrap">
	<h2>
		<span class="dashicons dashicons-chart-line" style="font-size:1.4em;vertical-align:middle;margin-right:6px;"></span>
		<?php esc_html_e( 'Support Stats', 'live-support-tickets' ); ?>
		<span style="font-size:.6em;font-weight:400;margin-left:12px;color:#777;"><?php echo esc_html( $current_title ); ?></span>
	</h2>

	<!-- Timeframe and compare controls -->
	<div style="margin:0 0 20px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
			<input type="hidden" name="page" value="vw-support-stats" />
			<select name="timeframe" style="min-width:260px;">
				<?php foreach ( $timeframe_groups as $group_label => $group_options ) : ?>
				<optgroup label="<?php echo esc_attr( $group_label ); ?>">
					<?php foreach ( $group_options as $option_key ) : ?>
					<option value="<?php echo esc_attr( $option_key ); ?>" <?php selected( $timeframe, $option_key ); ?>>
						<?php echo esc_html( $timeframe_titles[ $option_key ] ); ?>
					</option>
					<?php endforeach; ?>
				</optgroup>
				<?php endforeach; ?>
			</select>

			<label style="display:flex;align-items:center;gap:4px;">
				<input type="hidden" name="compare" value="0" />
				<input type="checkbox" name="compare" value="1" <?php checked( $compare ); ?> />
				<?php esc_html_e( 'Compare with previous period', 'live-support-tickets' ); ?>
			</label>

			<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'live-support-tickets' ); ?></button>
		</form>

		<?php
		$export_url = add_query_arg(
			[
				'page' => 'vw-support-stats',
				'timeframe' => $timeframe,
				'compare' => $compare ? 1 : 0,
				'export' => 'csv',
			],
			admin_url( 'admin.php' )
		);
		?>
		<a href="<?php echo esc_url( $export_url ); ?>" class="button"><?php esc_html_e( 'Export CSV', 'live-support-tickets' ); ?></a>
	</div>

	<!-- Summary cards -->
	<div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:24px;">
		<?php foreach ( $cards as $card ) : ?>
		<div style="flex:1;min-width:160px;background:#fff;border-left:4px solid <?php echo esc_attr( $card['color'] ); ?>;
		            border-radius:4px;padding:16px 20px;box-shadow:0 1px 4px rgba(0,0,0,.08);">
			<div style="display:flex;align-items:center;gap:10px;">
				<span class="dashicons <?php echo esc_attr( $card['icon'] ); ?>"
				      style="font-size:2em;color:<?php echo esc_attr( $card['color'] ); ?>;"></span>
				<div>
					<div style="font-size:2em;font-weight:700;line-height:1.1;"><?php echo number_format( $card['value'] ); ?></div>
					<div style="color:#777;font-size:.85em;"><?php echo esc_html( $card['label'] ); ?></div>
					<?php if ( ! empty( $card['note'] ) ) : ?>
					<div style="color:#999;font-size:.75em;margin-top:4px;"><?php echo esc_html( $card['note'] ); ?></div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php endforeach; ?>
	</div>

	<!-- Chart: Contacts -->
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:4px;padding:20px;margin-bottom:20px;">
		<h3 style="margin-top:0;"><?php esc_html_e( 'Contact Registrations & Confirmations', 'live-support-tickets' ); ?></h3>
		<canvas id="vws-chart-contacts" style="max-height:280px;"></canvas>
	</div>

	<!-- Chart: Conversations -->
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:4px;padding:20px;margin-bottom:20px;">
		<h3 style="margin-top:0;"><?php esc_html_e( 'New Conversations', 'live-support-tickets' ); ?></h3>
		<canvas id="vws-chart-tickets" style="max-height:280px;"></canvas>
	</div>

	<!-- Chart: Messages -->
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:4px;padding:20px;margin-bottom:20px;">
		<h3 style="margin-top:0;"><?php esc_html_e( 'New Messages', 'live-support-tickets' ); ?></h3>
		<canvas id="vws-chart-messages" style="max-height:280px;"></canvas>
	</div>

	<?php if ( $accounts_available ) : ?>
	<div style="background:#fff;border:1px solid #e0e0e0;border-radius:4px;padding:20px;margin-bottom:20px;">
		<h3 style="margin-top:0;"><?php esc_html_e( 'New Accounts', 'live-support-tickets' ); ?></h3>
		<canvas id="vws-chart-accounts" style="max-height:280px;"></canvas>
	</div>
	<?php endif; ?>

	<?php
	wp_enqueue_script( 'vws-chart-js', plugins_url( 'static/vendor/chartjs/chart.umd.js', dirname( __FILE__ ) ), array(), '4.4.0', false );
	wp_print_scripts( 'vws-chart-js' );
	?>
	<script>
	(function () {
		var labels   = <?php echo $js_labels; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var reg      = <?php echo $js_reg; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var conf     = <?php echo $js_conf; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var tickets  = <?php echo $js_tickets; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var messages = <?php echo $js_messages; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var accounts = <?php echo $js_accounts; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var regPrev      = <?php echo $js_reg_prev; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var confPrev     = <?php echo $js_conf_prev; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var ticketsPrev  = <?php echo $js_tickets_prev; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var messagesPrev = <?php echo $js_messages_prev; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var accountsPrev = <?php echo $js_accounts_prev; // phpcs:ignore WordPress.Security.EscapeOutput ?>;
		var compareEnabled = <?php echo wp_json_encode( $compare ); ?>;

		var pointRadius  = labels.length > 60 ? 1 : (labels.length > 20 ? 2 : 3);
		var defaults = { tension: 0.35, fill: true, borderWidth: 2, pointRadius: pointRadius };

		var gridColor = 'rgba(0,0,0,.06)';
		var scaleOpts = {
			x: { grid: { color: gridColor }, ticks: { maxTicksLimit: 12, maxRotation: 45 } },
			y: { grid: { color: gridColor }, beginAtZero: true, ticks: { precision: 0 } }
		};

		function makeChart( id, datasets, type ) {
			var ctx = document.getElementById( id );
			if ( ! ctx ) return;
			new Chart( ctx, {
				type: type || 'line',
				data: { labels: labels, datasets: datasets },
				options: {
					responsive: true,
					maintainAspectRatio: true,
					interaction: { mode: 'index', intersect: false },
					plugins: { legend: { position: 'top' } },
					scales: scaleOpts
				}
			} );
		}

		var contactDatasets = [
			Object.assign( {}, defaults, {
				label: '<?php echo esc_js( __( 'Registrations', 'live-support-tickets' ) ); ?>',
				data: reg,
				borderColor: '#4A90D9',
				backgroundColor: 'rgba(74,144,217,0.12)'
			} ),
			Object.assign( {}, defaults, {
				label: '<?php echo esc_js( __( 'Confirmations', 'live-support-tickets' ) ); ?>',
				data: conf,
				borderColor: '#27AE60',
				backgroundColor: 'rgba(39,174,96,0.12)'
			} )
		];

		if ( compareEnabled ) {
			contactDatasets.push(
				Object.assign( {}, defaults, {
					label: '<?php echo esc_js( __( 'Registrations (Previous)', 'live-support-tickets' ) ); ?>',
					data: regPrev,
					fill: false,
					borderDash: [6, 4],
					borderColor: '#7FB6EA',
					backgroundColor: 'rgba(127,182,234,0.04)'
				} ),
				Object.assign( {}, defaults, {
					label: '<?php echo esc_js( __( 'Confirmations (Previous)', 'live-support-tickets' ) ); ?>',
					data: confPrev,
					fill: false,
					borderDash: [6, 4],
					borderColor: '#66C985',
					backgroundColor: 'rgba(102,201,133,0.04)'
				} )
			);
		}

		makeChart( 'vws-chart-contacts', contactDatasets );

		var ticketDatasets = [
			Object.assign( {}, defaults, {
				label: '<?php echo esc_js( __( 'Conversations', 'live-support-tickets' ) ); ?>',
				data: tickets,
				borderColor: '#E67E22',
				backgroundColor: 'rgba(230,126,34,0.12)'
			} )
		];

		if ( compareEnabled ) {
			ticketDatasets.push(
				Object.assign( {}, defaults, {
					label: '<?php echo esc_js( __( 'Conversations (Previous)', 'live-support-tickets' ) ); ?>',
					data: ticketsPrev,
					fill: false,
					borderDash: [6, 4],
					borderColor: '#F0AF72',
					backgroundColor: 'rgba(240,175,114,0.04)'
				} )
			);
		}

		makeChart( 'vws-chart-tickets', ticketDatasets );

		var messageDatasets = [
			Object.assign( {}, defaults, {
				label: '<?php echo esc_js( __( 'Messages', 'live-support-tickets' ) ); ?>',
				data: messages,
				borderColor: '#8E44AD',
				backgroundColor: 'rgba(142,68,173,0.12)'
			} )
		];

		if ( compareEnabled ) {
			messageDatasets.push(
				Object.assign( {}, defaults, {
					label: '<?php echo esc_js( __( 'Messages (Previous)', 'live-support-tickets' ) ); ?>',
					data: messagesPrev,
					fill: false,
					borderDash: [6, 4],
					borderColor: '#B07BC9',
					backgroundColor: 'rgba(176,123,201,0.04)'
				} )
			);
		}

		makeChart( 'vws-chart-messages', messageDatasets );

		if ( document.getElementById( 'vws-chart-accounts' ) ) {
			var accountDatasets = [
				Object.assign( {}, defaults, {
					label: '<?php echo esc_js( __( 'Accounts', 'live-support-tickets' ) ); ?>',
					data: accounts,
					borderColor: '#16A085',
					backgroundColor: 'rgba(22,160,133,0.12)'
				} )
			];

			if ( compareEnabled ) {
				accountDatasets.push(
					Object.assign( {}, defaults, {
						label: '<?php echo esc_js( __( 'Accounts (Previous)', 'live-support-tickets' ) ); ?>',
						data: accountsPrev,
						fill: false,
						borderDash: [6, 4],
						borderColor: '#5EC2AE',
						backgroundColor: 'rgba(94,194,174,0.04)'
					} )
				);
			}

			makeChart( 'vws-chart-accounts', accountDatasets );
		}
	})();
	</script>
	</div><!-- .wrap -->
	<?php
}

static function adminConversationNew()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

?>
<div class="wrap">
		<h3><span class="dashicons dashicons-admin-comments"></span>New Conversation /  Support & Contact Forms / VideoWhisper</h3>
		Open a new conversation with a new or existing contact. This will create a new contact if not existent and user will confirm it on access.
		</div>
		<?php

	$options = self::getOptions();

	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$name =	 sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$department_id = intval( $_POST['department'] ?? 0 );

	if (!$email || !$department_id)
	{
		$departments = self::departments(0,0,0, $options);
		
		echo '<form action="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-conversation-new', 'vwsec') ) . '" method="post">';
		echo '<table class="form-table">';
		echo '<tr><th scope="row">Email</th><td><input type="text" name="email" value="' . esc_attr( sanitize_email( wp_unslash( $_GET['email'] ?? '' ) ) ) . '" /></td></tr>';
		echo '<tr><th scope="row">Name</th><td><input type="text" name="name" value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET['name'] ?? '' ) )  ) . '" /></td></tr>';

		echo '<tr><th scope="row">Department</th><td><select name="department">';

		foreach ($departments as $depart)
		{
			echo '<option value="' . esc_attr($depart['value']) . '">' . esc_html($depart['text']) . '</option>';	
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row" colspan="2"><input class="button" type="submit" name="submit" id="submit" value="Open New Conversation"/></th></tr>';
		echo '</table>';
		echo '</form>';
	}else
	{

	$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
	if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
	{
		echo 'Invalid nonce!';
		exit;
	}

	global $wpdb;
	$table_contacts = $wpdb->prefix . 'vws_contacts';
	$table_tickets = $wpdb->prefix . 'vws_tickets';
	$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';

	$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE contact = %s", $email ) );
	if (!$contact)
	{
		$meta = [];
		$meta['created_by'] = 'conversation_new';
		$metaS = maybe_serialize($meta);

		//if user exists, use it
		$user = get_user_by( 'email', $email );
		if ($user) 
		{
			$uid = $user->ID;
			$name = $user->display_name;
			$confirmed = time();
			echo 'User found: ' . esc_html( $name ) . ', #' . intval( $uid ) . '<br/>';
		}
		else
		{ 
			$uid = 0;
			$confirmed = 0;
		}

		if (!$name) $name = substr(strstr($email, '@'), 1);

		$type = 'email';
		$pin = self::pinGenerate();

		$sqlI = $wpdb->prepare(
			"INSERT INTO `$table_contacts` ( `uid`, `name`, `contact`, `type`, `pin`, `created`, `meta`, `confirmed` ) VALUES ( %d, %s, %s, %s, %s, %d, %s, %d )",
			$uid, $name, $email, $type, $pin, time(), $metaS, $confirmed
		);
		$wpdb->query( $sqlI );
		$contact_id = $wpdb->insert_id;

		$args = [ 'contact' => $contact_id, 'confirm' => $pin];
	
	}
	else
	{	
		echo 'Contact found: ' . esc_html( $contact->name ) . ', #' . intval( $contact->id ). '<br/>';

		$contact_id = $contact->id;
		$args = [ 'contact' => $contact_id, 'confirm' => $contact->pin];
	}

	//create a new ticket/conversation 
		$meta = [];
		$meta['created_contact'] = $contact_id;
		$meta['created_ip'] = self::get_ip_address();
		$meta['created_time'] = time();
		$meta['created_by'] = 'adminConversationNew/open_conversation';

		$department = self::departments(0, 0, 0, $options, $department_id);
		$type = $department['type'];

	$metaS = maybe_serialize($meta);

	$sqlI = $wpdb->prepare(
		"INSERT INTO `$table_tickets` ( `department`, `created`, `meta`, `status`, `type`, `site`, `content`, `creator`) VALUES ( %d, %d, %s, %d, %s, %d, %d, %d )",
		$department_id, time(), $metaS, 0, $type, 0, 0, 0
	);
	$wpdb->query( $sqlI );
	$ticket_id = $wpdb->insert_id;

	if (!$ticket_id) {
	echo 'SQL error: ' . esc_html($wpdb->last_error) . ' / ' . esc_html($sqlI) . '<br/>';
	return;
	}
	else
	{
		echo 'Conversation was created: #' . intval( $ticket_id ) . '<br/>';
		$args['ticket'] = $ticket_id;
	}

	//add representative contact to ticket and generate access pin
	$repPin = self::pinGenerate();
	//retrieve current user contact 
	$repContact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE uid = %d LIMIT 1", get_current_user_id() ) );
	if ($repContact)
	{
		$repArgs = [ 'contact' => $repContact->id, 'rep' => $repContact->pin, 'ticket' => $ticket_id, 'code' => $repPin];

		$sqlI = $wpdb->prepare(
			"INSERT INTO `$table_ticket_contacts` ( `tid`, `cid`, `pin`, `rep` ) VALUES ( %d, %d, %s, %d )",
			$ticket_id, $repContact->id, $repPin, 1
		);
		$wpdb->query($sqlI);

		$ticket_contact_id = $wpdb->insert_id;
		if (!$ticket_contact_id) {
			echo 'Last SQL error: ' . esc_html( $wpdb->last_error . ' / ' . $sqlI ). '<br/>';
		}

		$repURL = add_query_arg( $repArgs , $options['appURL'] ) . '#vws';
		echo 'Representative Conversation URL: ' . esc_html( $repURL ) . '<br/>';
		echo '<a class="button primary" href="' . esc_url( $repURL ) . '" target="_blank">Open Conversation</a><br/>';
	}

	//add target contact to ticket and generate access pin
	$pin = self::pinGenerate();
	
	$sqlI = $wpdb->prepare(
		"INSERT INTO `$table_ticket_contacts` ( `tid`, `cid`, `pin`, `rep` ) VALUES ( %d, %d, %s, %d )",
		$ticket_id, $contact_id, $pin, 0
	);
	$wpdb->query($sqlI);

	$ticket_contact_id = $wpdb->insert_id;
	if (!$ticket_contact_id) {
		echo 'Last SQL error: ' . esc_html( $wpdb->last_error . ' / ' . $sqlI ). '<br/>';
	}
	else $args['code'] = $pin;

	$url = add_query_arg( $args , $options['appURL'] ) . '#vws';

	$subject = $options['notifyTicketSubject'];
	$message = $options['notifyTicketMessage'] . " \n" . $url;
	$replace = [ '{sender}' => $repContact->name ?? '{unknown}', '{department}' => self::departmentName($department_id, $options), '{preview}' => self::messageNotifyPreview( __('New Conversation', 'live-support-tickets'), $repContact->type), '{url}' => $url ];
	$subject = strtr($subject, $replace);
	$message = strtr($message, $replace);
	//self::notifyContact($contact_id, $subject, $message . ' ' . $url, $options, false, $ticket_id); // notify on new conversations (not needed as it will be done on first message)

	//display ticket
	//$params = "ticket:'$ticket_id', contact:'$contact_id', rep:'". $repContact->pin ."', code:'$repPin', devMode:'1'";
	//echo do_shortcode( '[videowhisper_support params="'. $params . '"]' );

	echo '<p>Notification sent to ' . esc_html( $email ) . ' for ticket.<br/>';
	echo 'Contact will be notified by email and will be able to access the contact form by clicking the link in the email.<p/>';

	}

echo '<h4>Settings</h4>';
echo 'Email subject:<br/> ' . esc_html( $options['notifyTicketSubject'] ) . '<br/>';
echo 'Email message:<br/> ' . esc_html( $options['notifyTicketMessage'] ) . '<br/>'; 
}

static function adminInvite()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-email"></span>Invite /  Contact Support CRM / VideoWhisper</h3>
		Invite a contact to open a conversation, by email with contact page URL. This will create a new contact if not existent and user will confirm it on access.
		</div>
		<?php

	$options = self::getOptions();

	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$name =	 sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$department = sanitize_text_field( wp_unslash( $_POST['department'] ?? '' ) );

	if (!$email || !$department)
	{
		$departments = self::departments(0,0,0, $options);
		
		echo '<form action="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-invite', 'vwsec') ) . '" method="post">';
		echo '<table class="form-table">';
		echo '<tr><th scope="row">Email</th><td><input type="text" name="email" value="' . esc_attr( sanitize_email( wp_unslash( $_GET['email'] ?? '' ) ) ) . '" /></td></tr>';
		echo '<tr><th scope="row">Name</th><td><input type="text" name="name" value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET['name'] ?? '' ) )  ) . '" /></td></tr>';

		echo '<tr><th scope="row">Department</th><td><select name="department">';

		foreach ($departments as $depart)
		{
			echo '<option value="' . esc_attr($depart['text']) . '">' . esc_html($depart['text']) . '</option>';	
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row" colspan="2"><input class="button" type="submit" name="submit" id="submit" value="Invite"/></th></tr>';
		echo '</table>';
		echo '</form>';
	}else
	{

	$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
	if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
	{
		echo 'Invalid nonce!';
		exit;
	}

	global $wpdb;
	$table_contacts = $wpdb->prefix . 'vws_contacts';

	$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE contact = %s", $email ) );
	if (!$contact)
	{
		$meta = [];
		$meta['created_by'] = 'department_invite';
		$metaS = maybe_serialize($meta);

		//if user exists, use it
		$user = get_user_by( 'email', $email );
		if ($user) 
		{
			$uid = $user->ID;
			$name = $user->display_name;
			$confirmed = time();
			echo 'User found: ' . esc_html( $name ) . ', #' . intval( $uid ) . '<br/>';
		}
		else
		{ 
			$uid = 0;
			$confirmed = 0;
		}

		if (!$name) $name = substr(strstr($email, '@'), 1);

		$type = 'email';
		$pin = self::pinGenerate();

		$sqlI = $wpdb->prepare(
			"INSERT INTO `$table_contacts` ( `uid`, `name`, `contact`, `type`, `pin`, `created`, `meta`, `confirmed` ) VALUES ( %d, %s, %s, %s, %s, %d, %s, %d )",
			$uid, $name, $email, $type, $pin, time(), $metaS, $confirmed
		);
		$wpdb->query( $sqlI );

		$contact_id = $wpdb->insert_id;

		$args = [ 'contact' => $contact_id, 'confirm' => $pin];
	
	}
	else
	{	
		echo 'Contact found: ' . esc_html( $contact->name ) . ', #' . intval( $contact->id ). '<br/>';

		$contact_id = $contact->id;
		$args = [ 'contact' => $contact_id, 'confirm' => $contact->pin];
	}

	$args['department'] = urlencode( $department );
	$url = add_query_arg( $args , $options['appURL'] ) . '#vws';

	$inviteHtml = self::notificationHtmlContent( 'notifyInviteMessage', $options, array( '{url}' => $url ), $url );
	self::notifyContact($contact_id, $options['notifyInviteSubject'],  $options['notifyInviteMessage'] . " \n" . $url, $options, false, 0, $inviteHtml, 'invite');

	echo '<p>Invitation sent to ' . esc_html( $email ) . ' from deparment ' . esc_html( $department ) . '.<br/>';
	echo 'Contact will be notified by email and will be able to access the contact form by clicking the link in the email.<p/>';

	}

echo '<h4>Settings</h4>';
echo 'Email subject:<br/> ' . esc_html( $options['notifyInviteSubject'] ?? '' ) . '<br/>';
echo 'Email message:<br/> ' . esc_html( $options['notifyInviteMessage'] ?? '' ) . '<br/>'; 
}

static function adminFormInvite()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-email"></span> Form Invite / Contact Support CRM & Contact Forms / VideoWhisper</h3>
		Invite a contact to fill a form, by email with form URL. This will create a new contact if not existent and user will confirm it on access.
		</div>
	<?php	

$options = self::getOptions();

$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
$name =	 sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
$form  = sanitize_text_field( wp_unslash( $_POST['form'] ?? '' ) );

if (!$email || !$form)
{ 
	echo '<form action="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-form-invite', 'vwsec') ) . '" method="post">';
	echo '<table class="form-table">';
	echo '<tr><th scope="row">Email</th><td><input size="30" name="email" value="' . esc_attr( sanitize_email( wp_unslash( $_GET['email'] ?? '' ) ) ) . '"/>*</td></tr>';
	echo '<tr><th scope="row">Contact</th><td><input size="30" name="name" value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET['name'] ?? '' ) ) ) . '"/></td></tr>';
	echo '<tr><th scope="row">Form</th><td><select name="form">';
	if ( is_array( $options['forms'] ) ) foreach ( $options['forms'] as $label => $params )
	{
		echo '<option value="' . esc_attr($label) . '">' . esc_html($label) . '</option>';	
	}
	echo '</select></td></tr>';
	echo '<tr><th scope="row" colspan="2"><input class="button" type="submit" name="submit" id="submit" value="Invite"/></th></tr>';
	echo '</table>';
	echo '</form>';
}
else
{
	$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
	if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
	{
		echo 'Invalid nonce!';
		exit;
	}

	global $wpdb;
	$table_contacts = $wpdb->prefix . 'vws_contacts';

	$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE contact = %s", $email ) );
	if (!$contact)
	{
		$meta = [];
		$meta['created_by'] = 'form_invite';
		$metaS = maybe_serialize($meta);

		//if user exists, use it
		$user = get_user_by( 'email', $email );
		if ($user) 
		{
			$uid = $user->ID;
			$name = $user->display_name;
			$confirmed = time();
			echo 'User found: ' . esc_html( $name ) . ', #' . intval( $uid ) . '<br/>';
		}
		else
		{ 
			$uid = 0;
			$confirmed = 0;
		}

		if (!$name) $name = substr(strstr($email, '@'), 1);

		$type = 'email';
		$pin = self::pinGenerate();

		$sqlI = $wpdb->prepare(
			"INSERT INTO `$table_contacts` ( `uid`, `name`, `contact`, `type`, `pin`, `created`, `meta`, `confirmed` ) VALUES ( %d, %s, %s, %s, %s, %d, %s, %d )",
			$uid, $name, $email, $type, $pin, time(), $metaS, $confirmed
		);
		$wpdb->query( $sqlI );

		$contact_id = $wpdb->insert_id;

		$args = [ 'contact' => $contact_id, 'confirm' => $pin];
	
	}
	else
	{	
		echo 'Contact found: ' . esc_html( $contact->name ) . ', #' . intval( $contact->id ). '<br/>';

		$contact_id = $contact->id;
		$args = [ 'contact' => $contact_id, 'confirm' => $contact->pin];
	}

	$args['form'] = urlencode( $form );
	$url = add_query_arg( $args , $options['appURL'] ) . '#vws';

	$formInviteHtml = self::notificationHtmlContent( 'notifyFormInviteMessage', $options, array( '{url}' => $url ), $url );
	self::notifyContact($contact_id, $form . ': ' . $options['notifyFormInviteSubject'], $form . ': ' . $options['notifyFormInviteMessage'] . " \n" . $url, $options, false, 0, $formInviteHtml, 'form-invite');

	echo '<p>Invitation sent to ' . esc_html( $email ) . ' for form ' . esc_html( $form ) . '.<br/>';
	echo 'Contact will be notified by email and will be able to access the form by clicking the link in the email.<p/>';
}
echo '<h4>Settings</h4>';
echo 'Email subject:<br/> #Form#: ' . esc_html( $options['notifyFormInviteSubject'] ) . '<br/>';
echo 'Email message:<br/> #Form#: ' . esc_html( $options['notifyFormInviteMessage'] ) . '<br/>'; 
}


static function adminProperties()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getOptions();
	global $wpdb;

	$table_contacts = $wpdb->prefix . 'vws_contacts';
	$table_properties = $wpdb->prefix . 'vws_properties'; //payments, services, etc

	/* 
	//$table_properties structure:
	CREATE TABLE `$table_properties` (
			  `id` int(11) NOT NULL AUTO_INCREMENT,
			  `type` varchar(32) NOT NULL,
			  `name` varchar(64) NOT NULL,
			  `value` mediumtext NOT NULL,
			  `category` varchar(64) NOT NULL, 
			  `group` varchar(64) NOT NULL,
			  `owner` varchar(64) NOT NULL,
			  `meta` mediumtext NOT NULL,
			  `cid` int(11) NOT NULL DEFAULT '0',
			  `created` int(11) NOT NULL,
			  `updated` int(11) NOT NULL,
			  `status` tinyint(4) NOT NULL DEFAULT '0',
			  `site` int(11) NOT NULL DEFAULT '0',
			  PRIMARY KEY (`id`),
			  KEY `type` (`type`),
			  KEY `name` (`name`),
			  KEY `category` (`category`),
			  KEY `group` (`group`),
			  KEY `owner` (`owner`),
			  KEY `cid` (`cid`),
			  KEY `created` (`created`),
			  KEY `updated` (`updated`),
			  KEY `status` (`status`),
			  KEY `site` (`site`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper  - Support - Properties @2023';

	*/

	?>
	<div class="wrap">
	<h3><span class="dashicons dashicons-admin-comments"></span> Properties / Contact Forms, Support, CRM / VideoWhisper     
	<a href="<?php echo esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-properties&action=upload-properties'), 'upload_properties') ); ?>" class="button-primary">Upload Properties</a>
</h3>
	</div>
<?php

if (isset($_GET['action']) && $_GET['action'] == 'upload-properties') {
	if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'upload_properties')) {
		die('Security check failed');
	}

	if (isset($_GET['action']) && $_GET['action'] == 'upload-properties') {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'upload_properties')) {
			die('Security check failed');
		}
		?>
		<h2>Upload Properties</h2>
<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( wp_nonce_url( admin_url('admin.php?page=vw-support-properties&action=process-upload'), 'process_upload' ) ); ?>">
	<table class="form-table">
		<tbody>
			<tr>
				<th scope="row"><label for="csv_file">Select CSV File:</label></th>
				<td><input type="file" name="csv_file" id="csv_file" accept=".csv" required /></td>
			</tr>
			<tr>
				<th scope="row"><label for="file_type">Select File Type:</label></th>
				<td>
					<select name="file_type" id="file_type" class="regular-text" required>
						<option value="auto">Auto</option>
						<option value="CpanelAccounts">WHM/Cpanel Accounts</option>
						<option value="StripeSubscriptions">Stripe Subscriptions</option>
					</select>
				</td>
			</tr>
		</tbody>
	</table>
	<p>
		<input type="submit" value="Upload" class="button button-primary" />
	</p>
</form>
		<?php
		
	}
	
}

if (isset($_GET['action']) && $_GET['action'] == 'process-upload') {
	if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'process_upload')) {
		die('Security check failed');
	}

	if (isset($_FILES['csv_file']))
	if (isset( $_FILES['csv_file']['error'], $_FILES['csv_file']['tmp_name'] ) && UPLOAD_ERR_OK === $_FILES['csv_file']['error'] && is_string( $_FILES['csv_file']['tmp_name'] ) && is_uploaded_file( $_FILES['csv_file']['tmp_name'] )) {
		$csv_file = new \SplFileObject($_FILES['csv_file']['tmp_name']);
		$csv_file->setFlags(\SplFileObject::READ_CSV);
		$file_type = sanitize_text_field( wp_unslash( $_POST['file_type'] ?? '' ) );
		if ( ! in_array( $file_type, array( 'auto', 'CpanelAccounts', 'StripeSubscriptions' ), true ) ) wp_die( esc_html__( 'Unsupported CSV format.', 'live-support-tickets' ) );

		//detect
		$first_row = $csv_file->fgetcsv(); // get the header row
	
		$cpanel_accounts_fields = array('Domain', 'IP', 'User Name', 'Email', 'Start Date', 'Disk Partition');
		$is_cpanel_accounts = count(array_intersect($cpanel_accounts_fields, $first_row)) == count($cpanel_accounts_fields);
		if (count($first_row) != 20) $is_cpanel_accounts = false;

		$stripe_subscriptions_fields = array('id', 'Customer ID', 'Customer Description', 'Customer Email', 'Plan', 'Product', 'Quantity', 'Interval', 'Amount', 'Status');
		$is_stripe_subscriptions = count(array_intersect($stripe_subscriptions_fields, $first_row)) == count($stripe_subscriptions_fields);
		if (count($first_row) != 28) $is_stripe_subscriptions = false;

		if ($file_type == 'auto')
		if ($is_cpanel_accounts) {
			$_POST['file_type'] = 'CpanelAccounts';
		} elseif ($is_stripe_subscriptions) {
			$_POST['file_type'] = 'StripeSubscriptions';
		} else {
			$_POST['file_type'] = 'error';
		}
	
		// Verify file type
		if ($file_type == 'CpanelAccounts' && !$is_cpanel_accounts) {
			$_POST['file_type'] = 'error';
		} 

		if ($file_type == 'StripeSubscriptions' && !$is_stripe_subscriptions) {
			$_POST['file_type'] = 'error';
		}
	
	if ($file_type == 'error') {
		echo '<p>Error: ' . esc_html( $file_type  ) . ' #' . count($first_row). ' / Unable to automatically detect or recognize the file type based on the fields in the first row, or the file_type is set incorrectly.</p>';
		//var_dump($first_row);
		return;
	}

		//detect type
		$file_type = sanitize_text_field( wp_unslash( $_POST['file_type'] ?? '' ) );

		$rowsFile = 0;
		$rowsInserted = 0;
		$rowsUpdated = 0;

		while (!$csv_file->eof()) {
			$row = $csv_file->fgetcsv();
			if ( !empty($row) && $row[0] ) {

				$rowsFile++;

				switch ($file_type) {
					case 'CpanelAccounts':
						$data = array(
							'type' => 'CPanel',
							'meta' => json_encode(array_combine($first_row, $row)),
							'value' => $row[0], // Domain
							'name' => $row[2], // User Name
							'owner' => $row[3], // Email
							'category' => $row[8], // Package
							'group' => $row[11], // Server
							'created' => intval($row[12]), // Unix Startdate
							'status' => intval($row[15]), // Is Suspended
							'updated' => time(),
						);

						// Check if any of the emails in the Email field match the 'contact' field in $table_contacts
						$emails = explode(',', $row[3]);
						$found_contact_id = 0;

						foreach ($emails as $email) {
							$email = trim($email);
							$contact = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_contacts WHERE contact = %s", $email));

							if ($contact) {
								$found_contact_id = $contact->id;
								break;
							}
						}

						$data['cid'] = $found_contact_id;

						// Check if the user name already exists
						$existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_properties WHERE `name` = %s AND `group` = %s", $data['name'], $data['group']));

						if ($existing) {
							// Update the row
							$wpdb->update($table_properties, $data, array('id' => $existing->id));
							$rowsUpdated++;
						} else {
							// Insert a new row
							$wpdb->insert($table_properties, $data);
							$rowsInserted++;
						}

						//display $wpdb error and query if any
						if ($wpdb->last_error) {
							echo '<p>Database error: ' . esc_html( $wpdb->last_error ) . ' Query: ' . esc_html( $wpdb->last_query ) . '</p>';
						}

						break;

						case 'StripeSubscriptions':
							$data = array(
								'type' => 'StripeSubscription',
								'meta' => json_encode(array_combine($first_row, $row)),
								'name' => $row[0], // id
								'value' => $row[25], // Customer Name
								'owner' => $row[3], // Customer Email
								'category' => $row[5], // Product
								'group' => $row[7], // Interval
								'created' => strtotime($row[10]), // Created (UTC)
								'status' => $row[9] == 'active' ? 0 : ($row[21] == 'true' ? 2 : 1), // Status
								'updated' => strtotime($row[13]), // Current Period Start (UTC)
							);
						
							// Check if Customer Email or Customer Name matches a contact in the $table_contacts
							$contact = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_contacts WHERE contact = %s OR name = %s", $row[3], $row[24]));
						
							$data['cid'] = $contact ? $contact->id : 0;
						
							// Check if the id already exists
							$existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_properties WHERE name = %s", $data['name']));
						
							if ($existing) {
								// Update the row
								$wpdb->update($table_properties, $data, array('id' => $existing->id));
								$rowsUpdated++;

							} else {
								// Insert a new row
								$wpdb->insert($table_properties, $data);
								$rowsInserted++;
							}
							break;

							case 'auto':
							case 'error':
								// Do nothing
								break;
				}
			}
		}

		echo '<p>' . esc_html( $file_type ) . ' CSV file uploaded successfully. Rows in file: ' . intval( $rowsFile ) . ' Rows inserted: ' . intval( $rowsInserted ) . ' Rows updated: ' . intval( $rowsUpdated ) . '</p>';

		if ($file_type == 'auto') echo '<p>File type was not automatically detected. Count: ' . count($first_row) . ' Header: ' . json_encode($first_row). ' .</p>';

	} else {
		echo '<p>CSV file upload failed';
	}
}

// Check for delete and edit actions
if (isset($_GET['action'])) {
	$action = sanitize_key( wp_unslash( $_GET['action'] ?? '' ) );

	if ($action == 'delete-row' && isset($_GET['id'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'delete_row')) {
			die('Security check failed');
		}

		$id = intval($_GET['id']);
		$wpdb->delete($table_properties, array('id' => $id));
	} elseif ($action == 'edit-row' && isset($_GET['id'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'edit_row')) {
			die('Security check failed');
		}

		$id = intval($_GET['id']);
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_properties} WHERE id = %d", $id), ARRAY_A);

		if ($row) {
			echo '<h2>Edit Row</h2>';
			echo '<form method="post" action="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-properties&action=update-row&id=' . $id), 'update_row') ) . '">';
			// Display the edit form with the row data as default values
			// Add input fields for type, name, value, category, group, owner, meta, status 
			echo '<input type="hidden" name="id" value="' . esc_attr( $id ) . '" />';
			echo '<table class="form-table">';
			echo '<tr><th scope="row"><label for="type">Type</label></th><td><input size=64 type="text" name="type" value="' . esc_attr( $row['type'] ). '" /></td></tr>';
			echo '<tr><th scope="row"><label for="name">Name</label></th><td><input size=64 type="text" name="name" value="' . esc_attr( $row['name'] ). '" /></td></tr>';
			echo '<tr><th scope="row"><label for="value">Value</label></th><td><input size=64 type="text" name="value" value="' . esc_attr( $row['value'] ). '" /></td></tr>';
			echo '<tr><th scope="row"><label for="category">Category</label></th><td><input size=64 type="text" name="category" value="' . esc_attr( $row['category'] ). '" /></td></tr>';
			echo '<tr><th scope="row"><label for="group">Group</label></th><td><input size=64 type="text" name="group" value="' . esc_attr( $row['group'] ). '" /></td></tr>';
			echo '<tr><th scope="row"><label for="owner">Owner</label></th><td><input size=64 type="text" name="owner" value="' . esc_attr( $row['owner'] ). '" /></td></tr>';
			echo '<tr><th scope="row"><label for="meta">Meta</label></th><td><textarea name="meta" rows="5" cols="64">' . esc_attr( $row['meta'] ). '</textarea></td></tr>';
			echo '<tr><th scope="row"><label for="status">Status</label></th><td><input size=3 type="text" name="status" value="' . esc_attr( $row['status'] ). '" /></td></tr>';
			echo '</table>';
			echo '<p class="submit"><input type="submit" name="submit" id="submit" class="button button-primary" value="Update"></p>';
			echo '</form>';
		}
	} elseif ($action == 'update-row' && isset($_POST['id'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'update_row')) {
			die('Security check failed');
		}

		$id = intval( $_POST['id'] ?? 0 );
		// Get the updated values from the form input fields
		$updated_data = array(
			'type' => sanitize_text_field( wp_unslash( $_POST['type'] ?? '' ) ),
			'name' => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'value' => sanitize_text_field( wp_unslash( $_POST['value'] ?? '' ) ),
			'category' => sanitize_text_field( wp_unslash( $_POST['category'] ?? '' ) ),
			'group' => sanitize_text_field( wp_unslash( $_POST['group'] ?? '' ) ),
			'owner' => sanitize_text_field( wp_unslash( $_POST['owner'] ?? '' ) ),
			'meta' => sanitize_textarea_field( wp_unslash( $_POST['meta'] ?? '' ) ),
			'status' => sanitize_text_field( wp_unslash( $_POST['status'] ?? '' ) ),
			// Add other fields as needed
		);

		// Update the row in the database
		$wpdb->update($table_properties, $updated_data, array('id' => $id));
	}
}


// Pagination
$per_page = 10;
$current_page = isset($_GET['paged']) ? absint($_GET['paged']) : 1;

// Fetch data with search
$search_keyword = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
if ($search_keyword) {
	$search_keyword = '%' . $wpdb->esc_like($search_keyword) . '%';
	$properties_data = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table_properties} WHERE type LIKE %s OR name LIKE %s OR value LIKE %s OR category LIKE %s OR `group` LIKE %s OR owner LIKE %s ORDER BY id ASC LIMIT %d OFFSET %d", $search_keyword, $search_keyword, $search_keyword, $search_keyword, $search_keyword, $search_keyword, $per_page, ($current_page - 1) * $per_page), ARRAY_A);
	$total_items = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_properties} WHERE type LIKE %s OR name LIKE %s OR value LIKE %s OR category LIKE %s OR `group` LIKE %s OR owner LIKE %s", $search_keyword, $search_keyword, $search_keyword, $search_keyword, $search_keyword, $search_keyword));
} else {
	$properties_data = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table_properties} ORDER BY id ASC LIMIT %d OFFSET %d", $per_page, ($current_page - 1) * $per_page), ARRAY_A);
	$total_items = $wpdb->get_var("SELECT COUNT(*) FROM {$table_properties}");
}

$total_pages = ceil($total_items / $per_page);

// Display table
echo '<table class="wp-list-table widefat fixed striped table-view-list">';
echo '<thead>';
echo '<tr>';
echo '<th>Type / Name / Value / Category / Group </th>';
echo '<th>Meta</th>';
echo '<th>Owner / Status / Contact / Actions</th>';
echo '</tr>';
echo '</thead>';

echo '<tbody>';
foreach ($properties_data as $row) {
	echo '<tr>';
	echo '<td>' . esc_html($row['type']) . '<br>' . esc_html($row['name']) . '<br>' . esc_html($row['value']) . '<br>' . esc_html($row['category']) . '<br>' . esc_html($row['group']) . '</td>';

	echo '<td><small>' . esc_html($row['meta']) . '</small></td>';
	echo '<td>' . esc_html($row['owner']) . '<br>'. esc_html($row['status']) . '<br>';
	if ($row['cid']) {
		$contact = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_contacts WHERE id = %d", $row['cid']));
		echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-contacts&edit=' . $row['cid']), 'vwsec') ) . '">' . esc_html($contact->name) . '</a>';
	} else {
		echo '-';
	}
	echo '<br>';
	echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-properties&action=edit-row&id=' . $row['id']), 'edit_row') ) . '">Edit</a> | ';
	echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-properties&action=delete-row&id=' . $row['id']), 'delete_row') ) . '">Delete</a>';
	echo '</td>';
	echo '</tr>';
}
echo '</tbody>';
echo '</table>';

// Display pagination
echo '<div class="tablenav bottom">';
echo '<div class="tablenav-pages">';
echo '<span class="displaying-num">Page ' . esc_html( $current_page ) . ' / '. esc_html( $total_items ) . ' items</span>';
echo wp_kses_post( paginate_links(array(
	'base' => add_query_arg('paged', '%#%'),
	'format' => '',
	'prev_text' => __('&laquo;', 'live-support-tickets'),
	'next_text' => __('&raquo;', 'live-support-tickets'),
	'total' => $total_pages,
	'current' => $current_page,
)) );
echo '</div>';
echo '</div>';


// Add a search form
echo '<form method="get" action="' . esc_url( admin_url('admin.php') ) . '">';
echo '<input type="hidden" name="page" value="vw-support-properties" />';
echo '<p class="search-box">';
echo '<label class="screen-reader-text" for="search-input">Search Properties:</label>';
echo '<input type="search" id="search-input" name="s" value="' . (isset($_GET['s']) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) : '') . '">';
echo '<input type="submit" id="search-submit" class="button" value="Search">';
echo '</p>';
echo '</form>';

}

static function adminStatus()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getOptions();

	?>
	<div class="wrap">
	<h3>Account Status / Contact Forms, Support, CRM / VideoWhisper     
</h3>
<?php
	echo esc_html( self::statusAccountsAPI(false, $options) );
?>

	</div>
<?php	
}


static function adminOrganizations()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getOptions();
	global $wpdb;

	?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-groups"></span> Organizations / Contact Forms, Support, CRM / VideoWhisper
		<a href="<?php echo esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organizations&action=create-organization'), 'create_organization') ); ?>" class="button-primary">Create Organization</a>
</h3>
		</div>
	<?php

	if (!($options['accounts_db'] ?? false) && !($options['accounts_host'] ?? false))
	{
		echo '<p>Remote accounts are disabled. To enable, set accounts_db and accounts_host in settings.</p>';
		return;
	}
		$mysqli = new \mysqli($options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], $options['accounts_port']);

		if ($mysqli->connect_error)
		{
			echo '<BR><font color="red">Database connection failed: ' . esc_html($mysqli->connect_error) . '</font>';
			return;
		}

	// Check if organizations table exists
	$tableCheck = $mysqli->query("SHOW TABLES LIKE 'organizations'");
	if (!$tableCheck || $tableCheck->num_rows === 0) {
		echo '<div class="notice notice-warning"><p>The <code>organizations</code> table does not exist yet. Please restart the Node.js signaling server to auto-create the required tables, or create them manually.</p></div>';
		$mysqli->close();
		return;
	}

	$table_contacts = $wpdb->prefix . 'vws_contacts';
	$create_contact_id = intval( $_REQUEST['contactId'] ?? 0 );
	$return_contact_id = intval( $_REQUEST['returnContactId'] ?? $create_contact_id );
	$prefill_name = sanitize_text_field( wp_unslash( $_REQUEST['name'] ?? '' ) );
	if ( ! $prefill_name && $create_contact_id ) {
		$prefill_name = (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT `name` FROM `$table_contacts` WHERE `id` = %d LIMIT 1", $create_contact_id )
		);
	}

	// Output the create form
	if (isset($_GET['action']) && $_GET['action'] == 'create-organization') {
		echo '<h2>Create Organization</h2>';
		echo '<form method="post" action="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organizations&action=add-organization'), 'add_organization') ) . '">';
		if ( $create_contact_id ) {
			echo '<input type="hidden" name="contactId" value="' . intval( $create_contact_id ) . '">';
			echo '<input type="hidden" name="returnContactId" value="' . intval( $return_contact_id ) . '">';
		}
		echo '<table class="form-table">';
		echo '<tr><th><label for="name">Name:</label></th><td><input size="32" type="text" name="name" value="' . esc_attr( $prefill_name ) . '"></td></tr>';

		// Fetch organization plans
		$orgPlans = $mysqli->query("SELECT * FROM organizationPlans ORDER BY name ASC");
		echo '<tr><th><label for="organizationPlanId">Organization Plan:</label></th><td><select name="organizationPlanId">';
		echo '<option value="0">None</option>';
		if ($orgPlans) while ($op = $orgPlans->fetch_assoc()) {
			echo '<option value="' . esc_attr($op['id']) . '">' . esc_html($op['name']) . '</option>';
		}
		echo '</select></td></tr>';

		echo '<tr><th><label for="properties">Properties:</label></th><td><textarea cols="100" rows="2" name="properties">{}</textarea></td></tr>';
		echo '<tr><th><label for="meta">Meta:</label></th><td><textarea cols="100" rows="4" name="meta"></textarea></td></tr>';
		echo '</table>';
		echo '<p><input type="submit" value="Create" class="button-primary"></p>';
		echo '</form>';
	}

	// Handle creation
	if (isset($_GET['action']) && $_GET['action'] == 'add-organization' && isset($_POST['name'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'add_organization')) {
			die('Security check failed');
		}

		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$organizationPlanId = intval( $_POST['organizationPlanId'] ?? 0 );
		$properties = sanitize_textarea_field( wp_unslash( $_POST['properties'] ?? '' ) );
		$meta = sanitize_textarea_field( wp_unslash( $_POST['meta'] ?? '' ) );
		$contactId = intval( $_POST['contactId'] ?? 0 );
		$returnContactId = intval( $_POST['returnContactId'] ?? $contactId );

		if (!$name) {
			echo '<p>Organization name is required.</p>';
		} else {
			$stmt = $mysqli->prepare("INSERT INTO organizations (name, organizationPlanId, properties, meta) VALUES (?, ?, ?, ?)");
			$stmt->bind_param("siss", $name, $organizationPlanId, $properties, $meta);
			$stmt->execute();
			$newOrganizationId = intval( $mysqli->insert_id );
			$stmt->close();

			if ( $contactId && $newOrganizationId ) {
				$wpdb->update(
					$table_contacts,
					array( 'organizationId' => $newOrganizationId ),
					array( 'id' => $contactId ),
					array( '%d' ),
					array( '%d' )
				);

				$stmtAccounts = $mysqli->prepare( 'UPDATE accounts SET organizationId = ? WHERE contactId = ? AND (organizationId IS NULL OR organizationId = 0)' );
				if ( $stmtAccounts ) {
					$stmtAccounts->bind_param( 'ii', $newOrganizationId, $contactId );
					$stmtAccounts->execute();
					$stmtAccounts->close();
				}
			}

			echo '<p>Organization created.</p>';
			if ( $returnContactId ) {
				echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=vw-support-contacts&edit=' . $returnContactId ), 'vwsec' ) ) . '">Return to Contact</a></p>';
			}
		}
	}

	// Output edit form
	if (isset($_GET['action']) && $_GET['action'] == 'edit-organization' && isset($_GET['id'])) {
		$id = intval($_GET['id']);
		$org = $mysqli->query("SELECT * FROM organizations WHERE id = $id")->fetch_assoc();
		if (!$org) {
			echo '<p>Organization not found.</p>';
		} else {
			echo '<h2>Edit Organization</h2>';
			echo '<form method="post" action="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organizations&action=update-organization&id=' . $id), 'update_organization') ) . '">';
			echo '<table class="form-table">';
			echo '<tr><th><label for="name">Name:</label></th><td><input size="32" type="text" name="name" value="' . esc_attr(stripslashes($org['name'])) . '"></td></tr>';

			// Fetch organization plans
			$orgPlans = $mysqli->query("SELECT * FROM organizationPlans ORDER BY name ASC");
			echo '<tr><th><label for="organizationPlanId">Organization Plan:</label></th><td><select name="organizationPlanId">';
			echo '<option value="0">None</option>';
			if ($orgPlans) while ($op = $orgPlans->fetch_assoc()) {
				$selected = ($op['id'] == $org['organizationPlanId']) ? 'selected' : '';
				echo '<option value="' . esc_attr($op['id']) . '" ' . esc_attr($selected) . '>' . esc_html($op['name']) . '</option>';
			}
			echo '</select></td></tr>';

			echo '<tr><th><label for="properties">Properties:</label></th><td><textarea cols="100" rows="2" name="properties">' . esc_textarea(stripslashes($org['properties'])) . '</textarea></td></tr>';
			echo '<tr><th><label for="meta">Meta:</label></th><td><textarea cols="100" rows="4" name="meta">' . esc_textarea(stripslashes($org['meta'] ?? '')) . '</textarea></td></tr>';
			$org_props = self::adminDecodeArrayData( $org['properties'] ?? '' );
			$org_meta = self::adminDecodeArrayData( $org['meta'] ?? '' );
			$org_suspended = self::adminFlagTruthy( $org_props['suspended'] ?? false ) || self::adminFlagTruthy( $org_meta['suspended'] ?? false );
			echo '<tr><th>Status</th><td>' . ( $org_suspended ? '<span style="color:#b32d2e;font-weight:bold;">Suspended</span>' : '<span style="color:#00a32a;font-weight:bold;">Active</span>' ) . '</td></tr>';
			echo '</table>';
			echo '<p><input type="submit" value="Save" class="button-primary"></p>';
			echo '</form>';

			// Show accounts belonging to this organization
			$orgAccounts = $mysqli->query("SELECT accounts.*, plans.name as plan_name FROM accounts LEFT JOIN plans ON accounts.planId = plans.id WHERE accounts.organizationId = $id ORDER BY accounts.id DESC LIMIT 20");
			if ($orgAccounts && $orgAccounts->num_rows > 0) {
				echo '<h3>Accounts in this Organization</h3>';
				echo '<table class="wp-list-table widefat fixed striped posts">';
				echo '<thead><tr><th>ID</th><th>Name</th><th>Token</th><th>Plan</th><th>Contact</th></tr></thead><tbody>';
				while ($row = $orgAccounts->fetch_assoc()) {
					$contactName = '-';
					if ($row['contactId']) {
						$c = $wpdb->get_row($wpdb->prepare("SELECT name FROM " . $wpdb->prefix . "vws_contacts WHERE id = %d", intval($row['contactId'])));
						if ($c) $contactName = esc_html($c->name) . ' #' . esc_html($row['contactId']);
					}
					echo '<tr>';
					echo '<td>' . esc_html($row['id']) . '</td>';
					echo '<td>' . esc_html($row['name']) . '</td>';
					echo '<td><small>' . esc_html($row['token']) . '</small></td>';
					echo '<td>' . ($row['planId'] ? esc_html($row['plan_name'] . ' #' . $row['planId']) : 'None') . '</td>';
					echo '<td>' . wp_kses_post( $contactName ) . '</td>';
					echo '</tr>';
				}
				echo '</tbody></table>';
			}
		}
	}

	// Handle updates
	if (isset($_GET['action']) && $_GET['action'] == 'update-organization' && isset($_GET['id']) && isset($_POST['name'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'update_organization')) {
			die('Security check failed');
		}
		$id = intval($_GET['id']);
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$organizationPlanId = intval( $_POST['organizationPlanId'] ?? 0 );
		$properties = sanitize_textarea_field( wp_unslash( $_POST['properties'] ?? '' ) );
		$meta = sanitize_textarea_field( wp_unslash( $_POST['meta'] ?? '' ) );

		$stmt = $mysqli->prepare("UPDATE organizations SET name = ?, organizationPlanId = ?, properties = ?, meta = ? WHERE id = ?");
		$stmt->bind_param("sissi", $name, $organizationPlanId, $properties, $meta, $id);
		$stmt->execute();
		$stmt->close();
		echo '<p>Organization updated.</p>';
	}

	if (isset($_GET['action']) && ($_GET['action'] == 'suspend-organization' || $_GET['action'] == 'unsuspend-organization') && isset($_GET['id'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'toggle_organization_suspend')) {
			die('Security check failed');
		}

		$id = intval($_GET['id']);
		$orgRow = $mysqli->query("SELECT `properties`,`meta` FROM organizations WHERE id = $id LIMIT 1")->fetch_assoc();
		if ($orgRow) {
			$orgProps = self::adminDecodeArrayData( $orgRow['properties'] ?? '' );
			$orgMeta  = self::adminDecodeArrayData( $orgRow['meta'] ?? '' );
			$isSuspend = ($_GET['action'] == 'suspend-organization');

			$orgProps['suspended'] = $isSuspend ? 1 : 0;
			$orgMeta['suspended']  = $isSuspend ? 1 : 0;

			$propsJson = self::adminEncodeArrayData( $orgProps );
			$metaJson  = self::adminEncodeArrayData( $orgMeta );

			$stmt = $mysqli->prepare("UPDATE organizations SET properties = ?, meta = ? WHERE id = ?");
			$stmt->bind_param("ssi", $propsJson, $metaJson, $id);
			$stmt->execute();
			$stmt->close();

			echo '<p>Organization ' . ( $isSuspend ? 'suspended' : 'unsuspended' ) . '.</p>';
		}
	}

	// Handle deletions
	if (isset($_GET['action']) && $_GET['action'] == 'delete-organization' && isset($_GET['id'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'delete_organization')) {
			die('Security check failed');
		}
		$id = intval($_GET['id']);
		$mysqli->query("DELETE FROM organizations WHERE id = $id");
		echo '<p>Organization deleted.</p>';
	}

	// Search form
	$organizationPlanFilter = isset($_GET['organizationPlanId']) ? intval($_GET['organizationPlanId']) : -1;
	$organizationPlansFilter = array();
	$organizationPlansResult = $mysqli->query("SELECT id, name FROM organizationPlans ORDER BY name ASC");
	if ($organizationPlansResult) {
		while ($organizationPlanRow = $organizationPlansResult->fetch_assoc()) {
			$organizationPlansFilter[] = $organizationPlanRow;
		}
	}

	echo '<form method="get" action="' . esc_url( admin_url('admin.php') ) . '">';
	echo '<input type="hidden" name="page" value="vw-support-organizations" />';
	echo '<p class="search-box">';
	echo '<label class="screen-reader-text" for="search-input">Search Organizations:</label>';
	echo '<input type="search" id="search-input" name="s" value="' . (isset($_GET['s']) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) : '') . '">';
	echo '<label class="screen-reader-text" for="organization-plan-filter">Organization Plan:</label>';
	echo '<select id="organization-plan-filter" name="organizationPlanId" style="margin-left:8px;">';
	echo '<option value="-1"' . selected($organizationPlanFilter, -1, false) . '>' . esc_html__('All Organization Plans', 'live-support-tickets') . '</option>';
	echo '<option value="0"' . selected($organizationPlanFilter, 0, false) . '>' . esc_html__('No Plan', 'live-support-tickets') . '</option>';
	foreach ($organizationPlansFilter as $organizationPlanItem) {
		echo '<option value="' . esc_attr($organizationPlanItem['id']) . '"' . selected($organizationPlanFilter, intval($organizationPlanItem['id']), false) . '>' . esc_html($organizationPlanItem['name']) . '</option>';
	}
	echo '</select>';
	echo '<input type="submit" id="search-submit" class="button" value="Search">';
	echo '</p>';
	echo '</form>';

	// Pagination
	$page = isset($_GET['paged']) ? (int)$_GET['paged'] : 1;
	$perPage = 10;
	$start = ($page > 1) ? ($page * $perPage) - $perPage : 0;

	$search_keyword = $mysqli->real_escape_string(sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ));

	$where = array();
	if ($search_keyword) {
		$where[] = "organizations.name LIKE '%$search_keyword%'";
	}
	if ($organizationPlanFilter >= 0) {
		$where[] = 'organizations.organizationPlanId = ' . intval($organizationPlanFilter);
	}

	$whereSql = '';
	if (!empty($where)) {
		$whereSql = ' WHERE ' . implode(' AND ', $where);
	}

	$total = 0;
	$data = $mysqli->query("SELECT organizations.*, organizationPlans.name as plan_name FROM organizations LEFT JOIN organizationPlans ON organizations.organizationPlanId = organizationPlans.id" . $whereSql . " ORDER BY organizations.id DESC LIMIT $start, $perPage");
	$totalResult = $mysqli->query("SELECT COUNT(*) as total FROM organizations" . $whereSql);
	if ($totalResult) $total = $totalResult->fetch_assoc()['total'];
	$pages = ceil(max($total, 1) / $perPage);

	$table_contacts = $wpdb->prefix . 'vws_contacts';
	echo '<table class="wp-list-table widefat fixed striped posts">';
	echo '<thead><tr>';
	echo '<th>ID</th>';
	echo '<th>Name</th>';
	echo '<th>Organization Plan</th>';
	echo '<th>Status</th>';
	echo '<th>Properties</th>';
	echo '<th>Meta</th>';
	echo '<th>Contacts</th>';
	echo '<th>Accounts</th>';
	echo '<th>Actions</th>';
	echo '</tr></thead>';
	echo '<tbody>';
	if ($data) while ($row = $data->fetch_assoc()) {
		// Count accounts in this organization
		$accountCount = 0;
		$acResult = $mysqli->query("SELECT COUNT(*) as cnt FROM accounts WHERE organizationId = " . intval($row['id']));
		if ($acResult) $accountCount = $acResult->fetch_assoc()['cnt'];

		// Count contacts in this organization (from WP contacts table)
		$contactCount = intval($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `$table_contacts` WHERE `organizationId` = %d", intval($row['id']))));

		$contactsUrl = esc_url(admin_url('admin.php?page=vw-support-contacts&organizationId=' . intval($row['id'])));
		$accountsUrl = esc_url(admin_url('admin.php?page=vw-support-accounts&organizationId=' . intval($row['id'])));
		$row_props = self::adminDecodeArrayData( $row['properties'] ?? '' );
		$row_meta  = self::adminDecodeArrayData( $row['meta'] ?? '' );
		$row_suspended = self::adminFlagTruthy( $row_props['suspended'] ?? false ) || self::adminFlagTruthy( $row_meta['suspended'] ?? false );

		echo '<tr>';
		echo '<td>' . esc_html($row['id']) . '</td>';
		echo '<td>' . esc_html($row['name']) . '</td>';
		echo '<td>' . ($row['organizationPlanId'] ? esc_html($row['plan_name'] . ' #' . $row['organizationPlanId']) : 'None') . '</td>';
		echo '<td>' . ( $row_suspended ? '<span style="color:#b32d2e;font-weight:bold;">Suspended</span>' : '<span style="color:#00a32a;font-weight:bold;">Active</span>' ) . '</td>';
		echo '<td><small>' . esc_html($row['properties']) . '</small></td>';
		echo '<td><small>' . esc_html($row['meta'] ?? '') . '</small></td>';
		echo '<td><a href="' . esc_url( $contactsUrl ) . '">' . esc_html( $contactCount ) . '</a></td>';
		echo '<td><a href="' . esc_url( $accountsUrl ) . '">' . intval($accountCount) . '</a></td>';
		echo '<td>';
		echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organizations&action=edit-organization&id=' . $row['id']), 'edit_organization') ) . '" class="button">Edit</a> ';
		if ( $row_suspended ) {
			echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organizations&action=unsuspend-organization&id=' . $row['id']), 'toggle_organization_suspend') ) . '" class="button">Unsuspend</a> ';
		} else {
			echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organizations&action=suspend-organization&id=' . $row['id']), 'toggle_organization_suspend') ) . '" class="button">Suspend</a> ';
		}
		echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organizations&action=delete-organization&id=' . $row['id']), 'delete_organization') ) . '" class="button" onclick="return confirm(\'Are you sure you want to delete this organization?\');">Delete</a>';
		echo '</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';

	// Pagination links
	if ($pages > 1) {
		echo '<div class="tablenav bottom"><div class="tablenav-pages"><span class="pagination-links">';
		echo wp_kses_post( paginate_links(array(
			'base' => add_query_arg('paged', '%#%'),
			'format' => '',
			'prev_text' => __('&laquo;', 'live-support-tickets'),
			'next_text' => __('&raquo;', 'live-support-tickets'),
			'total' => $pages,
			'current' => $page
		)) );
		echo '</span></div></div>';
	}

	$mysqli->close();
}


static function adminOrganizationPlans()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getOptions();
	global $wpdb;

	?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-clipboard"></span> Organization Plans / Contact Forms, Support, CRM / VideoWhisper
		<a href="<?php echo esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organization-plans&action=create-org-plan'), 'create_org_plan') ); ?>" class="button-primary">Create Organization Plan</a>
</h3>
		</div>
	<?php

	if (!($options['accounts_db'] ?? false) && !($options['accounts_host'] ?? false))
	{
		echo '<p>Remote accounts are disabled. To enable, set accounts_db and accounts_host in settings.</p>';
		return;
	}
		$mysqli = new \mysqli($options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], $options['accounts_port']);

		if ($mysqli->connect_error)
		{
			echo '<BR><font color="red">Database connection failed: ' . esc_html($mysqli->connect_error) . '</font>';
			return;
		}

	// Check if organizationPlans table exists
	$tableCheck = $mysqli->query("SHOW TABLES LIKE 'organizationPlans'");
	if (!$tableCheck || $tableCheck->num_rows === 0) {
		echo '<div class="notice notice-warning"><p>The <code>organizationPlans</code> table does not exist yet. Please restart the Node.js signaling server to auto-create the required tables, or create them manually.</p></div>';
		$mysqli->close();
		return;
	}

	// Create form
	if (isset($_GET['action']) && $_GET['action'] == 'create-org-plan') {
		echo '<h2>Create Organization Plan</h2>';
		echo '<form method="post" action="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organization-plans&action=add-org-plan'), 'add_org_plan') ) . '">';
		echo '<table class="form-table">';
		echo '<tr><th><label for="name">Name:</label></th><td><input size="32" type="text" name="name" value=""></td></tr>';
		\VWS_Property_Editor::render( 'organization', '{"accounts":1}', $options );
		echo '</table>';
		echo '<p><input type="submit" value="Create" class="button-primary"></p>';
		echo '</form>';
	}

	// Handle creation
	if (isset($_GET['action']) && $_GET['action'] == 'add-org-plan' && isset($_POST['name'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'add_org_plan')) {
			die('Security check failed');
		}

		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$json_validation = self::adminValidateJsonField( $_POST['properties'] ?? '' );
		$properties = $json_validation['value'];

		if (!$name) {
			echo '<p>Plan name is required.</p>';
		} elseif ( $json_validation['error'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $json_validation['error'] ) . '</p></div>';
		} else {
			$stmt = $mysqli->prepare("INSERT INTO organizationPlans (name, properties) VALUES (?, ?)");
			$stmt->bind_param("ss", $name, $properties);
			$saved = $stmt->execute();
			$stmt->close();
			if ( $saved ) {
				echo '<p>Organization Plan created.</p>';
			} else {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'The changes could not be saved.', 'live-support-tickets' ) . '</p></div>';
			}
		}
	}

	// Edit form
	if (isset($_GET['action']) && $_GET['action'] == 'edit-org-plan' && isset($_GET['id'])) {
		$id = intval($_GET['id']);
		$plan = $mysqli->query("SELECT * FROM organizationPlans WHERE id = $id")->fetch_assoc();
		if (!$plan) {
			echo '<p>Organization Plan not found.</p>';
		} else {
			echo '<h2>Edit Organization Plan</h2>';
			echo '<form method="post" action="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organization-plans&action=update-org-plan&id=' . $id), 'update_org_plan') ) . '">';
			echo '<table class="form-table">';
			echo '<tr><th><label for="name">Name:</label></th><td><input size="32" type="text" name="name" value="' . esc_attr(stripslashes($plan['name'])) . '"></td></tr>';
				\VWS_Property_Editor::render( 'organization', $plan['properties'], $options );
			echo '</table>';
			echo '<p><input type="submit" value="Save" class="button-primary"></p>';
			echo '</form>';
		}
	}

	// Handle updates
	if (isset($_GET['action']) && $_GET['action'] == 'update-org-plan' && isset($_GET['id']) && isset($_POST['name'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'update_org_plan')) {
			die('Security check failed');
		}
		$id = intval($_GET['id']);
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$json_validation = self::adminValidateJsonField( $_POST['properties'] ?? '' );
		$properties = $json_validation['value'];

		if ( ! $name ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Plan name is required.', 'live-support-tickets' ) . '</p></div>';
		} elseif ( $json_validation['error'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $json_validation['error'] ) . '</p></div>';
		} else {
			$stmt = $mysqli->prepare("UPDATE organizationPlans SET name = ?, properties = ? WHERE id = ?");
			$stmt->bind_param("ssi", $name, $properties, $id);
			$saved = $stmt->execute();
			$stmt->close();
			if ( $saved ) {
				echo '<p>Organization Plan updated.</p>';
			} else {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'The changes could not be saved.', 'live-support-tickets' ) . '</p></div>';
			}
		}
	}

	// Handle deletions
	if (isset($_GET['action']) && $_GET['action'] == 'delete-org-plan' && isset($_GET['id'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'delete_org_plan')) {
			die('Security check failed');
		}
		$id = intval($_GET['id']);
		$mysqli->query("DELETE FROM organizationPlans WHERE id = $id");
		echo '<p>Organization Plan deleted.</p>';
	}

	// Pagination
	$page = isset($_GET['paged']) ? (int)$_GET['paged'] : 1;
	$perPage = 10;
	$start = ($page > 1) ? ($page * $perPage) - $perPage : 0;

	$data = $mysqli->query("SELECT * FROM organizationPlans ORDER BY id ASC LIMIT $start, $perPage");
	$total = 0;
	$totalResult = $mysqli->query("SELECT COUNT(*) as total FROM organizationPlans");
	if ($totalResult) $total = $totalResult->fetch_assoc()['total'];
	$pages = ceil(max($total, 1) / $perPage);

	echo '<table class="wp-list-table widefat fixed striped posts">';
	echo '<thead><tr>';
	echo '<th>ID</th>';
	echo '<th>Name</th>';
	echo '<th>Properties</th>';
	echo '<th>Organizations</th>';
	echo '<th>Actions</th>';
	echo '</tr></thead>';
	echo '<tbody>';
	if ($data) while ($row = $data->fetch_assoc()) {
		$orgCount = 0;
		$ocResult = $mysqli->query("SELECT COUNT(*) as cnt FROM organizations WHERE organizationPlanId = " . intval($row['id']));
		if ($ocResult) $orgCount = $ocResult->fetch_assoc()['cnt'];

		echo '<tr>';
		echo '<td>' . esc_html($row['id']) . '</td>';
		echo '<td>' . esc_html($row['name']) . '</td>';
		echo '<td><small>' . esc_html($row['properties']) . '</small></td>';
		echo '<td>' . intval($orgCount) . '</td>';
		echo '<td>';
		echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organization-plans&action=edit-org-plan&id=' . $row['id']), 'edit_org_plan') ) . '" class="button">Edit</a> ';
		echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-organization-plans&action=delete-org-plan&id=' . $row['id']), 'delete_org_plan') ) . '" class="button" onclick="return confirm(\'Are you sure you want to delete this organization plan?\');">Delete</a>';
		echo '</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';

	// Pagination links
	if ($pages > 1) {
		echo '<div class="tablenav bottom"><div class="tablenav-pages"><span class="pagination-links">';
		if ($page > 1) {
			echo '<a class="first-page" href="' . esc_url( admin_url('admin.php?page=vw-support-organization-plans&paged=1') ) . '">&laquo;</a>';
			echo '<a class="prev-page" href="' . esc_url( admin_url('admin.php?page=vw-support-organization-plans&paged=' . ($page - 1)) ) . '">&lsaquo;</a>';
		}
		echo '<span class="paging-input">' . esc_html($page) . ' of ' . esc_html($pages) . '</span>';
		if ($page < $pages) {
			echo '<a class="next-page" href="' . esc_url( admin_url('admin.php?page=vw-support-organization-plans&paged=' . esc_attr($page + 1)) ) . '">&rsaquo;</a>';
			echo '<a class="last-page" href="' . esc_url( admin_url('admin.php?page=vw-support-organization-plans&paged=' . esc_attr($pages)) ) . '">&raquo;</a>';
		}
		echo '</span></div></div>';
	}

	$mysqli->close();
}


static function adminPlans()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getOptions();
	global $wpdb;

	?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-admin-comments"></span> Plans / Contact Forms, Support, CRM / VideoWhisper
		<a href="<?php echo esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-plans&action=create-plan'), 'create_plan') ); ?>" class="button-primary">Create Plan</a>
</h3>

		</div>
	<?php

	if (!($options['accounts_db'] ?? false) && !($options['accounts_host'] ?? false))
	{
		echo '<p>Remote accounts are disabled. To enable, set accounts_db and accounts_host in settings.</p>';
		return;
	}
		$mysqli = new \mysqli($options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], $options['accounts_port']);

		if ($mysqli->connect_error)
		{
			echo '<BR><font color="red">Database connection failed: ' . esc_html($accountsDB->connect_error) . '</font>';
			return;
		}

	// Output the create plan form
	if (isset($_GET['action']) && $_GET['action'] == 'create-plan') {
		echo '<h2>Create Plan</h2>';
		echo '<form method="post" action="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-plans&action=add-plan'), 'add_plan') ) . '">';
		echo '<table class="form-table">';
		echo '<tr><th><label for="name">Name:</label></th><td><input size="32" type="text" name="name" value=""></td></tr>';
		\VWS_Property_Editor::render( 'plan', '{}', $options );
		echo '</table>';
		echo '<p><input type="submit" value="Create" class="button-primary"></p>';
		echo '</form>';
	}

	// Handle plan creation
	if (isset($_GET['action']) && isset($_GET['action']) && $_GET['action'] == 'add-plan' && isset($_POST['name']) ) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'add_plan')) {
			die('Security check failed');
		}

		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$json_validation = self::adminValidateJsonField( $_POST['properties'] ?? '' );
		$properties = $json_validation['value'];

		if (!$name)
		{
			echo '<p>Plan name is required.</p>';
			return;
		}

		if ( $json_validation['error'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $json_validation['error'] ) . '</p></div>';
			return;
		}

		$stmt = $mysqli->prepare("INSERT INTO plans (name, properties) VALUES (?, ?)");
		$stmt->bind_param("ss", $name, $properties);
		$saved = $stmt->execute();
		$stmt->close();
		if ( $saved ) {
			\VWS_Service_Notifications::emit_plan( $mysqli, (int) $mysqli->insert_id, array( 'keys' => array() ) );
			echo '<p>Plan created.</p>';
		} else {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'The changes could not be saved.', 'live-support-tickets' ) . '</p></div>';
		}
	}

	// Output the edit form if a plan is being edited
	if (isset($_GET['action']) && $_GET['action'] == 'edit-plan' && isset($_GET['id'])) {
		$id = intval( $_GET['id'] );
		$plan = $mysqli->query( "SELECT * FROM plans WHERE id = $id" )->fetch_assoc();
		if (!$plan) {
			echo '<p>Plan not found.</p>';
			return;
		}
		echo '<h2>Edit Plan</h2>';
		echo '<form method="post" action="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-plans&action=update-plan&id=' . $id), 'update_plan') ) . '">';
		echo '<table class="form-table">';
		echo '<tr><th><label for="name">Name:</label></th><td><input size="32" type="text" name="name" value="' . esc_attr(stripslashes($plan['name'])) . '"></td></tr>';
		\VWS_Property_Editor::render( 'plan', $plan['properties'], $options );
		echo '</table>';
		echo '<p><input type="submit" value="Save" class="button-primary"></p>';
		echo '</form>';
	}

	// Handle plan updates
	if (isset($_GET['action']) && $_GET['action'] == 'update-plan' && isset($_GET['id'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'update_plan')) {
			die('Security check failed');
		}
		$id = intval($_GET['id']);

		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$json_validation = self::adminValidateJsonField( $_POST['properties'] ?? '' );
		$properties = $json_validation['value'];

		if ( ! $name ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Plan name is required.', 'live-support-tickets' ) . '</p></div>';
		} elseif ( $json_validation['error'] ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $json_validation['error'] ) . '</p></div>';
		} else {

			$vws_before = \VWS_Service_Notifications::plan_snapshot( $mysqli, $id );
			$stmt = $mysqli->prepare("UPDATE plans SET name = ?, properties = ? WHERE id = ?");
			$stmt->bind_param("ssi", $name, $properties, $id);
			$saved = $stmt->execute();
			$stmt->close();
			if ( $saved ) {
				\VWS_Service_Notifications::emit_plan( $mysqli, $id, $vws_before );
				echo '<p>Plan updated.</p>';
			} else {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'The changes could not be saved.', 'live-support-tickets' ) . '</p></div>';
			}
		}
	}

	// Handle plan deletions
	if (isset($_GET['action']) && $_GET['action'] == 'delete-plan' && isset($_GET['id'])) {
		if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'delete_plan')) {
			die('Security check failed');
		}
		$id = intval( $_GET['id'] );
		$vws_before = \VWS_Service_Notifications::plan_snapshot( $mysqli, $id );
		if ( $mysqli->query("DELETE FROM plans WHERE id = $id") ) { \VWS_Service_Notifications::emit_plan( $mysqli, $id, $vws_before ); }
		echo '<p>Plan deleted.</p>';
	}

	// Set up pagination
	$page = isset($_GET['paged']) ? (int)$_GET['paged'] : 1;
	$perPage = 10;
	$start = ($page > 1) ? ($page * $perPage) - $perPage : 0;

	// Retrieve the plans data from the remote table with pagination
	$data = $mysqli->query("SELECT * FROM plans ORDER by id ASC LIMIT $start, $perPage");
	$total = $mysqli->query("SELECT COUNT(*) as total FROM plans")->fetch_assoc()['total'];
	$pages = ceil($total / $perPage);

	// Output the plans data in a table
	echo '<table class="wp-list-table widefat fixed striped posts">';
	echo '<thead>';
	echo '<tr>';
	echo '<th>ID</th>';
	echo '<th>Name</th>';
	echo '<th>Properties</th>';
	echo '<th>Actions</th>';
	echo '</tr>';
	echo '</thead>';
	echo '<tbody>';
	while ($row = $data->fetch_assoc()) {
		echo '<tr>';
		echo '<td>' . esc_html($row['id']) . '</td>';
		echo '<td>' . esc_html($row['name']) . '</td>';
		echo '<td><small>' . esc_html($row['properties']) . '</small></td>';
		echo '<td>';
		echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-plans&action=edit-plan&id=' . $row['id']), 'edit_plan') ) . '" class="button">Edit</a>';
		echo ' ';
		echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-plans&action=delete-plan&id=' . $row['id']), 'delete_plan') ) . '" class="button" onclick="return confirm(\'Are you sure you want to delete this plan?\');">Delete</a>';
		echo '</td>';
		echo '</tr>';
	}
	echo '</tbody>';
	echo '</table>';

	// Output pagination
	if ($pages > 1) {
		echo '<div class="tablenav bottom">';
		echo '<div class="tablenav-pages">';
		echo '<span class="pagination-links">';
		if ($page > 1) {
			echo '<a class="first-page" href="' . esc_url( admin_url('admin.php?page=vw-support-plans&paged=1') ) . '">&laquo;</a>';
			echo '<a class="prev-page" href="' . esc_url( admin_url('admin.php?page=vw-support-plans&paged=' . ($page - 1)) ) . '">&lsaquo;</a>';
		}
		echo '<span class="paging-input">' . esc_html( $page ) . ' of ' . esc_html( $pages ) . '</span>';
		if ($page < $pages) {
			echo '<a class="next-page" href="' . esc_url( admin_url('admin.php?page=vw-support-plans&paged=' . esc_attr( $page + 1 )) ) . '">&rsaquo;</a>';
			echo '<a class="last-page" href="' . esc_url( admin_url('admin.php?page=vw-support-plans&paged=' . esc_attr( $pages )) ) . '">&raquo;</a>';
		}
		echo '</span>';
		echo '</div>';
		echo '</div>';
	}

	$mysqli->close();
}

	/** Administrator-only lookup for the account creation form. */
	public static function ajax_account_contact_search() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		check_ajax_referer( 'vws_account_create_tools', 'nonce' );
		$term = isset( $_POST['term'] ) && is_string( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		if ( strlen( $term ) < 2 || strlen( $term ) > 100 ) {
			wp_send_json_error( array(), 400 );
		}
		global $wpdb;
		$table = $wpdb->prefix . 'vws_contacts';
		$like  = '%' . $wpdb->esc_like( $term ) . '%';
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, contact FROM %i WHERE name LIKE %s OR contact LIKE %s ORDER BY name, id LIMIT 20', $table, $like, $like ), ARRAY_A );
		if ( null === $rows ) {
			wp_send_json_error( array(), 500 );
		}
		wp_send_json_success( $rows );
	}

	/** Generate a new token only on an explicit administrator request. */
	public static function ajax_account_token() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array(), 403 );
		}
		check_ajax_referer( 'vws_account_create_tools', 'nonce' );
		$name = isset( $_POST['name'] ) && is_string( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$id   = isset( $_POST['contact_id'] ) && is_string( $_POST['contact_id'] ) ? sanitize_text_field( wp_unslash( $_POST['contact_id'] ) ) : '';
		$name = preg_replace( '/[^a-zA-Z0-9_.-]/', '', $name );
		if ( '' === $name || strlen( $name ) > 100 || ! preg_match( '/^[1-9][0-9]{0,9}$/D', $id ) ) {
			wp_send_json_error( array(), 400 );
		}
		wp_send_json_success( array( 'token' => 'vws-' . $name . '-' . $id . '-' . bin2hex( random_bytes( 16 ) ) ) );
	}

static function adminAccounts()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getOptions();
	global $wpdb;
	?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-admin-comments"></span> Remote Accounts / Contact Forms, Support, CRM / VideoWhisper
		<a href="<?php echo esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-accounts&action=create-account'), 'create_account') ); ?>" class="button-primary">Create Account</a>
	</h3>
		</div>
	<?php

	if (!($options['accounts_db'] ?? false) && !($options['accounts_host'] ?? false))
	{
		echo '<p>Remote accounts are disabled. To enable, set accounts_db and accounts_host in settings.</p>';
		return;
	}
		$mysqli = new \mysqli($options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], $options['accounts_port']);
		
		if ($mysqli->connect_error) 
		{
			echo '<BR><font color="red">Database connection failed: ' . esc_html($mysqli->connect_error) . '</font>';
			return;
		}

		 // Output the create account form
		 if (isset($_GET['action']) && $_GET['action'] == 'create-account') {
			echo '<h2>Create Account</h2>';
			echo '<form method="post" action="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-accounts&action=add-account'), 'add_account') ) . '">';
			echo '<table class="form-table">';
			echo '<tr><th><label for="name">Name:</label></th><td><input size="32" type="text" id="name" name="name" value=""></td></tr>';

			//get contact id based on user id as uid, from vws_contacts table
			$contacts_table = $wpdb->prefix . 'vws_contacts';
			$contact_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $contacts_table WHERE uid = %d", get_current_user_id() ) );
			$token = 'vws-domain-' . $contact_id . '-'. self::pinGenerate();

			echo '<tr><th><label for="token">Token:</label></th><td><input size="64" type="text" id="token" name="token" value="' . esc_attr( $token ) . '" autocomplete="off"> <button type="button" class="button" id="vws-token-update">' . esc_html__( 'Update', 'live-support-tickets' ) . '</button><p class="description">' . esc_html__( 'Generate a new token using the account name and contact ID. The token name uses letters, numbers, dots, hyphens and underscores.', 'live-support-tickets' ) . '</p><span id="vws-token-status" role="status"></span></td></tr>';

			// Fetch plans from the plans table
			$plans = $mysqli->query("SELECT * FROM plans ORDER BY name ASC");

			echo '<tr><th><label for="planId">Plan:</label></th><td><select name="planId">';
			echo '<option value="0">None</option>';
			if ($plans) while ($plan = $plans->fetch_assoc()) {
				echo '<option value="' . esc_attr($plan['id']) . '">' . esc_html($plan['name']) . '</option>';
			}
			echo '</select></td></tr>';

			echo '<tr><th><label for="contactId">Contact ID:</label></th><td><input size="5" type="text" id="contactId" name="contactId" value="' . intval($contact_id) . '"><p><label for="vws-contact-search">' . esc_html__( 'Search contacts by name or email', 'live-support-tickets' ) . '</label><br><input type="search" id="vws-contact-search" autocomplete="off" maxlength="100"></p><div id="vws-contact-results" aria-live="polite"></div></td></tr>';
			\VWS_Property_Editor::render( 'account', '', $options );
			echo '<tr><th><label for="meta">Meta:</label></th><td><textarea cols="100" rows="4" name="meta"></textarea></td></tr>';
			echo '</table>';
			echo '<p><input type="submit" value="Create" class="button-primary"></p>';
			echo '</form>';
			wp_enqueue_script( 'vws-account-create', plugins_url( 'static/js/account-create.js', dirname( __DIR__ ) . '/live-support-tickets.php' ), array(), VWLS_VERSION, true );
			wp_localize_script( 'vws-account-create', 'vwsAccountCreate', array(
				'url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'vws_account_create_tools' ),
				'shortTerm' => __( 'Enter at least two characters.', 'live-support-tickets' ),
				'noResults' => __( 'No contacts found.', 'live-support-tickets' ),
				'failure' => __( 'The request failed. Please try again.', 'live-support-tickets' ),
				'tokenInput' => __( 'Enter an account name and a valid contact ID first.', 'live-support-tickets' ),
				'tokenUpdated' => __( 'Token updated. Save the account to use it.', 'live-support-tickets' ),
				'tokenStale' => __( 'The name or contact ID changed. Update the token again if it should match.', 'live-support-tickets' ),
			) );
		}

		// Handle account creation
if (isset($_GET['action']) && $_GET['action'] == 'add-account') {
	if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'add_account')) {
		die('Security check failed');
	}

	$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
	$planId = intval( $_POST['planId'] ?? 0 );
	$contactId = intval( $_POST['contactId'] ?? 0 );
	if ( ! isset( $_POST['properties'] ) || ! is_string( $_POST['properties'] ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Properties must be submitted as text.', 'live-support-tickets' ) . '</p></div>';
		return;
	}
	$properties = wp_unslash( $_POST['properties'] );
	$meta = sanitize_textarea_field( wp_unslash( $_POST['meta'] ?? '' ) );
	$created = time();

	// Ensure contact has an organization, then include organizationId in insert
	$organizationId = 0;
	if ($contactId) {
		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contactRow = $wpdb->get_row($wpdb->prepare("SELECT name, organizationId FROM `$table_contacts` WHERE id = %d", $contactId));
		$contactName = $contactRow->name ?? ('Contact-' . $contactId);
		$organizationId = \VWliveSupport::ensureContactOrganization($contactId, $contactName, $mysqli, $wpdb, $table_contacts, $options);
	}

	$stmt = $mysqli->prepare("INSERT INTO accounts (name, token, planId, contactId, organizationId, properties, meta, created) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
	$stmt->bind_param("ssiiissi", $name, $token, $planId, $contactId, $organizationId, $properties, $meta, $created);
	$saved = $stmt->execute();
	$stmt->close();
	if ( $saved ) {
		\VWS_Service_Notifications::emit_account( $mysqli, (int) $mysqli->insert_id, array( 'keys' => array() ) );
		echo '<p>Account created.</p>';
	} else {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'The changes could not be saved.', 'live-support-tickets' ) . '</p></div>';
	}
}

		   // Output the edit form if an account is being edited
		   if (isset($_GET['action']) && $_GET['action'] == 'edit-account' && isset($_GET['id'])) {
			$id = intval( $_GET['id'] ) ;
			$account = $mysqli->query("SELECT * FROM accounts WHERE id = $id")->fetch_assoc();
			if (!$account) {
				echo '<p>Account not found.</p>';
				return;
			}
			echo '<h2>Edit Account</h2>';
			echo '<p><a class="button" href="' . esc_url( \VWS_Billing_Admin::url( 'live', 'issues', array( 'contact' => intval( $account['contactId'] ) ) ) ) . '">' . esc_html__( 'Review billing and subscriptions', 'live-support-tickets' ) . '</a></p>';
			echo '<form method="post" action="' . esc_url( wp_nonce_url( admin_url('admin.php?page=vw-support-accounts&action=update-account&id=' . $id . '&s=' . (isset($_GET['s']) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) : '')  ), 'update_account') ) . '">';
			echo '<table class="form-table">';
			echo '<tr><th><label for="name">Name:</label></th><td><input size="32" type="text" name="name" value="' . esc_attr(stripslashes($account['name'])) . '"></td></tr>';
			echo '<tr><th><label for="token">Token:</label></th><td><input size="64" type="text" name="token" value="' . esc_attr(stripslashes($account['token'])) . '"></td></tr>';

			// Fetch plans from the plans table
			$plans = $mysqli->query("SELECT * FROM plans ORDER BY name ASC");

			echo '<tr><th><label for="planId">Plan:</label></th><td><select name="planId">';
			echo '<option value="0">None</option>';
			if ($plans) while ($plan = $plans->fetch_assoc()) {
				$selected = ($plan['id'] == $account['planId']) ? 'selected' : '';
				echo '<option value="' . esc_attr($plan['id']) . '" ' . esc_attr($selected) . '>' . esc_html($plan['name']) . '</option>';
			}
			echo '</select></td></tr>';

			echo '<tr><th><label for="contactId">Contact ID:</label></th><td>';
			echo '<input size="5" type="text" id="contactId" name="contactId" value="' . esc_attr(stripslashes($account['contactId'])) . '" readonly style="background-color: #f0f0f0;">';
			echo ' <label style="margin-left: 10px;"><input type="checkbox" id="enableContactId" name="enableContactId" value="1" onchange="document.getElementById(\'contactId\').readOnly = !this.checked; document.getElementById(\'contactId\').style.backgroundColor = this.checked ? \'#fff\' : \'#f0f0f0\';">';
			echo ' Edit account ownership</label>';
			echo '</td></tr>';

			// Organization ID
			echo '<tr><th><label for="organizationId">Organization ID:</label></th><td>';
			echo '<input size="5" type="number" name="organizationId" value="' . intval($account['organizationId'] ?? 0) . '">';
			// Show organization name if set
			$orgId = intval($account['organizationId'] ?? 0);
			if ($orgId) {
				$orgResult = $mysqli->query("SELECT name FROM organizations WHERE id = $orgId");
				if ($orgResult && $orgData = $orgResult->fetch_assoc()) {
					echo ' <em>' . esc_html($orgData['name']) . '</em>';
				}
			}
			echo '</td></tr>';

			\VWS_Property_Editor::render( 'account', $account['properties'], $options );
			echo '<tr><th><label for="meta">Meta:</label></th><td><textarea cols="100" rows="4" name="meta">' . esc_textarea(stripslashes($account['meta'])) . '</textarea></td></tr>';
			$account_props = self::adminDecodeArrayData( $account['properties'] ?? '' );
			$account_meta = self::adminDecodeArrayData( $account['meta'] ?? '' );
			$account_suspended = self::adminFlagTruthy( $account_props['suspended'] ?? false ) || self::adminFlagTruthy( $account_meta['suspended'] ?? false );
			echo '<tr><th>Status</th><td>' . ( $account_suspended ? '<span style="color:#b32d2e;font-weight:bold;">Suspended</span>' : '<span style="color:#00a32a;font-weight:bold;">Active</span>' ) . '</td></tr>';
			echo '</table>';
			echo '<p><input type="submit" value="Save" class="button-primary"></p>';
			echo '</form>';			
		}

		// Handle account updates
		if ( isset($_GET['action']) && $_GET['action'] == 'update-account' && isset($_GET['id']) && isset($_POST['token']) ) {
			if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'update_account')) {
				die('Security check failed');
			}
			$id = intval($_GET['id'] ?? 0);

			$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
			$token = sanitize_text_field( wp_unslash( $_POST['token'] ?? '' ) );
			$planId = intval($_POST['planId'] ?? 0);
			$organizationId = intval($_POST['organizationId'] ?? 0);
			if ( ! isset( $_POST['properties'] ) || ! is_string( $_POST['properties'] ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Properties must be submitted as text.', 'live-support-tickets' ) . '</p></div>';
				return;
			}
			$properties = wp_unslash( $_POST['properties'] );
			$meta = sanitize_textarea_field( wp_unslash( $_POST['meta'] ?? '' ) );

			$vws_before = \VWS_Service_Notifications::account_snapshot( $mysqli, $id );
			// Only update contactId if the checkbox was explicitly checked
			if (isset($_POST['enableContactId']) && $_POST['enableContactId'] == '1') {
				$contactId = intval($_POST['contactId'] ?? 0);
				$stmt = $mysqli->prepare("UPDATE accounts SET name = ?, token = ?, planId = ?, contactId = ?, organizationId = ?, properties = ?, meta = ? WHERE id = ?");
				$stmt->bind_param("ssiiissi", $name, $token, $planId, $contactId, $organizationId, $properties, $meta, $id);
				$updated_message = 'Account updated (including Contact ID change).';
			} else {
				// Update without changing contactId
				$stmt = $mysqli->prepare("UPDATE accounts SET name = ?, token = ?, planId = ?, organizationId = ?, properties = ?, meta = ? WHERE id = ?");
				$stmt->bind_param("ssiissi", $name, $token, $planId, $organizationId, $properties, $meta, $id);
				$updated_message = 'Account updated (Contact ID preserved).';
			}
			$saved = $stmt->execute();
			$stmt->close();
			if ( $saved ) {
				\VWS_Service_Notifications::emit_account( $mysqli, $id, $vws_before );
				echo '<p>' . esc_html( $updated_message ) . '</p>';
			} else {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'The changes could not be saved.', 'live-support-tickets' ) . '</p></div>';
			}
		}

		if (isset($_GET['action']) && ($_GET['action'] == 'suspend-account' || $_GET['action'] == 'unsuspend-account') && isset($_GET['id'])) {
			if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'toggle_account_suspend')) {
				die('Security check failed');
			}

			$id = intval($_GET['id']);
			$vws_before = \VWS_Service_Notifications::account_snapshot( $mysqli, $id );
			$accRow = $mysqli->query("SELECT `properties`,`meta` FROM accounts WHERE id = $id LIMIT 1")->fetch_assoc();
			if ($accRow) {
				$accProps = self::adminDecodeArrayData( $accRow['properties'] ?? '' );
				$accMeta  = self::adminDecodeArrayData( $accRow['meta'] ?? '' );
				$isSuspend = ($_GET['action'] == 'suspend-account');

				$accProps['suspended'] = $isSuspend ? 1 : 0;
				$accMeta['suspended']  = $isSuspend ? 1 : 0;

				$propsJson = self::adminEncodeArrayData( $accProps );
				$metaJson  = self::adminEncodeArrayData( $accMeta );

				$stmt = $mysqli->prepare("UPDATE accounts SET properties = ?, meta = ? WHERE id = ?");
				$stmt->bind_param("ssi", $propsJson, $metaJson, $id);
				$saved = $stmt->execute();
				$stmt->close();
				if ( $saved ) { \VWS_Service_Notifications::emit_account( $mysqli, $id, $vws_before ); }

				echo '<p>Account ' . ( $isSuspend ? 'suspended' : 'unsuspended' ) . '.</p>';
			}
		}
	
		// Handle account deletions
		if (isset($_GET['action']) && $_GET['action'] == 'delete-account' && isset($_GET['id'])) {
			if (!wp_verify_nonce(sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) ), 'delete_account')) {
				die('Security check failed');
			}
			$id = intval($_GET['id']);
			$vws_before = \VWS_Service_Notifications::account_snapshot( $mysqli, $id );
			if ( $mysqli->query("DELETE FROM accounts WHERE id = $id") ) { \VWS_Service_Notifications::emit_account( $mysqli, $id, $vws_before ); }
			echo '<p>Account deleted.</p>';
		}

		?>

		<?php

		// Add a search form
		$filterOrgId = intval($_GET['organizationId'] ?? 0);
		echo '<form method="get" action="' . esc_url( admin_url('admin.php') ) . '">';
		echo '<input type="hidden" name="page" value="vw-support-accounts" />';
		if ($filterOrgId) echo '<input type="hidden" name="organizationId" value="' . esc_html( $filterOrgId ) . '">';
		echo '<p class="search-box">';
		echo '<label class="screen-reader-text" for="search-input">Search Accounts:</label>';
		$search_keyword = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		echo '<input type="search" id="search-input" name="s" value="' . esc_attr( $search_keyword ) . '" placeholder="' . esc_attr__( 'Account, token, contact name or email', 'live-support-tickets' ) . '">';
		echo '<input type="submit" id="search-submit" class="button" value="Search">';
		echo '</p>';
		echo '</form>';

		if ($filterOrgId) {
			echo '<div class="notice notice-info inline"><p>Filtering accounts for organization #' . esc_html( $filterOrgId ) . '. <a href="' . esc_url(admin_url('admin.php?page=vw-support-accounts')) . '">Show all</a></p></div>';
		}

	// Set up pagination
	$page = isset($_GET['paged']) ? (int)$_GET['paged'] : 1;
	$perPage = 10;
	$start = ($page > 1) ? ($page * $perPage) - $perPage : 0;

	$cid = intval( $_GET['cid'] ?? 0 );
	$validSorts = array( 'created', 'lastAccess' );
	$sort = isset( $_GET['sort'] ) && in_array( $_GET['sort'], $validSorts, true ) ? $_GET['sort'] : 'created';
	$order = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_text_field( wp_unslash( $_GET['order'] ?? '' ) ) ) ? 'ASC' : 'DESC';
	$matching_contact_ids = array();
	if ( '' !== $search_keyword ) {
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contact_like = '%' . $wpdb->esc_like( $search_keyword ) . '%';
		$matching_contact_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `$table_contacts` WHERE name LIKE %s OR contact LIKE %s", $contact_like, $contact_like ) );
		if ( $wpdb->last_error ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Contact search could not be completed. Please retry.', 'live-support-tickets' ) . '</p></div>';
			$mysqli->close();
			return;
		}
	}
	$listing = self::accountListing( $mysqli, $cid, $filterOrgId, $search_keyword, $sort, $order, $start, $perPage, $matching_contact_ids );
	$data = $listing['rows'];
	$total = $listing['total'];
	if ( ! $data ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Account list could not be retrieved. Check the configured account database and retry.', 'live-support-tickets' ) . '</p></div>';
		$mysqli->close();
		return;
	}

	$pages = ceil($total / $perPage);

	// Check if organizations/organizationPlans tables exist (created by Node.js server)
	$orgTablesExist = false;
	$orgTableCheck = $mysqli->query("SHOW TABLES LIKE 'organizations'");
	if ($orgTableCheck && $orgTableCheck->num_rows > 0) $orgTablesExist = true;

	// Output the accounts data in a table
	echo '<table class="wp-list-table widefat fixed striped posts">';
	echo '<thead>';
	echo '<tr>';
	echo '<th>Name</th>';
	echo '<th>Token</th>';
	echo '<th>Plan</th>';
	echo '<th>Contact</th>';
	echo '<th>Status</th>';
	echo '<th>Properties</th>';
	echo '<th>Meta</th>';
	// Add sortable Created and Last Access columns
	function build_sort_url($column, $currentSort, $currentOrder) {
		$order = ($currentSort === $column && $currentOrder === 'DESC') ? 'asc' : 'desc';
		$args = $_GET;
		$args['sort'] = $column;
		$args['order'] = $order;
		return esc_url(add_query_arg($args, admin_url('admin.php')));
	}
	global $sort, $order;
	echo '<th><a href="' . esc_url( build_sort_url('created', $sort, $order) ) . '">Created' . ($sort === 'created' ? ($order === 'DESC' ? ' ▼' : ' ▲') : '') . '</a></th>';
	echo '<th><a href="' . esc_url( build_sort_url('lastAccess', $sort, $order) ) . '">Last Access' . ($sort === 'lastAccess' ? ($order === 'DESC' ? ' ▼' : ' ▲') : '') . '</a></th>';
	echo '<th>Actions</th>';
	echo '</tr>';
	echo '</thead>';
	echo '<tbody>';
	while ($row = $data->fetch_assoc()) {
		echo '<tr>';
		echo '<td>' . esc_html($row['name']) . '</td>';
		echo '<td><small>' . esc_html($row['token']) . '</small></td>';
		
		$editAccountUrl = wp_nonce_url(admin_url('admin.php?page=vw-support-accounts&action=edit-account&id=' . $row['id']), 'edit_account') . '&s=' . (isset($_GET['s']) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) : '');
		$planCell = $row['planId'] ? esc_html($row['plan_name'] . ' #' . $row['planId']) : 'None';
		if ($orgTablesExist && intval($row['organizationId'] ?? 0)) {
			$orgResult = $mysqli->query("SELECT organizations.name as org_name, organizationPlans.name as org_plan_name FROM organizations LEFT JOIN organizationPlans ON organizations.organizationPlanId = organizationPlans.id WHERE organizations.id = " . intval($row['organizationId']));
			if ($orgResult && ($orgData = $orgResult->fetch_assoc())) {
				$planCell .= '<br><small><a href="' . esc_url( add_query_arg( array( 'page' => 'vw-support-organizations', 's' => $orgData['org_name'] ), admin_url( 'admin.php' ) ) ) . '">' . esc_html($orgData['org_name']) . '</a></small>';
				if ($orgData['org_plan_name']) $planCell .= '<br><small>' . esc_html($orgData['org_plan_name']) . '</small>';
			}
		}
		echo '<td>' . wp_kses_post( $planCell ) . '</td>';

		//get contact name from $wpdb->prefix . 'vws_contacts' table
		if ($row['contactId']) {
			$contact = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . $wpdb->prefix . "vws_contacts WHERE id = %d", intval( $row['contactId'] ) ));
		}
		else $contact = false;
		$editContactUrl = $contact ? wp_nonce_url(admin_url('admin.php?page=vw-support-contacts&edit=' . intval($row['contactId'])), 'vwsec') : '';
		$row_props = self::adminDecodeArrayData( $row['properties'] ?? '' );
		$row_meta = self::adminDecodeArrayData( $row['meta'] ?? '' );
		$row_suspended = self::adminFlagTruthy( $row_props['suspended'] ?? false ) || self::adminFlagTruthy( $row_meta['suspended'] ?? false );
		echo '<td>';
		if ( $contact ) {
			echo esc_html($contact->name) . ' #' . esc_html($row['contactId']);
			echo ' <a href="' . esc_url( $editContactUrl ) . '" title="' . esc_attr__( 'Edit contact', 'live-support-tickets' ) . '"><span class="dashicons dashicons-edit" style="font-size:16px;line-height:1.1;vertical-align:text-bottom;"></span></a>';
		} else {
			echo '-';
		}
		echo '</td>';
		echo '<td>' . ( $row_suspended ? '<span style="color:#b32d2e;font-weight:bold;">Suspended</span>' : '<span style="color:#00a32a;font-weight:bold;">Active</span>' ) . '</td>';
		echo '<td><small>' . esc_html($row['properties']) . '</small></td>';
		echo '<td><small>' . esc_html($row['meta']) . '</small></td>';
		echo '<td><small>' . ( $row['created'] ? esc_html( gmdate("Y M d, H:i:s T", intval($row['created']) ) ) : '-' ) . '</small></td>';
		echo '<td><small>' . ( $row['lastAccess'] && $row['lastAccess'] != '0000-00-00' ? esc_html( gmdate("Y M d", strtotime($row['lastAccess'])) ) : '-' ) . '</small></td>';
		echo '<td>';
		echo '<a href="' . esc_url( $editAccountUrl ) . '">Edit</a> | ';
		if ( $row_suspended ) {
			echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-accounts&action=unsuspend-account&id=' . $row['id']), 'toggle_account_suspend') ) . '">Unsuspend</a> | ';
		} else {
			echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-accounts&action=suspend-account&id=' . $row['id']), 'toggle_account_suspend') ) . '">Suspend</a> | ';
		}
		echo '<a href="' . esc_url( wp_nonce_url(admin_url('admin.php?page=vw-support-accounts&action=delete-account&id=' . $row['id']), 'delete_account') ) . '">Delete</a> | ';
		echo '<a href="' . esc_url( admin_url('admin-ajax.php?action=vws_settings&token=' . $row['token'] ) ) . '">Settings</a>';

		//frontend account page
		if ( ! empty( $options['p_videowhisper_support_accounts'] ) )
		{
		echo '<BR><a href="' . esc_url( get_permalink( $options['p_videowhisper_support_accounts'] ) ) . '?editAccount=' . esc_attr( $row['id'] )  . '">Front Edit</a>';
		
		// Add Schedule button if schedule is enabled and configured
		$properties = $row['properties'] ? json_decode($row['properties'], true) : array();
		$planId = $row['planId'];
		if ($planId) {
			$planData = $mysqli->query("SELECT * FROM plans WHERE id='$planId'")->fetch_assoc();
			$plan = $planData ? json_decode($planData['properties'], true) : array();
			
			if (!empty($plan['schedule']) && !empty($properties['schedule']) && !empty($properties['recordUser']) && !empty($properties['schedulePath'])) {
				echo ' | <a href="' . esc_url( get_permalink( $options['p_videowhisper_support_accounts'] ) ) . '?schedule=' . esc_attr( $row['id'] ) . '&nonce=' . esc_attr( wp_create_nonce( 'schedule' ) ) . '">Schedule</a>';
			}
		}

		// Add Streams link if API is configured
		if (!empty($options['accountsAPI'])) {
			echo ' | <a href="' . esc_url( get_permalink( $options['p_videowhisper_support_accounts'] ) ) . '?streams=' . esc_attr( $row['id'] ) . '&nonce=' . esc_attr( wp_create_nonce( 'streams' ) ) . '">Streams</a>';
		}

		// Add Restreams link if enabled in plan and configured
		if (!empty($plan['restream']) && !empty($properties['restreamURL']) && !empty($options['accountsAPI'])) {
			echo ' | <a href="' . esc_url( get_permalink( $options['p_videowhisper_support_accounts'] ) ) . '?restreams=' . esc_attr( $row['id'] ) . '&nonce=' . esc_attr( wp_create_nonce( 'restreams' ) ) . '">Restreams</a>';
		}

		}

		echo '</td>';
		echo '</tr>';
	}
	echo '</tbody>';
	echo '</table>';

 // Output pagination links
 echo '<div class="tablenav">';
 echo '<div class="tablenav-pages">';
 //translators: %s is the number of items
 echo '<span class="displaying-num">' . sprintf(esc_html( /* translators: %s: total. */ _n('%s item', '%s items', $total, 'live-support-tickets') ), esc_html($total)) . '</span>';
 echo '<span class="pagination-links">';
 $pagination_links = paginate_links(array(
	 'base' => add_query_arg('paged', '%#%'),
	 'format' => '',
	 'prev_text' => __('&laquo;', 'live-support-tickets'),
	 'next_text' => __('&raquo;', 'live-support-tickets'),
	 'total' => $pages,
	 'current' => $page
 ));
 if ( is_string( $pagination_links ) ) echo wp_kses_post( $pagination_links );
 echo '</span>';
 echo '</div>';
 echo '</div>';

 // Close the database connection
 $mysqli->close();

}

static function adminCans()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getOptions();

	global $wpdb;
	$table_cans = $wpdb->prefix . 'vws_cans';
	$table_contacts = $wpdb->prefix . 'vws_contacts';

	?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-admin-comments"></span> Canned Responses / Contact Forms, Support, CRM / VideoWhisper</h3>
		
		<!-- Add search form -->
		<form method="get" action="">
			<input type="hidden" name="page" value="vw-support-cans">
			<p class="search-box">
				<label class="screen-reader-text" for="can-search-input">Search Canned Responses:</label>
				<input type="search" id="can-search-input" name="s" value="<?php echo isset($_GET['s']) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) : ''; ?>" placeholder="Search by title...">
				<input type="submit" id="search-submit" class="button" value="Search">
				<?php if(isset($_GET['s']) && !empty($_GET['s'])): ?>
					<a href="admin.php?page=vw-support-cans" class="button">Reset</a>
				<?php endif; ?>
			</p>
		</form>
		</div>
	<?php

	//display a warning if table does not exist
	if (!$wpdb->get_var("SHOW TABLES LIKE '$table_cans'") == $table_cans)
	{
		echo '<div class="error"><p>Database table not found: ' . esc_html($table_cans) . '</p></div>';
		return;
	} 

	$edit = intval( $_GET['edit'] ?? 0 );

	if ($edit) {
		
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
		{
			echo 'Invalid nonce!';
			exit;
		}

		$query             = $wpdb->prepare( "SELECT * FROM `$table_cans` WHERE id = %d", $edit );
		$r         = $wpdb->get_row( $query );

		if ($r)
		{
			// Add search parameter to form action if it exists
			$form_action = 'admin.php?page=vw-support-cans';
			if(isset($_GET['s'])) {
				$form_action .= '&s=' . rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) );
			}
			
			echo '<form action="' . esc_url( wp_nonce_url( $form_action, 'vwsec') ) . '" method="post">';
			echo '<table class="form-table">';
			echo '<tr><th scope="row">Title</th><td><input size="64" name="title" value="' . esc_attr($r->title) . '"/></td></tr>';
			echo '<tr><th scope="row">Message</th><td><textarea cols=100 rows=10 name="message" rows="5" cols="50">' . esc_textarea($r->message) . '</textarea></td></tr>';
			echo '<tr><th scope="row" colspan="2"><input class="button" type="submit" name="submit" id="submit" value="Update"/><input type="hidden" name="save" value="' . intval($r->id) . '"/></th></tr>';
			echo '</table>';
			echo '</form>';
		}
		else
		{
			echo 'Not found!';
		}
	}

		$save = intval( $_POST['save'] ?? 0 );
		if ($save)
		{
			$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
			$message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );

			$sqlU = $wpdb->prepare("UPDATE `$table_cans` SET `title` = %s, `message` = %s WHERE `id` = %d", $title, $message, $save);
			$wpdb->query( $sqlU );

			echo '<p>Updated!</p>';
			
			// Redirect back to search results if search parameter exists
			if(isset($_GET['s'])) {
				echo '<p><a href="admin.php?page=vw-support-cans&s=' . rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) . '">Return to search results</a></p>';
			}
		}

		$delete = intval( $_GET['delete'] ?? 0 );
		if ($delete)
		{
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );	
			if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
			{
				echo 'Invalid nonce!';
				exit;
			}

			$sqlD = $wpdb->prepare( "DELETE FROM `$table_cans` WHERE `id` = %d", $delete );
			$wpdb->query( $sqlD );
			
			// Show message with link back to search results if search parameter exists
			if(isset($_GET['s'])) {
				echo '<p>Item deleted. <a href="admin.php?page=vw-support-cans&s=' . rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) . '">Return to search results</a></p>';
			} else {
				echo '<p>Item deleted.</p>';
			}
		}

		//list with search
		$paginationCode = '';
		$search_term = isset($_GET['s']) ? sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) : '';
		
		if(!empty($search_term)) {
			$query = $wpdb->prepare(
				"SELECT * FROM `$table_cans` WHERE `title` LIKE %s ORDER BY `id` DESC",
				'%' . $wpdb->esc_like($search_term) . '%'
			);
		} else {
			$query = "SELECT * FROM `$table_cans` ORDER BY `id` DESC";
		}
		
		$total_query = "SELECT COUNT(1) FROM ({$query}) AS combined_table";
		$total = $wpdb->get_var( $total_query );
		$items_per_page = 20;
		$page = max( 1, min( 1000000, absint( $_GET['cpage'] ?? 1 ) ) );
		$offset = ( $page * $items_per_page ) - $items_per_page;

		$results = $wpdb->get_results( "{$query} LIMIT {$offset}, {$items_per_page}" );
		$totalPages = ceil($total / $items_per_page);

		//display error if any
		if ( $wpdb->last_error ) echo '<div class="error"><p>' . esc_html($wpdb->last_error) . '</p></div>';

		//display query if no results
		if ( ! $results ) {
			if(!empty($search_term)) {
				echo '<p>No results found for "' . esc_html($search_term) . '". <a href="admin.php?page=vw-support-cans">Clear search</a></p>';
			} else {
				echo '<p>No results!</p>';
			}
		}

		//display table 
		echo '<table class="wp-list-table widefat fixed striped posts">';
		echo '<thead><tr><th>ID</th><th>Title</th><th>Message</th><th>Contact</th><th>Actions</th></tr></thead>';
		echo '<tbody id="the-list">';
		if ( $results )
		foreach ( $results as $r )
		{
			echo '<tr>';
			echo '<td>' . intval($r->id) . '</td>';
			echo '<td>' . esc_html($r->title) . '</td>';
			echo '<td><small>' . esc_html($r->message) . '</small></td>';
			$contact = $wpdb->get_var( $wpdb->prepare( "SELECT `name` FROM `$table_contacts` WHERE `id` = %d", $r->cid ) );
			echo '<td>' . esc_html($contact) . '</td>';
			echo '<td><a href="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-cans&edit=' . intval($r->id) . (isset($_GET['s']) ? '&s=' . rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) : ''), 'vwsec') ) . '">Edit</a> | <a href="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-cans&delete=' . intval($r->id) . (isset($_GET['s']) ? '&s=' . rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ) ) : ''), 'vwsec') ) . '">Delete</a></td>';
			echo '</tr>';
		} else {
			echo '<tr><td colspan="5">No canned responses found.</td></tr>';
		};
		echo '</tbody>';
		echo '</table>';

		//pagination with search parameter
		echo '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( $total ) . ' items</span>';
		$pagination_args = array(
			'base' => add_query_arg( 'cpage', '%#%' ),
			'format' => '',
			'prev_text' => __( '&laquo;', 'live-support-tickets' ),
			'next_text' => __( '&raquo;', 'live-support-tickets' ),
			'total' => $totalPages,
			'current' => $page
		);
		
		// Add search parameter to pagination if it exists
		if(!empty($search_term)) {
			$pagination_args['add_args'] = array('s' => $search_term);
		}
		
		echo wp_kses_post( paginate_links($pagination_args) );
		echo '</div></div>';
	}

private static function adminDeleteContactsWithOwnedData( $contact_ids )
{
	global $wpdb;

	$contact_ids = array_values(
		array_unique(
			array_filter(
				array_map( 'absint', (array) $contact_ids )
			)
		)
	);

	if ( empty( $contact_ids ) ) {
		return array(
			'success' => false,
			'error'   => __( 'No valid contacts were selected.', 'live-support-tickets' ),
		);
	}

	$table_contacts        = $wpdb->prefix . 'vws_contacts';
	$table_tickets         = $wpdb->prefix . 'vws_tickets';
	$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
	$table_messages        = $wpdb->prefix . 'vws_messages';
	$table_properties      = $wpdb->prefix . 'vws_properties';
	$table_cans            = $wpdb->prefix . 'vws_cans';
	$table_tagged          = $wpdb->prefix . 'vws_tagged';
	$id_list               = implode( ',', $contact_ids );

	$existing_contacts = intval(
		$wpdb->get_var( "SELECT COUNT(*) FROM `$table_contacts` WHERE id IN ($id_list)" )
	);

	if ( ! $existing_contacts ) {
		return array(
			'success' => false,
			'error'   => __( 'The selected contacts no longer exist.', 'live-support-tickets' ),
		);
	}

	$candidate_ticket_ids = array_map(
		'intval',
		(array) $wpdb->get_col(
			"SELECT DISTINCT tid FROM `$table_ticket_contacts` WHERE cid IN ($id_list)"
		)
	);

	// Include tickets created by these contacts even if their participant links are already missing.
	$created_ticket_rows = $wpdb->get_results(
		"SELECT id, meta FROM `$table_tickets` WHERE meta LIKE '%created_contact%'"
	);
	foreach ( $created_ticket_rows as $ticket_row ) {
		$meta = self::dataUnserialize(  $ticket_row->meta );
		if (
			is_array( $meta )
			&& in_array( intval( $meta['created_contact'] ?? 0 ), $contact_ids, true )
		) {
			$candidate_ticket_ids[] = intval( $ticket_row->id );
		}
	}
	$candidate_ticket_ids = array_values( array_unique( array_filter( $candidate_ticket_ids ) ) );

	$delete_ticket_ids = array();
	if ( $candidate_ticket_ids ) {
		$candidate_list = implode( ',', $candidate_ticket_ids );
		$delete_ticket_ids = array_map(
			'intval',
			(array) $wpdb->get_col(
				"SELECT t.id
				FROM `$table_tickets` t
				WHERE t.id IN ($candidate_list)
				AND NOT EXISTS (
					SELECT 1
					FROM `$table_ticket_contacts` tc
					INNER JOIN `$table_contacts` c ON c.id = tc.cid
					WHERE tc.tid = t.id
						AND tc.cid NOT IN ($id_list)
				)"
			)
		);
	}

	$stats = array(
		'contacts'     => $existing_contacts,
		'tickets'      => count( $delete_ticket_ids ),
		'messages'     => 0,
		'links'        => 0,
		'cans'         => 0,
		'properties'   => 0,
		'contact_tags' => 0,
	);

	$wpdb->query( 'START TRANSACTION' );
	$delete_ok = true;

	$run_delete = static function ( $query, $stat_key = '' ) use ( $wpdb, &$delete_ok, &$stats ) {
		if ( ! $delete_ok ) {
			return;
		}

		$deleted = $wpdb->query( $query );
		if ( false === $deleted ) {
			$delete_ok = false;
			return;
		}

		if ( $stat_key ) {
			$stats[ $stat_key ] += intval( $deleted );
		}
	};

	// Preserve shared tickets, but remove messages authored by the deleted contacts.
	$run_delete(
		"DELETE tg FROM `$table_tagged` tg
			INNER JOIN `$table_messages` m ON tg.class = 'message' AND tg.item = m.id
			WHERE m.cid IN ($id_list)"
	);
	$run_delete( "DELETE FROM `$table_messages` WHERE cid IN ($id_list)", 'messages' );

	if ( $delete_ticket_ids ) {
		$ticket_list = implode( ',', $delete_ticket_ids );
		$run_delete(
			"DELETE tg FROM `$table_tagged` tg
				INNER JOIN `$table_messages` m ON tg.class = 'message' AND tg.item = m.id
				WHERE m.tid IN ($ticket_list)"
		);
		$run_delete( "DELETE FROM `$table_tagged` WHERE class = 'conversation' AND item IN ($ticket_list)" );
		$run_delete( "DELETE FROM `$table_messages` WHERE tid IN ($ticket_list)", 'messages' );
		$run_delete( "DELETE FROM `$table_ticket_contacts` WHERE tid IN ($ticket_list)", 'links' );
		$run_delete( "DELETE FROM `$table_tickets` WHERE id IN ($ticket_list)" );
	}

	$run_delete( "DELETE FROM `$table_ticket_contacts` WHERE cid IN ($id_list)", 'links' );
	$run_delete( "DELETE FROM `$table_cans` WHERE cid IN ($id_list)", 'cans' );
	$run_delete( "DELETE FROM `$table_properties` WHERE cid IN ($id_list)", 'properties' );
	$run_delete( "DELETE FROM `$table_tagged` WHERE class = 'contact' AND item IN ($id_list)", 'contact_tags' );
	$run_delete( "DELETE FROM `$table_contacts` WHERE id IN ($id_list)" );

	if ( $delete_ok ) {
		$wpdb->query( 'COMMIT' );
		self::updateCounters();

		return array(
			'success' => true,
			'stats'   => $stats,
		);
	}

	$db_error = $wpdb->last_error;
	$wpdb->query( 'ROLLBACK' );

	return array(
		'success' => false,
		'error'   => $db_error ?: __( 'Unknown database error.', 'live-support-tickets' ),
	);
}

static function adminContactAnalyst()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'live-support-tickets' ) );
	}

	$days = absint( $_GET['days'] ?? 60 );
		if ( ! in_array( $days, self::contactAnalysisPeriods(), true ) ) {
			$days = 60;
		}
		$compare_raw = $_GET['compare'] ?? null;
		$compare = null === $compare_raw || (bool) absint( is_array( $compare_raw ) ? reset( $compare_raw ) : wp_unslash( $compare_raw ) );

		$analysis_args = array(
			'days'    => $days,
			'compare' => $compare,
		);
	if ( isset( $_GET['analyze'] ) ) {
		$dimensions = array_values(
			array_unique(
				array_filter(
					array_map(
						static function ( $dimension ) {
							return sanitize_text_field( wp_unslash( (string) $dimension ) );
						},
						(array) ( $_GET['dimensions'] ?? array() )
					)
				)
			)
		);
		$analysis_args['dimensions'] = $dimensions;
	}

	$analysis = self::contactAnalysis( $analysis_args );
	$selected = array_flip( $analysis['selected_dimensions'] );

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Contact Analyst', 'live-support-tickets' ); ?></h1>
		<p><?php esc_html_e( 'Analyze common CRM contact metadata for contacts confirmed during the selected timeframe.', 'live-support-tickets' ); ?></p>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="vw-support-contact-analyst">
			<input type="hidden" name="analyze" value="1">

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="vws-analysis-days"><?php esc_html_e( 'Confirmation timeframe', 'live-support-tickets' ); ?></label></th>
					<td>
						<select name="days" id="vws-analysis-days">
							<?php foreach ( self::contactAnalysisPeriods() as $period_days ) : ?>
								<option value="<?php echo esc_attr( $period_days ); ?>" <?php selected( $days, $period_days ); ?>>
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: number of days */
											__( 'Last %d days', 'live-support-tickets' ),
											$period_days
										)
									);
									?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Comparison', 'live-support-tickets' ); ?></th>
						<td>
							<label>
								<input type="hidden" name="compare" value="0">
								<input type="checkbox" name="compare" value="1" <?php checked( $compare ); ?>>
								<?php esc_html_e( 'Compare with Previous Period', 'live-support-tickets' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Metadata dimensions', 'live-support-tickets' ); ?></th>
						<td>
						<?php foreach ( $analysis['available_dimensions']['fixed'] as $dimension => $label ) : ?>
							<label style="display:block;margin-bottom:5px;">
								<input type="checkbox" name="dimensions[]" value="<?php echo esc_attr( $dimension ); ?>" <?php checked( isset( $selected[ $dimension ] ) ); ?>>
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Form fields', 'live-support-tickets' ); ?></th>
					<td>
						<?php if ( empty( $analysis['available_dimensions']['fields'] ) ) : ?>
							<?php esc_html_e( 'No form field metadata was found in this timeframe.', 'live-support-tickets' ); ?>
						<?php else : ?>
							<div style="columns:3;max-width:1000px;">
								<?php foreach ( $analysis['available_dimensions']['fields'] as $field_name ) : ?>
									<?php $dimension = 'field:' . $field_name; ?>
									<label style="display:block;break-inside:avoid;margin-bottom:5px;">
										<input type="checkbox" name="dimensions[]" value="<?php echo esc_attr( $dimension ); ?>" <?php checked( isset( $selected[ $dimension ] ) ); ?>>
										<?php echo esc_html( $field_name ); ?>
									</label>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Generate Analysis', 'live-support-tickets' ), 'primary', '' ); ?>
		</form>

		<hr>
		<h2><?php esc_html_e( 'Analysis Report', 'live-support-tickets' ); ?></h2>
		<p>
				<strong><?php esc_html_e( 'Confirmed contacts:', 'live-support-tickets' ); ?></strong>
				<?php echo esc_html( number_format_i18n( $analysis['confirmed_contacts'] ) ); ?>
				<?php if ( ! empty( $analysis['compare'] ) ) : ?>
					<?php
					$previous_confirmed = intval( $analysis['previous_period']['confirmed_contacts'] ?? 0 );
					$confirmed_change = intval( $analysis['confirmed_contacts'] ) - $previous_confirmed;
					$confirmed_change_label = ( $confirmed_change > 0 ? '+' : '' ) . number_format_i18n( $confirmed_change );
					?>
					/ <?php echo esc_html( number_format_i18n( $previous_confirmed ) ); ?>
					(<?php echo esc_html( $confirmed_change_label ); ?>)
				<?php endif; ?>
				<br>
				<strong><?php esc_html_e( 'Period:', 'live-support-tickets' ); ?></strong>
				<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $analysis['since'] ) ); ?>
				<?php esc_html_e( 'to', 'live-support-tickets' ); ?>
				<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $analysis['until'] ) ); ?>
				<?php if ( ! empty( $analysis['compare'] ) ) : ?>
					<br>
					<strong><?php esc_html_e( 'Previous period:', 'live-support-tickets' ); ?></strong>
					<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $analysis['previous_period']['since'] ) ); ?>
					<?php esc_html_e( 'to', 'live-support-tickets' ); ?>
					<?php echo esc_html( wp_date( 'Y-m-d H:i:s', $analysis['previous_period']['until'] ) ); ?>
				<?php endif; ?>
				<?php if ( ! empty( $analysis['visitor_tracking_enabled'] ) ) : ?>
					<br>
					<strong><?php esc_html_e( 'Tracked visitors:', 'live-support-tickets' ); ?></strong>
					<?php echo esc_html( number_format_i18n( $analysis['visitor_acquisition']['tracked_visitors'] ?? 0 ) ); ?>
					<?php if ( ! empty( $analysis['compare'] ) ) : ?>
						<?php
						$previous_visitors = intval( $analysis['previous_period']['visitor_acquisition']['tracked_visitors'] ?? 0 );
						$visitors_change = intval( $analysis['visitor_acquisition']['tracked_visitors'] ?? 0 ) - $previous_visitors;
						$visitors_change_label = ( $visitors_change > 0 ? '+' : '' ) . number_format_i18n( $visitors_change );
						?>
						/ <?php echo esc_html( number_format_i18n( $previous_visitors ) ); ?>
						(<?php echo esc_html( $visitors_change_label ); ?>)
					<?php endif; ?>
					<br>
					<strong><?php esc_html_e( 'Average time to action:', 'live-support-tickets' ); ?></strong>
				<?php
				$average_minutes = $analysis['visitor_acquisition']['average_time_to_action_minutes'] ?? null;
				echo null === $average_minutes
					? '-'
					: esc_html( number_format_i18n( $average_minutes, 1 ) . ' ' . __( 'minutes', 'live-support-tickets' ) );
				?>
			<?php endif; ?>
		</p>
		<p><small><?php esc_html_e( 'Only filled values are listed. Percentages use confirmed contacts as the denominator. Multi-value fields can contribute to more than one occurrence.', 'live-support-tickets' ); ?></small></p>

		<?php if ( empty( $analysis['reports'] ) ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'Select at least one metadata dimension to generate occurrence counts.', 'live-support-tickets' ); ?></p></div>
		<?php endif; ?>

		<?php foreach ( $analysis['reports'] as $report ) : ?>
			<h3><?php echo esc_html( $report['label'] ); ?></h3>
			<table class="widefat fixed striped" style="max-width:1000px;">
				<thead>
						<tr>
							<th><?php esc_html_e( 'Value', 'live-support-tickets' ); ?></th>
							<th style="width:180px;">
								<?php
								echo esc_html(
									! empty( $analysis['compare'] )
										? __( 'Contacts (current / previous)', 'live-support-tickets' )
										: __( 'Contacts', 'live-support-tickets' )
								);
								?>
							</th>
							<th style="width:180px;">
								<?php
								echo esc_html(
									! empty( $analysis['compare'] )
										? __( 'Percent (current / previous)', 'live-support-tickets' )
										: __( 'Percent', 'live-support-tickets' )
								);
								?>
							</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $report['occurrences'] as $occurrence ) : ?>
							<?php
							$change = intval( $occurrence['change'] ?? 0 );
							$change_label = ( $change > 0 ? '+' : '' ) . number_format_i18n( $change );
							?>
							<tr>
								<td><?php echo esc_html( $occurrence['value'] ); ?></td>
								<td>
									<?php echo esc_html( number_format_i18n( $occurrence['count'] ) ); ?>
									<?php if ( ! empty( $analysis['compare'] ) ) : ?>
										/ <?php echo esc_html( number_format_i18n( $occurrence['previous_count'] ?? 0 ) ); ?>
										(<?php echo esc_html( $change_label ); ?>)
									<?php endif; ?>
								</td>
								<td>
									<?php echo esc_html( number_format_i18n( $occurrence['percent'], 1 ) ); ?>%
									<?php if ( ! empty( $analysis['compare'] ) ) : ?>
										/ <?php echo esc_html( number_format_i18n( $occurrence['previous_percent'] ?? 0, 1 ) ); ?>%
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>
	</div>
	<?php
}

static function adminContacts()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getOptions();

	global $wpdb;
	$table_contacts = $wpdb->prefix . 'vws_contacts';
	$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
	$replace_contact_notice = array();

	/*
	 * Replacing an email contact is intentionally separate from the normal
	 * contact edit form. A replacement must invalidate the old confirmation
	 * link and create an audit trail before its new confirmation email is sent.
	 */
	$replace_contact_id = absint( $_POST['replace_contact'] ?? 0 );
	if ( $replace_contact_id ) {
		check_admin_referer( 'vws_replace_contact_' . $replace_contact_id, 'vws_replace_contact_nonce' );

		$existing_contact = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE id = %d LIMIT 1", $replace_contact_id )
		);
		$new_contact_email = strtolower( sanitize_email( wp_unslash( $_POST['replacement_email'] ?? '' ) ) );

		if ( ! $existing_contact ) {
			$replace_contact_notice = array( 'error', __( 'Contact not found.', 'live-support-tickets' ) );
		} elseif ( 'email' !== $existing_contact->type ) {
			$replace_contact_notice = array( 'error', __( 'Only email contacts can be replaced with this action.', 'live-support-tickets' ) );
		} elseif ( ! is_email( $new_contact_email ) ) {
			$replace_contact_notice = array( 'error', __( 'Enter a valid replacement email address.', 'live-support-tickets' ) );
		} elseif ( strtolower( (string) $existing_contact->contact ) === $new_contact_email ) {
			$replace_contact_notice = array( 'error', __( 'The replacement email must be different from the current email.', 'live-support-tickets' ) );
		} else {
			$duplicate_contact_id = intval(
				$wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM `$table_contacts` WHERE contact = %s AND type = %s AND id != %d LIMIT 1",
						$new_contact_email,
						'email',
						$replace_contact_id
					)
				)
			);

			if ( $duplicate_contact_id ) {
				$replace_contact_notice = array(
					'error',
					sprintf(
						/* translators: %d: contact ID */
						__( 'That email already belongs to contact #%d. Merge contacts manually before replacing it.', 'live-support-tickets' ),
						$duplicate_contact_id
					)
				);
			} else {
				$replacement_time = time();
				$replacement_user = get_current_user_id();
				$replacement_pin  = self::pinGenerate();
				$replacement_meta = self::dataUnserialize(  $existing_contact->meta );
				if ( ! is_array( $replacement_meta ) ) {
					$replacement_meta = array();
				}
				if ( ! isset( $replacement_meta['contact_replacements'] ) || ! is_array( $replacement_meta['contact_replacements'] ) ) {
					$replacement_meta['contact_replacements'] = array();
				}
				$replacement_meta['contact_replacements'][] = array(
					'previous_contact' => $existing_contact->contact,
					'new_contact'      => $new_contact_email,
					'time'             => $replacement_time,
					'user_id'          => $replacement_user,
				);

				$updated = $wpdb->update(
					$table_contacts,
					array(
						'contact'   => $new_contact_email,
						'pin'       => $replacement_pin,
						'confirmed' => 0,
						'meta'      => maybe_serialize( $replacement_meta ),
					),
					array( 'id' => $replace_contact_id ),
					array( '%s', '%s', '%d', '%s' ),
					array( '%d' )
				);

				if ( false === $updated ) {
					$replace_contact_notice = array( 'error', __( 'The contact could not be updated.', 'live-support-tickets' ) );
				} else {
					$args = array(
						'contact' => $replace_contact_id,
						'confirm' => $replacement_pin,
					);
					if ( ! empty( $replacement_meta['forms'] ) && is_array( $replacement_meta['forms'] ) ) {
						$args['form'] = urlencode( array_key_first( $replacement_meta['forms'] ) );
					}
					$url = add_query_arg( $args, $options['appURL'] ) . '#vws';
					$replace = array(
						'{code}'    => $replacement_pin,
						'{url}'     => $url,
						'{name}'    => $existing_contact->name,
						'{contact}' => $new_contact_email,
						'{type}'    => 'email',
						'{item}'    => 0,
					);
					$subject       = strtr( $options['notifyConfirmSubject'], $replace );
					$message_notify = strtr( $options['notifyConfirmMessage'] . " \n" . $url, $replace );
					$confirm_html  = self::notificationHtmlContent( 'notifyConfirmMessage', $options, $replace, $url );
					$notify_error  = self::notifyContact( $replace_contact_id, $subject, $message_notify, $options, true, 0, $confirm_html, 'contact_replace' );

					$replace_contact_notice = $notify_error
						? array( 'warning', sprintf( /* translators: %s: notify error. */ __( 'Email contact replaced and confirmation reset, but the notification could not be sent: %s', 'live-support-tickets' ), $notify_error ) )
						: array( 'success', __( 'Email contact replaced. A new confirmation email was sent.', 'live-support-tickets' ) );
				}
			}
		}
	}

	?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-admin-users"></span> Contacts / Contact Forms, Support, CRM / VideoWhisper</h3>
		</div>
	<?php


		$edit = intval( $_GET['edit'] ?? 0 );
		if ($edit) {

			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
			if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
			{
				echo 'Invalid nonce!';
				exit;
			}

			$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE id = %d", $edit ) );

		if ($r)
		{
		if ( ! empty( $replace_contact_notice ) ) {
			echo '<div class="notice notice-' . esc_attr( $replace_contact_notice[0] ) . ' is-dismissible"><p>' . esc_html( $replace_contact_notice[1] ) . '</p></div>';
		}
		$orgMysqli = null;
		$organizationName = '';
		$organizationPlans = array();
		$canCreateOrganization = false;
		if ( ( $options['accounts_db'] ?? false ) && ( $options['accounts_host'] ?? false ) ) {
			$orgMysqli = new \mysqli( $options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], $options['accounts_port'] );
			if ( ! $orgMysqli->connect_error ) {
				if ( ! empty( $r->organizationId ) ) {
					$orgRow = $orgMysqli->query( 'SELECT name FROM organizations WHERE id = ' . intval( $r->organizationId ) );
					if ( $orgRow && $orgData = $orgRow->fetch_assoc() ) {
						$organizationName = (string) $orgData['name'];
					}
				}

				if ( empty( $r->organizationId ) ) {
					$plansResult = $orgMysqli->query( 'SELECT id, name FROM organizationPlans ORDER BY name ASC' );
					if ( $plansResult ) {
						while ( $planRow = $plansResult->fetch_assoc() ) {
							$organizationPlans[] = $planRow;
						}
					}
					$canCreateOrganization = true;
				}
			}
		}

		echo '<form action="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-contacts', 'vwsec') ) . '" method="post">';
		echo '<table class="form-table">';
		echo '<tr><th><label>Name:</label></th><td><input size="30" name="name" value="' . esc_attr($r->name) . '"/></td></tr>';
		echo '<tr><th><label>Contact:</label></th><td><input size="30" name="contact" value="' . esc_attr($r->contact) . '"' . ( 'email' === $r->type ? ' readonly' : '' ) . '/>';
		if ( 'email' === $r->type ) {
			echo '<p class="description">' . esc_html__( 'Use the replacement action below to change an email contact. It will reset confirmation and send a new access email.', 'live-support-tickets' ) . '</p>';
		}
		echo '</td></tr>';
		echo '<tr><th><label>Organization ID:</label></th><td><input size="10" type="number" name="organizationId" value="' . intval($r->organizationId ?? 0) . '"/>';
		if ( $organizationName ) {
			echo ' <em>' . esc_html( $organizationName ) . '</em>';
		}
		echo '</td></tr>';
		echo '</table>';
		echo '<input name="save" type="hidden" value="' . intval($r->id) . '"/>';
		echo '<p><input class="button" type="submit" name="submit" id="submit" value="Save"/></p></form>';

		if ( 'email' === $r->type ) {
			$replace_contact_url = wp_nonce_url( 'admin.php?page=vw-support-contacts&edit=' . intval( $r->id ) . '&replace_contact=1', 'vwsec' );
			$edit_contact_url    = wp_nonce_url( 'admin.php?page=vw-support-contacts&edit=' . intval( $r->id ), 'vwsec' );
			if ( empty( $_GET['replace_contact'] ) ) {
				echo '<p><a class="button" href="' . esc_url( $replace_contact_url ) . '"><span class="dashicons dashicons-update" style="vertical-align:text-bottom;"></span> ' . esc_html__( 'Replace Email & Resend Confirmation', 'live-support-tickets' ) . '</a></p>';
			} else {
				echo '<h4>' . esc_html__( 'Replace Email Contact', 'live-support-tickets' ) . '</h4>';
				echo '<p>' . esc_html__( 'This invalidates the current confirmation link, resets confirmation, and immediately sends a new confirmation email to the replacement address.', 'live-support-tickets' ) . '</p>';
				echo '<form action="' . esc_url( $replace_contact_url ) . '" method="post">';
				wp_nonce_field( 'vws_replace_contact_' . intval( $r->id ), 'vws_replace_contact_nonce' );
				echo '<input type="hidden" name="replace_contact" value="' . intval( $r->id ) . '">';
				echo '<p><label for="replacement_email"><strong>' . esc_html__( 'New email address', 'live-support-tickets' ) . '</strong></label><br><input required type="email" class="regular-text" id="replacement_email" name="replacement_email" value=""></p>';
				echo '<p><button class="button button-primary" type="submit"><span class="dashicons dashicons-update" style="vertical-align:text-bottom;"></span> ' . esc_html__( 'Replace Email & Send Confirmation', 'live-support-tickets' ) . '</button> <a class="button" href="' . esc_url( $edit_contact_url ) . '">' . esc_html__( 'Cancel', 'live-support-tickets' ) . '</a></p>';
				echo '</form>';
			}
		}

		if ( empty( $r->organizationId ) && $canCreateOrganization ) {
			echo '<h4>Create Organization</h4>';
			echo '<form action="' . esc_url( wp_nonce_url( admin_url( 'admin.php?page=vw-support-organizations&action=add-organization' ), 'add_organization' ) ) . '" method="post">';
			echo '<input type="hidden" name="contactId" value="' . intval( $r->id ) . '">';
			echo '<input type="hidden" name="returnContactId" value="' . intval( $r->id ) . '">';
			echo '<input type="hidden" name="properties" value="{}">';
			echo '<input type="hidden" name="meta" value="">';
			echo '<table class="form-table">';
			echo '<tr><th><label for="createOrganizationName">Name:</label></th><td><input id="createOrganizationName" size="30" name="name" value="' . esc_attr( $r->name ) . '"></td></tr>';
			echo '<tr><th><label for="createOrganizationPlanId">Organization Plan:</label></th><td><select id="createOrganizationPlanId" name="organizationPlanId">';
			echo '<option value="0">None</option>';
			foreach ( $organizationPlans as $planRow ) {
				echo '<option value="' . esc_attr( $planRow['id'] ) . '">' . esc_html( $planRow['name'] ) . '</option>';
			}
			echo '</select></td></tr>';
			echo '</table>';
			echo '<p><button class="button" type="submit">Create Organization for Contact</button></p>';
			echo '</form>';
		}

		echo 'ID: #' . esc_html($r->id) . '</br>';
		echo 'UID: #' . esc_html($r->uid) . '</br>';
		echo 'Created: ' . esc_html(gmdate('Y-m-d H:i:s', $r->created)) . '</br>';
		echo 'Confirmed: ' . ( $r->confirmed ? esc_html(gmdate('Y-m-d H:i:s', $r->confirmed)) : '-' ) . '</br>';
		$pinFieldId = 'vws-contact-pin-' . intval( $r->id );
		echo 'PIN: <input type="text" readonly id="' . esc_attr( $pinFieldId ) . '" value="' . esc_attr( $r->pin ) . '" style="min-width:140px;"> <button type="button" class="button" data-vws-copy="' . esc_attr( $pinFieldId ) . '">Copy</button></br>';
		$contact_meta = self::dataUnserialize(  $r->meta );
		if ( ! is_array( $contact_meta ) ) {
			$contact_meta = array();
		}
		$contact_suspended = self::adminFlagTruthy( $contact_meta['suspended'] ?? false );
		echo 'Status: ' . ( $contact_suspended ? '<span style="color:#b32d2e;font-weight:bold;">Suspended</span>' : '<span style="color:#00a32a;font-weight:bold;">Active</span>' ) . '</br>';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-contacts&' . ( $contact_suspended ? 'unsuspend=' : 'suspend=' ) . intval( $r->id ), 'vwsec' ) ) . '">' . ( $contact_suspended ? 'Unsuspend Contact' : 'Suspend Contact' ) . '</a>';
		echo '<script>
		(function () {
			const buttons = document.querySelectorAll("button[data-vws-copy]");
			buttons.forEach(function (button) {
				button.addEventListener("click", function () {
					const field = document.getElementById(button.getAttribute("data-vws-copy"));
					if (!field) return;
					field.focus();
					field.select();
					if (navigator.clipboard && navigator.clipboard.writeText) {
						navigator.clipboard.writeText(field.value);
					} else {
						document.execCommand("copy");
					}
					button.textContent = "Copied";
					setTimeout(function () {
						button.textContent = "Copy";
					}, 1200);
				});
			});
		})();
		</script>';

		$meta = $contact_meta;
		if ( is_array( $meta ) && ! empty( $meta ) ) {
			echo '<h4>Meta</h4>';
			echo '<table class="widefat fixed striped" style="max-width:800px;">';
			echo '<thead><tr><th style="width:200px;">Key</th><th>Value</th></tr></thead><tbody>';
			foreach ( $meta as $mKey => $mVal ) {
				echo '<tr><td><strong>' . esc_html( $mKey ) . '</strong></td><td>';
				if ( is_array( $mVal ) || is_object( $mVal ) ) {
					echo '<pre style="margin:0; white-space:pre-wrap; word-break:break-all;">' . esc_html( wp_json_encode( $mVal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre>';
				} else {
					echo esc_html( (string) $mVal );
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p><em>No meta data.</em></p>';
		}

		if ( $orgMysqli && ! $orgMysqli->connect_error ) {
			$orgMysqli->close();
		}
		}
		else
		{
			echo 'Contact not found!';
		}

		return;
		}

		$save = intval( $_POST['save'] ?? 0 );
		if ($save)
		{
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
			if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
			{
				echo 'Invalid nonce!';
				exit;
			}

			$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
			$contact = sanitize_text_field( wp_unslash( $_POST['contact'] ?? '' ) );
			$organizationId = intval( $_POST['organizationId'] ?? 0 );
			$current_contact = $wpdb->get_row( $wpdb->prepare( "SELECT `contact`, `type` FROM `$table_contacts` WHERE id = %d LIMIT 1", $save ) );
			if ( $current_contact && 'email' === $current_contact->type ) {
				$contact = $current_contact->contact;
			}

			$query = $wpdb->prepare("UPDATE `$table_contacts` SET `name` = %s, `contact` = %s, `organizationId` = %d WHERE id = %d", $name, $contact, $organizationId, $save);
			$wpdb->query($query);

			echo '<p>Contact was updated.</p>';
		}

		$suspend = intval( $_GET['suspend'] ?? 0 );
		$unsuspend = intval( $_GET['unsuspend'] ?? 0 );
		$toggle_contact_id = $suspend ? $suspend : $unsuspend;
		if ( $toggle_contact_id ) {
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
			if ( ! wp_verify_nonce( $nonce, 'vwsec' ) ) {
				echo 'Invalid nonce!';
				exit;
			}

			$contact_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE id = %d", $toggle_contact_id ) );
			if ( $contact_row ) {
				$meta = self::dataUnserialize(  $contact_row->meta );
				if ( ! is_array( $meta ) ) {
					$meta = array();
				}

				$meta['suspended'] = $suspend ? 1 : 0;
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE `$table_contacts` SET `meta` = %s WHERE id = %d",
						maybe_serialize( $meta ),
						$toggle_contact_id
					)
				);

				echo '<p>Contact #' . esc_html( $toggle_contact_id ) . ' ' . ( $suspend ? 'suspended' : 'unsuspended' ) . '.</p>';
			}
		}

		//delete contact
		$delete = intval( $_GET['delete'] ?? 0 );
		$confirm = intval( $_GET['confirm'] ?? 0 );

		if ($delete && !$confirm)
		{
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
			if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
			{
				echo 'Invalid nonce for deletion confirmation!';
				exit;
			}

			//get contact name
			$sqlS = $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE id = %d LIMIT 1", $delete );
			$contact = $wpdb->get_row( $sqlS );

			//count tickets with this contact
			$tickets = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_ticket_contacts WHERE cid = %d", $delete ) );
			
				//ask for confirmation before deletion and use an extra confirm parameter to complete
				echo '<p>Are you sure you want to delete contact #' . esc_html($delete) . ' (' . esc_html($contact->name) . '/' . esc_html($contact->contact) . ')?</p>';
				echo '<p>Associated tickets: ' . ( $tickets ? esc_html($tickets) : 'None' ) . '</p>'; 
				echo '<p><strong>' . esc_html__( 'This also deletes messages authored by this contact, owned canned responses/properties/tags, and conversations that have no other valid contacts.', 'live-support-tickets' ) . '</strong></p>';

			echo '<a class="button secondary" href="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-contacts&delete=' . esc_attr($delete) . '&confirm=' . esc_attr($delete), 'vwsec') ) . '">Yes, Delete</a>';

			//no
			echo ' | <a class="button secondary" href="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-contacts', 'vwsec') ) . '">No, Keep</a> <BR>';
		}

		if ($delete && $confirm)
		{
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
			if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
			{
				echo 'Invalid nonce for deletion!';
				exit;
			}

			$delete_result = self::adminDeleteContactsWithOwnedData( array( $delete ) );
			if ( $delete_result['success'] ) {
				$stats = $delete_result['stats'];
				echo '<div class="notice notice-success"><p>'
					. esc_html(
						sprintf(
							/* translators: 1: contact ID, 2: deleted tickets, 3: deleted messages */
							__( 'Contact #%1$d was deleted with %2$d contact-only conversation(s) and %3$d authored/dependent message(s).', 'live-support-tickets' ),
							$delete,
							$stats['tickets'],
							$stats['messages']
						)
					)
					. '</p></div>';
			} else {
				echo '<div class="notice notice-error"><p>'
					. esc_html(
						sprintf(
							/* translators: %s: database error */
							__( 'Contact deletion failed: %s', 'live-support-tickets' ),
							$delete_result['error']
						)
					)
					. '</p></div>';
			}
		}

		//notify contact (again)
		$notify = intval( $_GET['notify'] ?? 0 );

		if ($notify)
		{
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
			if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
			{
				echo 'Invalid nonce!';
				exit;
			}

				//check if contact exists 
				$sqlS = $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE id = %d LIMIT 1", $notify );
				$contact = $wpdb->get_row( $sqlS );
	
				if ($contact)
				{
					//notify existing contact
					$args = [ 'contact' => $contact->id, 'confirm' => $contact->pin ];
	
					//retrieve form from contact meta
					$meta = [];
					if ($contact->meta) $meta = self::dataUnserialize( $contact->meta);
					if (is_array($meta)) if (array_key_exists('forms', $meta)) $args['form'] = urlencode( array_key_first($meta['forms']) );
					
					$url = add_query_arg( $args , $options['appURL'] ) . '#vws';

					$subject = $options['notifyConfirmSubject'];
					$messageNotify = $options['notifyConfirmMessage'] . " \n" . $url;
					$replace = [
						'{code}'    => $args['confirm'],
						'{url}'     => $url,
						'{name}'    => $contact->name,
						'{contact}' => $contact->contact,
						'{type}'    => $contact->type,
						'{item}'    => 0,
					];
					$subject = strtr($subject, $replace);
					$messageNotify = strtr($messageNotify, $replace);
					$confirmHtml = self::notificationHtmlContent( 'notifyConfirmMessage', $options, $replace, $url );
					$notifyError = self::notifyContact($contact->id, $subject, $messageNotify, $options, false, 0, $confirmHtml, 'remind');
	
					echo '<div class="notice ' . ( $notifyError ? 'notice-warning' : 'notice-success' ) . ' is-dismissible" style="padding:10px 12px;margin:12px 0;">';
					echo '<p style="margin:.2rem 0;"><strong>' . ( $notifyError ? esc_html__( 'Reminder could not be sent.', 'live-support-tickets' ) : esc_html__( 'Reminder email was sent.', 'live-support-tickets' ) ) . '</strong></p>';
					echo '<p style="margin:.2rem 0;"><small>Contact #' . intval( $contact->id ) . ': ' . esc_html( $contact->name ) . ' &lt;' . esc_html( $contact->contact ) . '&gt;</small></p>';
					if ( $notifyError ) {
						echo '<p style="margin:.2rem 0;"><small>' . esc_html( $notifyError ) . '</small></p>';
					}
					echo '<p style="margin:.35rem 0 .2rem;"><small><strong>' . esc_html__( 'Notification Message:', 'live-support-tickets' ) . '</strong><br>' . nl2br( esc_html( $messageNotify ) ) . '</small></p>';
					$meta = self::dataUnserialize( $contact->meta);
					if (is_array($meta)) {
						echo '<details style="margin-top:6px;"><summary><small>' . esc_html__( 'Contact meta', 'live-support-tickets' ) . '</small></summary><pre style="white-space:pre-wrap;font-size:11px;line-height:1.35;background:#f6f7f7;border:1px solid #dcdcde;padding:8px;margin:6px 0 0;">' . esc_html( wp_json_encode( $meta ) ) . '</pre></details>';
					}
					echo '</div>';
				} else {
					echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Contact not found to notify.', 'live-support-tickets' ) . '</p></div>';
				}
				
		}

	// Bulk delete — confirmation step
	$bulk_action = sanitize_text_field( wp_unslash( $_POST['bulk_action'] ?? '' ) );
	$contact_ids = array_filter( array_map( 'intval', (array)( $_POST['contact_ids'] ?? [] ) ) );

	if ( $bulk_action === 'delete_selected' && ! empty( $contact_ids ) ) {
		check_admin_referer( 'vwsec_bulk', 'vwsec_bulk_nonce' );

		$table_messages = $wpdb->prefix . 'vws_messages';
		$id_list   = implode( ',', $contact_ids );
		$to_delete = $wpdb->get_results( "SELECT c.*, (SELECT COUNT(*) FROM `$table_ticket_contacts` WHERE cid = c.id) AS ticket_count FROM `$table_contacts` c WHERE c.id IN ($id_list)" );

		echo '<div class="notice notice-warning" style="padding:12px"><p><strong>' . esc_html( sprintf( /* translators: %d: to delete. */ __( 'Confirm deletion of %d contact(s):', 'live-support-tickets' ), count( $to_delete ) ) ) . '</strong></p><ul style="list-style:disc;margin-left:20px">';
		foreach ( $to_delete as $c ) {
			$tc = intval( $c->ticket_count );
			echo '<li><strong>' . esc_html( $c->name ) . '</strong> (' . esc_html( $c->contact ) . ')';
			if ( $tc ) {
				echo ' &mdash; <a href="admin.php?page=vw-support-conversations&filterContact=' . intval( $c->id ) . '">' . esc_html( $tc ) . ' conversation(s)</a>';
				$last_msg = $wpdb->get_var( $wpdb->prepare(
					"SELECT content FROM `$table_messages` WHERE cid = %d AND status = 0 ORDER BY created DESC LIMIT 1",
					$c->id
				) );
				if ( $last_msg ) {
					$preview = mb_substr( wp_strip_all_tags( $last_msg ), 0, 80 );
					echo ' : <em style="color:#555">' . esc_html( $preview ) . ( mb_strlen( $last_msg ) > 80 ? '&hellip;' : '' ) . '</em>';
				}
			} else {
				echo ' &mdash; no conversations';
			}
			echo '</li>';
		}
		echo '</ul>';
		echo '<p><strong>' . esc_html__( 'Deletion also removes messages authored by these contacts, owned canned responses/properties/tags, and conversations that have no other valid contacts.', 'live-support-tickets' ) . '</strong></p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=vw-support-contacts' ) ) . '">';
		wp_nonce_field( 'vwsec_bulk', 'vwsec_bulk_nonce' );
		foreach ( $contact_ids as $cid ) {
			echo '<input type="hidden" name="contact_ids[]" value="' . intval( $cid ) . '">';
		}
		echo '<input type="hidden" name="bulk_action" value="delete_confirmed">';
		echo '<button type="submit" class="button" style="background:#a00;border-color:#800;color:#fff;margin-right:8px">'
			. esc_html( sprintf( /* translators: %d: contact ids. */ __( 'Yes, Delete %d Contact(s)', 'live-support-tickets' ), count( $contact_ids ) ) ) . '</button>';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=vw-support-contacts' ) ) . '" class="button">Cancel</a>';
		echo '</form></div>';
		return;
	}

	if ( $bulk_action === 'delete_confirmed' && ! empty( $contact_ids ) ) {
		check_admin_referer( 'vwsec_bulk', 'vwsec_bulk_nonce' );

		$delete_result = self::adminDeleteContactsWithOwnedData( $contact_ids );
		if ( $delete_result['success'] ) {
			$stats = $delete_result['stats'];
			echo '<div class="notice notice-success"><p>'
				. esc_html(
					sprintf(
						/* translators: 1: deleted contacts, 2: deleted tickets, 3: deleted messages */
						__( '%1$d contact(s) deleted with %2$d contact-only conversation(s) and %3$d authored/dependent message(s).', 'live-support-tickets' ),
						$stats['contacts'],
						$stats['tickets'],
						$stats['messages']
					)
				)
				. '</p></div>';
		} else {
			echo '<div class="notice notice-error"><p>'
				. esc_html(
					sprintf(
						/* translators: %s: database error */
						__( 'Contact deletion failed: %s', 'live-support-tickets' ),
						$delete_result['error']
					)
				)
				. '</p></div>';
		}
	}

	if ( $bulk_action === 'remind_selected' && ! empty( $contact_ids ) ) {
		check_admin_referer( 'vwsec_bulk', 'vwsec_bulk_nonce' );

		$id_list = implode( ',', $contact_ids );
		$contacts_remind = $wpdb->get_results( "SELECT * FROM `$table_contacts` WHERE confirmed = 0 AND id IN ($id_list)" );
		$reminded = 0;
		$remind_errors = array();

		foreach ( $contacts_remind as $contact ) {
			$args = [ 'contact' => $contact->id, 'confirm' => $contact->pin ];
			$meta = array();
			if ( $contact->meta ) {
				$meta = self::dataUnserialize(  $contact->meta );
			}
			if ( is_array( $meta ) && array_key_exists( 'forms', $meta ) && is_array( $meta['forms'] ) && ! empty( $meta['forms'] ) ) {
				$args['form'] = urlencode( array_key_first( $meta['forms'] ) );
			}

			$url = add_query_arg( $args, $options['appURL'] ) . '#vws';
			$subject = $options['notifyConfirmSubject'];
			$messageNotify = $options['notifyConfirmMessage'] . " \n" . $url;
			$replace = [
				'{code}'    => $args['confirm'],
				'{url}'     => $url,
				'{name}'    => $contact->name,
				'{contact}' => $contact->contact,
				'{type}'    => $contact->type,
				'{item}'    => 0,
			];
			$subject = strtr( $subject, $replace );
			$messageNotify = strtr( $messageNotify, $replace );
			$confirmHtml = self::notificationHtmlContent( 'notifyConfirmMessage', $options, $replace, $url );
			$notifyError = self::notifyContact( $contact->id, $subject, $messageNotify, $options, false, 0, $confirmHtml, 'remind' );

			if ( $notifyError ) {
				$remind_errors[] = '#' . intval( $contact->id ) . ' ' . sanitize_text_field( (string) $notifyError );
			} else {
				$reminded++;
			}
		}

		if ( $reminded ) {
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( /* translators: %d: reminded. */ __( '%d reminder email(s) sent.', 'live-support-tickets' ), $reminded ) ) . '</p></div>';
		}
		if ( $remind_errors ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Some reminders could not be sent:', 'live-support-tickets' ) . '</p><ul style="list-style:disc;margin-left:20px">';
			foreach ( $remind_errors as $error ) {
				echo '<li>' . esc_html( $error ) . '</li>';
			}
			echo '</ul></div>';
		}
	}

//List

// Get the base admin URL for the form action.
$form_action_url = admin_url('admin.php');

// Start the form, specifying the base URL. The 'page' parameter and others will be included as hidden inputs.
echo '<form method="get" action="' . esc_url($form_action_url) . '">';

// Include hidden fields for retaining necessary parameters and nonce for security.
echo '<input type="hidden" name="page" value="vw-support-contacts">';
$filterOrganizationId = intval($_GET['organizationId'] ?? 0);
if ($filterOrganizationId) echo '<input type="hidden" name="organizationId" value="' . esc_html( $filterOrganizationId ) . '">';
wp_nonce_field('vwsec_filter', 'vwsec_nonce');

//count total, confirmed, unconfirmed (where confirmed = 0) contacts from $table_contacts 
$total = $wpdb->get_var( "SELECT COUNT(*) FROM $table_contacts" );
	$confirmed = $wpdb->get_var( "SELECT COUNT(*) FROM $table_contacts WHERE confirmed != 0" );
	$unconfirmed = $wpdb->get_var( "SELECT COUNT(*) FROM $table_contacts WHERE confirmed = 0" );
	$suspended = 0;
	$all_contacts_for_suspended = $wpdb->get_results( "SELECT id, meta FROM `$table_contacts`" );
	if ( $all_contacts_for_suspended ) {
		foreach ( $all_contacts_for_suspended as $contact_row ) {
			$meta = self::dataUnserialize(  $contact_row->meta );
			if ( is_array( $meta ) && self::adminFlagTruthy( $meta['suspended'] ?? false ) ) {
				$suspended++;
			}
		}
	}

// Include search and status fields as before.
echo '<input size="48" type="text" name="search" placeholder="Search by name or contact..." value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET['search'] ?? '' ) ) ) . '">
<select name="status">
	<option value="all"' . (($_GET['status'] ?? '') === 'all' ? ' selected' : '') . '>All (' . esc_html( $total ) .')</option>
	<option value="confirmed"' . (($_GET['status'] ?? '') === 'confirmed' ? ' selected' : '') . '>Confirmed (' . esc_html( $confirmed ) .')</option>
	<option value="unconfirmed"' . (($_GET['status'] ?? '') === 'unconfirmed' ? ' selected' : '') . '>Unconfirmed (' . esc_html( $unconfirmed ) .')</option>
	<option value="suspended"' . (($_GET['status'] ?? '') === 'suspended' ? ' selected' : '') . '>Suspended (' . esc_html( $suspended ) .')</option>
</select>
<input name="filter" type="submit" value="Filter" class="button secondary">
</form>';


// Check if the form was submitted and verify the nonce.
		$query_conditions = array();
		$suspended_sql = "(`meta` LIKE '%s:9:\"suspended\";i:1%' OR `meta` LIKE '%s:9:\"suspended\";b:1%' OR `meta` LIKE '%s:9:\"suspended\";s:1:\"1\"%')";
if (isset($_GET['filter']) && check_admin_referer('vwsec_filter', 'vwsec_nonce')) {

	// Proceed with form processing since the nonce is valid.
	$search_term = isset($_GET['search']) ? sanitize_text_field( wp_unslash( $_GET['search'] ?? '' ) ) : '';
	$status_filter = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) );

	// Dynamically construct query conditions based on form inputs.
	if (!empty($search_term)) {
		$search_termQ = '%' . $wpdb->esc_like($search_term) . '%';
		$query_conditions[] = $wpdb->prepare( "(`name` LIKE %s OR `contact` LIKE %s)", $search_termQ, $search_termQ );
	}

	if ($status_filter === 'confirmed' || $status_filter === 'unconfirmed') {
		if ($status_filter === 'confirmed') {
			// For confirmed status, set confirmed_value to 1 (assuming 1 indicates confirmed)
			$confirmed_value = 1;
		} else {
			// For unconfirmed status, set confirmed_value to 0
			$confirmed_value = 0;
		}
		$query_conditions[] = "`confirmed` = $confirmed_value";
	}

	if ( $status_filter === 'suspended' ) {
		$query_conditions[] = $suspended_sql;
	}
}


// Base query.
$query = "SELECT * FROM `$table_contacts`";

// organizationId filter (set directly via URL, e.g. from Organizations page)
if ($filterOrganizationId) {
	$query_conditions[] = "`organizationId` = " . $filterOrganizationId;
}

// Include conditions in the query if any.
if (!empty($query_conditions)) {
	$query .= ' WHERE ' . implode(' AND ', $query_conditions);
}

if ($filterOrganizationId) {
	echo '<div class="notice notice-info inline"><p>Filtering contacts for organization #' . esc_html( $filterOrganizationId ) . '. <a href="' . esc_url(admin_url('admin.php?page=vw-support-contacts')) . '">Show all</a></p></div>';
}


		$total_query     = "SELECT COUNT(1) FROM ({$query}) AS combined_table";
		$total             = $wpdb->get_var( $total_query );
		$items_per_page = 10;
		$page             = max( 1, min( 1000000, absint( $_GET['cpage'] ?? 1 ) ) );
		$orderby = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created';
		if ( ! in_array( $orderby, array( 'created', 'lform', 'confirmed' ), true ) ) $orderby = 'created';
		$offset         = ( $page * $items_per_page ) - $items_per_page;
		$results         = $wpdb->get_results( $query . " ORDER BY `$orderby` DESC LIMIT {$offset}, {$items_per_page}" );
		$totalPage         = ceil($total / $items_per_page);

if ( $wpdb->last_error ) echo '<div class="error"><p>' . esc_html($wpdb->last_error) . '</p></div>';


//
$accountsEnabled = false;
if ($options['accounts_db'] && $options['accounts_host'])
	{
		$accountsEnabled = true;
		$mysqli = new \mysqli( $options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'] );
		if ($mysqli->connect_error) {
			echo '<div class="error"><p>Accounts Database connection error: ' . esc_html($mysqli->connect_error) . '</p></div>';
			$accountsEnabled = true;
		}
}

//display table
$paginationCode = "";
$show_bulk = ( isset( $_GET['filter'] ) && ( $_GET['status'] ?? '' ) === 'unconfirmed' );
$contact_action_params = array(
	'delete',
	'confirm',
	'edit',
	'notify',
	'suspend',
	'unsuspend',
	'invite',
	'form',
	'replace_contact',
	'_wpnonce',
	'_wp_http_referer',
);
$contacts_list_url = remove_query_arg( $contact_action_params );

if ( $show_bulk ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin.php?page=vw-support-contacts' ) ) . '" id="vws-bulk-form">';
	wp_nonce_field( 'vwsec_bulk', 'vwsec_bulk_nonce' );
}

echo '<table class="widefat fixed" cellspacing="0"><thead><tr>';
if ( $show_bulk ) echo '<th class="manage-column column-cb check-column" scope="col"><input id="vws-cb-all" type="checkbox" title="' . esc_attr__( 'Select All', 'live-support-tickets' ) . '" onclick="document.querySelectorAll(\'input.vws-contact-cb\').forEach(function(cb){cb.checked=this.checked},this)" /></th>';
echo '
<th class="manage-column" scope="col">Name</th>
<th class="manage-column" scope="col">Contact</th>
<th class="manage-column" scope="col"><a href="'. esc_url( add_query_arg( ['orderby' => 'created' ], $contacts_list_url ) ) .'">Created</a></th>
<th class="manage-column" scope="col"><a href="'. esc_url( add_query_arg( ['orderby' => 'lform' ], $contacts_list_url ) ) .'">Forms</a></th>
<th class="manage-column" scope="col"><a href="'. esc_url( add_query_arg( ['orderby' => 'confirmed' ], $contacts_list_url ) ) .'">Confirmed</a></th>
<th class="manage-column" scope="col">Data</th>
</tr></thead>
<tbody>';

$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';

foreach ($results as $r)
{
	$meta = [];
	$fields = '';
	$fieldsCode = '';
	$is_suspended = false;

	$fieldWebsite = '';
	$created_location = '';
	$created_by = '';
	$remote_created_plugin = '';


	if ($r->meta)
	{
		$meta = self::dataUnserialize( $r->meta);
		if (is_array($meta)) 
		{
			if (array_key_exists('accounts', $meta))
			{
				$accounts = $meta['accounts'];
				if (is_array($accounts)) foreach ($accounts as $key => $value) $fieldsCode .= ( $fieldsCode ?  '<br />' : '' ) . ' Account / ' . esc_html($key) . ': ' . esc_html( is_scalar($value) ? (string)$value : wp_json_encode($value) );
			}

			if (array_key_exists('fields', $meta))
			{
				$fields = $meta['fields'];
				if (is_array($fields)) foreach ($fields as $key => $value) $fieldsCode .= ( $fieldsCode ?  '<br />' : '' ) . esc_html($key) . ': ' . esc_html( is_scalar($value) ? (string)$value : wp_json_encode($value) );

				if (array_key_exists('Website', $fields)) $fieldWebsite = $fields['Website'];
			}

			if (array_key_exists('forms', $meta))
			{
				$forms = $meta['forms'];
				if (is_array($forms)) foreach ($forms as $key => $value) $fieldsCode .= ( $fieldsCode ?  '<br />' : '' ) . ' Form / ' . esc_html($key) . ': ' . ( is_numeric($value) ? gmdate( 'Y M d, H:i', $value ) : esc_html( is_scalar($value) ? (string)$value : wp_json_encode($value) ) );
			}

			if (array_key_exists('created_location', $meta)) $created_location = $meta['created_location'];
			if ( array_key_exists( 'created_by', $meta ) && is_scalar( $meta['created_by'] ) ) $created_by = (string) $meta['created_by'];
			if (array_key_exists('remote_created_plugin', $meta)) $remote_created_plugin = $meta['remote_created_plugin'];
			$is_suspended = self::adminFlagTruthy( $meta['suspended'] ?? false );

		}
	}

	if ( isset( $_GET['filter'] ) && ( $_GET['status'] ?? '' ) === 'suspended' && ! $is_suspended ) {
		continue;
	}

	//get tickets count for contact
	$tickets = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table_ticket_contacts WHERE cid = %d", $r->id ) );
	
	//count accounts if configured
	$accountCount = '';
	if ($accountsEnabled)
	{
			$sqlS = "SELECT COUNT(*) FROM `accounts` WHERE `contactId` = " . intval($r->id);
			$accounts = $mysqli->query( $sqlS );
			if ($accounts) {
				$accounts = $accounts->fetch_row();
				$accountCount = esc_html($accounts[0]);
			}
	}

	$confirmedCode = '<small>' . ( $r->confirmed ? esc_html( gmdate( 'Y M d, H:i:s T',$r->confirmed ) ) : '-' ) . '</small>';
	if ( ! $r->confirmed ) {
		$notification_count = intval( $meta['notifications'] ?? 0 );
		$last_notification = intval( $meta['lastNotification'] ?? 0 );
		$last_sender = sanitize_key( $meta['lastSender'] ?? '' );
		$confirmedCode .= '<br><small>Notifications: ' . esc_html( $notification_count ) . '</small>';
		$confirmedCode .= '<br><small>Last: ' . ( $last_notification ? esc_html( gmdate( 'Y M d, H:i:s T', $last_notification ) ) : '-' ) . '</small>';
		if ( $last_sender ) {
			$confirmedCode .= '<br><small>Sender: ' . esc_html( $last_sender ) . '</small>';
		}
	}

	echo '<tr class="alternate">'
		. ( $show_bulk ? '<td class="check-column"><input class="vws-contact-cb" type="checkbox" name="contact_ids[]" value="' . intval( $r->id ) . '"></td>' : '' )
		. '<td><a href="' .  esc_url( wp_nonce_url('admin.php?page=vw-support-contacts&edit=' . intval($r->id), 'vwsec' ) ) . '"><span class="dashicons dashicons-edit"></span>' . esc_html($r->name) . '</a><small><br>' . esc_html( $fieldWebsite ) .'<br>'. esc_html( $created_location ) .  '</small></td><td>' . esc_html($r->contact) . ( 'email' === $r->type ? ' <a title="' . esc_attr__( 'Replace email and resend confirmation', 'live-support-tickets' ) . '" href="' . esc_url( wp_nonce_url( 'admin.php?page=vw-support-contacts&edit=' . intval( $r->id ) . '&replace_contact=1', 'vwsec' ) ) . '"><span class="dashicons dashicons-update"></span></a>' : '' ) . '<br><a href="admin.php?page=vw-support-conversations&filterContact=' . esc_attr( $r->id ). '&filterContactName=' . urlencode(esc_attr($r->name)) . '"><span class="dashicons dashicons-admin-comments"></span> ' . esc_html( $tickets) . '</a> <a title="New Conversation" href="' .  esc_url( wp_nonce_url('admin.php?page=vw-support-conversation-new&email=' . urlencode(esc_attr($r->contact)) . '&name=' . urlencode(esc_attr($r->name)), 'vwsec' ) ) . '"><span class="dashicons dashicons-plus"></span></a> <a title="Accounts" href="' .  esc_url( wp_nonce_url( 'admin.php?page=vw-support-accounts&cid=' . esc_attr($r->id), 'vwsec' ) ) . '"><span class="dashicons dashicons-lock"></span> '. esc_html( $accountCount ) . '</a></td><td>' . esc_html( gmdate( 'Y M d, H:i:s T', $r->created ) ) . ( $created_by ? '<br><small>' . esc_html__( 'Created by', 'live-support-tickets' ) . ': ' . esc_html( $created_by ) . '</small>' : '' ) . ( $remote_created_plugin ? '<br><small>' . esc_html( $remote_created_plugin ) . '</small>' : '' ) . '</td><td><small>' . ($r->lform ? esc_html( gmdate( 'Y M d, H:i:s T', $r->lform ) ) : '-' ) . '</small> <a title="Form Invite" href="' .  esc_url( wp_nonce_url('admin.php?page=vw-support-form-invite&email=' . urlencode(esc_attr($r->contact)) . '&name=' . urlencode(esc_attr($r->name)), 'vwsec' ) ) . '"><span class="dashicons dashicons-feedback"></span></a> <a title="Invite" href="' .  esc_url( wp_nonce_url('admin.php?page=vw-support-invite&email=' . urlencode(esc_attr($r->contact)) . '&name=' . urlencode(esc_attr($r->name)), 'vwsec' ) ) . '"><span class="dashicons dashicons-email"></span></a> </td><td>' . wp_kses_post( $confirmedCode )
		. ( $is_suspended ? '<br><span style="color:#b32d2e;font-weight:bold;">Suspended</span>' : '' )
		. '<a title="Delete" href="' .  esc_url( wp_nonce_url('admin.php?page=vw-support-contacts&delete=' . intval($r->id), 'vwsec' ) ) . '"><span class="dashicons dashicons-trash"></span></a>'
		. ( $r->confirmed  ?  '' : '<a href="' .  esc_url( wp_nonce_url('admin.php?page=vw-support-contacts&notify=' . intval($r->id), 'vwsec' ) ) . '"><span class="dashicons dashicons-email-alt2"></span></a>')
		. ( $is_suspended
			? '<a title="Unsuspend" href="' . esc_url( wp_nonce_url('admin.php?page=vw-support-contacts&unsuspend=' . intval($r->id), 'vwsec' ) ) . '"><span class="dashicons dashicons-yes-alt"></span></a>'
			: '<a title="Suspend" href="' . esc_url( wp_nonce_url('admin.php?page=vw-support-contacts&suspend=' . intval($r->id), 'vwsec' ) ) . '"><span class="dashicons dashicons-no-alt"></span></a>'
		)
		. '</td><td><small>' . wp_kses_post( $fieldsCode ) . '</small></td></tr>';
}

echo '</tbody></table>';

if ( $show_bulk ) {
	echo '<div style="margin-top:8px">'
		. '<button type="submit" name="bulk_action" value="remind_selected" class="button button-primary" style="margin-right:8px"'
		. ' onclick="var n=document.querySelectorAll(\'input.vws-contact-cb:checked\').length;if(!n){alert(\'Select at least one contact.\');return false}return true">'
		. '<span class="dashicons dashicons-email-alt2" style="margin-top:3px"></span> '
		. esc_html__( 'Remind Selected', 'live-support-tickets' )
		. '</button>'
		. '<button type="submit" name="bulk_action" value="delete_selected" class="button button-secondary"'
		. ' onclick="var n=document.querySelectorAll(\'input.vws-contact-cb:checked\').length;if(!n){alert(\'Select at least one contact.\');return false}return true">'
		. '<span class="dashicons dashicons-trash" style="margin-top:3px"></span> '
		. esc_html__( 'Delete Selected', 'live-support-tickets' )
		. '</button>'
		. '</div>';
	echo '</form>';
}

if ($accountsEnabled) $mysqli->close();

//display pagination
		if($totalPage > 1){
			echo  '<div><span>Page '. esc_html( $page ).' of ' . esc_html( $totalPage ) . ' </span> | ';
			echo wp_kses_post( paginate_links( array(
			'base' =>  add_query_arg( ['cpage' => '%#%', 'orderby' => $orderby ], $contacts_list_url ),
			'format' => '',
			'prev_text' => __('&laquo;', 'live-support-tickets'),
			'next_text' => __('&raquo;', 'live-support-tickets'),
			'total' => $totalPage,
			'current' => $page
		)) ).'</div>';
		}


}



static function adminConversations()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

		$options = self::getOptions();

		//create a local contact for current user
		$current_user = wp_get_current_user();
		$uid = intval($current_user->ID);

				global $wpdb;
				$table_contacts = $wpdb->prefix . 'vws_contacts';

				$sqlS = $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE uid = %d LIMIT 1", $uid );
				$contact = $wpdb->get_row( $sqlS );

				if (!$contact)
				{
					$name = $current_user->display_name;
					$email = $current_user->user_email;
					$type = 'email';
					$pin = self::pinGenerate();

					$meta = [];
					$meta['created_ip'] = self::get_ip_address();
					$meta['created_by'] = 'admin';
					$meta['representative'] = 1;
					$meta['admin'] = 1;
					$metaS = maybe_serialize($meta);

					$sqlI = $wpdb->prepare(
						"INSERT INTO `$table_contacts` ( `uid`, `name`, `contact`, `type`, `pin`, `created`, `confirmed`, `meta` ) VALUES ( %d, %s, %s, %s, %s, %d, %d, %s )",
						$uid, $name, $email, $type, $pin, time(), time(), $metaS
					);
					$wpdb->query( $sqlI );
					$contact_id = $wpdb->insert_id;

					if (!$contact_id)  echo esc_html('SQL error: ' . $wpdb->last_error . ' / ' . $sqlI);
					else $contact = $wpdb->get_row( $sqlS );


					}

					//make representative if previously created (ie by frontend support page)
					$meta = self::dataUnserialize( $contact->meta);
					if ( !is_array($meta) ) $meta = [];

					if (! array_key_exists('representative', $meta) || !$meta['representative'] )
					{
					$meta['representative'] = 1;
					$meta['admin'] = 1;
					$metaS = maybe_serialize($meta);

					//update meta
					$sqlU = $wpdb->prepare("UPDATE `$table_contacts` SET meta=%s WHERE id=%d", $metaS, intval($contact->id));
					$wpdb->query($sqlU);
					}

		?>
	<div class="wrap">
	<h3><span class="dashicons dashicons-format-chat"></span>Support Conversations / VideoWhisper Live Support Tickets</h3>
	</div>
<?php

	echo do_shortcode( '[videowhisper_support params="contact: ' . intval( $contact->id) . ', rep: \'' . esc_attr( $contact->pin ) . '\', list: 1"]');
	?>
	<style>
		.icon.arrow, .icon.arrow::after
		{
			position: inherit !important;
			bottom: inherit !important;
			left: inherit !important;
		}

		/* Avoid WP admin dark-mode stripe conflicts for embedded React conversations table */
		#wpbody-content #videowhisperSupport #appContainer.vwsDark .ui.striped.table > tr:nth-child(2n+1),
		#wpbody-content #videowhisperSupport #appContainer.vwsDark .ui.striped.table tbody tr:nth-child(2n+1) {
			background-color: #2a2b2c !important;
		}

		#wpbody-content #videowhisperSupport #appContainer.vwsDark .ui.striped.table tbody tr:nth-child(2n) {
			background-color: #232425 !important;
		}

		#wpbody-content #videowhisperSupport #appContainer.vwsDark .ui.table td,
		#wpbody-content #videowhisperSupport #appContainer.vwsDark .ui.table th {
			color: #ddd !important;
		}
	</style>
	<?php
}

private static function adminTicketValueDisplay( $value )
{
	$decoded = self::dataUnserialize(  $value );
	if ( is_array( $decoded ) || is_object( $decoded ) ) {
		$json = wp_json_encode( $decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		return false !== $json ? $json : (string) $value;
	}

	return (string) $decoded;
}

static function adminTicketAdmin()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'live-support-tickets' ) );
	}

	global $wpdb;

	$table_contacts        = $wpdb->prefix . 'vws_contacts';
	$table_tickets         = $wpdb->prefix . 'vws_tickets';
	$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
	$table_messages        = $wpdb->prefix . 'vws_messages';
	$table_tagged          = $wpdb->prefix . 'vws_tagged';

	$filters = array(
		'all'             => __( 'All', 'live-support-tickets' ),
		'attachments'     => __( 'With attachment files', 'live-support-tickets' ),
		'no_participants' => __( 'No Participants', 'live-support-tickets' ),
		'no_contacts'     => __( 'No Contacts', 'live-support-tickets' ),
		'no_messages'     => __( 'No Messages', 'live-support-tickets' ),
		'confirmed_pending' => __( 'Pending with confirmed contacts', 'live-support-tickets' ),
	);

	$issue_input = isset( $_POST['issue'] ) ? $_POST['issue'] : ( $_GET['issue'] ?? 'all' );
	$issue = sanitize_key( wp_unslash( $issue_input ) );
	if ( ! isset( $filters[ $issue ] ) ) {
		$issue = 'all';
	}

	$page_input = isset( $_POST['paged'] ) ? $_POST['paged'] : ( $_GET['paged'] ?? 1 );
	$page     = max( 1, absint( $page_input ) );
	$per_page = 5;
	$notice   = '';
	$error    = '';
	$activation_notice = get_transient( 'vws_ticket_activation_notice_' . get_current_user_id() );
	if ( is_array( $activation_notice ) && count( $activation_notice ) === 2 ) {
		delete_transient( 'vws_ticket_activation_notice_' . get_current_user_id() );
		if ( 'error' === $activation_notice[0] ) $error = $activation_notice[1];
		else $notice = $activation_notice[1];
	}
	$attachment_actions = array( 'vws_ticket_migrate_attachments', 'vws_ticket_remove_attachments', 'vws_ticket_cleanup_attachments', 'vws_ticket_delete_selected', 'vws_ticket_activate_confirmed' );
	$requested_actions = array_filter( $attachment_actions, static function ( $action ) { return isset( $_POST[ $action ] ); } );
	if ( count( $requested_actions ) > 1 ) {
		wp_die( esc_html__( 'Choose one ticket administration action at a time.', 'live-support-tickets' ), '', array( 'response' => 400 ) );
	}
	if ( isset( $_POST['vws_ticket_cleanup_attachments'] ) ) {
		check_admin_referer( 'vws_ticket_admin_delete', 'vws_ticket_admin_nonce' );
		$selected = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['ticket_ids'] ?? array() ) ) ) ) );
		if ( ! $selected || count( $selected ) > 10 ) {
			$error = __( 'Select between one and ten tickets for public-copy cleanup.', 'live-support-tickets' );
		} else {
			$cleaned = 0;
			$review = 0;
			foreach ( $selected as $selected_id ) {
				$result = self::attachmentCleanupTicket( $selected_id );
				if ( is_wp_error( $result ) ) {
					$error = sprintf( /* translators: 1: ticket ID, 2: error message. */ __( 'Ticket #%1$d: %2$s', 'live-support-tickets' ), $selected_id, $result->get_error_message() );
					break;
				}
				$cleaned += $result['removed'];
				$review += $result['review'];
			}
			$notice = sprintf( /* translators: %d: file count. */ _n( '%d verified public copy removed.', '%d verified public copies removed.', $cleaned, 'live-support-tickets' ), $cleaned );
			if ( $review ) $error = __( 'Some public copies require manual review and were retained.', 'live-support-tickets' );
		}
	}
	if ( isset( $_POST['vws_ticket_remove_attachments'] ) ) {
		check_admin_referer( 'vws_ticket_admin_delete', 'vws_ticket_admin_nonce' );
		$selected = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['ticket_ids'] ?? array() ) ) ) ) );
		if ( ! $selected || count( $selected ) > 10 ) {
			$error = __( 'Select between one and ten tickets for attachment removal.', 'live-support-tickets' );
		} else {
			$deleted = 0;
			$retained = 0;
			foreach ( $selected as $selected_id ) {
				$result = self::attachmentRemoveTicket( $selected_id );
				if ( is_wp_error( $result ) ) {
					$error = sprintf( /* translators: 1: ticket ID, 2: error message. */ __( 'Ticket #%1$d: %2$s', 'live-support-tickets' ), $selected_id, $result->get_error_message() );
					break;
				}
				$deleted += $result['deleted'];
				$retained += $result['retained'];
			}
			$notice = sprintf( /* translators: %d: file count. */ _n( '%d private attachment file removed.', '%d private attachment files removed.', $deleted, 'live-support-tickets' ), $deleted );
			if ( $retained ) $error = __( 'Some files were retained because they are referenced elsewhere or could not be removed.', 'live-support-tickets' );
		}
	}
	if ( isset( $_POST['vws_ticket_migrate_attachments'] ) ) {
		check_admin_referer( 'vws_ticket_admin_delete', 'vws_ticket_admin_nonce' );
		$selected = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['ticket_ids'] ?? array() ) ) ) ) );
		if ( ! $selected || count( $selected ) > 10 ) {
			$error = __( 'Select between one and ten tickets for migration.', 'live-support-tickets' );
		} else {
			$migrated = 0;
			foreach ( $selected as $selected_id ) {
				$result = self::attachmentMigrateTicket( $selected_id );
				if ( is_wp_error( $result ) ) {
					$error = sprintf( /* translators: 1: ticket ID, 2: error message. */ __( 'Ticket #%1$d: %2$s', 'live-support-tickets' ), $selected_id, $result->get_error_message() );
					break;
				}
				$migrated += $result;
			}
			$notice = sprintf( /* translators: %d: attachment count. */ _n( '%d attachment migrated with a private backup.', '%d attachments migrated with private backups.', $migrated, 'live-support-tickets' ), $migrated );
		}
	}

	if ( isset( $_POST['vws_ticket_delete_selected'] ) ) {
		check_admin_referer( 'vws_ticket_admin_delete', 'vws_ticket_admin_nonce' );

		$ticket_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', (array) ( $_POST['ticket_ids'] ?? array() ) )
				)
			)
		);

		if ( empty( $ticket_ids ) ) {
			$error = __( 'Select at least one ticket to delete.', 'live-support-tickets' );
		} else {
			$id_list = implode( ',', $ticket_ids );
			$found   = intval( $wpdb->get_var( "SELECT COUNT(*) FROM `$table_tickets` WHERE id IN ($id_list)" ) );

			$wpdb->query( 'START TRANSACTION' );
			$queries = array(
				"DELETE tg FROM `$table_tagged` tg
					INNER JOIN `$table_messages` m ON tg.class = 'message' AND tg.item = m.id
					WHERE m.tid IN ($id_list)",
				"DELETE FROM `$table_tagged` WHERE class = 'conversation' AND item IN ($id_list)",
				"DELETE FROM `$table_messages` WHERE tid IN ($id_list)",
				"DELETE FROM `$table_ticket_contacts` WHERE tid IN ($id_list)",
				"DELETE FROM `$table_tickets` WHERE id IN ($id_list)",
			);

			$delete_ok = true;
			foreach ( $queries as $query ) {
				if ( false === $wpdb->query( $query ) ) {
					$delete_ok = false;
					break;
				}
			}

			if ( $delete_ok ) {
				$wpdb->query( 'COMMIT' );
				self::updateCounters();
				$notice = sprintf(
					/* translators: %d: number of deleted tickets */
					_n( '%d ticket and its dependent data were deleted.', '%d tickets and their dependent data were deleted.', $found, 'live-support-tickets' ),
					$found
				);
			} else {
				$db_error = $wpdb->last_error;
				$wpdb->query( 'ROLLBACK' );
				$error = sprintf(
					/* translators: %s: database error */
					__( 'Ticket deletion failed: %s', 'live-support-tickets' ),
					$db_error
				);
			}
		}
	}

	$where = '';
	switch ( $issue ) {
		case 'confirmed_pending':
			$where = 'WHERE ' . \VWS_Conversation_Status::pending_where();
			break;
		case 'attachments':
			$attachment_options = self::getOptions();
			$attachment_inventory = self::attachmentCombinedInventory( $attachment_options['uploadsPath'] ?? '' );
			$attachment_ticket_ids = array_keys( $attachment_inventory['tickets'] );
			if ( ! $attachment_inventory['complete'] || count( $attachment_ticket_ids ) > 5000 ) {
				$error = __( 'The attachment scan was incomplete or exceeded 5,000 tickets. The attachment filter cannot show reliable results.', 'live-support-tickets' );
				$where = 'WHERE 1=0';
			} else {
				$where = $attachment_ticket_ids ? 'WHERE t.id IN (' . implode( ',', array_map( 'absint', $attachment_ticket_ids ) ) . ')' : 'WHERE 1=0';
			}
			break;
		case 'no_participants':
			$where = "WHERE NOT EXISTS (
				SELECT 1 FROM `$table_ticket_contacts` tc WHERE tc.tid = t.id
			)";
			break;

		case 'no_contacts':
			$where = "WHERE NOT EXISTS (
				SELECT 1
				FROM `$table_ticket_contacts` tc
				INNER JOIN `$table_contacts` c ON c.id = tc.cid
				WHERE tc.tid = t.id
			)";
			break;

		case 'no_messages':
			$where = "WHERE NOT EXISTS (
				SELECT 1 FROM `$table_messages` m WHERE m.tid = t.id
			)";
			break;
	}

	$total       = intval( $wpdb->get_var( "SELECT COUNT(*) FROM `$table_tickets` t $where" ) );
	$total_pages = max( 1, (int) ceil( $total / $per_page ) );
	if ( $page > $total_pages ) {
		$page = $total_pages;
	}
	$offset = ( $page - 1 ) * $per_page;
	$tickets = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT t.* FROM `$table_tickets` t $where ORDER BY t.id DESC LIMIT %d OFFSET %d",
			$per_page,
			$offset
		)
	);
	// paginate_links() escapes each final href. Escaping the base here turns ampersands into URL fragments.
	$pagination_base = str_replace(
		'999999999',
		'%#%',
		add_query_arg(
			array(
				'page'  => 'vw-support-ticket-admin',
				'issue' => $issue,
				'paged' => 999999999,
			),
			admin_url( 'admin.php' )
		)
	);

	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Ticket Admin', 'live-support-tickets' ); ?></h1>
		<p><?php esc_html_e( 'Raw ticket diagnostics. Deleting a ticket also deletes its messages, participant links, and conversation/message tag assignments.', 'live-support-tickets' ); ?></p>

		<p><a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=vw-support-ticket-admin&issue=confirmed_pending' ) ); ?>"><?php esc_html_e( 'Find pending conversations with confirmed contacts', 'live-support-tickets' ); ?></a></p>
		<?php if ( 'confirmed_pending' === $issue ) : ?>
			<p><?php esc_html_e( 'Select conversations to activate. Pending becomes New; Pending Answered becomes Answered. Only a confirmed nonrepresentative participant qualifies. Messages, access codes and notification history are preserved.', 'live-support-tickets' ); ?></p>
		<?php endif; ?>
		<?php if ( $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>
		<?php if ( $error ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $error ); ?></p></div>
		<?php endif; ?>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="vw-support-ticket-admin">
			<label for="vws-ticket-issue"><strong><?php esc_html_e( 'Issue filter', 'live-support-tickets' ); ?></strong></label>
			<select name="issue" id="vws-ticket-issue">
				<?php foreach ( $filters as $filter_key => $filter_label ) : ?>
					<option value="<?php echo esc_attr( $filter_key ); ?>" <?php selected( $issue, $filter_key ); ?>>
						<?php echo esc_html( $filter_label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'live-support-tickets' ), 'secondary', '', false ); ?>
			<span style="margin-left:8px;">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: ticket count */
						__( '%s matching tickets', 'live-support-tickets' ),
						number_format_i18n( $total )
					)
				);
				?>
			</span>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=vw-support-ticket-admin' ) ); ?>">
			<?php wp_nonce_field( 'vws_ticket_admin_delete', 'vws_ticket_admin_nonce' ); ?>
			<?php wp_nonce_field( 'vws_ticket_activate_confirmed', 'vws_ticket_activate_nonce' ); ?>
			<input type="hidden" name="issue" value="<?php echo esc_attr( $issue ); ?>">
			<input type="hidden" name="paged" value="<?php echo esc_attr( $page ); ?>">

			<p>
				<?php if ( 'confirmed_pending' === $issue ) : ?>
				<button type="submit" name="action" value="vws_ticket_activate_confirmed" formaction="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Activate selected confirmed conversations', 'live-support-tickets' ); ?></button>
				<?php endif; ?>
				<button type="submit" name="vws_ticket_migrate_attachments" value="1" class="button button-secondary"
					onclick="return confirm('<?php echo esc_js( __( 'Move supported attachments from the selected tickets into private storage? Existing direct file links will stop working.', 'live-support-tickets' ) ); ?>');">
					<?php esc_html_e( 'Migrate Selected Attachments', 'live-support-tickets' ); ?>
				</button>
				<button type="submit" name="vws_ticket_remove_attachments" value="1" class="button button-secondary"
					onclick="return confirm('<?php echo esc_js( __( 'Remove private attachments from the selected tickets? Legacy files must first be migrated. Private migration backups are retained.', 'live-support-tickets' ) ); ?>');">
					<?php esc_html_e( 'Remove Selected Attachments', 'live-support-tickets' ); ?>
				</button>
				<button type="submit" name="vws_ticket_cleanup_attachments" value="1" class="button button-secondary"
					onclick="return confirm('<?php echo esc_js( __( 'Remove verified public copies left by migration? Private backups will be retained.', 'live-support-tickets' ) ); ?>');">
					<?php esc_html_e( 'Clean Up Migrated Public Copies', 'live-support-tickets' ); ?>
				</button>
				<button type="submit" name="vws_ticket_delete_selected" value="1" class="button button-secondary"
					onclick="var n=document.querySelectorAll('.vws-ticket-select:checked').length;if(!n){alert('<?php echo esc_js( __( 'Select at least one ticket.', 'live-support-tickets' ) ); ?>');return false;}return confirm('<?php echo esc_js( __( 'Permanently delete the selected tickets and their dependent data?', 'live-support-tickets' ) ); ?>');">
					<?php esc_html_e( 'Delete Selected', 'live-support-tickets' ); ?>
				</button>
			</p>

			<table class="widefat fixed striped" style="table-layout:fixed;">
				<thead>
					<tr>
						<td class="check-column">
							<input type="checkbox" aria-label="<?php esc_attr_e( 'Select all tickets on this page', 'live-support-tickets' ); ?>"
								onchange="document.querySelectorAll('.vws-ticket-select').forEach(function(item){item.checked=this.checked;},this);">
						</td>
						<th style="width:55px;"><?php esc_html_e( 'ID', 'live-support-tickets' ); ?></th>
						<th style="width:120px;"><?php esc_html_e( 'Department', 'live-support-tickets' ); ?></th>
						<th style="width:145px;"><?php esc_html_e( 'Created', 'live-support-tickets' ); ?></th>
						<th style="width:145px;"><?php esc_html_e( 'Updated', 'live-support-tickets' ); ?></th>
						<th><?php esc_html_e( 'Meta', 'live-support-tickets' ); ?></th>
						<th><?php esc_html_e( 'Participants', 'live-support-tickets' ); ?></th>
						<th><?php esc_html_e( 'Messages', 'live-support-tickets' ); ?></th>
						<th><?php esc_html_e( 'Attachment files', 'live-support-tickets' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $tickets ) ) : ?>
					<tr><td colspan="9"><?php esc_html_e( 'No matching tickets found.', 'live-support-tickets' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $tickets as $ticket ) : ?>
						<?php
						$participants = $wpdb->get_results(
							$wpdb->prepare(
								'SELECT tc.*, c.name, c.contact, c.type AS contact_type, c.confirmed AS contact_confirmed
								FROM %i tc
								LEFT JOIN %i c ON c.id = tc.cid
								WHERE tc.tid = %d
								ORDER BY tc.rep DESC, tc.id ASC',
								$table_ticket_contacts,
								$table_contacts,
								$ticket->id
							)
						);
						$messages = $wpdb->get_results(
							$wpdb->prepare(
								"SELECT m.*, c.name, c.contact
								FROM `$table_messages` m
								LEFT JOIN `$table_contacts` c ON c.id = m.cid
								WHERE m.tid = %d
								ORDER BY m.created ASC, m.id ASC",
								$ticket->id
							)
						);
						$ticket_attachment_options = self::getOptions();
						$ticket_attachment_inventory = self::attachmentCombinedInventory( $ticket_attachment_options['uploadsPath'] ?? '', (int) $ticket->id );
						?>
						<tr>
							<th class="check-column">
								<input class="vws-ticket-select" type="checkbox" name="ticket_ids[]" value="<?php echo esc_attr( $ticket->id ); ?>">
							</th>
							<td><strong>#<?php echo esc_html( $ticket->id ); ?></strong><br><small><?php echo esc_html( self::statusLabel( $ticket->status ) ); ?></small></td>
							<td>
								<?php echo esc_html( self::departmentName( intval( $ticket->department ) ) ); ?>
								<br><small>#<?php echo esc_html( $ticket->department ); ?></small>
							</td>
							<td><?php echo $ticket->created ? esc_html( wp_date( 'Y-m-d H:i:s', intval( $ticket->created ) ) ) : '&mdash;'; ?></td>
							<td><?php echo $ticket->updated ? esc_html( wp_date( 'Y-m-d H:i:s', intval( $ticket->updated ) ) ) : '&mdash;'; ?></td>
							<td>
								<details>
									<summary><?php esc_html_e( 'View meta', 'live-support-tickets' ); ?></summary>
									<pre style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:360px;overflow:auto;"><?php echo esc_html( self::adminTicketValueDisplay( $ticket->meta ) ); ?></pre>
								</details>
							</td>
							<td>
								<?php if ( empty( $participants ) ) : ?>
									<strong style="color:#b32d2e;"><?php esc_html_e( 'No participants', 'live-support-tickets' ); ?></strong>
								<?php else : ?>
									<ul style="margin:0;">
										<?php foreach ( $participants as $participant ) : ?>
											<li>
												<strong>#<?php echo esc_html( $participant->cid ); ?></strong>
												<?php if ( null === $participant->name ) : ?>
													<span style="color:#b32d2e;"><?php esc_html_e( 'Missing contact', 'live-support-tickets' ); ?></span>
												<?php else : ?>
													<?php echo esc_html( $participant->name ); ?><br>
													<small><?php echo esc_html( $participant->contact ); ?></small>
													<br><small><?php echo (int) $participant->contact_confirmed > 0 ? esc_html__( 'Confirmed', 'live-support-tickets' ) : esc_html__( 'Unconfirmed', 'live-support-tickets' ); ?></small>
												<?php endif; ?>
												<br><small><?php echo $participant->rep ? esc_html__( 'Representative', 'live-support-tickets' ) : esc_html__( 'Participant', 'live-support-tickets' ); ?>; link #<?php echo esc_html( $participant->id ); ?></small>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( empty( $messages ) ) : ?>
									<strong style="color:#b32d2e;"><?php esc_html_e( 'No messages', 'live-support-tickets' ); ?></strong>
								<?php else : ?>
									<details>
										<summary>
											<?php
											echo esc_html(
												sprintf(
													/* translators: %s: message count */
													_n( '%s message', '%s messages', count( $messages ), 'live-support-tickets' ),
													number_format_i18n( count( $messages ) )
												)
											);
											?>
										</summary>
										<?php foreach ( $messages as $message ) : ?>
											<div style="border-top:1px solid #dcdcde;padding-top:6px;margin-top:6px;">
												<strong>#<?php echo esc_html( $message->id ); ?></strong>
												<?php echo esc_html( $message->name ?: sprintf( /* translators: %d: message. */ __( 'Missing contact #%d', 'live-support-tickets' ), $message->cid ) ); ?>
												<br><small><?php echo esc_html( wp_date( 'Y-m-d H:i:s', intval( $message->created ) ) ); ?>; status <?php echo esc_html( $message->status ); ?></small>
												<pre style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:360px;overflow:auto;"><?php echo esc_html( $message->content ); ?></pre>
												<?php if ( '' !== (string) $message->meta ) : ?>
													<details>
														<summary><?php esc_html_e( 'Message meta', 'live-support-tickets' ); ?></summary>
														<pre style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:240px;overflow:auto;"><?php echo esc_html( self::adminTicketValueDisplay( $message->meta ) ); ?></pre>
													</details>
												<?php endif; ?>
											</div>
										<?php endforeach; ?>
									</details>
								<?php endif; ?>
							</td>
							<td>
								<?php
								/* translators: 1: number of files, 2: total file size. */
								printf( esc_html( _n( '%1$s file, %2$s total.', '%1$s files, %2$s total.', $ticket_attachment_inventory['files'], 'live-support-tickets' ) ), esc_html( number_format_i18n( $ticket_attachment_inventory['files'] ) ), esc_html( size_format( $ticket_attachment_inventory['bytes'], 2 ) ) );
								if ( ! $ticket_attachment_inventory['complete'] ) {
									echo '<br><strong>' . esc_html__( 'Count incomplete.', 'live-support-tickets' ) . '</strong>';
								}
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
		</form>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav">
				<div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => $pagination_base,
								'format'    => '',
								'current'   => $page,
								'total'     => $total_pages,
								'prev_text' => __( '&laquo;', 'live-support-tickets' ),
								'next_text' => __( '&raquo;', 'live-support-tickets' ),
							)
						)
					);
					?>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

private static function adminOrphanedDataCounters()
{
	global $wpdb;

	$table_contacts        = $wpdb->prefix . 'vws_contacts';
	$table_tickets         = $wpdb->prefix . 'vws_tickets';
	$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
	$table_messages        = $wpdb->prefix . 'vws_messages';
	$table_properties      = $wpdb->prefix . 'vws_properties';
	$table_cans            = $wpdb->prefix . 'vws_cans';
	$table_tags            = $wpdb->prefix . 'vws_tags';
	$table_tagged          = $wpdb->prefix . 'vws_tagged';

	$checks = array(
		array(
			'label'       => __( 'Conversations without participant links', 'live-support-tickets' ),
			'description' => __( 'Tickets with no rows in the ticket-contact relation table. These cannot appear in the representative conversation list.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_tickets` t
				WHERE NOT EXISTS (
					SELECT 1 FROM `$table_ticket_contacts` tc WHERE tc.tid = t.id
				)",
		),
		array(
			'label'       => __( 'Conversations without valid contacts', 'live-support-tickets' ),
			'description' => __( 'Tickets with no participant link to an existing contact. This includes conversations without participant links.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_tickets` t
				WHERE NOT EXISTS (
					SELECT 1
					FROM `$table_ticket_contacts` tc
					INNER JOIN `$table_contacts` c ON c.id = tc.cid
					WHERE tc.tid = t.id
				)",
		),
		array(
			'label'       => __( 'Messages without conversations', 'live-support-tickets' ),
			'description' => __( 'Messages whose referenced ticket no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_messages` m
				WHERE NOT EXISTS (
					SELECT 1 FROM `$table_tickets` t WHERE t.id = m.tid
				)",
		),
		array(
			'label'       => __( 'Messages without contacts', 'live-support-tickets' ),
			'description' => __( 'Messages whose author contact no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_messages` m
				WHERE NOT EXISTS (
					SELECT 1 FROM `$table_contacts` c WHERE c.id = m.cid
				)",
		),
		array(
			'label'       => __( 'Messages from unlinked contacts', 'live-support-tickets' ),
			'description' => __( 'Messages whose author is not currently linked as a participant in that conversation.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_messages` m
				WHERE NOT EXISTS (
					SELECT 1 FROM `$table_ticket_contacts` tc
					WHERE tc.tid = m.tid AND tc.cid = m.cid
				)",
		),
		array(
			'label'       => __( 'Participant links without conversations', 'live-support-tickets' ),
			'description' => __( 'Ticket-contact relation rows whose referenced ticket no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_ticket_contacts` tc
				WHERE NOT EXISTS (
					SELECT 1 FROM `$table_tickets` t WHERE t.id = tc.tid
				)",
		),
		array(
			'label'       => __( 'Participant links without contacts', 'live-support-tickets' ),
			'description' => __( 'Ticket-contact relation rows whose referenced contact no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_ticket_contacts` tc
				WHERE NOT EXISTS (
					SELECT 1 FROM `$table_contacts` c WHERE c.id = tc.cid
				)",
		),
		array(
			'label'       => __( 'Canned responses without contacts', 'live-support-tickets' ),
			'description' => __( 'Private canned responses whose owner contact no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_cans` cr
				WHERE cr.cid > 0
				AND NOT EXISTS (
					SELECT 1 FROM `$table_contacts` c WHERE c.id = cr.cid
				)",
		),
		array(
			'label'       => __( 'Properties without contacts', 'live-support-tickets' ),
			'description' => __( 'Contact-owned property rows whose referenced contact no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_properties` p
				WHERE p.cid > 0
				AND NOT EXISTS (
					SELECT 1 FROM `$table_contacts` c WHERE c.id = p.cid
				)",
		),
		array(
			'label'       => __( 'Tag assignments without tags', 'live-support-tickets' ),
			'description' => __( 'Tag assignment rows whose tag definition no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_tagged` tg
				WHERE NOT EXISTS (
					SELECT 1 FROM `$table_tags` t WHERE t.id = tg.tag
				)",
		),
		array(
			'label'       => __( 'Conversation tags without conversations', 'live-support-tickets' ),
			'description' => __( 'Conversation tag assignments whose referenced ticket no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_tagged` tg
				WHERE tg.class = 'conversation'
				AND NOT EXISTS (
					SELECT 1 FROM `$table_tickets` t WHERE t.id = tg.item
				)",
		),
		array(
			'label'       => __( 'Contact tags without contacts', 'live-support-tickets' ),
			'description' => __( 'Contact tag assignments whose referenced contact no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_tagged` tg
				WHERE tg.class = 'contact'
				AND NOT EXISTS (
					SELECT 1 FROM `$table_contacts` c WHERE c.id = tg.item
				)",
		),
		array(
			'label'       => __( 'Message tags without messages', 'live-support-tickets' ),
			'description' => __( 'Message tag assignments whose referenced message no longer exists.', 'live-support-tickets' ),
			'sql'         => "SELECT COUNT(*) FROM `$table_tagged` tg
				WHERE tg.class = 'message'
				AND NOT EXISTS (
					SELECT 1 FROM `$table_messages` m WHERE m.id = tg.item
				)",
		),
	);

	foreach ( $checks as &$check ) {
		$check['count'] = intval( $wpdb->get_var( $check['sql'] ) );
		$check['error'] = (string) $wpdb->last_error;
	}
	unset( $check );

	return $checks;
}

// ! Feature Pages and Menus

static function setupPagesList( $options = null )
{

	if ( ! $options )
	{
		$options = self::getOptions();
	}

	$pages = array(
		'videowhisper_support'            => __( 'Support', 'live-support-tickets' ),
		'videowhisper_support_conversations'            => __( 'My Conversations', 'live-support-tickets' ),
		'videowhisper_support_downloads'            => __( 'Downloads', 'live-support-tickets' ),
		'videowhisper_support_terms'            => __( 'Support Terms', 'live-support-tickets' ),
		'videowhisper_support_terms_of_use'            => __( 'Terms of Use', 'live-support-tickets' ),
		'videowhisper_support_privacy_policy'            => __( 'Privacy Policy', 'live-support-tickets' ),
		'videowhisper_support_dash'            => __( 'DASH Player', 'live-support-tickets' ),
		'videowhisper_support_restream'            => __( 'Restream Player', 'live-support-tickets' ),
	);

	if ($options['micropayments']) $pages['videowhisper_support_micropayments'] =  __( 'My Fees', 'live-support-tickets' );
	if ($options['accounts_db'] ?? false) $pages['videowhisper_support_accounts'] =  __( 'My Accounts', 'live-support-tickets' );

	if ($options['contactLogin']) $pages['videowhisper_support_login'] =  __( 'Contact Login', 'live-support-tickets' );

	// shortcode pages
	return $pages;
}

static function termsTemplates()
{
	return array(
		'terms_of_use' => "Terms of Use\n\nBy using this website, support platform, and downloadable resources, you agree to these terms. If you do not agree, do not use the services.\n\nYou are responsible for all activity performed with your account, contact credentials, and downloaded files. Keep access credentials private and notify support immediately if you suspect unauthorized use.\n\nDownloads and technical resources are provided for lawful use only. You must not use them for abuse, spam, malware distribution, unauthorized access, copyright infringement, harassment, or any other unlawful purpose.\n\nSoftware and files are delivered as-is and may require configuration, compatible infrastructure, and third-party services. You are responsible for testing in a safe environment before production use.\n\nService availability, pricing, and features may change at any time. We may suspend access when required for security, abuse prevention, legal compliance, or maintenance.\n\nTo the maximum extent permitted by law, liability is limited and excludes indirect losses, data loss, business interruption, and damages caused by third-party services or misconfiguration.",
		'privacy_policy' => "Privacy Policy\n\nWe collect and process information needed to deliver support and account services, such as name, email, submitted messages, optional contact fields, and service usage metadata.\n\nWe use this information to authenticate contacts, provide support, manage conversations, deliver requested downloads, prevent abuse, and maintain operational/security logs.\n\nWhen enabled by site configuration, selected data may be sent to operational providers used by this service, such as email delivery, analytics, translation, account provisioning, or streaming infrastructure.\n\nSupport conversations and attachments may contain personal data. Please avoid submitting sensitive information unless required for your request.\n\nReasonable technical and organizational safeguards are used to protect data, but no storage or transmission method can be guaranteed fully secure.\n\nYou may request access, correction, or deletion of your data as applicable under local law. Retention periods may apply for security, legal, and operational records.",
		'support_terms' => "Support Terms\n\nSupport is provided on a best-effort basis. Response time and resolution depend on issue complexity, provided details, plan level, and operating hours.\n\nYou are responsible for maintaining backups, validating recommendations, and testing any code, plugin, theme, or configuration changes in staging before production rollout.\n\nDownloads may be restricted by plan-level access rules or contact authentication. Access can be changed or revoked for security, abuse prevention, unpaid services, or policy violations.\n\nSupport guidance and downloadable resources are provided without warranty of fitness for a specific purpose. Compatibility with third-party plugins, themes, hosting environments, or external services is not guaranteed.\n\nBy using support channels, API access, and download resources, you acknowledge these limits and agree to use the materials at your own risk.",
	);
}

static function termsTemplatePages()
{
	return array(
		'terms_of_use' => array(
			'label'      => __( 'Terms of Use Template', 'live-support-tickets' ),
			'option_key' => 'p_videowhisper_support_terms_of_use',
		),
		'privacy_policy' => array(
			'label'      => __( 'Privacy Policy Template', 'live-support-tickets' ),
			'option_key' => 'p_videowhisper_support_privacy_policy',
		),
		'support_terms' => array(
			'label'      => __( 'Support Terms Template', 'live-support-tickets' ),
			'option_key' => 'p_videowhisper_support_terms',
		),
	);
}


static function setupPagesContent( $options = null )
{
	if ( ! $options )
	{
		$options = self::getOptions();
	}

	return array(
		'videowhisper_support' => '<h2>Support</h2>\n\t\t<p>[videowhisper_support]</p>',
		'videowhisper_support_conversations' => '<h2>My Conversations</h2>\n\t\t<p>[videowhisper_support_conversations]</p>',
		'videowhisper_support_downloads' => "<h2>Downloads</h2>\n\t\t<p>[videowhisper_support_downloads]</p>",
		'videowhisper_support_terms' => '<h2>Support Terms</h2>\n\t\t<p>' . nl2br( esc_html( self::termsTemplates()['support_terms'] ) ) . '</p>',
		'videowhisper_support_terms_of_use' => '<h2>Terms of Use</h2>\n\t\t<p>' . nl2br( esc_html( self::termsTemplates()['terms_of_use'] ) ) . '</p>',
		'videowhisper_support_privacy_policy' => '<h2>Privacy Policy</h2>\n\t\t<p>' . nl2br( esc_html( self::termsTemplates()['privacy_policy'] ) ) . '</p>',
	);
}


static function setupPages()
{
	//ini_set( 'display_errors', 1 );

	$options = self::getOptions();
	if ( $options['disableSetupPages'] )
	{
		return;
	}

	$pages = self::setupPagesList();

	$noMenu = array( 'videowhisper_support_terms' => 1, 'videowhisper_support_terms_of_use' => 1, 'videowhisper_support_privacy_policy' => 1, 'videowhisper_support_dash' => 1, 'videowhisper_support_restream' => 1 ) ;
	$parents = array(
		'videowhisper_support'     => array( 'Client', 'Client Dashboard', 'Member' ),
		'videowhisper_support_conversations'    => array( 'Support', 'Client', 'Client Dashboard', 'Member'),
		'videowhisper_support_downloads'    => array( 'Support', 'Client', 'Client Dashboard', 'Member'),
		'videowhisper_support_terms'    => array( 'Support', 'Client', 'Client Dashboard', 'Member'),
		'videowhisper_support_terms_of_use'    => array( 'Support', 'Client', 'Client Dashboard', 'Member'),
		'videowhisper_support_privacy_policy'    => array( 'Support', 'Client', 'Client Dashboard', 'Member'),
		'videowhisper_support_micropayments' => array( 'Creator', 'Performer', 'Performer Dashboard', 'Support'),
		'videowhisper_support_accounts' => array( 'Client', 'Support'),
	);


	// custom content (not shortcode)
	$content = self::setupPagesContent();

	$duplicate = array();

	// create a menu and add pages
	$menu_name   = 'VideoWhisper';
	$menu_exists = wp_get_nav_menu_object( $menu_name );

	if ( ! $menu_exists )
	{
		$menu_id = wp_create_nav_menu( $menu_name );
	} else
	{
		$menu_id = $menu_exists->term_id;
	}
	$menuItems = array();

	// create pages if not created or existant
	foreach ( $pages as $key => $value )
	{
		$pid  = $options[ 'p_' . $key ] ?? 0;
		$page = get_post( $pid );
		if ( ! $page )
		{
			$pid = 0;
		}

		if ( ! $pid )
		{
			global $user_ID;
			$page                   = array();
			$page['post_type']      = 'page';
			$page['post_parent']    = 0;
			$page['post_status']    = 'publish';
			$page['post_title']     = $value;
			$page['comment_status'] = 'closed';

			if ( array_key_exists( $key, $content ) )
			{
				$page['post_content'] = $content[ $key ]; // custom content
			} else
			{
				$page['post_content'] = '[' . $key . ']';
			}

			$pid = wp_insert_post( $page );

			$options[ 'p_' . $key ] = $pid;
			$link                   = get_permalink( $pid );

			// get updated menu
			if ( $menu_id )
			{
				$menuItems = wp_get_nav_menu_items( $menu_id, array( 'output' => ARRAY_A ) );
			}

			// find if menu exists, to update
			$foundID = 0;
			foreach ( $menuItems as $menuitem )
			{
				if ( $menuitem->title == $value )
				{
					$foundID = $menuitem->ID;
					break;
				}
			}

			if ( ! in_array( $key, $noMenu ) )
			{
				if ( $menu_id )
				{
					// select menu parent
					$parentID = 0;
					if ( array_key_exists( $key, $parents ) )
					{
						foreach ( $parents[ $key ] as $parent )
						{
							foreach ( $menuItems as $menuitem )
							{
								if ( $menuitem->title == $parent )
								{
									$parentID = $menuitem->ID;
									break 2;
								}
							}
						}
					}

					// update menu for page
					$updateID = wp_update_nav_menu_item(
						$menu_id,
						$foundID,
						array(
							'menu-item-title'     => $value,
							'menu-item-url'       => $link,
							'menu-item-status'    => 'publish',
							'menu-item-object-id' => $pid,
							'menu-item-object'    => 'page',
							'menu-item-type'      => 'post_type',
							'menu-item-parent-id' => $parentID,
						)
					);

					// duplicate menu, only first time for main menu
					if ( ! $foundID )
					{
						if ( ! $parentID )
						{
							if ( intval( $updateID ) )
							{
								if ( in_array( $key, $duplicate ) )
								{
									wp_update_nav_menu_item(
										$menu_id,
										0,
										array(
											'menu-item-title'  => $value,
											'menu-item-url'    => $link,
											'menu-item-status' => 'publish',
											'menu-item-object-id' => $pid,
											'menu-item-object' => 'page',
											'menu-item-type'   => 'post_type',
											'menu-item-parent-id' => $updateID,
										)
									);
								}
							}
						}
					}
				}
			}
		}
	}

	update_option( 'VWsupportOptions', $options );
}


static function adminDocumentation()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	?>
	<div class="wrap">
	<h3><span class="dashicons dashicons-editor-help"></span> Documentation / VideoWhisper Live Support Tickets</h3>
	</div>

	<h3>Shortcodes</h3>

	<h4>[videowhisper_support params="" inline=""]</h4>
	Displays contact form. Pass parameters like params="creator: id_number, content: id_number" to target specific user id or content id (post id). Providing only content id targets site support (Report Content) and providing creator opens conversations for that user (Contact User, Contact Content Owner). Departments can include custom fields/questions that can be filled on each new conversation. Departments available for each scenario can be configured from <a href="admin.php?page=vw-support&tab=departments">settings</a>.
	<br>Forms can be setup with params="form: 'Form Name'". Forms and form fields can be configured from <a href="admin.php?page=vw-support&tab=forms">settings</a>. A form will associate the field values to the contact and will enable contact to edit form later.
	<br>Set inline="1" to load contact form with a toggle button on same page (without navigating to a different support page)

	<h4>[videowhisper_support_conversations]</h4> 
	Displays conversations for logged in user.

	<h4>[videowhisper_support_buttons]</h4>
	Displays floating support buttons. 

	<h4>[videowhisper_support_micropayments]</h4>
	Use shortcode to display a form that allows selected user types to set custom prices for conversations and messages, that apply for creator conversations.

	<h3>Full Page Template</h3>
	If enabled, a full page template is available with vwtemplate=support parameter, which will load the template-support.php template from plugin folder. By default this is disabled from Integration tab in plugin settings.
	
	<h3>Google Analytics</h3>
	The application will trigger gtag events (if enabled on site, in example with Google SiteKit). 
	<br>'event_category': 'VideoWhisper Support'
	<br>'event_label': 'New Contact', 'Contact Confirmed', 'New Conversation', 'New Message'
	<?php

}

	// ! Options
	static function adminOptionsDefault()
	{
		$upload_dir = wp_upload_dir();
		$root_url    = plugins_url();
		$root_ajax   = admin_url( 'admin-ajax.php?action=vmls&task=' );

		return array(

			'frontendURLs' => 0,
			'howdyMenuLabel' => 'Support',

			'contactLogin' => 1,

			'gtagDisabled' => 0,
			'gtagContactView' => '',
			'gtagContactNew' => '',
			'gtagContactConfirm' => '',
			'gtagMessage' => '',
			'gtagConversation' => '',
			'gtagConversationView' => '',
			'visitorTrackingEnabled' => 0,
			'visitorTrackingWindow' => 72,

			'recaptchaEnabled' => 0,
			'recaptchaSite' => '',
			'recaptchaSecret' => '',

			// Performance / cache TTLs (0 = disabled)
			'cacheGuestTTL'        => 1440,  // minutes
			'cacheTranslationsTTL' => 24,  // hours
			'cacheLangTTL'         => 7,   // days
			'cacheGeoTTL'          => 7,   // days

			'accountsRTMP' =>'', //
			'accountsHLS' => '',
			'accountsDASH' => '',
			'accountsWebRTC' => '',

			'demoMode' => 1, // by default demo mode enabled

			'registerConversation' => 0,

			'emailsUnsupported' => 'outlook.com, hotmail.com, live.com, msn.com, mailinator.com, 10minutemail.com, 33mail.com, yopmail.com, sharklasers.com, guerillamail.com, getnada.com, temp-mail.org, tempmailaddress.com, maildrop.cc, mailinator2.com, mailinator.net, mailinator.org, mailinator.us, mailinator.co.uk, mailinator.co, mailinator.info, mailinator.biz',
			'emailMaxDots' => 5,
			'contactNameRestrictedWords' => 'admin, webmaster, videowhisper',

			'fullpageTemplate' =>0,

			'customCSS' => '
			.dropdown.ui{
				overflow: visible;
			}',
			'multilanguage' => 1,
			'deepLkey' => '',
			'translations' => 'all',
			'languageDefault' => 'en-us',

			'logPath' => WP_CONTENT_DIR . '/vwSupportDebug_' . self::pinGenerate(), //randomize path
		
			'logLevel'	=> 1, //0: none, 1: error, 2: warning, 3: notice, 4: info, 5: debug
			'logDays'	=> 7, //days to keep log files

			'autosaveInterval' => 10,    // seconds between draft autosaves
			'attachmentTypes' => 'jpg,jpeg,png,gif,txt,doc,docx,pdf,mp4,mp3,ogg,opus,flv,avi,mpg,mpeg,webm,ppt,pptx,pps,ppsx,odt,odf,rtf,xls,xlsx',
			'attachmentMaxBytes' => 0, // Zero uses the PHP/WordPress upload limit.
			'autosaveDrafts'   => 3,     // number of draft snapshots to keep per contact/ticket
			'autosaveCleanup'  => 90,    // days before old drafts are purged
			'perPage'          => 10,    // conversations per page in list view
			'defaultMode'      => 'auto', // light | dark | auto
			'wikiSlug'         => 'wiki',
			'wikiToken'        => '',

			'accountsAPI' => '', //use accounts API for user management
			'accountsAPIkey' => '', //apikey for accounts API

			'apiSSL'	=> 1, //enforce SSL for API calls
			'accountPropertyFields' => \VWS_Property_Editor::defaults()['account'],
			'planPropertyFields' => \VWS_Property_Editor::defaults()['plan'],
			'organizationPlanPropertyFields' => \VWS_Property_Editor::defaults()['organization'],
			'accountsLimit' => 3, //max accounts per user (0: unlimited)
			'defaultOrganizationPlanId' => 1, //default organization plan id for new organizations
			'accounts_host'           => 'localhost',
			'accounts_port'           => '3306',
			'accounts_user'           => '',
			'accounts_pass'           => '',
			'accounts_db'             => '',
			'serverUrl'               => 'http://localhost:3001',
			'termsPage' => 0,
			'downloadsCatalog' => array(),

			// Remote Connect API
			'remoteConnectEnabled' => 0,
			'remoteConnectForm' => 'Register',
			'remoteConnectProperties' => 'streamUrl|notifyUrl|broadcastPin',
			'remoteConnectAcceptProperties' => 'streamUrl|notifyUrl|loginURL|restreamURL',
			'remoteTokenExpirationDays' => 30,
			'remoteLoginPinExpirationMinutes' => 15,
			'remoteRequireHTTPSReferrer' => 0,
			'remoteEnforceReferrerMatch' => 0,
			'remoteConnectRateLimit' => 5,
			'remoteConnectRequestRateLimit' => 15,
			'downloadsRateLimit' => 100,
			'remoteLoginRateLimitIP' => 10,
			'remoteReminderRateLimitIP' => 5,
			'remoteReminderRateLimitAccount' => 3,
			'forms' => self::dataUnserialize(  'a:1:{s:3:"Web";a:2:{s:6:"fields";s:17:"\Website|Twitter\";s:12:"instructions";s:54:"\You can include information about your web presence.\";}}' ) ,
			'formsConfig'             => '
			[Web]
			fields="Website|Twitter"
			instructions="You can include information about your web presence."',

			'fields'                   => self::dataUnserialize(  'a:9:{s:19:"How Did You Find Us";a:4:{s:4:"type";s:6:"select";s:11:"placeholder";s:28:"\How did you hear about us?\";s:7:"options";s:52:"\Google|WordPress|Social Media|Other Customer|Other\";s:12:"instructions";s:49:"\Tell us where you are coming from, for context.\";}s:16:"Already Customer";a:2:{s:4:"type";s:6:"toggle";s:12:"instructions";s:31:"\Did you order from us before?\";}s:13:"Support Issue";a:4:{s:4:"type";s:6:"select";s:11:"placeholder";s:35:"\What do you need assistance with?\";s:7:"options";s:63:"\Using Website|Account Credentials|Paid Services|Billing|Other\";s:12:"instructions";s:43:"\Tell us what do you need assistance with.\";}s:13:"Content Issue";a:4:{s:4:"type";s:6:"select";s:7:"options";s:66:"\Incorrect Content|Offensive Content|Copyright Infringement|Other\";s:11:"placeholder";s:21:"Type of Content Issue";s:12:"instructions";s:56:"\Specify what type of content issue you want to report.\";}s:15:"Technical Issue";a:4:{s:4:"type";s:6:"select";s:7:"options";s:42:"\Error Message|Unexpected Behaviour|Other\";s:11:"placeholder";s:23:"Type of Technical Issue";s:12:"instructions";s:58:"\Specify what type of technical issue you want to report.\";}s:3:"URL";a:3:{s:4:"type";s:4:"text";s:11:"placeholder";s:28:"https://thiswebsite.com/page";s:12:"instructions";s:53:"\Specify exact or sample URL your inquiry refers to.\";}s:17:"Technical Details";a:3:{s:4:"type";s:8:"textarea";s:11:"placeholder";s:17:"Technical Details";s:12:"instructions";s:93:"\Describe the technical issue, including steps to replicate and exact error message, if any.\";}s:7:"Website";a:3:{s:4:"type";s:4:"text";s:11:"placeholder";s:21:"https://mywebsite.com";s:12:"instructions";s:30:"\Specify URL of your website.\";}s:7:"Twitter";a:3:{s:4:"type";s:4:"text";s:11:"placeholder";s:14:"\videowhisper\";s:12:"instructions";s:41:"\Specify your Twitter username (handle).\";}}' ),
			'fieldsConfig'             => '
			[How Did You Find Us]
			type=select
			placeholder="How did you hear about us?"
			options="Google|WordPress|Social Media|Other Customer|Other"
			instructions="Tell us where you are coming from, for context."

			[Already Customer]
			type=toggle
			instructions="Did you order from us before?"

			[Order Email]
			type=text
			placeholder=youraccount@emailprovider.com
			instructions="Specify order email if you already have an order."

			[Support Issue]
			type=select
			placeholder="What do you need assistance with?"
			options="Using Website|Account Credentials|Paid Services|Billing|Other"
			instructions="Tell us what do you need assistance with."

			[Content Issue]
			type=select
			options="Incorrect Content|Offensive Content|Copyright Infringement|Other"
			placeholder=Type of Content Issue
			instructions="Specify what type of content issue you want to report."

			[Technical Issue]
			type=select
			options="Error Message|Unexpected Behaviour|Other"
			placeholder=Type of Technical Issue
			instructions="Specify what type of technical issue you want to report."

			[URL]
			type=text
			placeholder=https://thiswebsite.com/page
			instructions="Specify exact or sample URL your inquiry refers to."

			[Technical Details]
			type=textarea
			placeholder=Technical Details
			instructions="Describe the technical issue, including steps to replicate and exact error message, if any."

			[Website]
			type=text
			placeholder=https://mywebsite.com
			instructions="Specify URL of your website."

			[Twitter]
			type=text
			placeholder="videowhisper"
			instructions="Specify your Twitter username (handle)."
						',

			'redirectUser' => 0,
			'disablePasswordRecoveryNotifications' => 0,
			'disableStandardLoginForm' => 0,
			'disableUserAdminAccess' => 0,
			'registerUser' => 0,
			'micropaymentsShare' =>1, 
			'micropayments' => 0,
			'micropaymentsRoles' => 'administrator, editor, author, contributor, performer, creator, studio',
			'micropaymentsConversation' => 5,
			'micropaymentsMessage' => 0.20,
			'micropaymentsConversationMin' => 1,
			'micropaymentsMessageMin' => 0.10,
			'micropaymentsConversationMax' => 20,
			'micropaymentsMessageMax' => 1,
			'micropaymentsRatio' => 0.80,
			'fanspaysiteIntegration' => 1,
			'wikiAgenticBrowsing' => 0,
			'crmContext' => "When writing support messages, use the support wiki and agentic-first content as needed to understand context.\nWrite messages in markdown because the videowhisper_support app renders markdown.\nPrefer linking or referring to user-facing pages, products, or site sections instead of internal wiki pages when communicating with participants.\nIf you are unsure about how to respond based on available info, ask for clarification or more details from user and also suggest wiki updates if suitable.\nIf a participant writes in another language, answer in that language when possible, mention that the reply was AI translated, and note that the original documentation is in English.\nProvide category for new conversations, apply tags to conversations (AI, relevant service/product for later filtering and stats), provide language parameter for messages.",
		'interfaceClass' => '',
			'uploadsPath'                     => $upload_dir['basedir'] . '/vwSupport',
			'buttons' => 1,
			'rolesCreator' => 'administrator, editor, author, contributor, performer, creator, studio',
			'rolesRepresentative' => 'administrator, editor',
			'buttonsPosition' => 'after',
			'postTypesContent' => 'post, video, picture, download, webcam, channel',
			'postTypesAuthor' => 'post, video, picture, download, webcam, channel',
			'corsACLO'                        => '',
			'appURL'						  => '',
			'devMode'						  => 0,
			'devModeAdmins'					  => 0,
			'useCDN'						  => 0,
			'disableSetupPages' => 0,
			'notifyCooldownContact' => 300,
			'notifyEmail' => 1,
			'notifyIncludeHtml' => 0,
			'notifyEmailMailer' => 'wp_mail',
			'postmarkUseNotifications' => 0,
			'postmarkServerToken' => '',
			'postmarkFromAddress' => '',
			'postmarkTestTo' => get_option( 'admin_email' ),
			'postmarkTestSubject' => 'Postmark test',
			'postmarkTestTextBody' => 'Hello from Contact Support CRM.',
			'postmarkTestHtmlBody' => '<p>Hello from <strong>Contact Support CRM</strong>.</p>',
			'brevoApiKey' => '',
			'brevoSenderName' => get_bloginfo( 'name' ),
			'brevoSenderEmail' => get_option( 'admin_email' ),
			'brevoTestTo' => get_option( 'admin_email' ),
			'brevoTestSubject' => 'Brevo test',
			'brevoTestTextBody' => 'Hello from Contact Support CRM.',
			'brevoTestHtmlBody' => '<p>Hello from <strong>Contact Support CRM</strong>.</p>',
			'notifyEmailTestSubject' => 'notifyContact test',
			'notifyEmailTestTextBody' => 'Hello {name}, this is a notifyContact test for {contact}.',
			'notifyEmailTestHtmlBody' => '<p>Hello {name}, this is a <strong>notifyContact</strong> test for {contact}.</p>',
			'notifyLoginSubject' => 'Hi {name}, Login using this link',
			'notifyLoginMessage' => 'Hello {name}, 
			Here is the login link you requested:',
			'notifyLoginMessageHtml' => '<p>Hello {name},</p><p>Here is the login link you requested:</p><p><a href="{url}">{url}</a></p>',
			'notifyAddSubject' => 'Hi {name}, You have been invited to a conversation',
			'notifyAddMessage' => 'Hello {name}, 
			You have been invited to a conversation. Access this URL to access and participate:',
			'notifyAddMessageHtml' => '<p>Hello {name},</p><p>You have been invited to a conversation. Access this URL to participate:</p><p><a href="{url}">{url}</a></p>',
			'notifyAccountSubject' => 'Hi {name}, Your New Account is Ready:',
			'notifyAccountMessage' => 'Hello {name}, 
			Your new account token:',
			'notifyAccountMessageHtml' => '<p>Hello {name},</p><p>Your new account token:</p><p>{item}</p>',
			'notifyConfirmSubject' => 'Hi {name}, Confirm Contact To Continue',
			'notifyConfirmMessage' => 'Hello {name}, 
			Your confirmation code:
			{code}

			Access this URL to confirm contact and start conversation:',
			'notifyConfirmMessageHtml' => '<p>Hello {name},</p><p>Your confirmation code:</p><p><strong>{code}</strong></p><p>Access this URL to confirm contact and start conversation:</p><p><a href="{url}">{url}</a></p>',
			'notifyRemoteConfirmSubject' => 'Hi {name}, Your Confirmation Code',
			'notifyRemoteConfirmMessage' => 'Hello {name},

Your confirmation code is: {code}

Enter this code in the plugin settings page where you started the registration.
{url}
Do NOT reply to this email — use the confirmation form in your WordPress admin.',
			'notifyRemoteConfirmMessageHtml' => '<p>Hello {name},</p><p>Your confirmation code is: <strong>{code}</strong></p><p>Enter this code in the plugin settings page where you started the registration.</p><p><a href="{url}">{url}</a></p><p>Do NOT reply to this email. Use the confirmation form in your WordPress admin.</p>',
			'notifyRemoteLoginSubject' => 'Hi {name}, Your Login PIN',
			'notifyRemoteLoginMessage' => 'Hello {name},

Your login PIN is: {code}

Enter this PIN in the plugin settings page to access your account.
{url}
Do NOT reply to this email — use the login form in your WordPress admin.',
			'notifyRemoteLoginMessageHtml' => '<p>Hello {name},</p><p>Your login PIN is: <strong>{code}</strong></p><p>Enter this PIN in the plugin settings page to access your account.</p><p><a href="{url}">{url}</a></p><p>Do NOT reply to this email. Use the login form in your WordPress admin.</p>',
			'notifyTicketSubject' => 'Hey {name}, You Received A New Message',
			'notifyTicketMessage' => 'Hello {name}, 

You received a new message from {sender} that you can access in full on website at this address:
{url}

Message Preview:
{preview}

Reply only from website because direct messages are not monitored. Access all {department} conversation and send your replies from this URL:',
			'notifyTicketMessageHtml' => '<p>Hello {name},</p><p>You received a new message from {sender} that you can access in full on website:</p><p><a href="{url}">{url}</a></p><p><strong>Message Preview:</strong><br>{preview}</p><p>Reply only from website because direct messages are not monitored. Access all {department} conversation and send your replies from this URL:</p>',
			'notifyFormInviteSubject'=> 'Hey {name}, Provide Details To Continue',
			'notifyFormInviteMessage'=> 'Hello {name}, 
			Please fill out this form, to continue:',
			'notifyFormInviteMessageHtml'=> '<p>Hello {name},</p><p>Please fill out this form, to continue:</p><p><a href="{url}">{url}</a></p>',
			'notifyInviteSubject'=> 'Hey {name}, If You Are Still Interested',
			'notifyInviteMessage'=> 'Hello {name}, 
			If you are still interested, get a free consultation at this URL:',
			'notifyInviteMessageHtml'=> '<p>Hello {name},</p><p>If you are still interested, get a free consultation at this URL:</p><p><a href="{url}">{url}</a></p>',
			'notifyMessageFooter'=> 'Use URL above to access. This is an automated message. Direct emails and email replies are not monitored or processed by this system. Send your messages and provide information exclusively using the online forms. If you need to contact us, please use the form on the contact page.',
			'notifyMessageFooterHtml'=> '<p>Use URL above to access. This is an automated message. Direct emails and email replies are not monitored or processed by this system. Send your messages and provide information exclusively using the online forms. If you need to contact us, please use the form on the contact page.</p>',

			'departments' => self::dataUnserialize(  'a:6:{i:1;a:3:{s:4:"text";s:7:"\Sales\";s:4:"type";s:1:"0";s:6:"fields";s:38:"\How Did You Find Us|Already Customer\";}i:2;a:3:{s:4:"text";s:9:"\Support\";s:4:"type";s:1:"0";s:6:"fields";s:15:"\Support Issue\";}i:3;a:3:{s:4:"text";s:11:"\Technical\";s:4:"type";s:1:"0";s:6:"fields";s:39:"\Technical Issue|URL|Technical Details\";}i:4;a:3:{s:4:"text";s:16:"\Report Content\";s:4:"type";s:1:"1";s:6:"fields";s:15:"\Content Issue\";}i:5;a:2:{s:4:"text";s:15:"\Contact Owner\";s:4:"type";s:1:"2";}i:6;a:2:{s:4:"text";s:14:"\Contact User\";s:4:"type";s:1:"3";}}' ),
			'departmentsConfig'                => '
			[1]
			text="Sales"
			type=0 ; 0 = site
			fields="How Did You Find Us|Already Customer"
			instructions = "Contact Sales first, if you are interested in our products and services. "
			
			[2]
			text="Support"
			type=0
			fields="Order Email|Support Issue"
			instructions = "After placing an order, use this to receive support."
			
			[3]
			text="Technical"
			type=0
			fields="Order Email|Technical Issue|URL|Technical Details"
			instructions ="Contact to report technical issues, after ordering."
			
			[4]
			text="Other"
			type=0 ; 0 = site
			fields="URL|How Did You Find Us"
			instructions = "Contact for other issues, including offering your services or reporting content issues."
			
			
			[101]
			text="Report Content"
			type=1 ; 1 = content site
			instructions = "Report this content."
			
			[102]
			text="Contact Owner"
			type=2 ; 2 = content owner
			instructions = "Contact the creator of this content."
			
			[103]
			text="Contact User"
			type=3; 3 = user
			instructions = "Contact site user."
',
		);

	}

	static function getOptions()
	{
		$options = get_option( 'VWsupportOptions' );

		if ( ! $options )
		{
			return self::adminOptionsDefault();
		}

		// Merge saved options over defaults so new settings added after install always have a value.
		$merged = wp_parse_args( $options, self::adminOptionsDefault() );
		if ( ! isset( $options['notifyEmailMailer'] ) && ! empty( $options['postmarkUseNotifications'] ) ) {
			$merged['notifyEmailMailer'] = 'postmark';
		}

		return $merged;
	}

static function getAdminOptions()
{
	//latest options list
	$adminOptions = self::adminOptionsDefault();

	//local options
	$options = get_option( 'VWsupportOptions' );
	if ( !empty( $options ) )
	{
		foreach ( $options as $key => $option )
		{
			$adminOptions[ $key ] = $option;
		}
		if ( ! isset( $options['notifyEmailMailer'] ) && ! empty( $options['postmarkUseNotifications'] ) ) {
			$adminOptions['notifyEmailMailer'] = 'postmark';
		}
	}

	//save updated list, with local options
	update_option( 'VWsupportOptions', $adminOptions );

	return $adminOptions;
}

static function notificationTemplateDefinitions()
{
	return array(
		array(
			'label' => __( 'Contact Confirm', 'live-support-tickets' ),
			'subject' => 'notifyConfirmSubject',
			'text' => 'notifyConfirmMessage',
			'html' => 'notifyConfirmMessageHtml',
			'help' => __( 'Use {code} for the confirmation code and {url} for the confirmation URL.', 'live-support-tickets' ),
		),
		array(
			'label' => __( 'Remote Confirm', 'live-support-tickets' ),
			'subject' => 'notifyRemoteConfirmSubject',
			'text' => 'notifyRemoteConfirmMessage',
			'html' => 'notifyRemoteConfirmMessageHtml',
			'help' => __( 'Use {code}, {name}, and {url}.', 'live-support-tickets' ),
		),
		array(
			'label' => __( 'Remote Login', 'live-support-tickets' ),
			'subject' => 'notifyRemoteLoginSubject',
			'text' => 'notifyRemoteLoginMessage',
			'html' => 'notifyRemoteLoginMessageHtml',
			'help' => __( 'Use {code}, {name}, and {url}.', 'live-support-tickets' ),
		),
		array(
			'label' => __( 'Conversation Update', 'live-support-tickets' ),
			'subject' => 'notifyTicketSubject',
			'text' => 'notifyTicketMessage',
			'html' => 'notifyTicketMessageHtml',
			'help' => __( 'Use {sender}, {department}, {preview}, and {url}.', 'live-support-tickets' ),
		),
		array(
			'label' => __( 'Conversation Add Contact', 'live-support-tickets' ),
			'subject' => 'notifyAddSubject',
			'text' => 'notifyAddMessage',
			'html' => 'notifyAddMessageHtml',
			'help' => __( 'Use {name}, {contact}, and {url}.', 'live-support-tickets' ),
		),
		array(
			'label' => __( 'Invite', 'live-support-tickets' ),
			'subject' => 'notifyInviteSubject',
			'text' => 'notifyInviteMessage',
			'html' => 'notifyInviteMessageHtml',
			'help' => __( 'Use {name}, {contact}, and {url}.', 'live-support-tickets' ),
		),
		array(
			'label' => __( 'Form Invite', 'live-support-tickets' ),
			'subject' => 'notifyFormInviteSubject',
			'text' => 'notifyFormInviteMessage',
			'html' => 'notifyFormInviteMessageHtml',
			'help' => __( 'Use {name}, {contact}, and {url}.', 'live-support-tickets' ),
		),
		array(
			'label' => __( 'Account Creation', 'live-support-tickets' ),
			'subject' => 'notifyAccountSubject',
			'text' => 'notifyAccountMessage',
			'html' => 'notifyAccountMessageHtml',
			'help' => __( 'Use {name}, {contact}, and account values added by the sender.', 'live-support-tickets' ),
		),
		array(
			'label' => __( 'Contact Login', 'live-support-tickets' ),
			'subject' => 'notifyLoginSubject',
			'text' => 'notifyLoginMessage',
			'html' => 'notifyLoginMessageHtml',
			'help' => __( 'Use {name}, {contact}, and {url}.', 'live-support-tickets' ),
		),
	);
}

static function renderHtmlEditor( $name, $value, $rows = 7 )
{
	wp_editor(
		$value,
		'vws_' . sanitize_key( $name ),
		array(
			'textarea_name' => $name,
			'textarea_rows' => $rows,
			'media_buttons' => false,
			'teeny' => false,
			'quicktags' => true,
			'tinymce' => true,
		)
	);
}

static function renderNotificationTemplateEditor( $template, $options, $optionsDefault )
{
	$text_key = $template['text'];
	$html_key = $template['html'];
	$subject_key = $template['subject'];
	$template_id = sanitize_key( $text_key );
	?>
	<div class="vws-template-editor" style="border:1px solid #ccd0d4;padding:12px;margin:18px 0;background:#fff;">
		<h4><?php echo esc_html( $template['label'] ); ?>: <?php esc_html_e( 'Subject', 'live-support-tickets' ); ?></h4>
		<input name="<?php echo esc_attr( $subject_key ); ?>" type="text" id="<?php echo esc_attr( $subject_key ); ?>" size="100" maxlength="256" value="<?php echo esc_attr( $options[ $subject_key ] ?? '' ); ?>"/>
		<br><?php echo esc_html( $template['help'] ); ?>
		<br><?php esc_html_e( 'Default:', 'live-support-tickets' ); ?> <i><?php echo esc_html( $optionsDefault[ $subject_key ] ?? '' ); ?></i>

		<h4><?php echo esc_html( $template['label'] ); ?>: <?php esc_html_e( 'Body', 'live-support-tickets' ); ?></h4>
		<p>
			<button type="button" class="button vws-notify-tab button-primary" data-target="vws-text-<?php echo esc_attr( $template_id ); ?>"><?php esc_html_e( 'Text', 'live-support-tickets' ); ?></button>
			<button type="button" class="button vws-notify-tab" data-target="vws-html-<?php echo esc_attr( $template_id ); ?>"><?php esc_html_e( 'HTML', 'live-support-tickets' ); ?></button>
		</p>
		<div id="vws-text-<?php echo esc_attr( $template_id ); ?>" class="vws-notify-panel">
			<textarea name="<?php echo esc_attr( $text_key ); ?>" id="<?php echo esc_attr( $text_key ); ?>" cols="100" rows="5"><?php echo esc_textarea( $options[ $text_key ] ?? '' ); ?></textarea>
			<br><?php esc_html_e( 'Default:', 'live-support-tickets' ); ?> <i><?php echo esc_html( $optionsDefault[ $text_key ] ?? '' ); ?></i>
		</div>
		<div id="vws-html-<?php echo esc_attr( $template_id ); ?>" class="vws-notify-panel" style="display:none;">
			<?php self::renderHtmlEditor( $html_key, $options[ $html_key ] ?? '', 7 ); ?>
			<br><?php esc_html_e( 'Default:', 'live-support-tickets' ); ?> <i><?php echo esc_html( wp_strip_all_tags( $optionsDefault[ $html_key ] ?? '' ) ); ?></i>
		</div>
	</div>
	<?php
}



/** Count files in the legacy ticket/contact upload directories without following links. */
static function attachmentInventory( $root, $ticket_id = 0 ) {
	$result = array( 'files' => 0, 'bytes' => 0, 'complete' => true, 'tickets' => array() );
	if ( ! is_string( $root ) || '' === $root || is_link( $root ) ) {
		$result['complete'] = false;
		return $result;
	}
	if ( ! file_exists( $root ) ) {
		return $result;
	}
	try {
		foreach ( new \DirectoryIterator( $root ) as $ticket ) {
			if ( $ticket->isDot() || $ticket->isLink() || ! $ticket->isDir() || ! ctype_digit( $ticket->getFilename() ) ) {
				continue;
			}
			if ( $ticket_id && (string) $ticket_id !== $ticket->getFilename() ) {
				continue;
			}
			foreach ( new \DirectoryIterator( $ticket->getPathname() ) as $contact ) {
				if ( $contact->isDot() || $contact->isLink() || ! $contact->isDir() || ! ctype_digit( $contact->getFilename() ) ) {
					continue;
				}
				foreach ( new \DirectoryIterator( $contact->getPathname() ) as $file ) {
					if ( $file->isDot() || $file->isLink() || ! $file->isFile() ) {
						continue;
					}
					if ( $result['files'] >= 100000 ) {
						$result['complete'] = false;
						return $result;
					}
					$result['files']++;
					$result['bytes'] += $file->getSize();
					$result['tickets'][ (int) $ticket->getFilename() ] = true;
				}
			}
		}
	} catch ( \Throwable $exception ) {
		$result['complete'] = false;
	}
	return $result;
}

static function adminOptions()
{
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Administrator access required.', 'live-support-tickets' ), '', array( 'response' => 403 ) );
	}

	$options = self::getAdminOptions(); //update options list
	if ( empty( $options['wikiToken'] ) ) {
		$options['wikiToken'] = self::wiki_generate_token();
		update_option( 'VWsupportOptions', $options );
	}
	$terms_template_notice = '';
	$terms_template_error  = '';
	$vws_notification_notice = '';
	$vws_notification_error = '';
	$vws_attachment_inventory = null;
	if ( isset( $_POST['vws_attachment_inventory'] ) ) {
		check_admin_referer( 'vws_attachment_inventory', 'vws_attachment_inventory_nonce' );
		$vws_attachment_inventory = self::attachmentCombinedInventory( $options['uploadsPath'] ?? '' );
	}

	// Handle clear-rate-limits via GET (link button) — must be before form processing.
	if (
		isset( $_GET['vws_action'] ) && 'clear_rate_limits' === $_GET['vws_action']
		&& isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'vws_clear_rate_limits' )
		&& current_user_can( 'manage_options' )
	) {
		global $wpdb;
		$rl_deleted = (int) $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_vws_rc_%' OR option_name LIKE '_transient_timeout_vws_rc_%'" );
		$rl_msg = sprintf( /* translators: %d: rl deleted. */ __( 'Rate limits cleared. %d counter(s) removed.', 'live-support-tickets' ), intval( $rl_deleted / 2 ) );
		$rl_cleared_notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html( $rl_msg ) . '</p></div>';
	}

	if ( isset( $_POST ) )	if ( ! empty( $_POST ) )
		{
			// Dedicated action forms (clear caches, htaccess toggle) carry their own nonces
			// and are handled further down — skip the settings block for them entirely.
			$_vws_dedicated_action = isset( $_POST['vws_attachment_inventory'] )
				|| isset( $_POST['vws_clear_caches'] )
				|| isset( $_POST['vws_htaccess_enable'] )
				|| isset( $_POST['vws_htaccess_remove'] );

			if ( ! $_vws_dedicated_action ) {

			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
			if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
			{
				echo 'Invalid nonce!';
				exit;
			}

			$updateOptions = false;

			if ( ! empty( $_POST['apply_terms_template'] ) ) {
				$template_key = sanitize_key( wp_unslash( $_POST['apply_terms_template'] ?? '' ) );
				$page_id      = intval( $_POST['apply_terms_page_id'] ?? 0 );

				$templates      = self::termsTemplates();
				$template_pages = self::termsTemplatePages();

				if ( empty( $templates[ $template_key ] ) || empty( $template_pages[ $template_key ] ) ) {
					$terms_template_error = __( 'Invalid terms template selection.', 'live-support-tickets' );
				} else {
					$option_key      = $template_pages[ $template_key ]['option_key'];
					$configured_page = intval( $options[ $option_key ] ?? 0 );

					if ( ! $page_id || $configured_page !== $page_id ) {
						$terms_template_error = __( 'Target page was not found or does not match current settings.', 'live-support-tickets' );
					} elseif ( ! get_post( $page_id ) ) {
						$terms_template_error = __( 'Target page does not exist.', 'live-support-tickets' );
					} elseif ( ! current_user_can( 'edit_post', $page_id ) ) {
						$terms_template_error = __( 'You do not have permission to edit the selected page.', 'live-support-tickets' );
					} else {
						$updated = wp_update_post(
							array(
								'ID'           => $page_id,
								'post_content' => wpautop( wp_kses_post( $templates[ $template_key ] ) ),
							),
							true
						);

						if ( is_wp_error( $updated ) ) {
							$terms_template_error = __( 'Could not overwrite page content with the selected template.', 'live-support-tickets' );
						} else {
							$terms_template_notice = sprintf(
								/* translators: %s: page title */
								__( 'Template applied successfully to page: %s', 'live-support-tickets' ),
								esc_html( get_the_title( $page_id ) )
							);
						}
					}
				}
			}

			foreach ( $options as $key => $value )
			{
				if ( isset( $_POST[ $key ] ) )
				{
					$raw_value = wp_unslash( $_POST[ $key ] );
					if ( preg_match( '/(Html|HtmlBody)$/', $key ) ) {
						$new_value = trim( wp_kses_post( $raw_value ) );
					} else {
						$new_value = trim( sanitize_textarea_field( $raw_value ) );
					}
					if ( 'wikiSlug' === $key ) {
						$new_value = sanitize_title( $new_value );
						if ( ! $new_value ) {
							$new_value = 'support-wiki';
						}
						if ( $new_value !== ( $options[ $key ] ?? '' ) ) {
							$options['wikiSlugFlush'] = 1;
						}
					}
					if ( 'attachmentTypes' === $key ) {
						$allowed_types = self::attachmentAllowedTypes( array( 'attachmentTypes' => $new_value ) );
						$new_value = implode( ',', $allowed_types );
					}
					if ( 'attachmentMaxBytes' === $key ) {
						$new_value = max( 0, min( PHP_INT_MAX, intval( $new_value ) ) );
					}
					if ( 'notifyEmailMailer' === $key && ! in_array( $new_value, array( 'wp_mail', 'postmark', 'brevo' ), true ) ) {
						$new_value = 'wp_mail';
					}
					$options[ $key ] = $new_value;
					$updateOptions = true;
				}
			}

			if ( isset( $_POST['notifyEmailMailer'] ) ) {
				$options['postmarkUseNotifications'] = 'postmark' === ( $options['notifyEmailMailer'] ?? 'wp_mail' ) ? 1 : 0;
			}
			if ( isset( $_POST['brevoSenderEmail'] ) ) {
				$options['brevoSenderEmail'] = sanitize_email( wp_unslash( $_POST['brevoSenderEmail'] ?? '' ) );
			}
			if ( isset( $_POST['visitorTrackingEnabled'] ) ) {
				$options['visitorTrackingEnabled'] = empty( $_POST['visitorTrackingEnabled'] ) ? 0 : 1;
			}
			if ( isset( $_POST['visitorTrackingWindow'] ) ) {
				$options['visitorTrackingWindow'] = max( 1, min( 8760, intval( $_POST['visitorTrackingWindow'] ?? 0 ) ) );
			}

			if ( isset( $_POST['vws_rotate_wiki_token'] ) ) {
				$options['wikiToken'] = self::wiki_generate_token();
				$updateOptions = true;
			}

			//config options
			foreach (['departments', 'fields', 'forms' ] as $option)
			if ( isset( $_POST[ $option . 'Config' ] ) )
			{
				$options[$option] = parse_ini_string( sanitize_textarea_field( wp_unslash( $_POST[ $option . 'Config' ] ) ), true );
				$updateOptions = true;
			}

			//save new options
			if ($updateOptions) {
				update_option( 'VWsupportOptions', $options );
				if ( ! empty( $options['wikiSlugFlush'] ) ) {
					unset( $options['wikiSlugFlush'] );
					update_option( 'VWsupportOptions', $options );
					flush_rewrite_rules( false );
				}
				self::clearAllCaches( $options ); // bust guest config + translations cache on settings change
			}

			if ( isset( $_POST['vws_postmark_test_send'] ) ) {
				$to = sanitize_email( wp_unslash( $_POST['postmarkTestTo'] ?? '' ) );
				$subject = sanitize_text_field( wp_unslash( $_POST['postmarkTestSubject'] ?? '' ) );
				$text_body = sanitize_textarea_field( wp_unslash( $_POST['postmarkTestTextBody'] ?? '' ) );
				$html_body = wp_kses_post( wp_unslash( $_POST['postmarkTestHtmlBody'] ?? '' ) );
				$options['postmarkTestTo'] = $to;
				$options['postmarkTestSubject'] = $subject;
				$options['postmarkTestTextBody'] = $text_body;
				$options['postmarkTestHtmlBody'] = $html_body;
				update_option( 'VWsupportOptions', $options );

				$postmark_result = self::postmarkSendEmail( $to, $subject, $text_body, $html_body, $options, true, 'test' );
				if ( true === $postmark_result ) {
					$vws_notification_notice = __( 'Postmark test email submitted.', 'live-support-tickets' );
				} else {
					$vws_notification_error = is_wp_error( $postmark_result ) ? $postmark_result->get_error_message() : (string) $postmark_result;
				}
			}

			if ( isset( $_POST['vws_brevo_test_send'] ) ) {
				$to = sanitize_email( wp_unslash( $_POST['brevoTestTo'] ?? '' ) );
				$subject = sanitize_text_field( wp_unslash( $_POST['brevoTestSubject'] ?? '' ) );
				$text_body = sanitize_textarea_field( wp_unslash( $_POST['brevoTestTextBody'] ?? '' ) );
				$html_body = wp_kses_post( wp_unslash( $_POST['brevoTestHtmlBody'] ?? '' ) );
				$options['brevoTestTo'] = $to;
				$options['brevoTestSubject'] = $subject;
				$options['brevoTestTextBody'] = $text_body;
				$options['brevoTestHtmlBody'] = $html_body;
				update_option( 'VWsupportOptions', $options );

				$brevo_result = self::brevoSendEmail( $to, $subject, $text_body, $html_body, $options, true, 'test' );
				if ( true === $brevo_result ) {
					$vws_notification_notice = __( 'Brevo test email submitted.', 'live-support-tickets' );
				} else {
					$vws_notification_error = is_wp_error( $brevo_result ) ? $brevo_result->get_error_message() : (string) $brevo_result;
				}
			}

			if ( isset( $_POST['vws_notify_contact_test_send'] ) ) {
				$current_user = wp_get_current_user();
				$admin_email = sanitize_email( $current_user->user_email ?: get_option( 'admin_email' ) );
				$subject = sanitize_text_field( wp_unslash( $_POST['notifyEmailTestSubject'] ?? '' ) );
				$text_body = sanitize_textarea_field( wp_unslash( $_POST['notifyEmailTestTextBody'] ?? '' ) );
				$html_body = wp_kses_post( wp_unslash( $_POST['notifyEmailTestHtmlBody'] ?? '' ) );
				$options['notifyEmailTestSubject'] = $subject;
				$options['notifyEmailTestTextBody'] = $text_body;
				$options['notifyEmailTestHtmlBody'] = $html_body;
				update_option( 'VWsupportOptions', $options );

				global $wpdb;
				$table_contacts = $wpdb->prefix . 'vws_contacts';
				$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE `contact` = %s AND `type` = 'email' LIMIT 1", $admin_email ) );
				if ( $contact ) {
					$notify_result = self::notifyContact( intval( $contact->id ), $subject, $text_body, $options, true, 'email-test', $html_body, 'test' );
					if ( $notify_result ) {
						$vws_notification_error = (string) $notify_result;
					} else {
						$vws_notification_notice = sprintf( /* translators: %s: admin email. */ __( 'notifyContact test email sent to admin contact %s.', 'live-support-tickets' ), $admin_email );
					}
				} else {
					$vws_notification_error = sprintf( /* translators: %s: admin email. */ __( 'No email contact was found for the current admin email: %s', 'live-support-tickets' ), $admin_email );
				}
			}

			} // end if ( ! $_vws_dedicated_action )
		}

		$optionsDefault = self::adminOptionsDefault();

		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ?? '' ) ) : 'server';
?>
		<div class="wrap">
		<h3><span class="dashicons dashicons-admin-settings"></span> Settings / Contact Support CRM / VideoWhisper</h3>
		</div>

<nav class="nav-tab-wrapper wp-clearfix">
	<a href="admin.php?page=vw-support&tab=server" class="nav-tab <?php echo $active_tab == 'server' ? 'nav-tab-active' : ''; ?>">Server</a>
	<a href="admin.php?page=vw-support&tab=pages" class="nav-tab <?php echo $active_tab == 'pages' ? 'nav-tab-active' : ''; ?>">Pages</a>
	<a href="admin.php?page=vw-support&tab=terms" class="nav-tab <?php echo $active_tab == 'terms' ? 'nav-tab-active' : ''; ?>">Terms</a>
	<a href="admin.php?page=vw-support&tab=integration" class="nav-tab <?php echo $active_tab == 'integration' ? 'nav-tab-active' : ''; ?>">Integration</a>
	<a href="admin.php?page=vw-support&tab=notifications" class="nav-tab <?php echo $active_tab == 'notifications' ? 'nav-tab-active' : ''; ?>">Notifications</a>
	<a href="admin.php?page=vw-support&tab=departments" class="nav-tab <?php echo $active_tab == 'departments' ? 'nav-tab-active' : ''; ?>">Departments</a>
	<a href="admin.php?page=vw-support&tab=forms" class="nav-tab <?php echo $active_tab == 'forms' ? 'nav-tab-active' : ''; ?>">Forms</a>
	<a href="admin.php?page=vw-support&tab=wiki" class="nav-tab <?php echo $active_tab == 'wiki' ? 'nav-tab-active' : ''; ?>">Wiki</a>
	<a href="admin.php?page=vw-support&tab=accounts" class="nav-tab <?php echo $active_tab == 'accounts' ? 'nav-tab-active' : ''; ?>">Accounts</a>
	<a href="admin.php?page=vw-support&tab=translation" class="nav-tab <?php echo $active_tab == 'translation' ? 'nav-tab-active' : ''; ?>">Translation</a>

	<a href="admin.php?page=vw-support&tab=micropayments" class="nav-tab <?php echo $active_tab == 'micropayments' ? 'nav-tab-active' : ''; ?>">MicroPayments</a>

	<a href="admin.php?page=vw-support&tab=gtag" class="nav-tab <?php echo $active_tab == 'gtag' ? 'nav-tab-active' : ''; ?>">Analytics</a>
	<a href="admin.php?page=vw-support&tab=recaptcha" class="nav-tab <?php echo $active_tab == 'recaptcha' ? 'nav-tab-active' : ''; ?>">Recaptcha</a>
	<a href="admin.php?page=vw-support&tab=performance" class="nav-tab <?php echo $active_tab == 'performance' ? 'nav-tab-active' : ''; ?>">Performance</a>
	<a href="admin.php?page=vw-support&tab=application" class="nav-tab <?php echo $active_tab == 'application' ? 'nav-tab-active' : ''; ?>">Application</a>
	<a href="admin.php?page=vw-support&tab=remote" class="nav-tab <?php echo $active_tab == 'remote' ? 'nav-tab-active' : ''; ?>">Remote Connect</a>
	<a href="admin.php?page=vw-support&tab=logs" class="nav-tab <?php echo $active_tab == 'logs' ? 'nav-tab-active' : ''; ?>">Logs</a>
</nav>

	<?php
	// Handle performance tab clear-caches action (own mini-form, own nonce)
	if ( isset( $_POST['vws_clear_caches'] ) && check_admin_referer( 'vws_clear_caches' ) ) {
		self::clearAllCaches( $options );
		echo '<div class="notice notice-success is-dismissible"><p>All plugin caches cleared.</p></div>';
	}

	// Handle remote tab clear-rate-limits action (own mini-form, own nonce)
	if ( isset( $rl_cleared_notice ) ) {
		echo wp_kses_post( $rl_cleared_notice );
	}
	if ( $vws_notification_notice ) {
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $vws_notification_notice ) . '</p></div>';
	}
	if ( $vws_notification_error ) {
		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $vws_notification_error ) . '</p></div>';
	}

	// .htaccess caching block content (placed before # BEGIN WordPress)
	$vws_htaccess_block = '<IfModule mod_expires.c>' . "\n"
		. '    ExpiresActive On' . "\n"
		. "\n"
		. '    # Fonts - cache 1 year (they never change)' . "\n"
		. '    ExpiresByType font/woff2                    "access plus 1 year"' . "\n"
		. '    ExpiresByType font/woff                     "access plus 1 year"' . "\n"
		. '    ExpiresByType application/font-woff2        "access plus 1 year"' . "\n"
		. '    ExpiresByType application/font-woff         "access plus 1 year"' . "\n"
		. "\n"
		. '    # CSS & JavaScript - cache 1 year (versioned via ?ver= query strings)' . "\n"
		. '    ExpiresByType text/css                      "access plus 1 year"' . "\n"
		. '    ExpiresByType application/javascript        "access plus 1 year"' . "\n"
		. '    ExpiresByType text/javascript               "access plus 1 year"' . "\n"
		. "\n"
		. '    # Images' . "\n"
		. '    ExpiresByType image/png                     "access plus 1 year"' . "\n"
		. '    ExpiresByType image/jpeg                    "access plus 1 year"' . "\n"
		. '    ExpiresByType image/webp                    "access plus 1 year"' . "\n"
		. '    ExpiresByType image/svg+xml                 "access plus 1 year"' . "\n"
		. '    ExpiresByType image/gif                     "access plus 1 year"' . "\n"
		. '    ExpiresByType image/x-icon                  "access plus 1 year"' . "\n"
		. "\n"
		. '    # Default fallback' . "\n"
		. '    ExpiresDefault                              "access plus 1 month"' . "\n"
		. '</IfModule>' . "\n"
		. "\n"
		. '<IfModule mod_headers.c>' . "\n"
		. '    # Fonts' . "\n"
		. '    <FilesMatch "\\.(woff2|woff|ttf|eot)$">' . "\n"
		. '        Header set Cache-Control "public, max-age=31536000, immutable"' . "\n"
		. '    </FilesMatch>' . "\n"
		. "\n"
		. '    # CSS/JS (safe because WordPress appends ?ver= cache busters)' . "\n"
		. '    <FilesMatch "\\.(css|js)$">' . "\n"
		. '        Header set Cache-Control "public, max-age=31536000, immutable"' . "\n"
		. '    </FilesMatch>' . "\n"
		. "\n"
		. '    # Images' . "\n"
		. '    <FilesMatch "\\.(png|jpg|jpeg|webp|gif|svg|ico)$">' . "\n"
		. '        Header set Cache-Control "public, max-age=31536000, immutable"' . "\n"
		. '    </FilesMatch>' . "\n"
		. '</IfModule>';

	// Handle .htaccess caching enable/remove actions
	$htaccess_file = ABSPATH . '.htaccess';
	if ( isset( $_POST['vws_htaccess_enable'] ) && check_admin_referer( 'vws_htaccess_action' ) ) {
		if ( current_user_can( 'manage_options' ) && file_exists( $htaccess_file ) && wp_is_writable( $htaccess_file ) ) {
			$content = file_get_contents( $htaccess_file );
			if ( strpos( $content, '# BEGIN VideoWhisper Support Cache' ) === false ) {
				$block_text = "\n# BEGIN VideoWhisper Support Cache\n" . $vws_htaccess_block . "\n# END VWS Cache\n";
				if ( strpos( $content, '# BEGIN WordPress' ) !== false ) {
					$content = str_replace( '# BEGIN WordPress', $block_text . '# BEGIN WordPress', $content );
				} else {
					$content .= $block_text;
				}
				file_put_contents( $htaccess_file, $content );
				echo '<div class="notice notice-success is-dismissible"><p>.htaccess caching rules enabled.</p></div>';
			} else {
				echo '<div class="notice notice-warning is-dismissible"><p>Caching rules are already present in .htaccess.</p></div>';
			}
		}
	}
	if ( isset( $_POST['vws_htaccess_remove'] ) && check_admin_referer( 'vws_htaccess_action' ) ) {
		if ( current_user_can( 'manage_options' ) && file_exists( $htaccess_file ) && wp_is_writable( $htaccess_file ) ) {
			$content = file_get_contents( $htaccess_file );
			$content = preg_replace( '/\r?\n?# BEGIN VideoWhisper Support Cache.*?# END VWS Cache\r?\n?/s', "\n", $content );
			file_put_contents( $htaccess_file, $content );
			echo '<div class="notice notice-success is-dismissible"><p>.htaccess caching rules removed.</p></div>';
		}
	}
	?>
	<form method="post" action="<?php echo esc_url( wp_nonce_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), 'vwsec' ) ); ?>">
			<?php
			switch ( $active_tab )
			{
				case 'recaptcha':
					?>
				<h3>Google reCAPTCHA v3</h3>
				Protect guest contact registration against automated submissions. When enabled, the support app will request a reCAPTCHA v3 token before creating a new contact, and the server will verify that token before saving contact details or sending confirmation email.

				<h4>Enable reCAPTCHA v3</h4>
				<select name="recaptchaEnabled" id="recaptchaEnabled">
				  <option value="0" <?php echo empty( $options['recaptchaEnabled'] ) ? 'selected' : ''; ?>>Disabled</option>
				  <option value="1" <?php echo ! empty( $options['recaptchaEnabled'] ) ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Requires both a Site Key and Secret Key. If enabled without valid keys, guest registration requests will be rejected until configuration is completed.

				<h4>Site Key</h4>
				<input type="text" name="recaptchaSite" id="recaptchaSite" value="<?php echo esc_attr( $options['recaptchaSite'] ?? '' ); ?>" size="100" maxlength="256" />
				<br>Public key used by browser-side reCAPTCHA v3 token requests.

				<h4>Secret Key</h4>
				<input type="text" name="recaptchaSecret" id="recaptchaSecret" value="<?php echo esc_attr( $options['recaptchaSecret'] ?? '' ); ?>" size="100" maxlength="256" />
				<br>Private key used only on the server to verify tokens with Google.

				<h4>Setup Instructions</h4>
				Register this site in <a href="https://www.google.com/recaptcha/admin/create" target="_vw">Google reCAPTCHA Admin</a>, choose <strong>reCAPTCHA v3</strong>, add the site domain, then copy the generated Site Key and Secret Key here. Documentation: <a href="https://developers.google.com/recaptcha/docs/v3" target="_vw">Google reCAPTCHA v3 guide</a>.
				<?php
					break;

				case 'gtag':
					$analytics_section = sanitize_key( wp_unslash( $_GET['section'] ?? 'internal' ) );
					if ( ! in_array( $analytics_section, array( 'internal', 'google' ), true ) ) {
						$analytics_section = 'internal';
					}
					$analytics_base = admin_url( 'admin.php?page=vw-support&tab=gtag' );
					?>
				<h2 class="nav-tab-wrapper wp-clearfix">
					<a href="<?php echo esc_url( add_query_arg( 'section', 'internal', $analytics_base ) ); ?>" class="nav-tab <?php echo 'internal' === $analytics_section ? 'nav-tab-active' : ''; ?>">Internal</a>
					<a href="<?php echo esc_url( add_query_arg( 'section', 'google', $analytics_base ) ); ?>" class="nav-tab <?php echo 'google' === $analytics_section ? 'nav-tab-active' : ''; ?>">Google</a>
				</h2>

				<?php if ( 'google' === $analytics_section ) : ?>
					<h3>Google Analytics</h3>
					Track goals by sending Google Analytics gtag events, defined as AW-account/Event_Label. Gtag must already be available through Site Kit or another integration.

					<h4>Disable Google Analytics</h4>
					<select name="gtagDisabled" id="gtagDisabled">
					  <option value="0" <?php echo empty( $options['gtagDisabled'] ) ? 'selected' : ''; ?>>No (enabled)</option>
					  <option value="1" <?php echo ! empty( $options['gtagDisabled'] ) ? 'selected' : ''; ?>>Yes (disabled)</option>
					</select>
					<br>When disabled, no gtag event parameters are sent to the app, preventing any tracking calls regardless of event values configured below.

					<h4>Contact View</h4>
					<input type="text" name="gtagContactView" id="gtagContactView" value="<?php echo esc_attr( $options['gtagContactView'] ); ?>" size="100" />

					<h4>Contact New</h4>
					<input type="text" name="gtagContactNew" id="gtagContactNew" value="<?php echo esc_attr( $options['gtagContactNew'] ); ?>" size="100" />

					<h4>Contact Confirm</h4>
					<input type="text" name="gtagContactConfirm" id="gtagContactConfirm" value="<?php echo esc_attr( $options['gtagContactConfirm'] ); ?>" size="100" />

					<h4>Message</h4>
					<input type="text" name="gtagMessage" id="gtagMessage" value="<?php echo esc_attr( $options['gtagMessage'] ); ?>" size="100" />

					<h4>Conversation</h4>
					<input type="text" name="gtagConversation" id="gtagConversation" value="<?php echo esc_attr( $options['gtagConversation'] ); ?>" size="100" />

					<h4>Conversation View</h4>
					<input type="text" name="gtagConversationView" id="gtagConversationView" value="<?php echo esc_attr( $options['gtagConversationView'] ); ?>" size="100" />
				<?php else : ?>
					<h3>Internal Visitor Tracking</h3>
					<p>Record the first anonymous page view for an IP during the configured window and attach its acquisition details when that visitor creates a contact or conversation.</p>

					<h4>Enable internal visitor tracking</h4>
					<input type="hidden" name="visitorTrackingEnabled" value="0" />
					<label>
						<input type="checkbox" name="visitorTrackingEnabled" id="visitorTrackingEnabled" value="1" <?php checked( ! empty( $options['visitorTrackingEnabled'] ) ); ?> />
						Enabled
					</label>

					<h4>IP tracking window</h4>
					<input type="number" name="visitorTrackingWindow" id="visitorTrackingWindow" min="1" max="8760" step="1" value="<?php echo esc_attr( max( 1, min( 8760, intval( $options['visitorTrackingWindow'] ?? 72 ) ) ) ); ?>" /> hours
					<br>The first anonymous visit is retained for this many hours. Default: 72 hours.
				<?php endif; ?>
					<?php
					break;

				case 'translation':
		
					?>
					
					<h3>MultiLanguage & Translations</h3>
					This plugin integrates <a href="https://www.deepl.com/en/whydeepl" target="_vw">DeepL</a> API for live chat text translations. Static texts can be translated as rest of WP plugins.
					
					<h4>Multilanguage Chat</h4>
					<select name="multilanguage" id="multilanguage">
					  <option value="0" <?php echo $options['multilanguage'] ? '' : 'selected'; ?>>Disabled</option>
					  <option value="1" <?php echo $options['multilanguage'] ? 'selected' : ''; ?>>Enabled</option>
					</select>
					<br>Enable users to specify language they are using in text chat.
					
					<H4>DeepL API Key</H4>
					<input name="deepLkey" type="text" id="deepLkey" size="100" maxlength="256" value="<?php echo esc_attr( $options['deepLkey'] ); ?>"/>
					<br>Register a <a href="https://www.deepl.com/pro-checkout/account?productId=1200&yearly=false&trial=false">free DeepL developer account</a> to get a key. After login, you can retrieve your key from <a href="https://www.deepl.com/account/summary" target="_vw">DeepL account > Authentication Key for DeepL API</a>. For high activity sites, a paid account may be required depending on translation volume. Keep your key secret to prevent unauthorized usage. 
					
					<h4>Chat Translations</h4>
					<select name="translations" id="translations">
					  <option value="0" <?php echo $options['translations'] ? '' : 'selected'; ?>>Disabled</option>
					  <option value="registered" <?php echo $options['translations'] == 'registered' ? 'selected' : ''; ?>>Registered</option>
					  <option value="all" <?php echo $options['translations'] == 'all' ? 'selected' : ''; ?>>All Users</option>
					</select>
					<br>Enable translations for everybody or just registered users.
					
					<h4>Default Language</h4>
					<select name="languageDefault" id="languageDefault">
					<?php
					$languages = get_option( 'VWdeepLlangs' );
					//list languages as options	
					if ( !$languages ) echo '<option value="en-us" selected>English (American)</option>';
					else foreach ( $languages as $key => $value )
					{
						echo '<option value="'. esc_attr( $key ).'" '.( $options['languageDefault'] == $key ? 'selected' : '' ).'>'. esc_html( $value ).'</option>';
					}
					?>
					</select>
					<br>Default language of site users. This will be used for translations if user does not specify a language.
					
					<?php submit_button(); ?>
					
					<H4>Supported Languages</H4>
					<?php 
					if ( !$languages )
					{
							echo 'First runs. Setting default languages. ';
							update_option( 'VWdeepLlangs', self::dataUnserialize(  'a:31:{s:2:"bg";s:9:"Bulgarian";s:2:"cs";s:5:"Czech";s:2:"da";s:6:"Danish";s:2:"de";s:6:"German";s:2:"el";s:5:"Greek";s:5:"en-gb";s:17:"English (British)";s:5:"en-us";s:18:"English (American)";s:2:"es";s:7:"Spanish";s:2:"et";s:8:"Estonian";s:2:"fi";s:7:"Finnish";s:2:"fr";s:6:"French";s:2:"hu";s:9:"Hungarian";s:2:"id";s:10:"Indonesian";s:2:"it";s:7:"Italian";s:2:"ja";s:8:"Japanese";s:2:"ko";s:6:"Korean";s:2:"lt";s:10:"Lithuanian";s:2:"lv";s:7:"Latvian";s:2:"nb";s:9:"Norwegian";s:2:"nl";s:5:"Dutch";s:2:"pl";s:6:"Polish";s:5:"pt-br";s:22:"Portuguese (Brazilian)";s:5:"pt-pt";s:21:"Portuguese (European)";s:2:"ro";s:8:"Romanian";s:2:"ru";s:7:"Russian";s:2:"sk";s:6:"Slovak";s:2:"sl";s:9:"Slovenian";s:2:"sv";s:7:"Swedish";s:2:"tr";s:7:"Turkish";s:2:"uk";s:9:"Ukrainian";s:2:"zh";s:20:"Chinese (simplified)";}' ) );
							
							$languages = get_option( 'VWdeepLlangs', true);
							
					}
					echo esc_html( wp_json_encode( $languages, JSON_PRETTY_PRINT ) );
					?>
					<br><button class="button secondary" type="submit" formmethod="post" formtarget="_vw" formaction="<?php echo esc_url( wp_nonce_url( plugins_url( 'live-support-tickets/server/translate.php?update_languages=videowhisper' ), 'vws_update_translation_languages' ) ); ?>">Update Supported Languages</button>
					<br>This will retrieve latest list of supported languages from DeepL API, if a valid key is available.
					
					<h4>Translation for Solution Features, Pages, HTML5 Videochat</h4>
					Translate solution in different language. Software is composed of applications and integration code (plugin) that shows features on WP pages.
					
					This plugin is translation ready and can be easily translated started from 'pot' file from languages folder. You can translate for own use and also <a href="https://translate.wordpress.org/projects/wp-plugins/live-support-tickets/">contributing translations</a>.
					
					<br>Sample translations for plugin are available in "languages" plugin folder and you can edit/adjust or add new languages using a translation plugin like <a href="https://wordpress.org/plugins/loco-translate/">Loco Translate</a> : From Loco Translate > Plugins > [plugin name],  you can edit existing languages or add new languages.
					<br>You can also start with an automated translator application like Poedit, translate more texts with Google Translate and at the end have a human translator make final adjustments. If you want to contribute translation files, you can contact VideoWhisper support and provide links to new translation files if you want these included in future plugin updates.
					
									<?php
								break;

				case 'remote':
				?>
				<h3>Remote Connect API</h3>
				<p>Allow external VideoWhisper client plugins (<code>ppv-live-webcams</code>, <code>videowhisper-live-streaming-integration</code>) to register contacts, create accounts, and retrieve streaming settings via REST API. This enables one-click onboarding from client plugin admin pages.</p>

				<h4>Enable Remote Connect API</h4>
				<select name="remoteConnectEnabled" id="remoteConnectEnabled">
					<option value="0" <?php selected( $options['remoteConnectEnabled'] ?? 0, 0 ); ?>>Disabled</option>
					<option value="1" <?php selected( $options['remoteConnectEnabled'] ?? 0, 1 ); ?>>Enabled</option>
				</select>
				<br>When enabled, the following REST endpoints become available under <code>/wp-json/video-live-support/v1/remote/</code>.

				<h4>Registration Form</h4>
				<select name="remoteConnectForm" id="remoteConnectForm">
				<?php
				if ( is_array( $options['forms'] ) ) {
					foreach ( $options['forms'] as $fname => $fdef ) {
						echo '<option value="' . esc_attr( $fname ) . '"' . selected( $options['remoteConnectForm'] ?? 'Register', $fname, false ) . '>' . esc_html( $fname ) . '</option>';
					}
				}
				?>
				</select>
				<br>Which form new contacts must fill during remote registration. Configure forms on the <a href="admin.php?page=vw-support&tab=forms">Forms</a> tab. The form should have <code>actions="account"</code> to auto-create an account on confirmation.

				<h4>Account Properties to Expose</h4>
				<input name="remoteConnectProperties" type="text" id="remoteConnectProperties" size="80" maxlength="256" value="<?php echo esc_attr( $options['remoteConnectProperties'] ?? 'streamUrl|notifyUrl|broadcastPin' ); ?>"/>
				<br>Pipe-separated list of extra account property keys, separated by |, to include in <code>/remote/settings</code> responses. Response already includes: <code>vwsAccount, vwsToken, vwsSocket, videowhisperRTMP/HLS/DASH, broadcastPin, playbackPin, rtmpServer, webrtcServer, streamUrl, notifyUrl</code>.

				<h4>Accepted Properties (Push)</h4>
				<input name="remoteConnectAcceptProperties" type="text" id="remoteConnectAcceptProperties" size="80" maxlength="256" value="<?php echo esc_attr( $options['remoteConnectAcceptProperties'] ?? 'streamUrl|notifyUrl|loginURL' ); ?>"/>
				<br>Pipe-separated list of account property keys that client plugins can push via <code>/remote/push</code> from client site to own account on server. Common: <code>streamUrl|notifyUrl|loginURL|restreamURL</code>.

				<h4>Require HTTPS Referrer</h4>
				<select name="remoteRequireHTTPSReferrer" id="remoteRequireHTTPSReferrer">
					<option value="0" <?php selected( $options['remoteRequireHTTPSReferrer'] ?? 0, 0 ); ?>>No</option>
					<option value="1" <?php selected( $options['remoteRequireHTTPSReferrer'] ?? 0, 1 ); ?>>Yes</option>
				</select>
				<br>Reject registration requests that do not come from an HTTPS referrer. Helps ensure client sites use secure connections.

				<h4>Enforce Referrer Matches Website URL</h4>
				<select name="remoteEnforceReferrerMatch" id="remoteEnforceReferrerMatch">
					<option value="0" <?php selected( $options['remoteEnforceReferrerMatch'] ?? 0, 0 ); ?>>No</option>
					<option value="1" <?php selected( $options['remoteEnforceReferrerMatch'] ?? 0, 1 ); ?>>Yes</option>
				</select>
				<br>Reject registration requests where the HTTP referrer domain does not match the <code>client_site_url</code> (Website field). Prevents registrations with a fake website URL.

				<h4>Login PIN Expiration (minutes)</h4>
				<input name="remoteLoginPinExpirationMinutes" type="number" id="remoteLoginPinExpirationMinutes" min="1" max="1440" value="<?php echo esc_attr( intval( $options['remoteLoginPinExpirationMinutes'] ?? 15 ) ); ?>" size="5"/>
				<br>Login emails now contain a <strong>temporary PIN</strong> (not the permanent contact PIN). This controls how long the temporary login PIN remains valid. The PIN is also single-use — it is cleared after successful verification.

				<h4>Remote Token Expiration (days)</h4>
				<input name="remoteTokenExpirationDays" type="number" id="remoteTokenExpirationDays" min="0" max="3650" value="<?php echo esc_attr( intval( $options['remoteTokenExpirationDays'] ?? 30 ) ); ?>" size="5"/>
				<br>After confirmation, the server issues a session token to the client plugin. This controls how long that token remains valid before the client must request a new login PIN. Set to <strong>0</strong> to disable expiration (token never expires).

				<h3>Rate Limits</h3>
				<p><em>Request</em> limits count every attempt from an IP (including failed/invalid ones). <em>Registration</em> limits count only successfully created contacts. This separation means users can correct form mistakes without hitting the registration ceiling.</p>
				<table class="widefat fixed striped" style="width:auto;min-width:580px;">
					<thead><tr><th style="width:260px">Limit</th><th style="width:80px">Value</th><th>Description</th></tr></thead>
					<tbody>
					<tr>
						<td><label for="remoteConnectRequestRateLimit">Registration requests per IP / hour</label></td>
						<td><input name="remoteConnectRequestRateLimit" type="number" id="remoteConnectRequestRateLimit" min="1" max="1000" value="<?php echo esc_attr( intval( $options['remoteConnectRequestRateLimit'] ?? 30 ) ); ?>" size="5"/></td>
						<td>All <code>/remote/register</code> attempts per IP, including failed ones. Increase if users hit this limit while correcting form errors during testing or development.</td>
					</tr>
					<tr>
						<td><label for="remoteConnectRateLimit">Successful registrations per IP / hour</label></td>
						<td><input name="remoteConnectRateLimit" type="number" id="remoteConnectRateLimit" min="1" max="100" value="<?php echo esc_attr( intval( $options['remoteConnectRateLimit'] ?? 5 ) ); ?>" size="5"/></td>
						<td>New contacts actually created per IP. Only counted on successful insert.</td>
					</tr>
					<tr>
						<td><label for="remoteLoginRateLimitIP">Login PIN requests per IP / hour</label></td>
						<td><input name="remoteLoginRateLimitIP" type="number" id="remoteLoginRateLimitIP" min="1" max="100" value="<?php echo esc_attr( intval( $options['remoteLoginRateLimitIP'] ?? 10 ) ); ?>" size="5"/></td>
						<td>Login PIN emails sent per IP per hour. Prevents email sending abuse.</td>
					</tr>
					<tr>
						<td><label for="remoteReminderRateLimitIP">Account reminders per IP / hour</label></td>
						<td><input name="remoteReminderRateLimitIP" type="number" id="remoteReminderRateLimitIP" min="1" max="100" value="<?php echo esc_attr( intval( $options['remoteReminderRateLimitIP'] ?? 5 ) ); ?>" size="5"/></td>
						<td>Reminder requests per IP per hour.</td>
					</tr>
					<tr>
						<td><label for="remoteReminderRateLimitAccount">Reminders per account / hour</label></td>
						<td><input name="remoteReminderRateLimitAccount" type="number" id="remoteReminderRateLimitAccount" min="1" max="20" value="<?php echo esc_attr( intval( $options['remoteReminderRateLimitAccount'] ?? 3 ) ); ?>" size="5"/></td>
						<td>Reminder emails per account name per hour. Prevents spamming the registered email.</td>
					</tr>
					<tr>
						<td><label for="downloadsRateLimit">Downloads requests per IP / hour</label></td>
						<td><input name="downloadsRateLimit" type="number" id="downloadsRateLimit" min="1" max="1000" value="<?php echo esc_attr( intval( $options['downloadsRateLimit'] ?? 100 ) ); ?>" size="5"/></td>
						<td>Maximum <code>/downloads</code> API requests per IP per hour. Includes both authenticated and unauthenticated attempts.</td>
					</tr>
					</tbody>
				</table>

				<h4>Current Rate Limit Counters</h4>
				<?php
				global $wpdb;
				$rl_rows = $wpdb->get_results(
					"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '_transient_vws_rc_%' ORDER BY option_name",
					ARRAY_A
				);
				if ( empty( $rl_rows ) ) {
					echo '<p><em>' . esc_html__( 'No active rate limit counters.', 'live-support-tickets' ) . '</em></p>';
				} else {
					$type_map = array(
						'vws_rc_req_'         => 'Registration requests',
						'vws_rc_reg_'         => 'Successful registrations',
						'vws_rc_login_ip_'    => 'Login PINs',
						'vws_rc_remind_ip_'   => 'Reminders (IP)',
						'vws_rc_remind_acct_' => 'Reminders (account)',
					);
					echo '<table class="widefat fixed striped" style="width:auto;min-width:420px;"><thead><tr><th>Type</th><th>Hash (IP/name)</th><th>Count</th></tr></thead><tbody>';
					foreach ( $rl_rows as $row ) {
						$key   = str_replace( '_transient_', '', $row['option_name'] );
						$label = esc_html( $key );
						$hash  = '';
						foreach ( $type_map as $prefix => $lname ) {
							if ( strpos( $key, $prefix ) === 0 ) {
								$label = esc_html( $lname );
								$hash  = substr( $key, strlen( $prefix ) );
								break;
							}
						}
						echo '<tr><td>' . esc_html( $label ) . '</td><td><code>' . esc_html( $hash ) . '</code></td><td>' . esc_html( $row['option_value'] ) . '</td></tr>';
					}
					echo '</tbody></table>';
					echo '<p>' . count( $rl_rows ) . ' ' . esc_html__( 'active counter(s). Counters expire automatically after 1 hour.', 'live-support-tickets' ) . '</p>';
				}
				?>
				<?php
				$_rl_clear_url = wp_nonce_url(
					add_query_arg( 'vws_action', 'clear_rate_limits', admin_url( 'admin.php?page=vw-support&tab=remote' ) ),
					'vws_clear_rate_limits'
				);
				?>
				<p>
					<a href="<?php echo esc_url( $_rl_clear_url ); ?>" class="button button-secondary"
						onclick="return confirm('<?php echo esc_js( __( 'Clear all rate limit counters? Previously rate-limited IPs will be able to submit again immediately.', 'live-support-tickets' ) ); ?>')">
						<?php esc_html_e( 'Clear All Rate Limits', 'live-support-tickets' ); ?>
					</a>
				</p>

				<h4>API Endpoints Reference</h4>
				<table class="widefat fixed striped">
					<thead><tr><th>Endpoint</th><th>Method</th><th>Auth</th><th>Purpose</th></tr></thead>
					<tbody>
					<tr><td><code>/remote/config</code></td><td>GET</td><td>None</td><td>Returns site info, form definition, field definitions</td></tr>
					<tr><td><code>/remote/register</code></td><td>POST</td><td>Rate-limited</td><td>Create contact + submit form fields → sends email PIN</td></tr>
					<tr><td><code>/remote/confirm</code></td><td>POST</td><td>contact_id + pin</td><td>Verify email PIN → triggers account creation → returns settings</td></tr>
					<tr><td><code>/remote/login</code></td><td>POST</td><td>Rate-limited</td><td>Send login PIN to existing contact by email</td></tr>
					<tr><td><code>/remote/accounts</code></td><td>POST</td><td>contact_id + pin</td><td>List accounts for authenticated contact</td></tr>
					<tr><td><code>/remote/settings</code></td><td>POST</td><td>account token</td><td>Get full account settings (JSON)</td></tr>
					<tr><td><code>/remote/push</code></td><td>POST</td><td>account token</td><td>Push local settings to account properties</td></tr>
					<tr><td><code>/remote/reminder</code></td><td>POST</td><td>Rate-limited</td><td>Send login PIN to the contact that owns an account (by domain name)</td></tr>
					</tbody>
				</table>

				<h4>Client Plugin Integration</h4>
				<p>Client plugins should use these endpoints from their server-side PHP code via <code>wp_remote_post()</code>. The base URL for API calls is:</p>
				<input type="text" value="<?php echo esc_attr( rest_url( 'video-live-support/v1/remote/' ) ); ?>" readonly size="80" onclick="this.select();" />
				<br>Configure this URL in client plugins as the <strong>Remote Connect URL</strong> (default: <code>https://consult.videowhisper.com</code>).

				<?php
				break;

				case 'logs':
				?>
				<h3>Logs</h3>

				<h4>Log Level</h4>
				<select name="logLevel" id="logLevel">
					<option value="0" <?php if ( $options['logLevel'] == 0 ) echo 'selected'; ?>>0. None</option>
					<option value="1" <?php if ( $options['logLevel'] == 1 ) echo 'selected'; ?>>1. Errors</option>
					<option value="2" <?php if ( $options['logLevel'] == 2 ) echo 'selected'; ?>>2. Warnings</option>
					<option value="3" <?php if ( $options['logLevel'] == 3 ) echo 'selected'; ?>>3. Notice</option>
					<option value="4" <?php if ( $options['logLevel'] == 4 ) echo 'selected'; ?>>4. Info</option>
					<option value="5" <?php if ( $options['logLevel'] == 5 ) echo 'selected'; ?>>5. Debug</option>
				</select>
				<br>Each level includes previous levels.

				<h4>Log Days</h4>
				<input type="text" name="logDays" id="logDays" value="<?php echo esc_attr( $options['logDays'] ); ?>" size="5" />
				<br>Number of days to keep log files.
				<?php
				submit_button();
				?>

				<h4>Log Path</h4>
				<input type="text" name="logPath" id="logPath" value="<?php echo esc_attr( $options['logPath'] ); ?>" size="100" />
				<br>Path to store log files. Make sure this is writable by PHP and not accessible from web.
				
				<h4>Today's Log</h4>
				<?php
				$dir = $options['logPath'];
				if ( !file_exists( $dir ) ) wp_mkdir_p( $dir );
			
				$logFile = $dir . '/' . gmdate( 'Y-m-d' ) . '.txt';
				if ( file_exists( $logFile ) )
				{
					//display log file size and content
					$fileSize = filesize( $logFile );
					
					// For large files, show only the last 100 lines to avoid memory issues
					if ( $fileSize > 50000 ) { // 50KB threshold
						$lines = file( $logFile );
						$totalLines = count( $lines );
						$displayLines = array_slice( $lines, -100 ); // Last 100 lines
						$log = implode( '', $displayLines );
						echo '<p><strong>Note:</strong> Showing last 100 lines of ' . esc_html( $totalLines ) . ' total lines due to large file size.</p>';
					} else {
						$log = file_get_contents( $logFile );
					}
					// Display log content - handle any problematic characters
					if (!empty($log)) {
						// For large log files, show last 100 lines only
						if (strlen($log) > 50000) {
							$lines = explode("\n", $log);
							$totalLines = count($lines);
							$displayLines = array_slice($lines, -100);
							$log = implode("\n", $displayLines);
							echo '<p><strong>Note:</strong> Showing last 100 lines of ' . esc_html( $totalLines ) . ' total lines due to large file size.</p>';
						}
						
						// Remove any non-printable characters except newlines and tabs
						$cleanLog = preg_replace('/[^\x20-\x7E\x09\x0A\x0D]/', '', $log);
						
						// Simple escape for textarea display
						$logoutput = htmlspecialchars($cleanLog, ENT_QUOTES, 'UTF-8', false);
						
						if (!empty($logoutput)) {
							echo '<textarea rows="20" cols="120" readonly>' . esc_textarea( $log ) . '</textarea>'; 
						} else {
							// Last resort - show first 1000 characters as hex dump for debugging
							echo '<p>Log contains binary/problematic data. First 1000 characters as text:</p>';
							echo '<textarea rows="10" cols="120" readonly>' . esc_textarea( substr( $log, 0, 1000 ) ) . '</textarea>';
						}
					} else {
						echo 'Log output error. Log data: ' . esc_html( strlen($log) ) . ' bytes';
					}

					echo '<br/>' . esc_html($logFile);
					echo ' ' . esc_html( number_format($fileSize) ) . ' bytes';

				}
				else
				{
					echo 'Log file not found: ' . esc_html($logFile);
				}

				$logFile = $dir .  '/' . gmdate( 'Y-m-d', strtotime( '-1 days' ) ). '.txt';
				?>
				<h4>Yesterday's Log</h4>
				<?php 
				if ( file_exists( $logFile ) )
				{
					$log = file_get_contents( $logFile );
					echo '<textarea rows="10" cols="100" readonly>' . esc_html($log) . '</textarea>';
					echo '<br/>' . esc_html( $logFile );
				}
				else
				{
					echo 'Log file not found: ' . esc_html( $logFile );
				}

				//read log cleanup time from a file logCleanup.txt
				$logCleanupFile = $options['logPath'] . '/logCleanup.txt';
				$logCleanupTime = 0;
				if ( file_exists( $logCleanupFile ) )
				{
					$logCleanupTime = file_get_contents( $logCleanupFile );
				}	

				//cleanup logs if not done in the last hour
				if ( $logCleanupTime < time() - 60 * 60 )
				{
				//delete files in the log directory older than logDays days ago
				$files = glob( $options['logPath'] . '/*' );
				$count = 0;
				$countDeleted = 0;
				foreach ( $files as $file )
				{
					if ( is_file( $file ) )
					{
						$count ++; 
						if ( filemtime( $file ) < time() - 60 * 60 * 24 * $options['logDays'] )
						{
							wp_delete_file( $file );
							$countDeleted++;

						}
					}
				}
				echo '<p>Cleanup: Found ' . esc_html( $count ) . ' log files.</p>';
				if ($countDeleted) echo '<p>Deleted ' . esc_html( $countDeleted ) . ' log files out of ' . esc_html( $count ) . '.</p>';

				//update log cleanup time in a file logCleanup.txt
				file_put_contents( $logCleanupFile, time() );
				} else echo '<p>Logs cleanup done at: ' . esc_html( gmdate( 'Y-m-d H:i:s', $logCleanupTime ) ) . '</p>';

				echo '<p>Find all logs at ' . esc_html( $options['logPath'] ) . '/ </p>';
				
				?>
				<h4>Counters</h4>
				<?php
				echo wp_kses_post( self::updateCounters( $options, 0, true ) );

				$orphaned_data = self::adminOrphanedDataCounters();
				$orphaned_total = array_sum( wp_list_pluck( $orphaned_data, 'count' ) );
				?>
				<h4><?php esc_html_e( 'Orphaned Data', 'live-support-tickets' ); ?></h4>
				<p>
					<?php esc_html_e( 'Read-only integrity counters for local CRM tables. Some categories overlap and no data is modified by this report.', 'live-support-tickets' ); ?>
				</p>
				<p>
					<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=vw-support-ticket-admin' ) ); ?>">
						<?php esc_html_e( 'Open Ticket Admin', 'live-support-tickets' ); ?>
					</a>
				</p>
				<table class="widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Data issue', 'live-support-tickets' ); ?></th>
							<th style="width:100px;"><?php esc_html_e( 'Count', 'live-support-tickets' ); ?></th>
							<th><?php esc_html_e( 'Description', 'live-support-tickets' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $orphaned_data as $orphaned_item ) : ?>
							<tr>
								<td><?php echo esc_html( $orphaned_item['label'] ); ?></td>
								<td>
									<?php if ( $orphaned_item['error'] ) : ?>
										<strong style="color:#b32d2e;"><?php esc_html_e( 'Error', 'live-support-tickets' ); ?></strong>
									<?php else : ?>
										<strong style="color:<?php echo $orphaned_item['count'] ? '#b32d2e' : '#008a20'; ?>;">
											<?php echo esc_html( number_format_i18n( $orphaned_item['count'] ) ); ?>
										</strong>
									<?php endif; ?>
								</td>
								<td>
									<?php echo esc_html( $orphaned_item['description'] ); ?>
									<?php if ( $orphaned_item['error'] ) : ?>
										<br><code><?php echo esc_html( $orphaned_item['error'] ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p>
					<strong><?php esc_html_e( 'Sum of counters:', 'live-support-tickets' ); ?></strong>
					<?php echo esc_html( number_format_i18n( $orphaned_total ) ); ?>
					<small><?php esc_html_e( '(not a unique row count because categories can overlap)', 'live-support-tickets' ); ?></small>
				</p>
				<?php

				//list functions hooked to 'redirect_login' action
				echo '<h4>Hooks</h4>';
				echo '<p>Hooks to login_redirect action:</p>';
				echo '<ul>';
				
				// Check if redirect_login hook exists in global filter array
				if (isset($GLOBALS['wp_filter']['login_redirect'])) {
					$hooks_obj = $GLOBALS['wp_filter']['login_redirect'];
					
					// Get all priority levels
					$priorities = array_keys($hooks_obj->callbacks);
					
					foreach ($priorities as $priority) {
						$hooks = $hooks_obj->callbacks[$priority];
						
						foreach ($hooks as $hook) {
							$function = $hook['function'];
							$name = '';
							
							if (is_string($function)) {
								$name = $function;
							} elseif (is_array($function)) {
								if (is_object($function[0])) {
									$name = get_class($function[0]) . '::' . $function[1];
								} else {
									$name = $function[0] . '::' . $function[1];
								}
							} elseif ($function instanceof Closure) {
								$name = 'Anonymous function';
							}
							
							if ($name) {
								echo '<li>' . esc_html($name) . ' (priority: ' . esc_html($priority) . ')</li>';
							}
						}
					}
				} else {
					echo '<li>No hooks found for login_redirect action</li>';
				}
				
				echo '</ul>';

				break;
				case 'accounts':
				?>
				<h3>Accounts</h3>
				<p>Registration form: Form action 'account' will create an account, with name field based on domain from Website form field (max 32 chars), a generated token string, planId 1, contactId field with contact id, created field with creation time. All form fields will be included in meta.</p>

				<?php
					if ($_GET['apitest'] ?? false) {

						$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
						if ( ! wp_verify_nonce( $nonce, 'vwsec' ) )
						{
							echo 'Invalid nonce!';
							exit;
						}
	
						echo '<h4>Accounts API Test</h4>';
						echo 'Calling ' . esc_html( $options['accountsAPI'] ?? '' ) . '<br>';
						if ($options['accountsAPI'] ?? false) echo wp_kses_post( self::updateAccountsAPI( $options ) );
						else echo 'No API URL set.';
					}
				?>

				<h4>Database Server</h4>
				<input type="text" name="accounts_host" id="accounts_host" value="<?php echo esc_attr( $options['accounts_host'] ); ?>" size="30" />
				<br> For access to a remote MySQL server, that server needs to allow incoming connections in Firewall and Remote MySQL access for this host. 
				<?php
				$host = gethostname();
				$ip = gethostbyname( $host );
				echo 'Host: ' . esc_html( $host ) . ' / ' . esc_html( $ip );
				?>

				<h4>Database Port</h4>
				<input type="text" name="accounts_port" id="accounts_port" value="<?php echo esc_attr( $options['accounts_port'] ); ?>" size="30" />

				<h4>Database User</h4>
				<input type="text" name="accounts_user" id="accounts_user" value="<?php echo esc_attr( $options['accounts_user'] ); ?>" size="30" />

				<h4>Database Password</h4>
				<input type="text" name="accounts_pass" id="accounts_pass" value="<?php echo esc_attr( $options['accounts_pass'] ); ?>" size="30" />

				<h4>Database Name</h4>
				<input type="text" name="accounts_db" id="accounts_db" value="<?php echo esc_attr( $options['accounts_db'] ?? '' ); ?>" size="30" />

				<div id="vws-property-settings">
				<h3><?php esc_html_e( 'Structured property fields', 'live-support-tickets' ); ?></h3>
				<p><?php esc_html_e( 'One property per line: key|type. Types: text, number, boolean, json. Leaving a field empty removes it only when edited. Download access keys are added automatically from the Downloads catalog.', 'live-support-tickets' ); ?></p>
				<label for="accountPropertyFields"><strong><?php esc_html_e( 'Account properties', 'live-support-tickets' ); ?></strong></label><br>
				<textarea id="accountPropertyFields" name="accountPropertyFields" rows="8" cols="70"><?php echo esc_textarea( $options['accountPropertyFields'] ); ?></textarea><br>
				<label for="planPropertyFields"><strong><?php esc_html_e( 'Account plan properties', 'live-support-tickets' ); ?></strong></label><br>
				<textarea id="planPropertyFields" name="planPropertyFields" rows="8" cols="70"><?php echo esc_textarea( $options['planPropertyFields'] ); ?></textarea><br>
				<label for="organizationPlanPropertyFields"><strong><?php esc_html_e( 'Organization plan properties', 'live-support-tickets' ); ?></strong></label><br>
				<textarea id="organizationPlanPropertyFields" name="organizationPlanPropertyFields" rows="4" cols="70"><?php echo esc_textarea( $options['organizationPlanPropertyFields'] ); ?></textarea>
				</div>

				<h4>Accounts Limit</h4>
				<input type="text" name="accountsLimit" id="accountsLimit" value="<?php echo esc_attr( $options['accountsLimit'] ); ?>" size="5" />
				<br>Maximum number of accounts a contact can register, if not defined by organization plan. Set 0 for unlimited.

				<h4>Default Organization Plan Id</h4>
				<input type="text" name="defaultOrganizationPlanId" id="defaultOrganizationPlanId" value="<?php echo esc_attr( $options['defaultOrganizationPlanId'] ?? 1 ); ?>" size="5" />
				<br>Default organization plan ID assigned when auto-creating organizations for contacts. Default: 1.

				<h4>Accounts API</h4>
				<input type="text" name="accountsAPI" id="accountsAPI" value="<?php echo esc_attr( $options['accountsAPI'] ?? '' ); ?>" size="128" />
				<br>URL to call after a new account is created. Ex: https://yourServer.com:3000
				<br>After saving, you can<a href="<?php echo esc_url( wp_nonce_url('admin.php?page=vw-support&tab=accounts&apitest=1', 'vwsec') ) ?>">Test Account Update</a>.

				<h4>Accounts API Key</h4>
				<input type="text" name="accountsAPIkey" id="accountsAPIkey" value="<?php echo esc_attr( $options['accountsAPIkey'] ); ?>" size="128" />
				<br>API key to use when calling API URL (to be included as ?apikey=YOUR_API_KEY).

				<h4>Enforce API SSL</h4>
				<select name="apiSSL" id="apiSSL">
					<option value="0" <?php selected( $options['apiSSL'], 0 ); ?>>Disable</option>
					<option value="1" <?php selected( $options['apiSSL'], 1 ); ?>>Enable</option>
				</select>
				<br>If SSL is not configured for your setups, you can disable CURLOPT_SSL_VERIFYPEER to test. Could result in man in the middle attacks.

				<h4>Accounts RTMP</h4>
				<input type="text" name="accountsRTMP" id="accountsRTMP" value="<?php echo esc_attr( $options['accountsRTMP'] ); ?>" size="128" />
				<br>RTMP address for broadcasting if included. Ex: rtmp://yourServer.com:1935

				<h4>Accounts HLS</h4>
				<input type="text" name="accountsHLS" id="accountsHLS" value="<?php echo esc_attr( $options['accountsHLS'] ); ?>" size="128" />
				<br>HLS address for playback if included. Ex: https://yourServer.com:3000/hls

				<h4>Accounts DASH</h4>
				<input type="text" name="accountsDASH" id="accountsDASH" value="<?php echo esc_attr( $options['accountsDASH'] ); ?>" size="128" />
				<br>MPEG-DASH address for playback if included. Ex: https://yourServer.com:3000/dash

				<h4>Accounts WebRTC</h4>
				<input type="text" name="accountsWebRTC" id="accountsWebRTC" value="<?php echo esc_attr( $options['accountsWebRTC'] ); ?>" size="128" />
				<br>WebRTC address for WebRTC signaling server if included. Ex: wss://yourServer.com:3000

				<?php

				submit_button();

				//if database name is set, test connection and list tables with row count
				if ($options['accounts_db'] && $options['accounts_host'])
				{
					$accountsDB = new \mysqli($options['accounts_host'], $options['accounts_user'], $options['accounts_pass'], $options['accounts_db'], $options['accounts_port']);
					if ($accountsDB->connect_error) echo '<BR><font color="red">Database connection failed: ' . esc_html( $accountsDB->connect_error ) . '</font>';
					else
					{
						echo '<h4><font color="green">Database Connection Successful</font></h4>';

						//list last 5 rows added (by id) from accounts table, with fields: name, token, planId, contactId, properties, meta
						$accounts = $accountsDB->query("SELECT * FROM accounts ORDER BY id DESC LIMIT 10");
						if ($accounts)
						{
							echo "<h4>Last 10 Accounts</h4>";
							echo "<table><tr><th>id</th><th>name</th><th>token</th><th>planId</th><th>contactId</th><th>properties</th><th>meta</th></tr>";
							while ($account = $accounts->fetch_assoc())
							{
								echo "<tr>";
									echo "<td>" . esc_html($account['id']) . "</td>";
									echo "<td>" . esc_html($account['name']) . "</td>";
									echo "<td>" . esc_html($account['token']) . "</td>";
									echo "<td>" . esc_html($account['planId']) . "</td>";
									echo "<td>" . esc_html($account['contactId']) . "</td>";
									echo "<td>" . esc_html($account['properties']) . "</td>";
									echo "<td><small>" . esc_html($account['meta']) . "</small></td>";
								echo "</tr>";
							}
							echo "</table>";
						}

						
						//list tables, columns, row count
						$tables = $accountsDB->query("SHOW TABLES");
						if ($tables)
						{
							while ($table = $tables->fetch_row())
							{
								$table = $table[0];
								$columns = $accountsDB->query("SHOW COLUMNS FROM $table");
								$columns = $columns->fetch_all(MYSQLI_ASSOC);

								$rows = $accountsDB->query("SELECT COUNT(*) FROM $table");
								$rows = $rows->fetch_row();
								$rows = $rows[0];

								echo '<h4>' . esc_html($table).'('. esc_html($rows) . ' rows)</h4>';
								echo "<table><tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
								foreach ($columns as $column)
								{
									echo "<tr>";
									foreach ($column as $key => $value) echo "<td>" . esc_html($value) . "</td>";
									echo "</tr>";
								}
								echo "</table>";
							}
						}			
					}
				}
					break;

				case 'forms':
					$options['fieldsConfig'] = stripslashes( $options['fieldsConfig'] );
					$options['formsConfig'] = stripslashes( $options['formsConfig'] );

				?>
				<h3>Forms</h3>
				Define custom fields that can be filled per contact with a form or per new conversation (custom fields per department). Forms can be displayed with shortcode [videowhisper_support params="form: 'Form Name'"] and will enable contacts to fill fields and update these later.

				<h4>Fields / Questions</h4>
				<textarea name="fieldsConfig" id="fieldsConfig" cols="100" rows="12"><?php echo esc_textarea( $options['fieldsConfig'] ); ?></textarea>
				<BR>Save to setup. Configure fields as sections with parameters "type" (text/textarea/select/toggle), "instructions", "options" (values separated by |).
				<br>If a value  contains any non-alphanumeric characters it needs to be enclosed in double-quotes ("").
				<br>Default Settings:<br><textarea readonly cols="100" rows="5"><?php echo esc_textarea( $optionsDefault['fieldsConfig'] ); ?></textarea>
				<BR>Parsed fields configuration (should be an array or arrays):<BR>
				<?php
							if ( $options['fieldsConfig'] && !$options['fields'] )
							{
								echo '<br><b>Warning: No values, probably syntax error. Please review & correct.</b>';
							}
							echo esc_html( wp_json_encode( $options['fields'], JSON_PRETTY_PRINT ) );
							?>
										<BR>Serialized:<BR>
				<?php

						echo esc_html( serialize( $options['fields'] ) );
			?>

			<h4>Contact Forms</h4>
						<textarea name="formsConfig" id="formsConfig" cols="100" rows="12"><?php echo esc_textarea( $options['formsConfig'] ); ?></textarea>
						<BR>Save to setup. Configure forms as sections with parameters "fields" (list of field names separated by |), "instructions", "unconfirmed", "terms", "done", "doneUrl", "gtag", "gtagView".
						<BR>Registration forms: Parameter "actions" can include "account" to create an account (see Accounts section</a>). Ex: actions="account"
							<br>If a value  contains any non-alphanumeric characters it needs to be enclosed in double-quotes ("").
							<br>Default Settings:<br><textarea readonly cols="100" rows="5"><?php echo esc_textarea( $optionsDefault['formsConfig'] ); ?></textarea>
							<BR>Parsed fields configuration (should be an array or arrays):<BR>
							<?php
										if ( $options['formsConfig'] && !$options['forms'] )
										{
											echo '<br><b>Warning: No values, probably syntax error. Please review & correct.</b>';
										}
										echo esc_html( wp_json_encode( $options['forms'], JSON_PRETTY_PRINT ) );
										?>
													<BR>Serialized:<BR>
									<?php

									echo esc_html( serialize( $options['forms'] ) );

					break;

				case 'wiki':
				?>
				<h3>Support Wiki</h3>
				<p>Hierarchical CRM/business knowledge for agents, support representatives, admin tools, and public visitors.</p>

				<h4>Public Slug</h4>
				<input type="text" name="wikiSlug" id="wikiSlug" value="<?php echo esc_attr( $options['wikiSlug'] ?? 'support-wiki' ); ?>" size="40" />
				<br>URL slug for wiki pages. The post type key remains <code>vws_wiki</code> for integrations; this only changes frontend permalinks.

				<h4>Agentic Markdown Browsing</h4>
				<select name="wikiAgenticBrowsing" id="wikiAgenticBrowsing">
				  <option value="0" <?php echo empty( $options['wikiAgenticBrowsing'] ) ? 'selected' : ''; ?>>Disabled</option>
				  <option value="1" <?php echo ! empty( $options['wikiAgenticBrowsing'] ) ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Expose raw markdown wiki pages at <code>/wiki-md/...</code> and add an Agentic Markdown link at the bottom of public wiki pages.
				<br>Local links between wiki pages are rewritten to the markdown endpoint so agents can keep browsing in markdown.

				<?php
				$wiki_token = self::wiki_get_token( true );
				$wiki_token_url = add_query_arg( self::WIKI_TOKEN_PARAM, rawurlencode( $wiki_token ), home_url( '/' . self::WIKI_MD_ROUTE . '/' ) );
				?>
				<h4>Wiki Token</h4>
				<input type="text" id="wikiTokenDisplay" value="<?php echo esc_attr( $wiki_token ); ?>" size="72" readonly onclick="this.select();" autocomplete="off" />
				<button type="submit" name="vws_rotate_wiki_token" value="1" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Rotate the wiki token? Existing shared markdown links that use the current token will stop working.', 'live-support-tickets' ) ); ?>')"><?php esc_html_e( 'Rotate Token', 'live-support-tickets' ); ?></button>
				<br>Use this token only for trusted agent tools. It enables markdown access to internal published/private wiki pages when added as <code>?wiki_token=...</code>.
				<p>
					<label for="wikiTokenUrl"><strong><?php esc_html_e( 'Markdown Index URL', 'live-support-tickets' ); ?></strong></label><br>
					<input type="text" id="wikiTokenUrl" value="<?php echo esc_attr( $wiki_token_url ); ?>" size="100" readonly onclick="this.select();" autocomplete="off" />
				</p>

				<h4>Manage Wiki</h4>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=vw-support-wiki' ) ); ?>">Browse Wiki</a>
					<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=vws_wiki' ) ); ?>">Wiki Edit</a>
					<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=vws_wiki' ) ); ?>">Add Wiki Page</a>
				</p>
				<p>
					Each wiki page supports parent/child ordering, categories, tags, normal WordPress content, and the Agentic Wiki box with <code>agentic_excerpt</code> and <code>agentic_content</code>. If normal content is empty, the page renders the markdown from agentic content with <code>[videowhisper_support_markdown]</code> compatible parsing.
				</p>
				<p>
					Public pages are visible to visitors. Internal pages are hidden from visitors and exposed to administrators and admin tools, including Site Manager context.
				</p>

				<h4>CRM Context for Site Manager</h4>
				<textarea name="crmContext" id="crmContext" cols="100" rows="6"><?php echo esc_textarea( $options['crmContext'] ?? $optionsDefault['crmContext'] ?? '' ); ?></textarea>
				<br>Instructions exposed to VideoWhisper Site Manager CRM tools and stats so agents know how to use wiki content and write support replies.
				<br>This setting lives here because it is closely related to support wiki guidance and agent context.
				<br>Default:<br><textarea readonly cols="100" rows="6"><?php echo esc_textarea( $optionsDefault['crmContext'] ?? '' ); ?></textarea>
				<?php
					break;

				case 'micropayments':
				?>
				<h3>MicroPayments</h3>
				Integration with <a href="https://ppvscript.com/micropayments/">MicroPayments</a> plugin provides monetization options: clients pay to open conversations and send questions.
				<br>MicroPayments plugin:
				<?php
				if (!class_exists( 'VWpaidMembership' )) echo 'If you want to use this functionality, <a href="plugin-install.php?s=videowhisper+micropayments&tab=search&type=term">install and activate the MicroPayments plugin</a>.';
				else echo 'Detected.';
				?>

				<h4>Paid Conversations</h4>
				<select name="micropayments" id="micropayments">
				  <option value="0" <?php echo !$options['micropayments'] ? 'selected' : ''; ?>>Disabled</option>
				  <option value="users" <?php echo $options['micropayments'] == 'users' ? 'selected' : ''; ?>>Users</option>
				  <option value="all" <?php echo $options['micropayments'] == 'all' ? 'selected' : ''; ?>>All</option>
				</select>
				<br>Paid conversations can be enabled by default to conversation requests for frontend Users (creators) or for All conversations (including addressed to backend support).

				<h4>Representative Revenue Share</h4>
				<select name="micropaymentsShare" id="micropaymentsShare">
				<option value="0" <?php echo !$options['micropaymentsShare'] ? 'selected' : ''; ?>>Disabled</option>
				<option value="1" <?php echo $options['micropaymentsShare'] == '1' ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Revenue share can be enabled to split payments between multiple representatives in a conversation, after site takes own share. If disabled only the "creator" receives payment. 
				<br>When any representative answers, all representatives get paid. Payment is provided by client that opens conversation and sends messages. Messages can be sent (and paid) by different clients that were added as contacts to conversation.

				<h4>Conversation Request Cost</h4>
				<input name="micropaymentsConversation" type="text" id="micropaymentsConversation" size="10" maxlength="10" value="<?php echo esc_attr( $options['micropaymentsConversation'] ); ?>"/>
				<BR>Cost to request a new conversation. Includes original message/question and additional ones may be charged extra.

				<h4>Additional Message Cost</h4>
				<input name="micropaymentsMessage" type="text" id="micropaymentsMessage" size="10" maxlength="10" value="<?php echo esc_attr( $options['micropaymentsMessage'] ); ?>"/>
				<BR>Cost to send an additional message/question in an existing conversation (after first message).

				<h4>Earning Ratio</h4>
				<input name="micropaymentsRatio" type="text" id="micropaymentsRatio" size="10" maxlength="10" value="<?php echo esc_attr( $options['micropaymentsRatio'] ); ?>"/>
				<BR>How much of cost is received by conversation/message recipient. In example a ratio of 0.8 means recipient gets 80% to answer and 20% remains to website.
				<BR>Creator is paid for conversation/messages after replying.

				<h4>Custom Prices</h4>
				Use shortcode [videowhisper_support_micropayments] to display a form that allows selected user types to set custom prices for conversations and messages, that apply for creator conversations.

				<h4>Custom Cost Roles</h4>
				<input name="micropaymentsRoles" type="text" id="micropaymentsRoles" size="100" maxlength="250" value="<?php echo esc_attr( $options['micropaymentsRoles'] ); ?>"/>
				<BR>Comma separated roles allowed to set custom cost for conversations and messages. Ex: <?php echo esc_html( $optionsDefault['micropaymentsRoles'] ); ?>
				
				<h4>Minimum Conversation Cost</h4>
				<input name="micropaymentsConversationMin" type="text" id="micropaymentsConversationMin" size="10" maxlength="10" value="<?php echo esc_attr( $options['micropaymentsConversationMin'] ); ?>"/>
				<BR>Minimum cost for a conversation. Default: <?php echo esc_html( $optionsDefault['micropaymentsConversationMin'] ); ?>

				<h4>Minimum Message Cost</h4>
				<input name="micropaymentsMessageMin" type="text" id="micropaymentsMessageMin" size="10" maxlength="10" value="<?php echo esc_attr( $options['micropaymentsMessageMin'] ); ?>"/>
				<BR>Minimum cost for a message. Default: <?php echo esc_html( $optionsDefault['micropaymentsMessageMin'] ); ?>

				<h4>Maximum Conversation Cost</h4>
				<input name="micropaymentsConversationMax" type="text" id="micropaymentsConversationMax" size="10" maxlength="10" value="<?php echo esc_attr( $options['micropaymentsConversationMax'] ); ?>"/>
				<BR>Maximum cost for a conversation. Default: <?php echo esc_html( $optionsDefault['micropaymentsConversationMax'] ); ?>

				<h4>Maximum Message Cost</h4>
				<input name="micropaymentsMessageMax" type="text" id="micropaymentsMessageMax" size="10" maxlength="10" value="<?php echo esc_attr( $options['micropaymentsMessageMax'] ); ?>"/>
				<BR>Maximum cost for a message. Default: <?php echo esc_html( $optionsDefault['micropaymentsMessageMax'] ); ?>




				<?php
				break;

				case 'integration':
				?>
				<h3>Integration</h3>
				Integration with site content and features.

				<h4>Howdy Menu Label</h4>
				<input name="howdyMenuLabel" type="text" id="howdyMenuLabel" size="40" maxlength="80" value="<?php echo esc_attr( $options['howdyMenuLabel'] ?? $optionsDefault['howdyMenuLabel'] ?? 'Support' ); ?>"/>
				<br>Label for the compact Support section in the top right user menu. Default: <?php echo esc_html( $optionsDefault['howdyMenuLabel'] ?? 'Support' ); ?>

				<h4>Open Conversation Before Confirmation</h4>
				<select name="registerConversation" id="registerConversation">
				<option value="0" <?php echo $options['registerConversation'] ? '' : 'selected'; ?>>Disabled</option>
				<option value="1" <?php echo $options['registerConversation'] ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>This will allow visitors to select a department and submit inquiry before confirming contact, ownership of email. By default it's disabled as it can result in spam conversations being open or users not verifying their contact email (replies will never reach them if contact email is incorrect).
				<br>Until contact is confirmed, conversation will have status Pending (5) and will show at end of list when sorted by status. A special counter for Pending conversations will show in Conversations list.

				<h4>Floating Support Buttons</h4>
				<select name="buttons" id="buttons">
				  <option value="0" <?php echo $options['buttons'] ? '' : 'selected'; ?>>Disabled</option>
				  <option value="1" <?php echo $options['buttons'] ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Show support buttons floating on all pages.

				<h4>Content Report (to Site Support): Content Types</h4>
				<input name="postTypesContent" type="text" id="postTypesContent" size="100" maxlength="250" value="<?php echo esc_attr( $options['postTypesContent'] ); ?>"/>
				<BR>Shows a Report button on content pages, to report that content to site support. Comma separated content/post types. Ex: page, post, video, picture, download

				<h4>Contact Author (Creator): Content Types</h4>
				<input name="postTypesAuthor" type="text" id="postTypesAuthor" size="100" maxlength="250" value="<?php echo esc_attr( $options['postTypesAuthor'] ); ?>"/>
				<BR>Shows a Contact button on content pages, to contact content author (creator). Leave empty to disable. Comma separated content/post types. Ex: page, post, video, picture, download

				<h4>Content Button Position</h4>
				<select name="buttonsPosition" id="buttonsPosition">
				  <option value="after" <?php echo $options['buttonsPosition'] ? '' : 'selected'; ?>>After (Bottom)</option>
				  <option value="before" <?php echo $options['buttonsPosition'] ? 'selected' : ''; ?>>Before (Top)</option>
				</select>
				<br>Show content buttons before (on top) or after content (bottom).

				<h4>Creator User Roles for BuddyPress Contact</h4>
				<input name="rolesCreator" type="text" id="rolesCreator" size="100" maxlength="250" value="<?php echo esc_attr( $options['rolesCreator'] ); ?>"/>
				<BR>Comma separated roles allowed to be contacted from their BuddyPress profile. Ex: administrator, editor, author, contributor, performer, creator, studio
				<br>Leave empty to allow anybody or only an inexistent role (none) to disable for all.

				<h4>Representative User Roles</h4>
				<input name="rolesRepresentative" type="text" id="rolesRepresentative" size="100" maxlength="250" value="<?php echo esc_attr( $options['rolesRepresentative'] ?? $optionsDefault['rolesRepresentative'] ?? '' ); ?>"/>
				<BR>Comma separated WordPress roles treated as support representatives for login and backend access checks. Existing CRM contacts marked as representative are also allowed.
				<br>Default: administrator, editor

				<h4>Register WP User for Each Contact</h4>
				<select name="registerUser" id="registerUser">
				  <option value="0" <?php echo $options['registerUser'] ? '' : 'selected'; ?>>Disabled</option>
				  <option value="1" <?php echo $options['registerUser'] ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Register & login a WordPress user on contact confirmation. WP also sends an email with link to reset password.
				<br>Registration provides extra security, easier access to previous tickets and may be used for more advanced member features.
				<br>Do NOT enable on websites that already include advanced signup forms or registration options.

				<h4>Disable Password Recovery and New User Notification Emails</h4>
				<select name="disablePasswordRecoveryNotifications" id="disablePasswordRecoveryNotifications">
				  <option value="0" <?php echo empty( $options['disablePasswordRecoveryNotifications'] ) ? 'selected' : ''; ?>>Disabled</option>
				  <option value="1" <?php echo ! empty( $options['disablePasswordRecoveryNotifications'] ) ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Disables standard WordPress password recovery for regular users and suppresses the automatic new-account notification email sent when Live Support creates a WordPress user.
				<br>Administrators and representative users can still use normal password recovery.

				<h4>Redirect to Support Page After Login</h4>
				<select name="redirectUser" id="redirectUser">
				  <option value="0" <?php echo $options['redirectUser'] ? '' : 'selected'; ?>>Disabled</option>
				  <option value="1" <?php echo $options['redirectUser'] ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Redirects to the My Conversations page after login when available, otherwise to the main support page. Only use on sites/subsites where support is the main functionality.
				<?php if ($options['redirectUser'] ?? false) echo '<br>Warning: This sets a default redirect after login, but later hooks from other plugins can still override it.'; ?>

				<h4>Contact Login</h4>
				<select name="contactLogin" id="contactLogin">
				  <option value="0" <?php echo $options['contactLogin'] ? '' : 'selected'; ?>>Disabled</option>
				  <option value="1" <?php echo $options['contactLogin'] ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Enable login by message to contact. Do not enable if already using frontend login from a different plugin (i.e. PaidVideochat) to avoid conflicts.

				<h4>Frontend Register/Login URLs</h4>
				<select name="frontendURLs" id="frontendURLs">
				  <option value="0" <?php echo $options['frontendURLs'] ? '' : 'selected'; ?>>Disabled</option>
				  <option value="1" <?php echo $options['frontendURLs'] ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Enable frontend URLs: contact form & contact login (by email link).

				<h4>Disable Standard WordPress Login Form</h4>
				<select name="disableStandardLoginForm" id="disableStandardLoginForm">
				  <option value="0" <?php echo empty( $options['disableStandardLoginForm'] ) ? 'selected' : ''; ?>>Disabled</option>
				  <option value="1" <?php echo ! empty( $options['disableStandardLoginForm'] ) ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Redirect regular users away from wp-login.php to the frontend support login page. Administrators and representatives keep normal backend login access.

				<h4>Disable wp-admin Access for Regular Users</h4>
				<select name="disableUserAdminAccess" id="disableUserAdminAccess">
				  <option value="0" <?php echo empty( $options['disableUserAdminAccess'] ) ? 'selected' : ''; ?>>Disabled</option>
				  <option value="1" <?php echo ! empty( $options['disableUserAdminAccess'] ) ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Redirect logged-in users away from wp-admin unless they are administrators or support representatives.

				<h4>FansPaysite Theme Integration</h4>
				<label>
					<input name="fanspaysiteIntegration" type="checkbox" id="fanspaysiteIntegration" value="1" <?php checked( 1, $options['fanspaysiteIntegration'] ?? 1 ); ?> />
					Enable FansPaysite theme integration when detected
				</label>
				<br>When enabled and the FansPaysite theme is active, the plugin will:
				<ul style="list-style:disc;margin-left:20px">
					<li>Sync dark/light mode with the visitor's FansPaysite theme preference (user meta or cookie).</li>
					<li>Use FansPaysite CSS color tokens (<code>--fanspaysite-background-color</code>, etc.) for the support container.</li>
					<li>Reuse FansPaysite's shared Fomantic UI component handles instead of loading the full bundle (~1.6 MB → ~300 KB + small extras).</li>
					<li>Load plugin-specific Fomantic extras (<code>icon</code>, <code>input</code>, <code>loader</code>, etc.) individually from jsDelivr CDN.</li>
				</ul>
				Disable only if you need independent styling or are experiencing CSS conflicts with FansPaysite.
				<?php if ( ! function_exists( 'fanspaysite_get_current_theme_mode' ) ) : ?>
				<br><em>FansPaysite theme is not currently active — this setting has no effect.</em>
				<?php endif; ?>

				<h4>CRM Context for Site Manager</h4>
				<textarea name="crmContext" id="crmContext" cols="100" rows="6"><?php echo esc_textarea( $options['crmContext'] ?? $optionsDefault['crmContext'] ?? '' ); ?></textarea>
				<br>Instructions exposed to VideoWhisper Site Manager CRM tools and stats so agents understand how to write support messages.
				<br>This setting is also available from the Wiki tab, where support knowledge and agent guidance are managed together.
				<br>Default:<br><textarea readonly cols="100" rows="6"><?php echo esc_textarea( $optionsDefault['crmContext'] ?? '' ); ?></textarea>

				<h4>Interface Class(es)</h4>
				<input name="interfaceClass" type="text" id="interfaceClass" size="30" maxlength="128" value="<?php echo esc_attr( $options['interfaceClass'] ); ?>"/>
				<br>Extra class to apply to interface (using Semantic UI). Use inverted when theme uses a dark mode (a dark background with white text) or for contrast. Ex: inverted
				<br>Some common Semantic UI classes: inverted = dark mode or contrast, basic = no formatting, secondary/tertiary = greys, red/orange/yellow/olive/green/teal/blue/violet/purple/pink/brown/grey/black = colors . Multiple classes can be combined, divided by space. Ex: inverted, basic pink, secondary green, secondary

				<h4>Custom CSS</h4>
				<textarea name="customCSS" id="customCSS" cols="100" rows="4"><?php echo esc_textarea( $options['customCSS'] ); ?></textarea>
				<br>Custom CSS to apply to app interface. May include fixes in case theme CSS breaks app interface.
				<br>Default:<br><textarea readonly cols="100" rows="3"><?php echo esc_textarea( $optionsDefault['customCSS'] ); ?></textarea>

				<h4>FullPage Template</h4>
				<select name="fullpageTemplate" id="fullpageTemplate">
				  <option value="0" <?php echo $options['fullpageTemplate'] ? '' : 'selected'; ?>>Disabled</option>
				  <option value="1" <?php echo $options['fullpageTemplate'] ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>The full page template can be is available as template-support.php in plugin folder and can be used with vwtemplate=support GET parameter if enabled. You can leave disabled and configure own template per page, depending on theme capabilities.
				
				<?php
				break;

				case 'departments':

				$options['departmentsConfig'] =  stripslashes( $options['departmentsConfig'] ) ;

				//type: 0 = site, 1 = content site, 2 = content owner, 3 = user; 13 = custom user, 23 = custom user remote site
				?>
				<h3>Departments</h3>

				<h4>Configure Public Departments</h4>
				<textarea name="departmentsConfig" id="departmentsConfig" cols="100" rows="12"><?php echo esc_textarea( $options['departmentsConfig'] ); ?></textarea>
				<br>Department definition includes index number as title [] that will be assigned to tickets, text label and type number referring to usage: 0 = contact site support, 1 = report content to site support, 2 = contact content creator, 3 = contact user).
				<br>Departments are available based on context: types 1,2 show when "content" (post ID) parameter is included and type 3 when "creator" (user ID) is included.
				<br>Departments can show multiple custom fields defined in Forms settings section, divided by |.
				<br>Default Settings:<br><textarea readonly cols="100" rows="6"><?php echo esc_textarea( $optionsDefault['departmentsConfig'] ); ?></textarea>
				<BR>Parsed configuration (should be an array or arrays):<BR>
								<?php
							echo esc_html( wp_json_encode( $options['departments'], JSON_PRETTY_PRINT ) );

							if ( $options['departmentsConfig'] && !$options['departments'] )
							{
								echo '<br><b>Warning: Configuration syntax error! Please review & correct.</b>';
							}
				?>
				<?php
				break;

				case 'notifications':
				$notification_section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ?? '' ) ) : 'configuration';
				if ( ! in_array( $notification_section, array( 'configuration', 'email_test', 'postmark', 'brevo' ), true ) ) {
					$notification_section = 'configuration';
				}
				$postmark_subtab = isset( $_GET['pm_tab'] ) ? sanitize_key( wp_unslash( $_GET['pm_tab'] ?? '' ) ) : 'configuration';
				if ( ! in_array( $postmark_subtab, array( 'configuration', 'test' ), true ) ) {
					$postmark_subtab = 'configuration';
				}
				$brevo_subtab = isset( $_GET['brevo_tab'] ) ? sanitize_key( wp_unslash( $_GET['brevo_tab'] ?? '' ) ) : 'configuration';
				if ( ! in_array( $brevo_subtab, array( 'configuration', 'test' ), true ) ) {
					$brevo_subtab = 'configuration';
				}
				$notifications_base = admin_url( 'admin.php?page=vw-support&tab=notifications' );
				$notification_mailer = self::emailNotificationMailer( $options );
				$system_labels = array();
				if ( ! empty( $options['notifyEmail'] ) ) {
					if ( 'postmark' === $notification_mailer ) {
						$system_labels[] = __( 'PostMark API', 'live-support-tickets' );
					} elseif ( 'brevo' === $notification_mailer ) {
						$system_labels[] = __( 'Brevo API', 'live-support-tickets' );
					} else {
						$system_labels[] = __( 'WordPress wp_mail', 'live-support-tickets' );
					}
				} else {
					$system_labels[] = __( 'Email notifications disabled', 'live-support-tickets' );
				}
				?>
				<h3>Contact Notifications</h3>
				<p><strong><?php esc_html_e( 'Enabled notification system(s):', 'live-support-tickets' ); ?></strong> <?php echo esc_html( implode( ', ', $system_labels ) ); ?></p>
				<?php if ( 'wp_mail' === $notification_mailer ) : ?>
					<p><?php esc_html_e( 'To improve default WordPress email deliverability, use a', 'live-support-tickets' ); ?> <a href="plugin-install.php?s=smtp&tab=search&type=term">WordPress SMTP plugin</a> <?php esc_html_e( 'configured with a real email account.', 'live-support-tickets' ); ?></p>
				<?php endif; ?>
				<p><?php esc_html_e( 'In contact subjects and message bodies you can use {name} as contact name, {contact} as contact email, {type} as contact type, and {item} as the notification item.', 'live-support-tickets' ); ?></p>

				<h2 class="nav-tab-wrapper wp-clearfix">
					<a href="<?php echo esc_url( $notifications_base ); ?>" class="nav-tab <?php echo 'configuration' === $notification_section ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Configuration', 'live-support-tickets' ); ?></a>
					<a href="<?php echo esc_url( add_query_arg( 'section', 'email_test', $notifications_base ) ); ?>" class="nav-tab <?php echo 'email_test' === $notification_section ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Email Test', 'live-support-tickets' ); ?></a>
					<a href="<?php echo esc_url( add_query_arg( 'section', 'postmark', $notifications_base ) ); ?>" class="nav-tab <?php echo 'postmark' === $notification_section ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'PostMark', 'live-support-tickets' ); ?></a>
					<a href="<?php echo esc_url( add_query_arg( 'section', 'brevo', $notifications_base ) ); ?>" class="nav-tab <?php echo 'brevo' === $notification_section ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Brevo', 'live-support-tickets' ); ?></a>
				</h2>

				<?php if ( 'postmark' === $notification_section ) : ?>
					<h2 class="nav-tab-wrapper wp-clearfix">
						<a href="<?php echo esc_url( add_query_arg( array( 'section' => 'postmark', 'pm_tab' => 'configuration' ), $notifications_base ) ); ?>" class="nav-tab <?php echo 'configuration' === $postmark_subtab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Configuration', 'live-support-tickets' ); ?></a>
						<a href="<?php echo esc_url( add_query_arg( array( 'section' => 'postmark', 'pm_tab' => 'test' ), $notifications_base ) ); ?>" class="nav-tab <?php echo 'test' === $postmark_subtab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Test', 'live-support-tickets' ); ?></a>
					</h2>

					<?php if ( 'configuration' === $postmark_subtab ) : ?>
						<p><?php esc_html_e( 'Select PostMark as the active notification mailer from Notifications > Configuration.', 'live-support-tickets' ); ?></p>

						<h4>Server API Token</h4>
						<input name="postmarkServerToken" type="text" id="postmarkServerToken" size="80" maxlength="256" value="<?php echo esc_attr( $options['postmarkServerToken'] ?? '' ); ?>" autocomplete="off"/>
						<br>Use the Server API token from your PostMark server. For API validation without delivery, PostMark supports POSTMARK_API_TEST as a test token.

						<h4>From Address</h4>
						<input name="postmarkFromAddress" type="text" id="postmarkFromAddress" size="80" maxlength="255" value="<?php echo esc_attr( $options['postmarkFromAddress'] ?? '' ); ?>"/>
						<br>Must be a confirmed PostMark sender signature or a sender on a verified domain.
					<?php else : ?>
						<h4>To</h4>
						<input name="postmarkTestTo" type="email" id="postmarkTestTo" size="80" maxlength="255" value="<?php echo esc_attr( $options['postmarkTestTo'] ?: get_option( 'admin_email' ) ); ?>"/>
						<br>This test always uses PostMark, even when PostMark is not selected for regular notifications.

						<h4>Subject</h4>
						<input name="postmarkTestSubject" type="text" id="postmarkTestSubject" size="100" maxlength="256" value="<?php echo esc_attr( $options['postmarkTestSubject'] ?? '' ); ?>"/>

						<h4>TextBody</h4>
						<textarea name="postmarkTestTextBody" id="postmarkTestTextBody" cols="100" rows="5"><?php echo esc_textarea( $options['postmarkTestTextBody'] ?? '' ); ?></textarea>

						<h4>HtmlBody</h4>
						<?php self::renderHtmlEditor( 'postmarkTestHtmlBody', $options['postmarkTestHtmlBody'] ?? '', 8 ); ?>
						<?php submit_button( __( 'Send PostMark Test', 'live-support-tickets' ), 'secondary', 'vws_postmark_test_send', false ); ?>
					<?php endif; ?>

				<?php elseif ( 'brevo' === $notification_section ) : ?>
					<h2 class="nav-tab-wrapper wp-clearfix">
						<a href="<?php echo esc_url( add_query_arg( array( 'section' => 'brevo', 'brevo_tab' => 'configuration' ), $notifications_base ) ); ?>" class="nav-tab <?php echo 'configuration' === $brevo_subtab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Configuration', 'live-support-tickets' ); ?></a>
						<a href="<?php echo esc_url( add_query_arg( array( 'section' => 'brevo', 'brevo_tab' => 'test' ), $notifications_base ) ); ?>" class="nav-tab <?php echo 'test' === $brevo_subtab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Test', 'live-support-tickets' ); ?></a>
					</h2>

					<?php if ( 'configuration' === $brevo_subtab ) : ?>
						<p><?php esc_html_e( 'Select Brevo as the active notification mailer from Notifications > Configuration.', 'live-support-tickets' ); ?></p>

						<h4>API Key</h4>
						<input name="brevoApiKey" type="text" id="brevoApiKey" size="80" maxlength="512" value="<?php echo esc_attr( $options['brevoApiKey'] ?? '' ); ?>" autocomplete="off"/>
						<br><?php esc_html_e( 'Use a Brevo transactional email API key.', 'live-support-tickets' ); ?>

						<h4>Sender Name</h4>
						<input name="brevoSenderName" type="text" id="brevoSenderName" size="80" maxlength="255" value="<?php echo esc_attr( $options['brevoSenderName'] ?? '' ); ?>"/>
						<br><?php esc_html_e( 'Sender display name used in Brevo transactional emails.', 'live-support-tickets' ); ?>

						<h4>Sender Email</h4>
						<input name="brevoSenderEmail" type="email" id="brevoSenderEmail" size="80" maxlength="255" value="<?php echo esc_attr( $options['brevoSenderEmail'] ?? '' ); ?>"/>
						<br><?php esc_html_e( 'Must be a registered and verified Brevo sender.', 'live-support-tickets' ); ?>
					<?php else : ?>
						<h4>To</h4>
						<input name="brevoTestTo" type="email" id="brevoTestTo" size="80" maxlength="255" value="<?php echo esc_attr( $options['brevoTestTo'] ?: get_option( 'admin_email' ) ); ?>"/>
						<br>This test always uses Brevo, even when Brevo is not selected for regular notifications.

						<h4>Subject</h4>
						<input name="brevoTestSubject" type="text" id="brevoTestSubject" size="100" maxlength="256" value="<?php echo esc_attr( $options['brevoTestSubject'] ?? '' ); ?>"/>

						<h4>Text Content</h4>
						<textarea name="brevoTestTextBody" id="brevoTestTextBody" cols="100" rows="5"><?php echo esc_textarea( $options['brevoTestTextBody'] ?? '' ); ?></textarea>

						<h4>HTML Content</h4>
						<?php self::renderHtmlEditor( 'brevoTestHtmlBody', $options['brevoTestHtmlBody'] ?? '', 8 ); ?>
						<?php submit_button( __( 'Send Brevo Test', 'live-support-tickets' ), 'secondary', 'vws_brevo_test_send', false ); ?>
					<?php endif; ?>

				<?php elseif ( 'email_test' === $notification_section ) : ?>
					<?php
					$current_user = wp_get_current_user();
					$admin_email = sanitize_email( $current_user->user_email ?: get_option( 'admin_email' ) );
					?>
					<h4><?php esc_html_e( 'Admin Contact', 'live-support-tickets' ); ?></h4>
					<p><?php echo esc_html( $admin_email ); ?></p>
					<p><?php esc_html_e( 'This sends through notifyContact to the email contact matching the current admin user email.', 'live-support-tickets' ); ?></p>

					<h4>Subject</h4>
					<input name="notifyEmailTestSubject" type="text" id="notifyEmailTestSubject" size="100" maxlength="256" value="<?php echo esc_attr( $options['notifyEmailTestSubject'] ?? '' ); ?>"/>

					<h4>Text Body</h4>
					<textarea name="notifyEmailTestTextBody" id="notifyEmailTestTextBody" cols="100" rows="5"><?php echo esc_textarea( $options['notifyEmailTestTextBody'] ?? '' ); ?></textarea>

					<h4>HTML Body</h4>
					<?php self::renderHtmlEditor( 'notifyEmailTestHtmlBody', $options['notifyEmailTestHtmlBody'] ?? '', 8 ); ?>
					<?php submit_button( __( 'Send notifyContact Test', 'live-support-tickets' ), 'secondary', 'vws_notify_contact_test_send', false ); ?>

				<?php else : ?>

				<h4>Email Sender</h4>
				<select name="notifyEmailMailer" id="notifyEmailMailer">
				  <option value="wp_mail" <?php echo 'wp_mail' === $notification_mailer ? 'selected' : ''; ?>>wp_mail</option>
				  <option value="postmark" <?php echo 'postmark' === $notification_mailer ? 'selected' : ''; ?>>PostMark</option>
				  <option value="brevo" <?php echo 'brevo' === $notification_mailer ? 'selected' : ''; ?>>Brevo</option>
				</select>
				<br>Select the delivery service used by notifyContact email notifications. Configure provider credentials in the PostMark or Brevo tabs.

				<h4>Unsupported Email Providers</h4>
			   <input type="text" name="emailsUnsupported" id="emailsUnsupported" value="<?php echo esc_attr( $options['emailsUnsupported'] ); ?>" size="100" />
			   <br>Define a list of usupported email providers to prevent contact registration, if there's issues with delivery or spammers.
			   <br>CSV list of unsupported email providers. Default: <?php echo esc_html( $optionsDefault['emailsUnsupported'] ); ?> 

				<h4>Maximum Dots In Email Address</h4>
				<input name="emailMaxDots" type="number" id="emailMaxDots" min="0" max="100" value="<?php echo esc_attr( $options['emailMaxDots'] ); ?>" />
				<br>Reject contact registrations when the full email address contains more dots than this limit. Set to 0 to disable the restriction.
				<br>Default: <?php echo esc_html( $optionsDefault['emailMaxDots'] ); ?>

				<h4>Restricted Contact Name Words</h4>
				<input type="text" name="contactNameRestrictedWords" id="contactNameRestrictedWords" value="<?php echo esc_attr( $options['contactNameRestrictedWords'] ); ?>" size="100" />
				<br>Case-insensitive CSV list of words that are not allowed anywhere in the contact name.
				<br>Default: <?php echo esc_html( $optionsDefault['contactNameRestrictedWords'] ); ?>

				<h4>Include HTML in Emails</h4>
				<select name="notifyIncludeHtml" id="notifyIncludeHtml">
				  <option value="0" <?php echo empty( $options['notifyIncludeHtml'] ) ? 'selected' : ''; ?>>Disabled</option>
				  <option value="1" <?php echo ! empty( $options['notifyIncludeHtml'] ) ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>When enabled and an HTML template is provided, notifications include both text and HTML content.

				<h3>Notification Templates</h3>
				<?php
				foreach ( self::notificationTemplateDefinitions() as $template ) {
					self::renderNotificationTemplateEditor( $template, $options, $optionsDefault );
				}
				?>

				<div class="vws-template-editor" style="border:1px solid #ccd0d4;padding:12px;margin:18px 0;background:#fff;">
					<h4>Notify Message Footer</h4>
					<p>
						<button type="button" class="button vws-notify-tab button-primary" data-target="vws-text-notify-message-footer"><?php esc_html_e( 'Text', 'live-support-tickets' ); ?></button>
						<button type="button" class="button vws-notify-tab" data-target="vws-html-notify-message-footer"><?php esc_html_e( 'HTML', 'live-support-tickets' ); ?></button>
					</p>
					<div id="vws-text-notify-message-footer" class="vws-notify-panel">
						<textarea name="notifyMessageFooter" id="notifyMessageFooter" cols="100" rows="3"><?php echo esc_textarea( $options['notifyMessageFooter'] ); ?></textarea>
						<br>Default: <I><?php echo esc_html( $optionsDefault['notifyMessageFooter'] ); ?></I>
					</div>
					<div id="vws-html-notify-message-footer" class="vws-notify-panel" style="display:none;">
						<?php self::renderHtmlEditor( 'notifyMessageFooterHtml', $options['notifyMessageFooterHtml'] ?? '', 5 ); ?>
						<br>Default: <I><?php echo esc_html( wp_strip_all_tags( $optionsDefault['notifyMessageFooterHtml'] ?? '' ) ); ?></I>
					</div>
				</div>

				<h4>Send Email Notifications</h4>
				<select name="notifyEmail" id="notifyEmail">
				  <option value="0" <?php echo $options['notifyEmail'] ? '' : 'selected'; ?>>Disabled</option>
				  <option value="1" <?php echo $options['notifyEmail'] ? 'selected' : ''; ?>>Enabled</option>
				</select>
				<br>Sending emails can be disabled during development and testing.

				<h4>Notification Cooldown per Contact</h4>
				<input name="notifyCooldownContact" type="text" id="notifyCooldownContact" size="6" maxlength="10" value="<?php echo esc_attr( $options['notifyCooldownContact'] ); ?>"/>s
				<br>As messages are sent similar to a chat, a low value can result in many notifications. Default:  <I><?php echo esc_html( $optionsDefault['notifyCooldownContact'] ); ?> </I>

				<?php endif; ?>
				<script>
				document.addEventListener('click', function(event) {
					var button = event.target.closest('.vws-notify-tab');
					if (!button) return;
					var wrapper = button.closest('.vws-template-editor');
					if (!wrapper) return;
					wrapper.querySelectorAll('.vws-notify-panel').forEach(function(panel) {
						panel.style.display = panel.id === button.getAttribute('data-target') ? '' : 'none';
					});
					wrapper.querySelectorAll('.vws-notify-tab').forEach(function(tab) {
						tab.classList.toggle('button-primary', tab === button);
					});
				});
				</script>
				<?php
				break;

				case 'pages':

				if ( $_POST['submit'] ?? false )
				{
					self::setupPages();
					echo '<p class="notice notice-info is-dismissible">Saved pages setup.</p>';
				}
				?>
				<h3>Setup Pages</h3>
				You can manage pages anytime from backend: <a href="edit.php?post_type=page">pages</a> and <a href="nav-menus.php">menus</a>.

				<h4>Application URL</h4>
				<?php
				if (isset($options['p_videowhisper_support']) && !$options['appURL'] && $options['p_videowhisper_support'])
				{
					$options['appURL'] = get_permalink($options['p_videowhisper_support']);
					echo 'Local support page detected: Save changes to apply!<br>';
				}
				?>
				<input name="appURL" type="text" id="appURL" size="80" maxlength="256" value="<?php echo esc_attr( $options['appURL'] ); ?>"/>
				<br>Default application URL, used for access URLs (confirm contact, access ticket).
				<br>Local: <?php echo ( ($options['p_videowhisper_support'] ?? false) ? esc_url( get_permalink($options['p_videowhisper_support']) ) : 'Not define, yet: Setup from Pages tab.' ) ?>


				<h4>Setup Pages</h4>
				<select name="disableSetupPages" id="disableSetupPages">
				  <option value="0" <?php echo $options['disableSetupPages'] ? '' : 'selected'; ?>>Yes</option>
				  <option value="1" <?php echo $options['disableSetupPages'] ? 'selected' : ''; ?>>No</option>
				</select>
				<br>Create pages for main functionality. Also creates a menu with these pages (VideoWhisper) that can be added to themes.

<h3>Feature Pages</h3>
				These pages are required for specific functionality. If you edit pages with shortcodes to add extra content, make sure shortcodes remain present.
								<?php

							$pages   = self::setupPagesList();
							$content = self::setupPagesContent();
							$termsTemplateLinks = array();
							foreach ( self::termsTemplatePages() as $templateKey => $templateMeta ) {
								$shortcodeKey = preg_replace( '/^p_/', '', (string) $templateMeta['option_key'] );
								if ( $shortcodeKey ) {
									$termsTemplateLinks[ $shortcodeKey ] = admin_url( 'admin.php?page=vw-support&tab=terms#terms-template-' . $templateKey );
								}
							}

							//site pages
							$args   = array(
								'sort_order'   => 'asc',
								'sort_column'  => 'post_title',
								'hierarchical' => 1,
								'post_type'    => 'page',
							);
							$sPages = get_pages( $args );

							foreach ( $pages as $shortcode => $title )
							{
								$pid = sanitize_text_field( $options[ 'p_' . $shortcode ] ?? 0 );
								if ( $pid != '' )
								{

									echo '<h4>' . esc_html( $title ) . '</h4>';
									echo '<select name="p_' . esc_attr( $shortcode ) . '" id="p_' . esc_attr( $shortcode ) . '">';
									echo '<option value="0">Undefined: Reset</option>';
									foreach ( $sPages as $sPage )
									{
										echo '<option value="' . esc_attr( $sPage->ID ) . '" ' . ( ( $pid == $sPage->ID ) ? 'selected' : '' ) . '>' . esc_html( $sPage->ID ) . '. ' . esc_html( $sPage->post_title ) . ' - ' . esc_html( $sPage->post_status ) . '</option>' . "\r\n";
									}
									echo '</select><br>';
									if ( $pid )
									{
										echo '<a href="' . esc_url( get_permalink( $pid ) ) . '">view</a> | ';
									}
									if ( $pid )
									{
										echo '<a href="post.php?post=' . esc_attr( $pid ) . '&action=edit">edit</a> | ';
									}
									echo 'Default content: ';
									if ( isset( $termsTemplateLinks[ $shortcode ] ) ) {
										echo '<a href="' . esc_url( $termsTemplateLinks[ $shortcode ] ) . '">' . esc_html__( 'View full template on Terms tab', 'live-support-tickets' ) . '</a>';
									} else {
										echo array_key_exists( $shortcode, $content ) ? esc_html( $content[ $shortcode ] ) : esc_html( "[$shortcode]" );
									}

								}
							}

				break;

			case 'server':
			?>
			<h4>Application URL</h4>
			<?php
			if (isset($options['appURL']) && !$options['appURL'] && isset($options['p_videowhisper_support']))
			{
				$options['appURL'] = get_permalink($options['p_videowhisper_support']);
				echo 'Local support page detected: Save changes to apply!<br>';
			}
			?>
			<input name="appURL" type="text" id="appURL" size="80" maxlength="256" value="<?php echo esc_attr( $options['appURL'] ); ?>"/>
			<br>Default application URL, for access links (confirm, view ticket).
			<br>Local: <?php echo ( $options['p_videowhisper_support'] ?? false ? esc_url( get_permalink($options['p_videowhisper_support']) ) : 'Not defined, yet: Setup from Pages tab.' ) ?>

			<h4>Uploads Path</h4>
			<input name="uploadsPath" type="text" id="uploadsPath" size="80" maxlength="256" value="<?php echo esc_attr( $options['uploadsPath'] ); ?>"/>
							<?php
						echo '<br>Default: ' . esc_html( $optionsDefault['uploadsPath'] );
						echo '<br>WordPress Path: ' . esc_html( get_home_path() );
						$upload_dir = wp_upload_dir();
						echo '<br>Uploads Path: ' . esc_html( $upload_dir['basedir'] );
						if ( ! strstr( $options['uploadsPath'], get_home_path() ) )
						{
							echo '<br><b>Warning: Uploaded files may not be accessible by web.</b>';
						}
						echo '<br>WordPress URL: ' . esc_html( get_site_url() );
			?>
			<br>Windows sample path: C:/Inetpub/vhosts/yoursite.com/httpdocs/wp-content/uploads/vwSupport
			
			<h4>CORS Access-Control-Allow-Origin</h4>

			<input name="corsACLO" type="text" id="corsACLO" size="80" maxlength="256" value="<?php echo esc_attr( $options['corsACLO'] ); ?>"/>
			<br>Not required for using on this site, only for embedding on other sites or development environments. Enable external web access from live support deployed on these domains as CSV (comma separated values). Ex:  https://myfirstsite.com , https://mysecondsite.com , http://localhost:3000

			<h4>Demo Mode</h4>
			<select name="demoMode" id="demoMode">
			  <option value="0" <?php echo $options['demoMode'] ? '' : 'selected'; ?>>No</option>
			  <option value="1" <?php echo $options['demoMode'] == '1' ? 'selected' : ''; ?>>Yes</option>
			</select>
			<br>By default plugin is in demo mode, warning users that new conversations are not monitored. Disable for production use, when you start monitoring the conversations.

			<h4>Developer Mode</h4>
			<select name="devMode" id="devMode">
			  <option value="0" <?php echo $options['devMode'] ? '' : 'selected'; ?>>No</option>
			  <option value="1" <?php echo $options['devMode'] == '1' ? 'selected' : ''; ?>>Yes</option>
			</select>
			<br>Return various debug information including queries, confirmation links for review and testing during development. Should be disabled at runtime.

			<h4>Developer Mode for Admins</h4>
			<select name="devModeAdmins" id="devModeAdmins">
			  <option value="0" <?php echo ($options['devModeAdmins'] ?? 0) ? '' : 'selected'; ?>>No</option>
			  <option value="1" <?php echo ($options['devModeAdmins'] ?? 0) == '1' ? 'selected' : ''; ?>>Yes</option>
			</select>
			<br>Enable React app developer mode (browser console logging) for logged-in administrators only. Useful for troubleshooting without exposing debug info to regular users.

			<?php
			break;

			case 'terms':
				$termsTemplates = self::termsTemplates();
				$templatePages = self::termsTemplatePages();
				?>
				<h3>Terms Templates</h3>
				<p>These templates are used when pages are auto-created from the <strong>Pages</strong> tab. Use <strong>Apply</strong> to overwrite a mapped page with the selected template.</p>

				<?php if ( $terms_template_notice ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $terms_template_notice ); ?></p></div>
				<?php endif; ?>
				<?php if ( $terms_template_error ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $terms_template_error ); ?></p></div>
				<?php endif; ?>

				<input type="hidden" name="apply_terms_template" id="apply_terms_template" value="" />
				<input type="hidden" name="apply_terms_page_id" id="apply_terms_page_id" value="0" />

				<?php foreach ( $templatePages as $templateKey => $templateMeta ) : ?>
					<?php
					$pageId  = intval( $options[ $templateMeta['option_key'] ] ?? 0 );
					$page    = $pageId ? get_post( $pageId ) : null;
					$editUrl = $page ? get_edit_post_link( $pageId, 'raw' ) : '';
					$areaId  = 'terms_template_' . sanitize_key( $templateKey );
					?>
					<h4 id="terms-template-<?php echo esc_attr( $templateKey ); ?>"><?php echo esc_html( $templateMeta['label'] ); ?></h4>
					<textarea id="<?php echo esc_attr( $areaId ); ?>" readonly cols="120" rows="12"><?php echo esc_textarea( $termsTemplates[ $templateKey ] ?? '' ); ?></textarea>
					<p>
						<button type="button" class="button" data-vws-copy="<?php echo esc_attr( $areaId ); ?>"><?php esc_html_e( 'Copy', 'live-support-tickets' ); ?></button>
						<?php if ( $editUrl ) : ?>
							<a class="button" href="<?php echo esc_url( $editUrl ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit Page', 'live-support-tickets' ); ?></a>
						<?php else : ?>
							<button type="button" class="button" disabled><?php esc_html_e( 'Edit Page (not available)', 'live-support-tickets' ); ?></button>
						<?php endif; ?>
						<?php if ( $page ) : ?>
							<button
								type="submit"
								class="button button-secondary"
								onclick="document.getElementById('apply_terms_template').value='<?php echo esc_js( $templateKey ); ?>';document.getElementById('apply_terms_page_id').value='<?php echo esc_js( strval( $pageId ) ); ?>';return confirm('<?php echo esc_js( __( 'Apply this template to the mapped page? Existing page content will be overwritten.', 'live-support-tickets' ) ); ?>');"
							><?php esc_html_e( 'Apply to Page', 'live-support-tickets' ); ?></button>
						<?php else : ?>
							<button type="button" class="button" disabled><?php esc_html_e( 'Apply (page not configured)', 'live-support-tickets' ); ?></button>
						<?php endif; ?>
					</p>
					<p class="description">
						<?php if ( $page ) : ?>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: page id, 2: page title */
									__( 'Mapped page: #%1$d %2$s', 'live-support-tickets' ),
									$pageId,
									get_the_title( $pageId )
								)
							);
							?>
						<?php else : ?>
							<?php esc_html_e( 'No page currently mapped for this template. Configure page mapping in the Pages tab first.', 'live-support-tickets' ); ?>
						<?php endif; ?>
					</p>
				<?php endforeach; ?>

				<script>
				(function () {
					const copyButtons = document.querySelectorAll('button[data-vws-copy]');
					copyButtons.forEach(function (button) {
						button.addEventListener('click', function () {
							const targetId = button.getAttribute('data-vws-copy');
							const field = document.getElementById(targetId);
							if (!field) return;
							field.focus();
							field.select();
							if (navigator.clipboard && navigator.clipboard.writeText) {
								navigator.clipboard.writeText(field.value).then(function () {
									button.textContent = '<?php echo esc_js( __( 'Copied', 'live-support-tickets' ) ); ?>';
									setTimeout(function () { button.textContent = '<?php echo esc_js( __( 'Copy', 'live-support-tickets' ) ); ?>'; }, 1200);
								});
							} else {
								document.execCommand('copy');
								button.textContent = '<?php echo esc_js( __( 'Copied', 'live-support-tickets' ) ); ?>';
								setTimeout(function () { button.textContent = '<?php echo esc_js( __( 'Copy', 'live-support-tickets' ) ); ?>'; }, 1200);
							}
						});
					});
				})();
				</script>
				<?php
			break;

			case 'performance':
			?>
			<h3>Performance</h3>

			<h4>Fomantic UI assets</h4>
			<input type="hidden" name="useCDN" value="0" />
			<p>CSS and JavaScript are served from the bundled plugin files. Individual components are loaded where possible.</p>

			<h3>Cache</h3>
			<p>Set any TTL to 0 to disable that cache entirely. Cache is also reset automatically on settings save and on relevant data changes.</p>
			<?php
			$has_persistent_cache = wp_using_ext_object_cache();
			if ( $has_persistent_cache ) {
				echo '<div class="notice notice-success inline"><p><strong>Persistent object cache active</strong> (Redis/Memcached). In-memory caches survive across requests — maximum benefit.</p></div>';
			} else {
				echo '<div class="notice notice-info inline"><p><strong>No persistent object cache detected.</strong> Transients are stored in the database. Consider adding Redis or Memcached for best performance.</p></div>';
			}
			?>

			<h4>Guest Config Cache TTL</h4>
			<input name="cacheGuestTTL" type="number" id="cacheGuestTTL" min="0" max="1440" value="<?php echo esc_attr( $options['cacheGuestTTL'] ?? 30 ); ?>" size="5" /> minutes
			<br>How long to cache the app configuration for anonymous (non-logged-in) visitors. Higher values reduce database load on busy sites. The cache is cleared automatically when plugin settings are saved. Default: 30 minutes.

			<h4>Translations Cache TTL</h4>
			<input name="cacheTranslationsTTL" type="number" id="cacheTranslationsTTL" min="0" max="168" value="<?php echo esc_attr( $options['cacheTranslationsTTL'] ?? 24 ); ?>" size="5" /> hours
			<br>How long to cache the i18n text strings. Translations rarely change at runtime; cache is also cleared when plugin settings are saved or the plugin version changes. Default: 24 hours.

			<h4>Language List Cache TTL</h4>
			<input name="cacheLangTTL" type="number" id="cacheLangTTL" min="0" max="365" value="<?php echo esc_attr( $options['cacheLangTTL'] ?? 7 ); ?>" size="5" /> days
			<br>How long to cache the supported language list (from DeepL). Cache is cleared automatically when the language list is updated from the Translation tab. Default: 7 days.

			<h4>IP Geolocation Cache TTL</h4>
			<input name="cacheGeoTTL" type="number" id="cacheGeoTTL" min="0" max="365" value="<?php echo esc_attr( $options['cacheGeoTTL'] ?? 7 ); ?>" size="5" /> days
			<br>How long to cache the geolocation result per IP address. IPs rarely change location. Only local server GeoIP data is used; visitor IP addresses are not sent to an external lookup service. Default: 7 days.

			<?php submit_button( 'Save Performance Settings' ); ?>

			<h3>Cache Status</h3>
			<?php
			global $wpdb;
			$cache_salt   = intval( get_option( 'vws_cache_salt', 0 ) );
			$now          = time();
			$db_version   = get_option( 'vwSupport_db_version', 'x' );
			$ver_slug     = substr( md5( $db_version ), 0, 8 );

			// Helper: render a human-readable duration from seconds.
			$vws_dur = function( $secs ) {
				if ( $secs <= 0 )   return __( 'expired', 'live-support-tickets' );
				if ( $secs < 120 )  return $secs . 's';
				if ( $secs < 7200 ) return round( $secs / 60 ) . 'm';
				if ( $secs < 172800 ) return round( $secs / 3600, 1 ) . 'h';
				return round( $secs / 86400, 1 ) . 'd';
			};

			// Helper: fetch a transient expiry directly from the options table
			// (works even when an object cache is active and hides the raw row).
			$vws_expiry = function( $key ) use ( $wpdb ) {
				return (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
					'_transient_timeout_' . $key
				) );
			};

			// --- Translations ---
			$tr_key    = 'vws_translations_' . $ver_slug;
			$tr_exp    = $vws_expiry( $tr_key );
			$tr_ttl_h  = intval( $options['cacheTranslationsTTL'] ?? 24 );

			// --- Language list ---
			$lang_exp  = $vws_expiry( 'vws_lang_list' );
			$lang_ttl_d = intval( $options['cacheLangTTL'] ?? 7 );

			// --- Guest config: count live entries for current salt ---
			$guest_count = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_vws_gc_' . $cache_salt . '_' ) . '%'
			) );
			// Oldest / newest expiry among live guest entries
			$guest_exp_row = $wpdb->get_row( $wpdb->prepare(
				"SELECT MIN(option_value) AS oldest, MAX(option_value) AS newest
				 FROM {$wpdb->options}
				 WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_timeout_vws_gc_' . $cache_salt . '_' ) . '%'
			) );
			$guest_ttl_min = intval( $options['cacheGuestTTL'] ?? 30 );

			// Orphaned guest entries from previous salts (stale, will expire naturally)
			$guest_stale = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->options}
				 WHERE option_name LIKE '_transient_vws_gc_%'
				   AND option_name NOT LIKE " . $wpdb->prepare( '%s', $wpdb->esc_like( '_transient_vws_gc_' . $cache_salt . '_' ) . '%' )
			);

			// --- Geo / IP cache ---
			$geo_count = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '_transient_vws_geo_%'"
			);
			$geo_ttl_d = intval( $options['cacheGeoTTL'] ?? 7 );

			// Render table
			echo '<table class="wp-list-table widefat fixed striped" style="max-width:780px">';
			echo '<thead><tr><th style="width:22%">Cache</th><th style="width:10%">Setting</th><th style="width:15%">Status</th><th style="width:18%">Expires&nbsp;in</th><th>Details</th></tr></thead>';
			echo '<tbody>';

			// Translations row
			if ( $tr_ttl_h === 0 ) {
				echo '<tr><td><strong>Translations</strong></td><td>Disabled</td><td>&#8212;</td><td>&#8212;</td><td>Cache disabled (TTL = 0)</td></tr>';
			} elseif ( $tr_exp && $tr_exp > $now ) {
				$rem = $tr_exp - $now;
				$set_approx = $tr_exp - $tr_ttl_h * HOUR_IN_SECONDS;
				echo '<tr><td><strong>Translations</strong></td><td>' . esc_html( $tr_ttl_h ) . 'h</td>'
					. '<td><span style="color:green">&#10003; Cached</span></td>'
					. '<td>' . esc_html( $vws_dur( $rem ) ) . '</td>'
					. '<td>Cached ~' . esc_html( human_time_diff( $set_approx ) ) . ' ago &middot; plugin version key: <code>' . esc_html( $ver_slug ) . '</code></td></tr>';
			} else {
				echo '<tr><td><strong>Translations</strong></td><td>' . esc_html( $tr_ttl_h ) . 'h</td>'
					. '<td><em>Empty</em></td><td>&#8212;</td>'
					. '<td>Will be built on next <code>vws_app</code> request</td></tr>';
			}

			// Language list row
			if ( $lang_ttl_d === 0 ) {
				echo '<tr><td><strong>Language list</strong></td><td>Disabled</td><td>&#8212;</td><td>&#8212;</td><td>Cache disabled (TTL = 0)</td></tr>';
			} elseif ( $lang_exp && $lang_exp > $now ) {
				$rem = $lang_exp - $now;
				$set_approx = $lang_exp - $lang_ttl_d * DAY_IN_SECONDS;
				echo '<tr><td><strong>Language list</strong></td><td>' . esc_html( $lang_ttl_d ) . 'd</td>'
					. '<td><span style="color:green">&#10003; Cached</span></td>'
					. '<td>' . esc_html( $vws_dur( $rem ) ) . '</td>'
					. '<td>Cached ~' . esc_html( human_time_diff( $set_approx ) ) . ' ago &middot; clears when DeepL language list updates</td></tr>';
			} else {
				echo '<tr><td><strong>Language list</strong></td><td>' . esc_html( $lang_ttl_d ) . 'd</td>'
					. '<td><em>Empty</em></td><td>&#8212;</td>'
					. '<td>Will be built on next <code>vws_app</code> request</td></tr>';
			}

			// Guest config row
			if ( $guest_ttl_min === 0 ) {
				echo '<tr><td><strong>Guest config</strong></td><td>Disabled</td><td>&#8212;</td><td>&#8212;</td><td>Cache disabled (TTL = 0)</td></tr>';
			} else {
				$guest_exp_details = '';
				if ( $guest_count > 0 && $guest_exp_row ) {
					$oldest_rem = max( 0, (int) $guest_exp_row->oldest - $now );
					$newest_rem = max( 0, (int) $guest_exp_row->newest - $now );
					$guest_exp_details = 'Oldest expires in ' . $vws_dur( $oldest_rem ) . ' &middot; Newest in ' . $vws_dur( $newest_rem );
				}
				$stale_note = $guest_stale > 0 ? ' &middot; <em>' . $guest_stale . ' stale (old salt, auto-expire)</em>' : '';
				echo '<tr><td><strong>Guest config</strong></td><td>' . esc_html( $guest_ttl_min ) . 'm</td>'
					. '<td>' . ( $guest_count > 0 ? '<span style="color:green">&#10003; ' . esc_html( $guest_count ) . ' variant' . ( $guest_count > 1 ? 's' : '' ) . '</span>' : '<em>Empty</em>' ) . '</td>'
					. '<td>' . ( $guest_count > 0 && $guest_exp_row ? esc_html( $vws_dur( max( 0, (int) $guest_exp_row->newest - $now ) ) ) : '&#8212;' ) . '</td>'
					. '<td>' . ( wp_kses_post( $guest_exp_details ) ?: 'Will be built on next anonymous <code>vws_app</code> request' ) . wp_kses_post( $stale_note )
					. ' &middot; Cache key version (salt): <strong>' . esc_html( $cache_salt ) . '</strong></td></tr>';
			}

			// Geo / IP cache row
			if ( $geo_ttl_d === 0 ) {
				echo '<tr><td><strong>IP Geolocation</strong></td><td>Disabled</td><td>&#8212;</td><td>&#8212;</td><td>Cache disabled (TTL = 0)</td></tr>';
			} else {
				echo '<tr><td><strong>IP Geolocation</strong></td><td>' . esc_html( $geo_ttl_d ) . 'd</td>'
					. '<td>' . ( $geo_count > 0 ? '<span style="color:green">&#10003; ' . esc_html( $geo_count ) . ' IP' . ( $geo_count > 1 ? 's' : '' ) . '</span>' : '<em>Empty</em>' ) . '</td>'
					. '<td>varies per IP</td>'
					. '<td>' . esc_html( $geo_count ) . ' unique IP address' . ( $geo_count !== 1 ? 'es' : '' ) . ' cached &middot; TTL resets per IP on first visit</td></tr>';
			}

			echo '</tbody></table>';
			?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=vw-support&tab=performance' ) ); ?>">
			<?php wp_nonce_field( 'vws_clear_caches' ); ?>
			<input type="hidden" name="vws_clear_caches" value="1" />
			<?php submit_button( 'Clear All Caches', 'secondary' ); ?>
			</form>

			<h3>.htaccess Caching</h3>
			<?php
			$htaccess_file = ABSPATH . '.htaccess';
			if ( file_exists( $htaccess_file ) ) :
				$htaccess_content = file_get_contents( $htaccess_file );
				$htaccess_enabled = strpos( $htaccess_content, '# BEGIN VideoWhisper Support Cache' ) !== false;
				$htaccess_writable = wp_is_writable( $htaccess_file );
			?>
			<p>File: <code><?php echo esc_html( $htaccess_file ); ?></code></p>
			<textarea readonly rows="14" style="width:100%;font-family:monospace;font-size:11px;background:#f6f7f7;border:1px solid #ccc;padding:6px;resize:vertical;"><?php echo esc_textarea( $htaccess_content ); ?></textarea>
			<?php if ( $htaccess_writable ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=vw-support&tab=performance' ) ); ?>">
				<?php wp_nonce_field( 'vws_htaccess_action' ); ?>
				<?php if ( $htaccess_enabled ) : ?>
				<p>Browser caching directives (<code>mod_expires</code> / <code>mod_headers</code>) are currently <strong>enabled</strong>.</p>
				<?php submit_button( 'Remove Caching Rules', 'secondary', 'vws_htaccess_remove', false ); ?>
				<?php else : ?>
				<p>Add <code>mod_expires</code> / <code>mod_headers</code> directives for 1-year browser caching of CSS, JS, images, and fonts (safe — WordPress already appends <code>?ver=</code> cache-busters).</p>
				<?php submit_button( 'Enable Caching', 'primary', 'vws_htaccess_enable', false ); ?>
				<?php endif; ?>
			</form>
			<?php else : ?>
			<div class="notice notice-warning inline" style="margin:10px 0;"><p><strong>.htaccess is not writable by the web server.</strong> To enable caching, add the following block manually before <code># BEGIN WordPress</code>:</p></div>
			<textarea readonly rows="12" style="width:100%;font-family:monospace;font-size:11px;background:#f6f7f7;border:1px solid #ccc;padding:6px;"><?php echo esc_textarea( "# BEGIN VideoWhisper Support Cache\n" . $vws_htaccess_block . "\n# END VWS Cache" ); ?></textarea>
			<?php endif; ?>
			<?php else : ?>
			<div class="notice notice-info inline" style="margin:10px 0;"><p>No <code>.htaccess</code> file found at <code><?php echo esc_html( ABSPATH ); ?>.htaccess</code>. This server may not use Apache, or the file has not been created yet.</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( wp_nonce_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ), 'vwsec' ) ); ?>">
			<?php
			break;

			case 'application':
			?>
			<h3>Application Settings</h3>
			These settings control the behavior of the support app interface.
			<?php $attachment_private_root = self::attachmentPrivateRoot( true ); ?>
			<p><strong><?php echo $attachment_private_root && wp_is_writable( $attachment_private_root ) ? esc_html__( 'Private attachment storage is ready.', 'live-support-tickets' ) : esc_html__( 'Private attachment storage is unavailable. Configure a writable local directory outside the web root before uploading.', 'live-support-tickets' ); ?></strong></p>
			<h4><?php esc_html_e( 'Allowed attachment types', 'live-support-tickets' ); ?></h4>
			<input name="attachmentTypes" type="text" class="large-text" value="<?php echo esc_attr( $options['attachmentTypes'] ); ?>" />
			<p><?php esc_html_e( 'Comma-separated file extensions. Only supported, non-executable types are accepted. The same limit applies to recordings.', 'live-support-tickets' ); ?></p>
			<h4><?php esc_html_e( 'Maximum attachment size', 'live-support-tickets' ); ?></h4>
			<input name="attachmentMaxBytes" type="number" min="0" step="1" value="<?php echo esc_attr( $options['attachmentMaxBytes'] ); ?>" />
			<p><?php esc_html_e( 'Maximum size in bytes per file. Zero uses the server upload limit; the server limit also applies when a smaller value is configured.', 'live-support-tickets' ); ?></p>

			<h4><?php esc_html_e( 'Attachment storage inventory', 'live-support-tickets' ); ?></h4>
			<p><?php esc_html_e( 'Count legacy ticket files and referenced private attachments, including recordings. Symbolic links and private backup files are not counted.', 'live-support-tickets' ); ?></p>
			<?php wp_nonce_field( 'vws_attachment_inventory', 'vws_attachment_inventory_nonce' ); ?>
			<button type="submit" name="vws_attachment_inventory" value="1" class="button button-secondary"><?php esc_html_e( 'Count attachment files', 'live-support-tickets' ); ?></button>
			<?php if ( null !== $vws_attachment_inventory ) : ?>
				<p><?php
					printf(
						/* translators: 1: number of files, 2: total file size. */
						esc_html( _n( '%1$s file, %2$s total.', '%1$s files, %2$s total.', $vws_attachment_inventory['files'], 'live-support-tickets' ) ),
						esc_html( number_format_i18n( $vws_attachment_inventory['files'] ) ),
						esc_html( size_format( $vws_attachment_inventory['bytes'], 2 ) )
					);
				?></p>
				<?php if ( ! $vws_attachment_inventory['complete'] ) : ?>
					<p><strong><?php esc_html_e( 'The count is incomplete because a file or directory could not be read, a referenced file was missing, or the scan limit was reached.', 'live-support-tickets' ); ?></strong></p>
				<?php endif; ?>
			<?php endif; ?>

			<h4>Autosave Interval</h4>
			<input name="autosaveInterval" type="number" id="autosaveInterval" min="5" max="300" value="<?php echo esc_attr( $options['autosaveInterval'] ?? 10 ); ?>" size="5" /> seconds
			<br>How often the app saves a draft of the message being composed (default: 10). The draft is restored when the conversation is reopened and cleared automatically when the message is sent.

			<h4>Autosave Drafts</h4>
			<input name="autosaveDrafts" type="number" id="autosaveDrafts" min="1" max="10" value="<?php echo esc_attr( $options['autosaveDrafts'] ?? 3 ); ?>" size="5" />
			<br>Number of draft snapshots to keep per conversation (default: 3). Each autosave creates a new snapshot; the oldest are removed when the limit is reached. All drafts are cleared when the message is sent.

			<h4>Autosave Cleanup</h4>
			<input name="autosaveCleanup" type="number" id="autosaveCleanup" min="1" max="3650" value="<?php echo esc_attr( $options['autosaveCleanup'] ?? 90 ); ?>" size="5" /> days
			<br>How many days to keep draft snapshots before they are automatically purged (default: 90).

			<h4>Conversations Per Page</h4>
			<input name="perPage" type="number" id="perPage" min="1" max="100" value="<?php echo esc_attr( $options['perPage'] ?? 10 ); ?>" size="5" />
			<br>Number of conversations shown per page in the conversation list (default: 10).

			<h4>Default Mode</h4>
			<select name="defaultMode" id="defaultMode">
			  <option value="auto"  <?php echo ( $options['defaultMode'] ?? 'auto' ) == 'auto'  ? 'selected' : ''; ?>>Auto (System)</option>
			  <option value="light" <?php echo ( $options['defaultMode'] ?? 'auto' ) == 'light' ? 'selected' : ''; ?>>Light</option>
			  <option value="dark"  <?php echo ( $options['defaultMode'] ?? 'auto' ) == 'dark'  ? 'selected' : ''; ?>>Dark</option>
			</select>
			<br>Default theme for the app interface. Light uses a standard interface; Dark uses the inverted Semantic UI theme; Auto defaults to Light.

			<?php
			break;
			}

			//add button at end
			if ( ! in_array( $active_tab, array( 'setup', 'support', 'reset', 'requirements', 'billing', 'accounts', 'logs', 'terms') ) )
			{
				submit_button();
			}


			echo '</form>';
}

}
