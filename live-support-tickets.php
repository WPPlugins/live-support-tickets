<?php
/*
Plugin Name: Contact Forms, Live Support, CRM, Video Messages
Plugin URI: https://consult.videowhisper.com/
Description: <strong>Contact Forms, Live Support, CRM</strong> provides site support desk & messaging features for backend/frontend, combining ticket management with live chat interface in unified conversation interface. Custom contact forms enable collecting custom data (fields) per per contact or conversation. Supports advanced features like registration forms for registering accounts.<a href='admin.php?page=vw-support&tab=pages'>Setup</a> | <a href='admin.php?page=vw-support-conversations'>Conversations</a> | <a href='https://consult.videowhisper.com/'>Consult VideoWhisper</a>
Version: 1.21.5
Requires at least: 6.9
Requires PHP: 8.2
Author: VideoWhisper.com
Author URI: https://videowhisper.com/
Contributors: videowhisper, VideoWhisper.com
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Text Domain: live-support-tickets
Domain Path: /languages/
*/

defined( 'ABSPATH' ) or exit;

define( 'VWLS_VERSION', '1.21.5' );
define( 'VWLS_PRIVATE_EXTENSION_API', 1 );
define( 'VWLS_INTERNAL_OPERATIONS_API', 1 );

require_once __DIR__ . '/inc/class-videowhisper-streaming-properties-v1.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/options.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/shortcodes.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/server.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/wiki.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/lead-forms.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/download-catalog.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/attachments.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-property-editor.php';
require_once __DIR__ . '/inc/class-vws-connect-registration.php';
require_once __DIR__ . '/inc/class-vws-forms-editor.php';
require_once __DIR__ . '/inc/class-vws-support-departments.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-conversation-draft-error.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-conversation-drafts.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-conversation-status.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-read-receipts.php';
add_action( 'plugins_loaded', array( 'VWS_Read_Receipts', 'prepare' ), 38 );
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-conversation-attention.php';
add_action( 'plugins_loaded', array( 'VWS_Conversation_Attention', 'prepare' ), 39 );
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-organization-contacts.php';
add_action( 'plugins_loaded', array( 'VWS_Conversation_Drafts', 'boot' ), 31 );
add_action( 'plugins_loaded', array( 'VWS_Conversation_Status', 'boot' ), 32 );
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-service-notifications.php';
add_action( 'plugins_loaded', array( 'VWS_Service_Notifications', 'boot' ), 35 );
require_once __DIR__ . '/inc/class-vws-json-properties.php';
require_once __DIR__ . '/inc/class-vws-plan-admin.php';
add_action( 'plugins_loaded', array( 'VWS_Plan_Admin', 'boot' ), 35 );
register_deactivation_hook( __FILE__, static function () { wp_clear_scheduled_hook( VWS_Service_Notifications::HOOK ); } );
require_once __DIR__ . '/inc/lifecycle/class-vws-crm-connected-projects.php';
foreach ( array( 'error', 'policy', 'store', 'customer', 'notifications', 'admin', 'connection-support', 'connection', 'portal', '' ) as $vws_lifecycle_part ) {
	require_once plugin_dir_path( __FILE__ ) . '/inc/lifecycle/class-vws-lifecycle' . ( $vws_lifecycle_part ? '-' . $vws_lifecycle_part : '' ) . '.php';
}
add_action( 'plugins_loaded', array( 'VWS_Lifecycle', 'boot' ), 36 );
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-account-quota.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-crm-download-metadata.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-accounts-portal.php';
require_once plugin_dir_path( __FILE__ ) . '/inc/class-vws-account-connections.php';
register_deactivation_hook( __FILE__, static function () { wp_clear_scheduled_hook( VWS_Lifecycle::HOOK ); } );

use VideoWhisper\LiveSupport;


if ( ! class_exists( 'VWliveSupport' ) ) {
class VWliveSupport {
	const LEAD_TOKEN_TTL = DAY_IN_SECONDS;

	// Class constants keep the Wiki trait compatible with PHP 7.4.
	const WIKI_POST_TYPE    = 'vws_wiki';
	const WIKI_META_ACCESS  = 'vws_wiki_internal';
	const WIKI_META_EXCERPT = 'vwao_excerpt';
	const WIKI_META_CONTENT = 'vwao_content';
	const WIKI_META_AGENTIC_PRIMARY = 'vws_wiki_agentic_primary';
	const WIKI_CATEGORY_ROUTE = 'wiki-category';
	const WIKI_MD_ROUTE     = 'wiki-md';
	const WIKI_MD_CATEGORY_ROUTE = 'wiki-md-category';
	const WIKI_TOKEN_PARAM  = 'wiki_token';
	const WIKI_REWRITE_VERSION = '2026.05.22.1';


	use VideoWhisper\LiveSupport\Options;
	use VideoWhisper\LiveSupport\Shortcodes;
	use VideoWhisper\LiveSupport\Server;
	use VideoWhisper\LiveSupport\Wiki;
	use VideoWhisper\LiveSupport\LeadForms;
	use VideoWhisper\LiveSupport\Attachments;

	public function __construct() {         }


	public function VWliveSupport() {
		// constructor
		self::__construct();

	}
	

	// ! Plugin Hooks

	function plugins_loaded() {

		
		$options = self::getOptions();
		$this->lead_forms_init();

				add_shortcode( 'videowhisper_support_account_stats', array( $this, 'videowhisper_support_account_stats' ) );
		add_shortcode( 'videowhisper_support_schedule', array( $this, 'videowhisper_support_schedule' ) );
		add_shortcode( 'videowhisper_support_schedule_editor', array( $this, 'videowhisper_support_schedule_editor' ) );
		add_shortcode( 'videowhisper_support_dash', array( $this, 'videowhisper_support_dash' ) );
		add_shortcode( 'videowhisper_support_restream', array( $this, 'videowhisper_support_restream' ) );

		add_shortcode( 'videowhisper_support_login', array( $this, 'videowhisper_support_login' ) );
		add_action( 'after_setup_theme', array( $this, 'after_setup_theme' ), 10, 2 ); // login before output
		add_action( 'after_setup_theme', array( $this, 'after_setup_theme_redirect' ), 20 ); // redirect after login
		add_action( 'admin_init', array( $this, 'restrict_wp_admin_access' ), 1 );
		add_action( 'login_init', array( $this, 'restrict_wp_login_access' ), 1 );
		add_filter( 'lostpassword_url', array( $this, 'lostpassword_url' ), 10, 2 );
		add_filter( 'allow_password_reset', array( $this, 'allow_password_reset' ), 10, 2 );

		if ($options['frontendURLs'] ?? false)
		{
			add_filter( 'register_url', array( $this, 'register_url' ) );
			add_filter( 'login_url', array( $this, 'login_url' ), 10, 3 );
		}

		add_shortcode( 'videowhisper_support_accounts', array( $this, 'videowhisper_support_accounts' ) );
		add_shortcode( 'videowhisper_support_organization', array( $this, 'videowhisper_support_organization' ) );
		add_shortcode( 'videowhisper_support_downloads', array( $this, 'videowhisper_support_downloads' ) );
		add_shortcode( 'videowhisper_support_micropayments', array( $this, 'videowhisper_support_micropayments' ) );
		add_shortcode( 'videowhisper_support', array( $this, 'videowhisper_support' ) );
		add_shortcode( 'videowhisper_support_conversations', array( $this, 'videowhisper_support_conversations' ) );
		add_shortcode( 'videowhisper_support_buttons', array( $this, 'videowhisper_support_buttons' ) );

		add_action( 'wp', array( $this, 'setup_meta_description' ) ); // inject fallback meta description on support pages
		add_action( 'template_redirect', array( $this, 'trackAnonymousVisitor' ), 1 );

		add_action( 'wp_ajax_vws_settings', array( $this, 'vws_settings' ) );
		add_action( 'wp_ajax_vws_account_contact_search', array( $this, 'ajax_account_contact_search' ) );
		add_action( 'wp_ajax_vws_account_token', array( $this, 'ajax_account_token' ) );
		add_action( 'wp_ajax_nopriv_vws_settings', array( $this, 'vws_settings' ) );

		add_action( 'wp_ajax_vws_app', array( $this, 'vws_app' ) );
		add_action( 'wp_ajax_nopriv_vws_app', array( $this, 'vws_app' ) );

		add_action( 'wp_ajax_vws_contact_option', array( $this, 'vws_contact_option' ) );
		add_action( 'wp_ajax_nopriv_vws_contact_option', array( $this, 'vws_contact_option' ) );

		add_action( 'wp_ajax_vws_download', array( $this, 'vws_download' ) );
		add_action( 'wp_ajax_nopriv_vws_download', array( $this, 'vws_download' ) );

		add_action( 'wp_ajax_vws_render_restream_player', array( $this, 'ajaxRenderRestreamPlayer' ) );
		add_action( 'wp_ajax_nopriv_vws_render_restream_player', array( $this, 'ajaxRenderRestreamPlayer' ) );

		add_filter( 'vws_crm_site_manager_account_stats', array( $this, 'site_manager_account_stats' ), 10, 3 );
		add_filter( 'vws_crm_site_manager_accounts_config', array( $this, 'site_manager_accounts_config' ), 10, 1 );
		add_filter( 'vws_crm_site_manager_contact_summary', array( $this, 'site_manager_contact_summary' ), 10, 4 );
		add_filter( 'vws_crm_contact_analysis', array( $this, 'site_manager_contact_analysis' ), 10, 2 );
		add_filter( 'vwsm_mcp_site_context', array( $this, 'site_manager_mcp_site_context' ), 10, 3 );
		$this->wiki_plugins_loaded();

		// Bust language list cache whenever DeepL updates the available language list
		add_action( 'update_option_VWdeepLlangs', function() {
			delete_transient( 'vws_lang_list' );
			wp_cache_delete( 'vws_lang_options', 'vws' );
		} );

		// settings link in plugins view
		$plugin = plugin_basename( __FILE__ );
		add_filter( "plugin_action_links_$plugin", array( $this, 'settings_link' ) );

		add_filter( 'the_content', array( $this, 'the_content' ), 101 ); // high priority to run at end

		//buddypress / BuddyBoss
		if ( function_exists( 'bp_is_active' ) ) {
			add_action( 'bp_setup_nav', array( $this, 'bp_setup_nav' ) );
		}

		// check db version
		$plugin_version = '2026.07.31';
		$installed_version = get_option( 'vwSupport_db_version' );

		if ( $installed_version != $plugin_version ) {
			//update tables
			global $wpdb;
			$wpdb->flush();
			$charset_collate = $wpdb->get_charset_collate();

			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$table_tickets = $wpdb->prefix . 'vws_tickets';
			$table_ticket_contacts = $wpdb->prefix . 'vws_ticket_contacts';
			$table_messages = $wpdb->prefix . 'vws_messages';
			$table_departments = $wpdb->prefix . 'vws_departments';
			$table_cans = $wpdb->prefix . 'vws_cans';

			$table_sites = $wpdb->prefix . 'vws_sites';
			$table_properties = $wpdb->prefix . 'vws_properties'; //payments, services, etc

			$table_tags = $wpdb->prefix . 'vws_tags'; //tag definitions
			$table_tagged = $wpdb->prefix . 'vws_tagged'; //tagged contacts, tickets, messages
			$table_lead_forms = $wpdb->prefix . 'vws_lead_forms';
			$table_leads = $wpdb->prefix . 'vws_leads';

			//department type: 0 = site, 1 = context site (report), 2 = context owner (request); site: 0 = all sites (common), ticket type matches department type

			$sql = "CREATE TABLE `$table_contacts` (
			  `id` int(11) NOT NULL AUTO_INCREMENT,
			  `uid` int(11) NOT NULL,
			  `name` varchar(64) NOT NULL,
			  `contact` varchar(64) NOT NULL,
			  `type` varchar(16) NOT NULL,
			  `created` int(11) NOT NULL,
			  `pin` char(6) NOT NULL,
			  `confirmed` int(11) NOT NULL,
			  `meta` mediumtext NOT NULL,
			  `site` int(11) NOT NULL DEFAULT '0',
			  `laccess` int(11) NOT NULL DEFAULT '0',
			  `lmessage` int(11) NOT NULL DEFAULT '0',
			  `lform` int(11) NOT NULL DEFAULT '0',
			  `organizationId` int(11) NOT NULL DEFAULT '0',
			  PRIMARY KEY (`id`),
			  KEY `uid` (`uid`),
			  KEY `name` (`name`),
			  KEY `contact` (`contact`),
			  KEY `type` (`type`),
			  KEY `confirmed` (`confirmed`),
			  KEY `created` (`created`),
			  KEY `laccess` (`laccess`),
			  KEY `lmessage` (`lmessage`),
			  KEY `lform` (`lform`),
			  KEY `site` (`site`),
			  KEY `organizationId` (`organizationId`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper.com - Support - Contacts @2022';

			CREATE TABLE `$table_tickets` (
			  `id` int(11) NOT NULL AUTO_INCREMENT,
			  `department` int(11) NOT NULL,
			  `type` tinyint(4) NOT NULL DEFAULT '0',
			  `site` int(11) NOT NULL DEFAULT '0',
			  `content` int(11) NOT NULL DEFAULT '0',
			  `creator` int(11) NOT NULL DEFAULT '0',
			  `meta` mediumtext NOT NULL,
			  `created` int(11) NOT NULL,
			  `updated` int(11) NOT NULL,
			  `status` tinyint(4) NOT NULL DEFAULT '0',
			  PRIMARY KEY (`id`),
			  KEY `type` (`type`),
			  KEY `site` (`site`),
			  KEY `content` (`content`),
			  KEY `creator` (`creator`),
			  KEY `updated` (`updated`),
			  KEY `status` (`status`),
			  KEY `department` (`department`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper  - Support - Tickets @2022';

			CREATE TABLE `$table_ticket_contacts` (
			  `id` int(11) NOT NULL AUTO_INCREMENT,
			  `tid` int(11) NOT NULL,
			  `cid` int(11) NOT NULL,
			  `rep` tinyint(4) NOT NULL DEFAULT '0',
			  `pin` char(6),
			  `status` TINYINT NOT NULL DEFAULT '0',
			  `meta` TEXT NOT NULL,
			  PRIMARY KEY (`id`),
			  KEY `tid` (`tid`),
			  KEY `cid` (`cid`),
			  KEY `status` (`status`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper.com - Support - Ticket Contacts @2022';

			CREATE TABLE `$table_messages` (
			  `id` int(11) NOT NULL AUTO_INCREMENT,
			  `tid` int(11) NOT NULL,
			  `cid` int(11) NOT NULL,
			  `content` mediumtext NOT NULL,
			  `meta` mediumtext NOT NULL,
			  `created` int(11) NOT NULL,
			  `status` tinyint(4) NOT NULL DEFAULT '0',
			  PRIMARY KEY (`id`),
			  KEY `cid` (`cid`),
			  KEY `tid` (`tid`),
			  KEY `created` (`created`),
			  KEY `status` (`status`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper.com - Support - Messages @2025';

			CREATE TABLE `$table_departments` (
			  `id` int(11) NOT NULL AUTO_INCREMENT,
			  `name` varchar(64) NOT NULL,
			  `type` tinyint(4) NOT NULL,
			  `site` int(11) NOT NULL DEFAULT '0',
			  `meta` mediumtext NOT NULL,
			  PRIMARY KEY (`id`),
			  KEY `type` (`type`),
			  KEY `site` (`site`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper  - Support - Departments @2022';

			CREATE TABLE `$table_sites` (
		  	`id` int(11) NOT NULL AUTO_INCREMENT,
		  	`name` varchar(64) NOT NULL,
		  	`meta` mediumtext NOT NULL,
		  	PRIMARY KEY (`id`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper  - Support - Sites @2022';

			CREATE TABLE `$table_properties` (
			  `id` int(11) NOT NULL AUTO_INCREMENT,
			  `type` varchar(32) NOT NULL,
			  `name` varchar(64) NOT NULL,
			  `value` varchar(64) NOT NULL,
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
			  KEY `value` (`value`),
			  KEY `category` (`category`),
			  KEY `group` (`group`),
			  KEY `owner` (`owner`),
			  KEY `cid` (`cid`),
			  KEY `created` (`created`),
			  KEY `updated` (`updated`),
			  KEY `status` (`status`),
			  KEY `site` (`site`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper  - Support - Properties @2023';

			CREATE TABLE `$table_cans` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`title` varchar(64) NOT NULL,
				`message` mediumtext NOT NULL,
				`cid` int(11) NOT NULL,
			PRIMARY KEY (`id`),
			KEY `cid` (`cid`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper  - Support - Cans @2023';

				CREATE TABLE `$table_tags` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`tag` varchar(64) NOT NULL,
				`type` varchar(16) NOT NULL DEFAULT '',
				`visibility` varchar(16) NOT NULL DEFAULT '',				
				`duration` int(11) NOT NULL,
			PRIMARY KEY (`id`),
			KEY `tag` (`tag`),
			KEY `type` (`type`),
			KEY `visibility` (`visibility`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper  - Support - Tags @2024';
	
			CREATE TABLE `$table_tagged` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`tag` int(11) NOT NULL,
				`class` varchar(16) NOT NULL DEFAULT '',
				`item` int(11) NOT NULL,
				`created` int(11) NOT NULL,
				`trigger` int(11) NOT NULL,
			PRIMARY KEY (`id`),
			KEY `tag` (`tag`),
			KEY `class` (`class`),
			KEY `item` (`item`),
			KEY `created` (`created`),
			KEY `trigger` (`trigger`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper  - Support - Tagged @2024';

			CREATE TABLE `$table_lead_forms` (
				`id` int(11) NOT NULL AUTO_INCREMENT,
				`title` varchar(191) NOT NULL,
				`form_key` varchar(64) NOT NULL,
				`fields` longtext NOT NULL,
				`status` tinyint(4) NOT NULL DEFAULT '1',
				`submissions` int(11) NOT NULL DEFAULT '0',
				`spam_submissions` int(11) NOT NULL DEFAULT '0',
				`created` int(11) NOT NULL,
				`updated` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `form_key` (`form_key`),
				KEY `status` (`status`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper Support Lead Forms @2026';

			CREATE TABLE `$table_leads` (
				`id` bigint(20) NOT NULL AUTO_INCREMENT,
				`form_id` int(11) NOT NULL,
				`token` char(64) NOT NULL,
				`fields` longtext NOT NULL,
				`referral` text NOT NULL,
				`ip` varchar(64) NOT NULL,
				`user_agent` varchar(1000) NOT NULL,
				`country` varchar(191) NOT NULL,
				`created` int(11) NOT NULL,
				`contact_id` int(11) NOT NULL DEFAULT '0',
				`conversation_id` int(11) NOT NULL DEFAULT '0',
				PRIMARY KEY (`id`),
				UNIQUE KEY `token` (`token`),
				KEY `form_id_created` (`form_id`,`created`),
				KEY `contact_id` (`contact_id`)
			) ENGINE=InnoDB $charset_collate COMMENT='VideoWhisper Support Lead Analytics @2026';
			";

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql );

			if ( ! $installed_version ) {
				add_option( 'vwSupport_db_version', $plugin_version );
			} else {
				update_option( 'vwSupport_db_version', $plugin_version );
				// Bust translation cache so the new version's strings are picked up immediately.
				delete_transient( 'vws_translations_' . substr( md5( $installed_version ), 0, 8 ) );
			}
			$wpdb->flush();

		//if
		}

	//plugins_loaded
	}

	static function tagSet($tag, $item, $class = 'conversation',  $type ='', $visibility = '', $duration = 0)
	{
		if (!$tag) return; //no tag

		//tag item: create tag if not exists, add tag if not already tagged
		global $wpdb;
		$table_tags = $wpdb->prefix . 'vws_tags';
		$table_tagged = $wpdb->prefix . 'vws_tagged';

		$tagID = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table_tags WHERE tag = %s AND type = %s AND visibility = %s", $tag, $type, $visibility ) );

		if (!$tagID)
		{
			$wpdb->insert( $table_tags, array( 'tag' => $tag, 'type' => $type, 'visibility' => $visibility, 'duration' => $duration ) );
			$tagID = $wpdb->insert_id;
		}

		$taggedID = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table_tagged WHERE tag = %d AND class = %s AND item = %d", $tagID, $class, $item ) );

		if (!$taggedID)
		{
			$wpdb->insert( $table_tagged, array( 'tag' => $tagID, 'class' => $class, 'item' => $item, 'created' => time() ) );
		}
		
	}

	static function tagRemove($tag, $item, $class = 'conversation')
	{
		//remove from tagged list 
		global $wpdb;
		$table_tags = $wpdb->prefix . 'vws_tags';
		$table_tagged = $wpdb->prefix . 'vws_tagged';

		$tagID = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table_tags WHERE tag = %s", $tag ) );
		if (!$tagID) return;

		$wpdb->delete( $table_tagged, array( 'tag' => $tagID, 'class' => $class, 'item' => $item ) );

	}

	static function tagGet($item, $class = 'conversation', $visibility = '')
	{
		//get array of all tags for item as $tag => $created, last added first
		global $wpdb;
		$table_tags = $wpdb->prefix . 'vws_tags';
		$table_tagged = $wpdb->prefix . 'vws_tagged';

		$tags = $wpdb->get_results( $wpdb->prepare( "SELECT t.tag, tg.created FROM $table_tags t, $table_tagged tg WHERE tg.tag = t.id AND tg.class = %s AND tg.item = %d AND t.visibility = %s ORDER BY tg.created DESC", $class, $item, $visibility ) );

		$tagList = array();
		foreach ($tags as $tag)
		{
			$tagList[$tag->tag] = $tag->created;
		}

		return $tagList;
	}

	function the_content( $content ) {

	$options = self::getOptions();
	$afterContent = '';

	if ($options['buttons'])
	{
		self::enqueueUI();
		$afterContent = do_shortcode( '[videowhisper_support_buttons]' );
	}

	// ! content page
	if ( ! is_single() && ! is_page() ) {
		return $content . $afterContent; // listings
	}

	$postID = get_the_ID();
		$preContent = '';

		// content report
		if (isset($options['p_videowhisper_support']))
		if ( $options['postTypesContent'] ) {
				$type = get_post_type( $postID );
				$postTypes = explode( ',', $options['postTypesContent'] );
				foreach ( $postTypes as $postType )
					if ( $type == trim( $postType ) ) {
						$preContent .= '<a class="ui ' . ( $options['interfaceClass'] ?? '' ) . ' tiny compact button" href="' . add_query_arg( 'content', $postID, get_permalink( $options['p_videowhisper_support'] ?? 0 ) ) . '"><i class="flag icon"></i> ' . __( 'Report', 'live-support-tickets' ) . ' ' . ucwords( $type ) . ' </a>';
					}
				}

		// contact author
		if ( isset($options['p_videowhisper_support']) && $options['postTypesAuthor']) {
		$type = get_post_type( $postID );
		$postTypes = explode( ',', $options['postTypesAuthor'] );
		foreach ( $postTypes as $postType )
			if ( $type == trim( $postType ) ) {
				$author = get_post_field( 'post_author', $postID );
				$user = get_user_by( 'id', $author );
				if ($user) {
					$userName = $user->display_name;
					$preContent .= '<a class="ui ' . ( $options['interfaceClass'] ?? '' ) . ' tiny compact button" href="' . add_query_arg( ['creator'=> $author, 'content' => $postID ], get_permalink( $options['p_videowhisper_support'] ?? 0 ) ) . '"><i class="question circle icon"></i> ' . __( 'Contact', 'live-support-tickets' ) . ' ' . $user->display_name . ' </a>';
				}
			}
		}

		//nothing to add
		if (!$preContent) return $content . $afterContent;

		//before or after
		if ($options['buttonsPosition'] != 'before' )
		{
			$afterContent = $preContent . $afterContent;
			$preContent = '';
		}

				self::enqueueUI();
				return $preContent. $content . $afterContent ;

	}

function init() {
		$options = get_option( 'VWsupportOptions' );

add_action( 'rest_api_init', [ $this, 'restRoutes'] );
add_action( 'rest_api_init', [ $this, 'wiki_rest_routes'] );
$this->wiki_init();


if ( $options['corsACLO'] ?? false ) {
	$http_origin = get_http_origin();

	$found   = 0;
	$domains = explode( ',', $options['corsACLO'] );
	foreach ( $domains as $domain ) {
		if ( $http_origin == trim( $domain ) ) {
			$found = 1;
		}
	}

	if ( $found ) {
		header( 'Access-Control-Allow-Origin: ' . $http_origin );
		header( 'Access-Control-Allow-Methods: POST, GET, OPTIONS, PUT, DELETE, HEAD' ); // POST, GET, OPTIONS, PUT, DELETE, HEAD
		header( 'Access-Control-Allow-Credentials: true' );
		header( 'Access-Control-Allow-Headers: X-WP-Nonce, Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With' ); // Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With

		if ( 'OPTIONS' == $_SERVER['REQUEST_METHOD'] ) {
			status_header( 200 );
			exit();
			}
		}
	//if
	}

		//init()
		}


		static function path2url($file, $Protocol='https://')
		{
			if (is_ssl() && $Protocol=='http://') $Protocol='https://';

			$site_parts = wp_parse_url( site_url() );
			$url = $Protocol . ( $site_parts['host'] ?? '' ) . ( isset( $site_parts['port'] ) ? ':' . absint( $site_parts['port'] ) : '' );

			//on godaddy hosting uploads is in different folder like /var/www/clients/ ..
			$upload_dir = wp_upload_dir();
			if (strstr($file, $upload_dir['basedir']))
				return  $upload_dir['baseurl'] . str_replace($upload_dir['basedir'], '', $file);

			//folder under WP path
			require_once(ABSPATH . 'wp-admin/includes/file.php');
			if (strstr($file, get_home_path()))
				return site_url() . str_replace(get_home_path(), '', $file);

			//under document root
			if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) && 0 === strpos( $file, trailingslashit( $_SERVER['DOCUMENT_ROOT'] ) ) )
				return  $url . str_replace($_SERVER['DOCUMENT_ROOT'], '', $file);

			return $url . $file;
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

			if (!$timersPath) return 1;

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
		//bp
		 function bp_setup_nav() {
			 global $bp;

			 if (!$bp) return;
	 		 if (! $bp->displayed_user ) return;
			 if ( empty($bp->displayed_user->id) ) return;

			 $userID = $bp->displayed_user->id;

			 $user = get_userdata( $userID );
			 if (!$user) return;

			 $options = self::getOptions();

			if ( self::rolesUser( $options['rolesCreator'], $user ) )
			{

			bp_core_new_nav_item(
				array(
					'name'                    => 'Contact',
					'slug'                    => 'support',
					'screen_function'         => array( $this, 'bp_support_screen' ),
					'position'                => 41,
					'show_for_displayed_user' => true,
					'parent_url'              => $bp->displayed_user->domain,
					'parent_slug'             => $bp->profile->slug,
					'default_subnav_slug'     => 'support',
				)
			);

			}

		}

		function bp_support_screen() {
			// Add title and content here - last is to call the members plugin.php template.
			add_action( 'bp_template_title', array( $this, 'bp_support_title' ) );
			add_action( 'bp_template_content', array( $this, 'bp_support_content' ) );
			bp_core_load_template( 'buddypress/members/single/plugins' );
		}
		
		function bp_support_title() {
			echo esc_html(__( 'Contact Creator', 'live-support-tickets' ));
		}

		function bp_support_content() {
			global $bp;
			$userID = $bp->displayed_user->id;

			echo do_shortcode( '[videowhisper_support params="creator:' . intval( $userID ) . '"]' );
		}
		//bp

		static function set_logged_in_cookie( $logged_in_cookie ){
			$_COOKIE[LOGGED_IN_COOKIE] = $logged_in_cookie;
		}

		static function get_support_frontend_url( $options = null, $prefer_conversations = true ) {
			if ( ! is_array( $options ) ) {
				$options = self::getOptions( true );
			}

			$page_ids = array();
			if ( $prefer_conversations && ! empty( $options['p_videowhisper_support_conversations'] ) ) {
				$page_ids[] = intval( $options['p_videowhisper_support_conversations'] );
			}
			if ( ! empty( $options['p_videowhisper_support'] ) ) {
				$page_ids[] = intval( $options['p_videowhisper_support'] );
			}

			foreach ( $page_ids as $page_id ) {
				if ( $page_id > 0 ) {
					$permalink = get_permalink( $page_id );
					if ( $permalink ) {
						return $permalink;
					}
				}
			}

			return home_url( '/' );
		}

		static function get_support_login_page_url( $options = null, $fallback = '' ) {
			if ( ! is_array( $options ) ) {
				$options = self::getOptions( true );
			}

			if ( ! empty( $options['p_videowhisper_support_login'] ) ) {
				$permalink = get_permalink( intval( $options['p_videowhisper_support_login'] ) );
				if ( $permalink ) {
					return $permalink;
				}
			}

			if ( $fallback ) {
				return $fallback;
			}

			return self::get_support_frontend_url( $options, false );
		}

		static function get_user_contact_record( $user = null ) {
			if ( is_numeric( $user ) ) {
				$user = get_userdata( intval( $user ) );
			}
			if ( ! $user || empty( $user->ID ) ) {
				return null;
			}

			global $wpdb;
			$table_contacts = $wpdb->prefix . 'vws_contacts';

			return $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `$table_contacts` WHERE uid = %d ORDER BY confirmed DESC, id DESC LIMIT 1",
					intval( $user->ID )
				)
			);
		}

		static function is_support_representative_user( $user = null, $options = null ) {
			if ( is_numeric( $user ) ) {
				$user = get_userdata( intval( $user ) );
			}
			if ( ! $user || empty( $user->ID ) ) {
				return false;
			}

			if ( user_can( $user, 'manage_options' ) ) {
				return true;
			}

			if ( ! is_array( $options ) ) {
				$options = self::getOptions( true );
			}

			if ( ! empty( $options['rolesRepresentative'] ) && self::rolesUser( $options['rolesRepresentative'], $user ) ) {
				return true;
			}

			$contact = self::get_user_contact_record( $user );
			if ( ! $contact ) {
				return false;
			}

			$meta = self::dataUnserialize(  $contact->meta );
			return is_array( $meta ) && ! empty( $meta['representative'] );
		}

		static function can_access_support_backend( $user = null, $options = null ) {
			if ( is_numeric( $user ) ) {
				$user = get_userdata( intval( $user ) );
			}
			if ( ! $user || empty( $user->ID ) ) {
				return false;
			}

			return user_can( $user, 'manage_options' ) || self::is_support_representative_user( $user, $options );
		}

		static function get_support_login_redirect_url( $user = null, $options = null ) {
			if ( is_numeric( $user ) ) {
				$user = get_userdata( intval( $user ) );
			}
			if ( ! is_array( $options ) ) {
				$options = self::getOptions( true );
			}

			if ( $user && user_can( $user, 'manage_options' ) ) {
				return admin_url( 'admin.php?page=vw-support-conversations' );
			}

			return self::get_support_frontend_url( $options, true );
		}

		function restrict_wp_login_access() {
			$options = self::getOptions( true );
			if ( empty( $options['disableStandardLoginForm'] ) ) {
				return;
			}

			$user = wp_get_current_user();
			if ( $user && ! empty( $user->ID ) && self::can_access_support_backend( $user, $options ) ) {
				return;
			}

			$action = sanitize_key( wp_unslash( $_REQUEST['action'] ?? 'login' ) );
			if ( in_array( $action, array( 'logout', 'postpass' ), true ) ) {
				return;
			}

			$login_url = self::get_support_login_page_url( $options );
			if ( ! $login_url ) {
				return;
			}

			$message = __( 'Standard WordPress login is disabled. Please use the frontend support login page.', 'live-support-tickets' );
			if ( ! empty( $options['disablePasswordRecoveryNotifications'] ) && in_array( $action, array( 'lostpassword', 'retrievepassword', 'resetpass', 'rp' ), true ) ) {
				$message = __( 'Password recovery is disabled for regular users. Please use the frontend support login options.', 'live-support-tickets' );
			}

			wp_safe_redirect( add_query_arg( 'login_error', rawurlencode( $message ), $login_url ) );
			exit();
		}

		function restrict_wp_admin_access() {
			$options = self::getOptions( true );
			if ( empty( $options['disableUserAdminAccess'] ) || ! is_user_logged_in() ) {
				return;
			}

			if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
				return;
			}

			$current_script = wp_basename( sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ?? '' ) ) );
			if ( 'async-upload.php' === $current_script ) {
				return;
			}

			$user = wp_get_current_user();
			if ( self::can_access_support_backend( $user, $options ) ) {
				return;
			}

			wp_safe_redirect( self::get_support_frontend_url( $options, true ) );
			exit();
		}

		static function lostpassword_url( $lostpassword_url, $redirect ) {
			unset( $redirect );
			$options = self::getOptions( true );
			if ( empty( $options['disablePasswordRecoveryNotifications'] ) ) {
				return $lostpassword_url;
			}

			$current_user = wp_get_current_user();
			if ( $current_user && ! empty( $current_user->ID ) && self::can_access_support_backend( $current_user, $options ) ) {
				return $lostpassword_url;
			}

			return add_query_arg(
				'login_error',
				rawurlencode( __( 'Password recovery is disabled for regular users.', 'live-support-tickets' ) ),
				self::get_support_login_page_url( $options, $lostpassword_url )
			);
		}

		static function allow_password_reset( $allow, $user_id ) {
			$options = self::getOptions( true );
			if ( empty( $options['disablePasswordRecoveryNotifications'] ) ) {
				return $allow;
			}

			$user = get_userdata( intval( $user_id ) );
			if ( $user && self::can_access_support_backend( $user, $options ) ) {
				return $allow;
			}

			return false;
		}

		static function login_redirect( $redirect_to, $request, $user ) {
			// Get options with forced refresh to ensure latest settings
			$options = self::getOptions(true);

			// Only proceed if redirection is enabled
			if (!isset($options['redirectUser']) || !$options['redirectUser']) {
				//self::log('login_redirect: Redirection not enabled', 5, $options);
				return $redirect_to;
			}

			$target_url = self::get_support_login_redirect_url( $user, $options );
			
			// Log parameters for debugging
			$user_info = (is_object($user) && !is_wp_error($user) && !empty($user->ID)) ? 'User ID: ' . $user->ID : 'User object type: ' . gettype($user);
			//self::log( 'login_redirect called with redirect_to: ' . $redirect_to . ', request: ' . $request . ', user: ' . $user_info, 5, $options);
			//self::log( 'login_redirect options: redirectUser=' . ($options['redirectUser'] ?? 'not set') . ', p_videowhisper_support=' . ($pid ? $pid : 'not set'), 5, $options);
			

			
			// Only proceed if we have a valid support page
			if ( ! $target_url ) {
				//self::log('login_redirect: No support page configured', 3, $options);
				return $redirect_to;
			}
			
			// Check for a valid user - handle admin users differently
			if (is_object($user) && !empty($user->ID)) {
				return $target_url;
			}
			
			// Unable to determine user or redirection - return default
			//self::log('login_redirect: Using default redirect: ' . $redirect_to, 5, $options);
			return $redirect_to;
		}

			function single_template( $single_template ) {

				if ( ! is_singular() ) {
					return $single_template; // not single page/post
				}
	
				// forced template
				if  ( isset($_GET['vwtemplate']) && $_GET['vwtemplate'] == 'support' ) {
					$options = self::getOptions(); //only if enabled
					if ( $options['fullpageTemplate'] ?? false)
					{
						$single_template_new = dirname( __FILE__ ) . '/template-support.php';
						if ( file_exists( $single_template_new ) ) {
							return $single_template_new;
						}
					}

				}
	
				return $single_template;
			}
	
		

		//class
		}
//if
}
// instantiate
if ( class_exists( 'VWliveSupport' ) ) 	$liveSupport = new VWliveSupport();

// Actions and Filters
if ( isset( $liveSupport ) ) {
    add_action( 'init', array( $liveSupport, 'init' ) );
    add_action( 'plugins_loaded', array( $liveSupport, 'plugins_loaded' ) );

    // admin
    add_action( 'admin_menu', array( $liveSupport, 'admin_menu' ) );
    add_action( 'admin_bar_menu', array( $liveSupport, 'admin_bar_menu' ), 91 );

    //REST login nonce fix
    add_action( 'set_logged_in_cookie', array( $liveSupport, 'set_logged_in_cookie' ) );

    //redirect
	add_filter( 'login_redirect', array( $liveSupport, 'login_redirect' ), 1, 3 );

    //  template
    add_filter( 'single_template', array( $liveSupport, 'single_template' ) );
    add_filter( 'page_template', array( $liveSupport, 'single_template' ) );
}

// Add our hidden field to the WordPress login form
add_action('login_form', function() {
    echo '<input type="hidden" name="vw_login_complete" value="1">';
    
    // Add redirect_to field if it's not already present
    $options = VWliveSupport::getOptions();
    if (isset($options['redirectUser']) && $options['redirectUser'] && isset($options['p_videowhisper_support'])) {
        $pid = $options['p_videowhisper_support'];
        
        // Only add if redirect_to is not already in the URL
        if (!isset($_GET['redirect_to'])) {
            echo '<input type="hidden" name="redirect_to" value="' . esc_url(get_permalink($pid)) . '">';
        }
    }
});
?>
