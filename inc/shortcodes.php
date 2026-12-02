<?php
namespace VideoWhisper\LiveSupport;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

trait Shortcodes {

/**
 * Helper function to call the schedule API on Node.js server
 * @param string $endpoint API endpoint path (e.g., '/api/schedules/list')
 * @param string $token Account token for authentication
 * @param array $data Optional POST data
 * @param string $method HTTP method (GET or POST)
 * @return array|false Response array on success, false on failure
 */
private static function callScheduleAPI( $endpoint, $token, $data = array(), $method = 'GET' ) {
	$options = self::getOptions();
	$base = untrailingslashit( trim( (string) ( $options['accountsAPI'] ?? '' ) ) );
	$parts = wp_parse_url( $base );
	$endpoints = array( '/api/schedules/list', '/api/schedules/read', '/api/schedules/save', '/api/schedules/delete', '/api/streams/list', '/restreams' );
	if ( ! in_array( $endpoint, $endpoints, true ) || ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
		return array( 'success' => false, 'error' => 'Configure a valid Accounts API base URL in plugin settings.' );
	}
	// Only administrator-saved destinations are used; private streaming networks are supported.
	$args = array( 'timeout' => 30, 'redirection' => 0, 'sslverify' => ! empty( $options['apiSSL'] ), 'limit_response_size' => 2097152, 'headers' => array( 'Content-Type' => 'application/json' ) );
	$url = $base . $endpoint;
	if ( 'GET' === $method ) {
		$response = wp_remote_get( add_query_arg( array_merge( $data, array( 'token' => $token ) ), $url ), $args );
	} else {
		$args['body'] = wp_json_encode( array_merge( $data, array( 'token' => $token ) ) );
		$response = wp_remote_post( $url, $args );
	}
	// Error URLs, transport text and provider bodies can contain account credentials.
	if ( is_wp_error( $response ) ) {
		return array( 'success' => false, 'error' => 'Schedule API connection failed. Check the server URL and TLS settings.' );
	}
	$status = wp_remote_retrieve_response_code( $response );
	if ( 200 !== $status ) {
		return array( 'success' => false, 'error' => 'Schedule API returned an unsuccessful HTTP status.', 'status' => $status );
	}
	$result = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $result ) || JSON_ERROR_NONE !== json_last_error() ) {
		return array( 'success' => false, 'error' => 'Schedule API returned an invalid JSON response.' );
	}
	return $result;
}

/**
 * Normalize stream name to match server-side normalization
 * Converts to lowercase and replaces dots with hyphens
 * @param string $name Stream name to normalize
 * @return string Normalized stream name
 */
protected static function normalizeStreamName($name) {
	if (empty($name) || !is_string($name)) {
		return $name;
	}
	// Match server normalization: lowercase and replace dots with hyphens
	return strtolower(str_replace('.', '-', $name));
}

/**
 * Resolve private preview policy before exposing stream URLs.
 *
 * A known restriction takes precedence over extension-provided status.
 */
private static function channelPreviewMode( $account, $stream, $restricted = false ) {
	if ( $restricted ) {
		return 'restricted';
	}
	$mode = apply_filters( 'vws_crm_stream_preview_mode_v1', null, $account, $stream );
	return in_array( $mode, array( 'public', 'restricted', 'pending', 'unavailable' ), true ) ? $mode : null;
}

private static function channelPreviewLinks( $account, $stream, $mode ) {
	$html = 'public' === $mode ? '' : '<div class="ui info message">' . esc_html__( 'Sign in to the streaming site as the channel owner or an administrator to preview this channel.', 'live-support-tickets' ) . '</div>';
	return apply_filters( 'vws_crm_stream_preview_links_v1', $html, $account, $stream, $mode );
}

/**
 * Render channel view section with DASH/HLS player and stream URLs
 * @param array $account Account data
 * @param array $properties Account properties
 * @param string $channelName Channel name from schedule or stream
 * @param string $channelId Channel ID (filename-safe)
 * @param int $accountId Account ID
 * @param string $sourceFile Schedule filename or stream name
 * @param array $options Plugin options
 * @param string $source Source type: 'schedule' or 'stream' (default: 'schedule')
 * @return string HTML output
 */
private static function renderChannelView($account, $properties, $channelName, $channelId, $accountId, $sourceFile, $options, $source = 'schedule') {
	$htmlCode = '<div class="ui segment">';
	$htmlCode .= '<h3 class="ui header">';
	$htmlCode .= '<i class="play circle icon"></i>';
	$htmlCode .= '<div class="content">Watch Channel: ' . esc_html($channelName);
	if ($source === 'stream') {
		$htmlCode .= '<div class="sub header">Live Stream: ' . esc_html($account['name']) . ' (' . esc_html($channelId) . ')</div>';
	} else {
		$htmlCode .= '<div class="sub header">Account: ' . esc_html($account['name']) . ' (' . esc_html($channelId) . ')</div>';
	}
	$htmlCode .= '</div>';
	$htmlCode .= '</h3>';
	$privacy = self::channelPreviewMode( $account, $channelId );
	if ( null !== $privacy ) {
		$htmlCode .= self::channelPreviewLinks( $account, $channelId, $privacy );
		if ( 'public' !== $privacy ) return $htmlCode . '</div>';
	}
	
	// Back button
	$backUrlParams = array(
		'nonce' => wp_create_nonce($source === 'stream' ? 'streams' : 'schedule')
	);
	if ($source === 'stream') {
		$backUrlParams['streams'] = $accountId;
	} else {
		$backUrlParams['schedule'] = $accountId;
	}
	$backUrl = add_query_arg($backUrlParams, get_permalink());
	$backUrl = remove_query_arg(array('watch'), $backUrl);
	$htmlCode .= '<a href="' . esc_url($backUrl) . '" class="ui button">';
	$htmlCode .= '<i class="arrow left icon"></i> Back to ' . ($source === 'stream' ? 'Streams' : 'Schedule') . ' List</a>';
	
	// External visitor link
	$dashPageId = $options['p_videowhisper_support_dash'] ?? 0;
	if ($dashPageId) {
		$externalUrl = add_query_arg(array(
			'channel' => $account['name'] . '/' . $channelId,
			'pin' => ($properties['playbackPin'] ?? '')
		), get_permalink($dashPageId));
		$htmlCode .= ' <a href="' . esc_url($externalUrl) . '" class="ui button" target="_blank">';
		$htmlCode .= '<i class="external icon"></i> Visitor Player</a>';
	}
	
	$htmlCode .= '<div class="ui divider"></div>';
	
	// Get stream name from channel ID
	$streamName = $channelId;
	
	// Build DASH and HLS URLs
	$dashUrl = '';
	$hlsUrl = '';
	
	if (!empty($options['accountsDASH'])) {
		$dashUrl = trim($options['accountsDASH']) . '/' . $account['name'] . '/' . $streamName . '/index.mpd?pin=' . ($properties['playbackPin'] ?? '');
	}
	
	if (!empty($options['accountsHLS'])) {
		$hlsUrl = trim($options['accountsHLS']) . '/' . $account['name'] . '/' . $streamName . '/index.m3u8?pin=' . ($properties['playbackPin'] ?? '');
	}
	
	// Player switcher buttons
	$htmlCode .= '<div class="ui buttons" style="margin-bottom: 15px;">';
	$htmlCode .= '<button class="ui button primary" id="switch-to-dash" onclick="switchPlayer(\'dash\')">';
	$htmlCode .= '<i class="play icon"></i> DASH Player</button>';
	$htmlCode .= '<button class="ui button" id="switch-to-hls" onclick="switchPlayer(\'hls\')">';
	$htmlCode .= '<i class="play icon"></i> HLS Player</button>';
	$htmlCode .= '</div>';
	
	// DASH Player section (default)
	if ($dashUrl) {
		$htmlCode .= '<div id="dash-player-section">';
		$htmlCode .= '<h4>DASH Playback</h4>';
		
		// DASH URL input with copy button
		$htmlCode .= '<div class="ui action input fluid" style="margin-bottom: 10px;">';
		$htmlCode .= '<input type="text" id="dash-url-input" value="' . esc_attr($dashUrl) . '" readonly>';
		$htmlCode .= '<button class="ui icon button" onclick="copyToClipboard(\'dash-url-input\')">';
		$htmlCode .= '<i class="copy icon"></i></button>';
		$htmlCode .= '</div>';
		
		// DASH player
		$htmlCode .= '<div id="dash-notice" style="color: orange; margin-bottom: 8px;">DASH Stream is not available yet. Waiting for stream...</div>';
		$htmlCode .= '<video id="dash-video" muted autoplay controls style="width: 100%; max-width: 720px; height: auto;"></video>';
		$htmlCode .= '</div>';
	}
	
	// HLS Player section (hidden by default)
	if ($hlsUrl) {
		$htmlCode .= '<div id="hls-player-section" style="display: none;">';
		$htmlCode .= '<h4>HLS Playback</h4>';
		
		// HLS URL input with copy button
		$htmlCode .= '<div class="ui action input fluid" style="margin-bottom: 10px;">';
		$htmlCode .= '<input type="text" id="hls-url-input" value="' . esc_attr($hlsUrl) . '" readonly>';
		$htmlCode .= '<button class="ui icon button" onclick="copyToClipboard(\'hls-url-input\')">';
		$htmlCode .= '<i class="copy icon"></i></button>';
		$htmlCode .= '</div>';
		
		// HLS player
		$htmlCode .= '<div id="hls-notice" style="color: orange; margin-bottom: 8px;">HLS Stream is not available yet. Waiting for stream...</div>';
		$htmlCode .= '<video id="hls-video" muted autoplay controls style="width: 100%; max-width: 720px; height: auto;">';
		$htmlCode .= '<source src="' . esc_url($hlsUrl) . '" type="application/x-mpegURL">';
		$htmlCode .= '</video>';
		$htmlCode .= '</div>';
	}
	
	$htmlCode .= '</div>'; // Close segment
	
	// Add JavaScript for player switching and functionality
	wp_enqueue_script( 'dashjs', 'https://cdn.dashjs.org/latest/dash.all.min.js', array(), null, true );
	$htmlCode .= '<script>
var currentPlayer = "dash";
var dashPlayer = null;
var dashRetryInterval = null;
var hlsRetryInterval = null;

function switchPlayer(type) {
	currentPlayer = type;
	
	if (type === "dash") {
		document.getElementById("dash-player-section").style.display = "block";
		document.getElementById("hls-player-section").style.display = "none";
		document.getElementById("switch-to-dash").classList.add("primary");
		document.getElementById("switch-to-hls").classList.remove("primary");
		
		// Initialize DASH player if not already done
		if (!dashPlayer) {
			initDashPlayer();
		}
	} else {
		document.getElementById("dash-player-section").style.display = "none";
		document.getElementById("hls-player-section").style.display = "block";
		document.getElementById("switch-to-hls").classList.add("primary");
		document.getElementById("switch-to-dash").classList.remove("primary");
		
		// Stop DASH player
		if (dashPlayer) {
			dashPlayer.pause();
		}
		
		// Start HLS player
		initHlsPlayer();
	}
}

function copyToClipboard(inputId) {
	var input = document.getElementById(inputId);
	input.select();
	input.setSelectionRange(0, 99999);
	document.execCommand("copy");
	
	// Show brief success message
	var button = event.target.closest("button");
	var icon = button.querySelector("i");
	icon.className = "check icon";
	setTimeout(function() {
		icon.className = "copy icon";
	}, 2000);
}

function initDashPlayer() {
	var dashVideo = document.getElementById("dash-video");
	var dashNotice = document.getElementById("dash-notice");
	var dashUrl = "' . esc_js($dashUrl) . '";
	
	if (!dashVideo || !window.dashjs) return;
	
	// Error recovery state
	var dashRecoveryAttempt = 0;
	var dashMaxRecoveryAttempts = 4;
	var dashRecoveryDelays = [1000, 2000, 4000, 8000]; // Exponential backoff
	var dashLastPlaybackTime = 0;
	var dashRecoveryTimeout = null;
	
	function recoverDashPlayer(errorType) {
		if (dashRecoveryAttempt >= dashMaxRecoveryAttempts) {
			console.log("DASH player: Maximum recovery attempts reached");
			dashNotice.innerHTML = "<strong>Stream Error:</strong> Playback recovery failed. Please reload the page.";
			dashNotice.style.display = "";
			return;
		}
		
		var delay = dashRecoveryDelays[dashRecoveryAttempt] || 8000;
		dashRecoveryAttempt++;
		
		console.log("DASH player: Attempting recovery " + dashRecoveryAttempt + "/" + dashMaxRecoveryAttempts + " in " + (delay/1000) + "s due to " + errorType);
		dashNotice.innerHTML = "<strong>Stream Recovery:</strong> Reconnecting... (attempt " + dashRecoveryAttempt + "/" + dashMaxRecoveryAttempts + ")";
		dashNotice.style.display = "";
		
		if (dashRecoveryTimeout) clearTimeout(dashRecoveryTimeout);
		
		dashRecoveryTimeout = setTimeout(function() {
			try {
				// Save current playback position
				if (dashPlayer && !dashPlayer.isPaused()) {
					dashLastPlaybackTime = dashPlayer.time() || 0;
				}
				
				// Reset player
				if (dashPlayer) {
					dashPlayer.reset();
				}
				
				// Reinitialize
				dashPlayer = dashjs.MediaPlayer().create();
				dashPlayer.initialize(dashVideo, dashUrl, true);
				
				// Resume from saved position if available
				if (dashLastPlaybackTime > 0) {
					dashPlayer.seek(dashLastPlaybackTime);
				}
				
				setupDashPlayerEvents();
			} catch(e) {
				console.log("DASH player recovery error:", e);
				recoverDashPlayer("exception");
			}
		}, delay);
	}
	
	function setupDashPlayerEvents() {
		dashPlayer.on(dashjs.MediaPlayer.events.PLAYBACK_STARTED, function() {
			dashNotice.style.display = "none";
			clearInterval(dashRetryInterval);
			dashRecoveryAttempt = 0; // Reset recovery counter on successful playback
			dashLastPlaybackTime = 0;
		});
		
		dashPlayer.on(dashjs.MediaPlayer.events.ERROR, function(e) {
			var errorType = (e && e.error) ? e.error.code : "unknown";
			console.log("DASH player error:", errorType, e);
			
			// Critical errors that need recovery
			if (errorType.indexOf("MEDIA_ERR_DECODE") >= 0 || 
			    errorType.indexOf("MEDIA_ERR_SRC_NOT_SUPPORTED") >= 0 ||
			    errorType.indexOf("MANIFEST") >= 0) {
				recoverDashPlayer(errorType);
			} else {
				dashNotice.innerHTML = "<strong>Stream Notice:</strong> Minor playback issue detected...";
				dashNotice.style.display = "";
			}
		});
		
		// Monitor for stalls/freezes
		var lastTime = 0;
		var stallCount = 0;
		dashPlayer.on(dashjs.MediaPlayer.events.PLAYBACK_TIME_UPDATED, function(e) {
			if (e && e.time) {
				if (lastTime === e.time && !dashPlayer.isPaused()) {
					stallCount++;
					if (stallCount > 10) { // 10 seconds of no progress
						console.log("DASH player: Playback stalled, attempting recovery");
						recoverDashPlayer("stall");
						stallCount = 0;
					}
				} else {
					stallCount = 0;
				}
				lastTime = e.time;
			}
		});
		
		// Retry every 5 seconds if not playing
		dashRetryInterval = setInterval(function() {
			if (currentPlayer === "dash" && dashPlayer && (dashPlayer.isPaused() || dashPlayer.time() === 0)) {
				dashPlayer.attachSource(dashUrl);
			}
		}, 5000);
	}
	
	try {
		dashPlayer = dashjs.MediaPlayer().create();
		dashPlayer.initialize(dashVideo, dashUrl, true);
		setupDashPlayerEvents();
	} catch(e) {
		console.log("DASH player initialization error:", e);
		recoverDashPlayer("initialization");
	}
}

function initHlsPlayer() {
	var hlsVideo = document.getElementById("hls-video");
	var hlsNotice = document.getElementById("hls-notice");
	
	if (!hlsVideo) return;
	
	hlsVideo.load();
	hlsVideo.play().catch(function(){});
	
	hlsVideo.addEventListener("playing", function() {
		hlsNotice.style.display = "none";
		clearInterval(hlsRetryInterval);
	});
	
	hlsVideo.addEventListener("error", function() {
		hlsNotice.style.display = "";
	});
	
	// Retry every 5 seconds if not playing
	clearInterval(hlsRetryInterval);
	hlsRetryInterval = setInterval(function() {
		if (currentPlayer === "hls" && hlsVideo && (hlsVideo.readyState < 3 || hlsVideo.paused)) {
			hlsVideo.load();
			hlsVideo.play().catch(function(){});
		}
	}, 5000);
}

// Initialize DASH player on page load
if (window.dashjs) {
	initDashPlayer();
} else {
	setTimeout(initDashPlayer, 1000);
}
</script>';
	
	return $htmlCode;
}

static function videowhisper_support_schedule( $atts )
{
	if ( ! is_user_logged_in() ) {
		return '<i class="lock icon"></i>' . __( 'Login to Access!', 'live-support-tickets' ) . '<BR><a class="ui button primary qbutton" href="' . wp_login_url() . '">' . __( 'Login', 'live-support-tickets' ) . '</a>';
	}

	global $wpdb;

	$atts = shortcode_atts( array(
		'account_id' => '0',
	), $atts );

	$atts = array_map( 'intval', $atts );

	$options = self::getOptions();

	// Get current user contact
	if (!current_user_can('manage_options')) {
		$current_user = wp_get_current_user();
		$email = $current_user->user_email;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE contact = %s AND type = 'email' LIMIT 1", $table_contacts, $email ) );
		$contactId = $contact ? intval($contact->id) : 0;
		if (!$contactId) {
			return '<p>' . __( 'Contact not found for current user.', 'live-support-tickets' ) . '</p>';
		}
	}

	if (!$options['accounts_db'] || !$options['accounts_host']) {
		return '<p>Remote accounts are disabled. Admin did not configure accounts_db and accounts_host in settings.</p>';
	}

	$mysqli = self::openAccountsDatabase( $options );

	if ($mysqli->connect_error) {
		return '<BR><font color="red">Database connection failed: ' . esc_html($mysqli->connect_error) . '</font>';
	}

	self::enqueueUI(
		array(
			'css' => self::getFomanticComponents( 'schedule_css' ),
			'js'  => self::getFomanticComponents( 'schedule_js' ),
		)
	);

	$htmlCode = '<!-- VideoWhisper Schedule Management -->';

	// Get account info
	$accountId = intval($atts['account_id']);
	if (!$accountId) {
		return '<p>No account specified.</p>';
	}

	$account_sql = "SELECT * FROM accounts WHERE id = " . intval($accountId);
	$account_result = $mysqli->query($account_sql);
	if (!$account_result || $account_result->num_rows === 0) {
		return '<p>Account not found.</p>';
	}

	$account = $account_result->fetch_assoc();
	$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

	// Security check: verify account belongs to contact (unless admin)
	if (!current_user_can('manage_options') && isset($contactId)) {
		if ($account['contactId'] != $contactId) {
			return '<p>' . __( 'Access Denied: You do not have permission to manage schedules for this account.', 'live-support-tickets' ) . '</p>';
		}
	}

	// Check if schedule is enabled
	$planId = $account['planId'];
	$planData = $mysqli->query("SELECT * FROM plans WHERE id='$planId'")->fetch_assoc();
	$plan = $planData ? json_decode($planData['properties'], true) : array();

	if (!($plan['schedule'] ?? false) || !($properties['schedule'] ?? false)) {
		return '<p>Schedule feature is not enabled for this account.</p>';
	}

	$recordUser = $properties['recordUser'] ?? '';
	$schedulePath = $properties['schedulePath'] ?? '';

	if (!$recordUser || !$schedulePath) {
		return '<p>Schedule is not configured properly. Please configure recordUser and schedulePath in account settings.</p>';
	}

	// Build full schedule path
	$userHome = '/home/' . $recordUser;
	$fullSchedulePath = $userHome . '/' . $schedulePath;
	
	// Get account token for API authentication
	$accountToken = $account['token'] ?? '';
	if (!$accountToken) {
		return '<p>Account token not found. Cannot access schedules.</p>';
	}

	// Initialize htmlCode for messages
	$htmlCode = '';

	// Get list of schedule files from API
	$apiResponse = self::callScheduleAPI('/api/schedules/list', $accountToken, array(), 'GET');

	// Check if API call failed
	if (!$apiResponse || !$apiResponse['success']) {
		$error_msg = $apiResponse['error'] ?? 'Unknown error';
		$error_url = $apiResponse['url'] ?? '';
		$error_status = $apiResponse['status'] ?? '';
		$response_preview = $apiResponse['response_preview'] ?? '';
		
		$error_html = '<div class="ui error message">';
		$error_html .= '<div class="header">Failed to Access Schedule API</div>';
		$error_html .= '<p><strong>Error:</strong> ' . esc_html($error_msg) . '</p>';
		
		if ($error_url) {
			$error_html .= '<p><strong>Request URL:</strong><br><code style="word-break: break-all;">' . esc_html($error_url) . '</code></p>';
		}
		
		if ($error_status) {
			$error_html .= '<p><strong>HTTP Status:</strong> ' . esc_html($error_status) . '</p>';
		}
		
		if ($response_preview) {
			$error_html .= '<p><strong>Response Preview:</strong><br><code style="word-break: break-all;">' . esc_html($response_preview) . '</code></p>';
		}
		
		$error_html .= '<p><small>Check the Accounts API server URL and TLS settings, then retry.</small></p>';
		$error_html .= '</div>';
		
		return $error_html;
	}

	// Handle delete action
	if (isset($_POST['delete_schedule']) && isset($_POST['schedule_file']) && isset($_POST['nonce'])) {
		if (wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'delete_schedule')) {
			$scheduleFile = sanitize_file_name( wp_unslash( $_POST['schedule_file'] ?? '' ) );
			
			// Call API to delete
			$deleteResponse = self::callScheduleAPI('/api/schedules/delete', $accountToken, array(
				'filename' => $scheduleFile
			), 'POST');
			
			if ($deleteResponse && $deleteResponse['success']) {
				$htmlCode .= '<div class="ui success message">Schedule file deleted: ' . esc_html($scheduleFile) . '</div>';
				// Refresh the list
				$apiResponse = self::callScheduleAPI('/api/schedules/list', $accountToken, array(), 'GET');
			} else {
				$errorMsg = $deleteResponse['error'] ?? 'Failed to delete schedule file';
				$htmlCode .= '<div class="ui error message">' . esc_html($errorMsg) . '</div>';
			}
		}
	}

	// Handle create new schedule
	if (isset($_POST['create_schedule']) && isset($_POST['channel_name']) && isset($_POST['nonce'])) {
		if (wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'create_schedule')) {
			$channelName = sanitize_text_field( wp_unslash( $_POST['channel_name'] ?? '' ) );
			
			// Normalize channel name to match server-side normalization
			$channelName = self::normalizeStreamName($channelName);
			
			if (!empty($channelName)) {
				// Create basic schedule structure
				$scheduleData = array(
					'channel' => $channelName,
					'timezone' => 'UTC',
					'schedules' => array(),
					'exceptions' => array()
				);
				
				$scheduleFileName = preg_replace('/[^a-z0-9_-]/i', '_', $channelName) . '.json';
				
				// Call API to save
				$createResponse = self::callScheduleAPI('/api/schedules/save', $accountToken, array(
					'filename' => $scheduleFileName,
					'data' => $scheduleData
				), 'POST');
				
				if ($createResponse && $createResponse['success']) {
					$htmlCode .= '<div class="ui success message">Schedule file created: ' . esc_html($scheduleFileName) . '</div>';
					// Refresh the list
					$apiResponse = self::callScheduleAPI('/api/schedules/list', $accountToken, array(), 'GET');
				} else {
					$errorMsg = $createResponse['error'] ?? 'Failed to create schedule file';
					$htmlCode .= '<div class="ui error message">' . esc_html($errorMsg) . '</div>';
				}
			} else {
				$htmlCode .= '<div class="ui error message">Channel name is required.</div>';
			}
		}
	}

	// Get schedule files from API response
	$scheduleFiles = array();
	if (isset($apiResponse['files']) && is_array($apiResponse['files'])) {
		foreach ($apiResponse['files'] as $fileInfo) {
			$scheduleFiles[] = array(
				'filename' => $fileInfo['filename'],
				'channel' => $fileInfo['channel'] ?? 'Unknown',
				'modified' => $fileInfo['modified'] ?? '',
				'size' => $fileInfo['size'] ?? 0
			);
		}
	}
	$scheduleCount = count($scheduleFiles);

	// Get scheduleMax from plan
	$scheduleMax = intval($plan['scheduleMax'] ?? 0);

	// Display header with account info
	$htmlCode .= '<h3 class="ui header">Schedule Management: ' . esc_html($account['name']) . ' #' . intval($accountId) . '</h3>';

	// Display count and limit
	$htmlCode .= '<div class="ui segment">';
	$htmlCode .= '<div class="ui statistic small">';
	$htmlCode .= '<div class="value">' . intval($scheduleCount) . '</div>';
	$htmlCode .= '<div class="label">Schedules</div>';
	$htmlCode .= '</div>';
	if ($scheduleMax > 0) {
		$htmlCode .= '<div class="ui statistic small">';
		$htmlCode .= '<div class="value">' . intval($scheduleMax) . '</div>';
		$htmlCode .= '<div class="label">Maximum</div>';
		$htmlCode .= '</div>';
	}
	$htmlCode .= '</div>';

	// Create new schedule button
	if ($scheduleMax == 0 || $scheduleCount < $scheduleMax) {
		$htmlCode .= '<button class="ui button primary" id="createScheduleBtn"><i class="plus icon"></i>Create New Schedule</button> ';
	} else {
		$htmlCode .= '<div class="ui warning message">Maximum number of schedules reached (' . intval($scheduleMax) . ').</div>';
	}
	
	// Refresh status button - manually refresh status display
	if ($scheduleCount > 0) {
		$htmlCode .= '<button class="ui button teal" id="refreshStatusBtn" title="Refresh status from server"><i class="sync icon"></i>Refresh Status</button>';
	}
	$htmlCode .= '<br><br>';

	// Create new schedule dialog
	$htmlCode .= '<div class="ui modal" id="createScheduleModal">';
	$htmlCode .= '<div class="header">Create New Schedule</div>';
	$htmlCode .= '<div class="content">';
	$htmlCode .= '<form class="ui form" method="post" id="createScheduleForm">';
	$htmlCode .= wp_nonce_field('create_schedule', 'nonce', true, false);
	$htmlCode .= '<div class="field">';
	$htmlCode .= '<label>Channel Name</label>';
	$htmlCode .= '<input type="text" name="channel_name" placeholder="Enter channel name" required>';
	$htmlCode .= '</div>';
	$htmlCode .= '<input type="hidden" name="create_schedule" value="1">';
	$htmlCode .= '</form>';
	$htmlCode .= '</div>';
	$htmlCode .= '<div class="actions">';
	$htmlCode .= '<div class="ui cancel button">Cancel</div>';
	$htmlCode .= '<div class="ui positive button" id="submitCreateSchedule">Create</div>';
	$htmlCode .= '</div>';
	$htmlCode .= '</div>';

	// List existing schedules
	if ($scheduleCount > 0) {
		$htmlCode .= '<table class="ui striped table" id="schedules-table">';
		$htmlCode .= '<thead><tr><th>Channel</th><th>File</th><th>Status</th><th>Scheduled</th><th>Playing</th><th>Modified</th><th>Process</th><th>Actions</th></tr></thead>';
		$htmlCode .= '<tbody id="schedules-table-body">';
		
		foreach ($scheduleFiles as $fileInfo) {
			$fileName = $fileInfo['filename'];
			$channelName = $fileInfo['channel'];
			$modifiedTime = $fileInfo['modified'];
			$fileSize = $fileInfo['size'];
			
			// Format modified time
			$formattedTime = gmdate('Y-m-d H:i:s', strtotime($modifiedTime));
			
			// Format file size
			$formattedSize = size_format($fileSize, 2);
			
			$htmlCode .= '<tr data-file="' . esc_attr($fileName) . '">';
			$htmlCode .= '<td>' . esc_html($channelName) . '</td>';
			$htmlCode .= '<td>' . esc_html($fileName) . '</td>';
			$htmlCode .= '<td class="status-cell"><span class="ui label grey"><i class="circle notch loading icon"></i>Loading...</span></td>';
			$htmlCode .= '<td class="scheduled-cell">-</td>';
			$htmlCode .= '<td class="playing-cell">-</td>';
			$htmlCode .= '<td>' . esc_html($formattedTime) . '</td>';
			$htmlCode .= '<td class="process-cell">-</td>';
			$htmlCode .= '<td class="actions-cell">';
			
			// Watch button
			$watchUrl = add_query_arg(array(
				'schedule' => $accountId,
				'watch' => urlencode($fileName),
				'nonce' => wp_create_nonce('watch_schedule')
			), get_permalink());
			$privacy = self::channelPreviewMode( $account, pathinfo( $fileName, PATHINFO_FILENAME ) );
			if ( null !== $privacy && 'public' !== $privacy ) {
				if ( in_array( $privacy, array( 'restricted', 'pending' ), true ) ) $htmlCode .= '<span class="ui orange label">' . esc_html__( 'Restricted', 'live-support-tickets' ) . '</span>';
				$htmlCode .= self::channelPreviewLinks( $account, pathinfo( $fileName, PATHINFO_FILENAME ), $privacy );
			} else {
				$htmlCode .= '<a class="ui button mini blue" href="' . esc_url($watchUrl) . '"><i class="play icon"></i>Watch</a> ';
			}
			
			// Reload button - forces server-side schedule reload and restart
			$htmlCode .= '<button class="ui button mini teal reload-schedule-btn" data-file="' . esc_attr($fileName) . '" title="Reload schedule from server and update status">';
			$htmlCode .= '<i class="sync icon"></i></button> ';
			
			// Enable/Disable toggle button (will be updated by JS)
			$htmlCode .= '<button class="ui button mini toggle-schedule-btn" data-file="' . esc_attr($fileName) . '" data-enabled="true">';
			$htmlCode .= '<i class="toggle on icon"></i><span class="toggle-text">Disable</span></button> ';
			
			// Edit button
			$editUrl = add_query_arg(array(
				'schedule' => $accountId,
				'edit' => urlencode($fileName),
				'nonce' => wp_create_nonce('edit_schedule')
			), get_permalink());
			$htmlCode .= '<a class="ui button mini primary" href="' . esc_url($editUrl) . '"><i class="edit icon"></i>Edit</a> ';
			
			// Delete button with confirmation
			$htmlCode .= '<button class="ui button mini red delete-schedule-btn" data-file="' . esc_attr($fileName) . '"><i class="trash icon"></i>Delete</button>';
			
			$htmlCode .= '</td>';
			$htmlCode .= '</tr>';
		}
		
		$htmlCode .= '</tbody>';
		$htmlCode .= '</table>';
	} else {
		$htmlCode .= '<div class="ui message">No schedule files found.</div>';
	}

	// Delete confirmation modal
	$htmlCode .= '<div class="ui modal" id="deleteScheduleModal">';
	$htmlCode .= '<div class="header">Delete Schedule</div>';
	$htmlCode .= '<div class="content">';
	$htmlCode .= '<p>Are you sure you want to delete this schedule file?</p>';
	$htmlCode .= '<p><strong id="deleteScheduleFileName"></strong></p>';
	$htmlCode .= '<form method="post" id="deleteScheduleForm">';
	$htmlCode .= wp_nonce_field('delete_schedule', 'nonce', true, false);
	$htmlCode .= '<input type="hidden" name="schedule_file" id="deleteScheduleFileInput">';
	$htmlCode .= '<input type="hidden" name="delete_schedule" value="1">';
	$htmlCode .= '</form>';
	$htmlCode .= '</div>';
	$htmlCode .= '<div class="actions">';
	$htmlCode .= '<div class="ui cancel button">Cancel</div>';
	$htmlCode .= '<div class="ui negative button" id="confirmDeleteSchedule">Delete</div>';
	$htmlCode .= '</div>';
	$htmlCode .= '</div>';

	// Back to accounts button
	$backUrl = remove_query_arg(array('schedule', 'edit', 'nonce'));
	$htmlCode .= '<br><a class="ui button" href="' . esc_url($backUrl) . '">Back to Accounts</a>';

	// Enqueue JavaScript file for schedule status management
	$pluginUrl = plugins_url('', dirname(__FILE__));
	wp_enqueue_script('vw-schedule-status', $pluginUrl . '/static/scripts/schedule-status.js', array('jquery'), '1.0.0', true);
	
	// Pass variables to JavaScript using wp_localize_script
	$accountToken = $account['token'] ?? '';
	$serverUrl = !empty($options['accountsAPI']) ? $options['accountsAPI'] : 'http://localhost:3001';
	$serverUrl = rtrim($serverUrl, '/');
	
	// RTMP settings for broadcast when schedule is disabled
	$accountName = $account['name'] ?? '';
	$rtmpServer = $options['accountsRTMP'] ?? '';
	$broadcastPin = $properties['broadcastPin'] ?? '';
	
	wp_localize_script('vw-schedule-status', 'vwScheduleStatus', array(
		'accountToken' => $accountToken,
		'serverUrl' => $serverUrl,
		'accountName' => $accountName,
		'rtmpServer' => $rtmpServer,
		'broadcastPin' => $broadcastPin
	));

	return $htmlCode;
}

static function videowhisper_support_schedule_editor( $atts )
{
	if ( ! is_user_logged_in() ) {
		return '<i class="lock icon"></i>' . __( 'Login to Access!', 'live-support-tickets' ) . '<BR><a class="ui button primary qbutton" href="' . wp_login_url() . '">' . __( 'Login', 'live-support-tickets' ) . '</a>';
	}

	$atts = shortcode_atts( array(
		'account_id' => '0',
		'file' => '',
	), $atts );

	$accountId = intval($atts['account_id']);
	$scheduleFile = sanitize_file_name($atts['file']);

	global $wpdb;

	$options = self::getOptions();

	// Get current user contact
	if (!current_user_can('manage_options')) {
		$current_user = wp_get_current_user();
		$email = $current_user->user_email;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE contact = %s AND type = 'email' LIMIT 1", $table_contacts, $email ) );
		$contactId = $contact ? intval($contact->id) : 0;
		if (!$contactId) {
			return '<p>' . __( 'Contact not found for current user.', 'live-support-tickets' ) . '</p>';
		}
	}

	if (!$options['accounts_db'] || !$options['accounts_host']) {
		return '<p>Remote accounts are disabled. Admin did not configure accounts_db and accounts_host in settings.</p>';
	}

	$mysqli = self::openAccountsDatabase( $options );

	if ($mysqli->connect_error) {
		return '<BR><font color="red">Database connection failed: ' . esc_html($mysqli->connect_error) . '</font>';
	}

	// Get account details
	$sql = "SELECT * FROM accounts WHERE id = " . intval($accountId);
	$result = $mysqli->query($sql);
	
	if (!$result || $result->num_rows == 0) {
		$mysqli->close();
		return '<p>' . __( 'Account not found.', 'live-support-tickets' ) . '</p>';
	}

	$account = $result->fetch_assoc();

	// Security: Check if current contact owns this account
	if (!current_user_can('manage_options')) {
		if ($account['contactId'] != $contactId) {
			$mysqli->close();
			return '<p>' . __( 'Access denied: This account does not belong to you.', 'live-support-tickets' ) . '</p>';
		}
	}

	// Get account properties
	$properties = $account['properties'] ? json_decode($account['properties'], true) : array();
	$recordUser = $properties['recordUser'] ?? '';
	$schedulePath = $properties['schedulePath'] ?? '';

	if (!$schedulePath || !$recordUser) {
		$mysqli->close();
		return '<p>' . __( 'Schedule path or record user not configured for this account.', 'live-support-tickets' ) . '</p>';
	}

	// Get account token for API authentication
	$accountToken = $account['token'] ?? '';
	if (!$accountToken) {
		$mysqli->close();
		return '<p>Account token not found. Cannot access schedules.</p>';
	}

	// Get user home directory
	$userHome = defined('USER_HOME') ? USER_HOME : '/home/';

	// Handle form submission
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['schedule_data']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'save_schedule_' . $accountId)) {
		$scheduleData = stripslashes($_POST['schedule_data']);
		$fileName = sanitize_file_name( wp_unslash( $_POST['file_name'] ?? '' ) );
		
		// Validate JSON
		$decoded = json_decode($scheduleData, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			$htmlCode = '<div class="ui error message">Invalid JSON: ' . esc_html(json_last_error_msg()) . '</div>';
		} else {
			// Normalize or regenerate channelId to match server-side normalization
			// (channelId is used in playback URLs, while channel name is kept as-is for display)
		if (isset($decoded['channelId'])) {
			$decoded['channelId'] = self::normalizeStreamName($decoded['channelId']);
		} elseif (isset($decoded['channel'])) {
			// Generate channelId from channel name if it doesn't exist
			$decoded['channelId'] = self::normalizeStreamName($decoded['channel']);
		}
		
			// Validate that all paths are relative
			$validationError = '';
			if (isset($decoded['schedule'])) {
				foreach ($decoded['schedule'] as $entry) {
					foreach (['video', 'playlist', 'folder'] as $field) {
						if (isset($entry[$field])) {
							$path = $entry[$field];
							if (strpos($path, '/') === 0 || strpos($path, '..') !== false) {
								$validationError = "Security Error: Path '$path' must be relative (no leading / or ..)";
								break 2;
							}
						}
					}
				}
			}
			
			if ($validationError) {
				$htmlCode = '<div class="ui error message">' . esc_html($validationError) . '</div>';
			} else {
				// Save via API
				$saveResponse = self::callScheduleAPI('/api/schedules/save', $accountToken, array(
					'filename' => $fileName,
					'data' => $decoded
				), 'POST');
				
				if ($saveResponse && $saveResponse['success']) {
					$htmlCode = '<div class="ui success message">
						<div class="header">
							<i class="check icon"></i> Schedule saved successfully!
						</div>
						<ul class="list">';
					
					// Show reload status if available
					if (isset($saveResponse['updated'])) {
						if ($saveResponse['updated'] === true) {
							// Boolean true means update succeeded
							$htmlCode .= '<li><i class="server icon"></i> Schedule reloaded on streaming server</li>';
						} elseif (is_array($saveResponse['updated'])) {
							// Array with details
							$updateInfo = $saveResponse['updated'];
							if (isset($updateInfo['success']) && $updateInfo['success']) {
								$htmlCode .= '<li><i class="server icon"></i> Schedule reloaded on streaming server';
								if (isset($updateInfo['loaded']) && $updateInfo['loaded'] > 0) {
									$htmlCode .= ' (' . intval($updateInfo['loaded']) . ' schedule' . ($updateInfo['loaded'] > 1 ? 's' : '') . ' loaded)';
								}
								$htmlCode .= '</li>';
							} elseif (isset($updateInfo['error'])) {
								// Only show warning if there's a specific error message
								$htmlCode .= '<li><i class="warning icon"></i> <strong>Warning:</strong> Schedule saved but reload failed - ' . esc_html($updateInfo['error']) . '</li>';
							}
						}
					}
					
					$htmlCode .= '</ul>
						<a href="' . esc_url(add_query_arg(['schedule' => $accountId, 'nonce' => wp_create_nonce('schedule')], get_permalink())) . '" class="ui button mini" style="float:right; margin-top: -10px;">
							<i class="arrow left icon"></i> Back to Schedule List
						</a>
					</div>';
				} else {
					$errorMsg = $saveResponse['error'] ?? 'Failed to save schedule file';
					$htmlCode = '<div class="ui error message">' . esc_html($errorMsg) . '</div>';
				}
			}
		}
	} else {
		$htmlCode = '';
	}

	// Load existing schedule if editing
	$scheduleData = null;
	if ($scheduleFile) {
		// Load via API
		$readResponse = self::callScheduleAPI('/api/schedules/read', $accountToken, array(
			'filename' => $scheduleFile
		), 'GET');
		
		if ($readResponse && $readResponse['success']) {
			$scheduleData = $readResponse['data'];
		} else {
			$errorMsg = $readResponse['error'] ?? 'Failed to load schedule file';
			$htmlCode .= '<div class="ui error message">' . esc_html($errorMsg) . '</div>';
		}
	}

	// Enqueue scripts and styles
	self::enqueueUI(
		array(
			'css' => self::getFomanticComponents( 'schedule_editor_css' ),
			'js'  => self::getFomanticComponents( 'schedule_editor_js' ),
		)
	);
	
	$pluginUrl = plugins_url('', dirname(__FILE__));
	wp_enqueue_style( 'vw-schedule-editor-css', $pluginUrl . '/static/scripts/schedule-editor.css' );
	wp_enqueue_script('vw-schedule-editor', $pluginUrl . '/static/scripts/schedule-editor.js', array('jquery'), '1.0.1', true);
	
	$htmlCode .= '<div class="ui container">';
	$htmlCode .= '<h2 class="ui header">';
	$htmlCode .= '<i class="calendar alternate icon"></i>';
	$htmlCode .= '<div class="content">' . ($scheduleFile ? 'Edit' : 'Create') . ' Schedule';
	$htmlCode .= '<div class="sub header">Account: ' . esc_html($account['name']) . ' (' . esc_html($recordUser) . ')</div>';
	$htmlCode .= '</div>';
	$htmlCode .= '</h2>';

	$htmlCode .= '<a href="' . esc_url(add_query_arg(['schedule' => $accountId, 'nonce' => wp_create_nonce('schedule')], get_permalink())) . '" class="ui button">';
	$htmlCode .= '<i class="arrow left icon"></i> Back to Schedule List</a>';
	$htmlCode .= '<div class="ui divider"></div>';

	// Editor container
	$htmlCode .= '<div id="schedule-editor-container"></div>';

	$htmlCode .= '<div class="ui message info" style="margin-top: 2em;">';
	$htmlCode .= '<i class="info circle icon"></i> ';
	$htmlCode .= '<strong>User Home Path:</strong> <code>' . esc_html($userHome . $recordUser . '/') . '</code><br>';
	$htmlCode .= '<strong>File Paths:</strong> All paths must be <strong>relative</strong> (no leading / or ..)';
	$htmlCode .= '</div>';

	$htmlCode .= '</div>'; // container

	// Initialize editor
	$scheduleJSON = $scheduleData ? json_encode($scheduleData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : 'null';
	$cancelUrl = esc_url(add_query_arg(['schedule' => $accountId, 'nonce' => wp_create_nonce('schedule')], get_permalink()));
	$userHomeEsc = esc_js($userHome);
	$recordUserEsc = esc_js($recordUser);
	$scheduleFileEsc = esc_js($scheduleFile);
	
	// RTMP broadcast settings
	$rtmpServer = $options['accountsRTMP'] ?? '';
	$broadcastPin = $properties['broadcastPin'] ?? '';
	
	$htmlCode .= '<script type="text/javascript">';
	$htmlCode .= 'jQuery(document).ready(function($) {';
	$htmlCode .= 'var scheduleData = ' . $scheduleJSON . ';';
	$htmlCode .= 'var userHome = "' . $userHomeEsc . '";';
	$htmlCode .= 'var recordUser = "' . $recordUserEsc . '";';
	$htmlCode .= 'var fileName = "' . $scheduleFileEsc . '";';
	// Pass RTMP settings to JavaScript
	$htmlCode .= 'var rtmpServer = "' . esc_js($rtmpServer) . '";';
	$htmlCode .= 'var accountName = "' . esc_js($account['name']) . '";';
	$htmlCode .= 'var broadcastPin = "' . esc_js($broadcastPin) . '";';
	$htmlCode .= 'if (!fileName && scheduleData && scheduleData.channel) {';
	$htmlCode .= 'fileName = scheduleData.channel + ".json";';
	$htmlCode .= '}';
	$htmlCode .= 'if (!fileName) {';
	$htmlCode .= 'fileName = "schedule.json";';
	$htmlCode .= '}';
	$htmlCode .= 'if (typeof VWScheduleEditor !== "undefined") {';
	$htmlCode .= 'VWScheduleEditor.init(scheduleData, {';
	$htmlCode .= 'userHome: userHome + recordUser + "/", ';
	$htmlCode .= 'filename: fileName, ';
	$htmlCode .= 'rtmpServer: rtmpServer, ';
	$htmlCode .= 'accountName: accountName, ';
	$htmlCode .= 'broadcastPin: broadcastPin, ';
	$htmlCode .= 'callbacks: {';
	$htmlCode .= 'onSave: function(data, file) {';
	$htmlCode .= 'var form = $("<form>", {method: "POST", action: window.location.href});';
	$htmlCode .= 'form.append($("<input>", {type: "hidden", name: "_wpnonce", value: "' . esc_js(wp_create_nonce('save_schedule_' . $accountId)) . '"}));';
	$htmlCode .= 'form.append($("<input>", {type: "hidden", name: "schedule_data", value: JSON.stringify(data, null, 2)}));';
	$htmlCode .= 'form.append($("<input>", {type: "hidden", name: "file_name", value: file}));';
	$htmlCode .= 'form.appendTo("body").submit();';
	$htmlCode .= '},';
	$htmlCode .= 'onCancel: function() {';
	$htmlCode .= 'window.location.href = "' . $cancelUrl . '";';
	$htmlCode .= '}';
	$htmlCode .= '}';
	$htmlCode .= '});';
	$htmlCode .= '} else {';
	$htmlCode .= 'console.error("VWScheduleEditor not loaded");';
	$htmlCode .= 'alert("Schedule editor script failed to load. Please refresh the page.");';
	$htmlCode .= '}';
	$htmlCode .= '});';
	$htmlCode .= '</script>';

	$mysqli->close();

	return $htmlCode;
}

static function videowhisper_support_account_stats( $atts )
{
	if ( ! is_user_logged_in() ) return 'Login required!';

	global $wpdb;

	// Parse shortcode attributes
	$atts = shortcode_atts( array(
		'contact_id' => '0', 
		'account_id' => '0',
	), $atts );

	$atts = array_map( 'intval', $atts );

	$options = self::getOptions();

	// A shortcode attribute is not proof that the viewer owns a contact.
	if (!current_user_can('manage_options')) {
			$current_user = wp_get_current_user();
			if (!$current_user || !$current_user->ID) return 'Not permitted!';

			$table_contacts = $wpdb->prefix . 'vws_contacts';
			$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE uid = %d LIMIT 1", $table_contacts, $current_user->ID ) );
			$atts['contact_id'] = $contact ? intval($contact->id) : 0;
			if (!$atts['contact_id']) {
				return '<p>' . __( 'Contact not found for current user.', 'live-support-tickets' ) . '</p>';
			}
			$contactId = $atts['contact_id'];
	}

	if (!$options['accounts_db'] || !$options['accounts_host']) {
		return '<p>Remote accounts are disabled. Admin did not configure accounts_db and accounts_host in settings.</p>';
	}

	$accountsDB = self::openAccountsDatabase( $options );

	if ($accountsDB->connect_error) {
		return '<p>' . esc_html__( 'Account statistics are temporarily unavailable. Please contact support.', 'live-support-tickets' ) . '</p>';
	}

	// Check if 'accounts' and 'stats' tables exist
	$tables = $accountsDB->query("SHOW TABLES LIKE 'accounts'");
	if ($tables->num_rows == 0) {
		$accountsDB->close();
		return '<p>Accounts table does not exist.</p>';
	}

	$tables = $accountsDB->query("SHOW TABLES LIKE 'stats'");
	if ($tables->num_rows == 0) {
		$accountsDB->close();
		return '<p>Stats table does not exist.</p>';
	}

	self::enqueueUI(
		array(
			'css' => self::getFomanticComponents( 'account_stats_css' ),
			'js'  => self::getFomanticComponents( 'account_stats_js' ),
		)
	);

	$htmlCode = '<!-- VideoWhisper Account Stats -->';

	// Create alias for backward compatibility with rest of function
	$mysqli = $accountsDB;

	// Get filter parameters from GET request
		$start_date = isset($_GET['start_date']) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ?? '' ) ) : gmdate('Y-m-d', strtotime('-30 days'));
		$end_date = isset($_GET['end_date']) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ?? '' ) ) : gmdate('Y-m-d');
		$interval = isset($_GET['interval']) ? sanitize_text_field( wp_unslash( $_GET['interval'] ?? '' ) ) : 'daily';
		$items = max(1, min(1000, isset($_GET['items']) ? intval($_GET['items']) : 50)); // Ensure items is between 1 and 1000
		$sort_input = isset($_GET['sort']) ? sanitize_text_field( wp_unslash( $_GET['sort'] ?? '' ) ) : '';
		// Set default sorting based on view type
		if ($atts['account_id']) {
			// Account view: default sort by period (newest first)
			$allowed_sorts = ['period', 'connects', 'disconnects', 'rejects', 'maxVideoBitrate', 'maxAudioBitrate', 'maxPlayers', 'maxBroadcasters', 'duration', 'durationPlay'];
			$sort = in_array($sort_input, $allowed_sorts) ? $sort_input : 'period';
		} else {
			// Account list view: default sort by connects
			$allowed_sorts = ['account_name', 'connects', 'disconnects', 'rejects', 'maxVideoBitrate', 'maxAudioBitrate', 'maxPlayers', 'maxBroadcasters', 'duration', 'durationPlay'];
			$sort = in_array($sort_input, $allowed_sorts) ? $sort_input : 'connects';
		}
		$page = max(1, isset($_GET['page']) ? intval($_GET['page']) : 1); // Ensure page is at least 1

		// Build the form
		$htmlCode .= '<div class="ui segment">';
		$htmlCode .= '<form class="ui form" method="GET">';
		
		// Preserve existing GET parameters, including the WordPress admin page parameter
		foreach ($_GET as $key => $value) {
			if (!in_array($key, ['start_date', 'end_date', 'interval', 'items', 'sort'])) {
				// Always preserve the 'page' parameter to stay on the same admin page
				$htmlCode .= '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr($value) . '">';
			}
		}
		
		$htmlCode .= '<div class="ui grid">';
		$htmlCode .= '<div class="four wide column">';
		$htmlCode .= '<div class="field">';
		$htmlCode .= '<label>' . __('Start Date', 'live-support-tickets') . '</label>';
		$htmlCode .= '<input type="date" name="start_date" value="' . esc_attr($start_date) . '">';
		$htmlCode .= '</div>';
		$htmlCode .= '</div>';
		
		$htmlCode .= '<div class="four wide column">';
		$htmlCode .= '<div class="field">';
		$htmlCode .= '<label>' . __('End Date', 'live-support-tickets') . '</label>';
		$htmlCode .= '<input type="date" name="end_date" value="' . esc_attr($end_date) . '">';
		$htmlCode .= '</div>';
		$htmlCode .= '</div>';
		
		// Interval dropdown - only show if account_id is provided
		if ($atts['account_id']) {
			$htmlCode .= '<div class="three wide column">';
			$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>' . __('Interval', 'live-support-tickets') . '</label>';
			$htmlCode .= '<select name="interval" class="ui dropdown">';
			$htmlCode .= '<option value="hourly"' . ($interval == 'hourly' ? ' selected' : '') . '>' . __('Hourly', 'live-support-tickets') . '</option>';
			$htmlCode .= '<option value="daily"' . ($interval == 'daily' ? ' selected' : '') . '>' . __('Daily', 'live-support-tickets') . '</option>';
			$htmlCode .= '<option value="weekly"' . ($interval == 'weekly' ? ' selected' : '') . '>' . __('Weekly', 'live-support-tickets') . '</option>';
			$htmlCode .= '<option value="monthly"' . ($interval == 'monthly' ? ' selected' : '') . '>' . __('Monthly', 'live-support-tickets') . '</option>';
			$htmlCode .= '</select>';
			$htmlCode .= '</div>';
			$htmlCode .= '</div>';
		}
		
		$htmlCode .= '<div class="two wide column">';
		$htmlCode .= '<div class="field">';
		$htmlCode .= '<label>' . __('Items', 'live-support-tickets') . '</label>';
		$htmlCode .= '<select name="items" class="ui dropdown">';
		$htmlCode .= '<option value="20"' . ($items == 20 ? ' selected' : '') . '>20</option>';
		$htmlCode .= '<option value="50"' . ($items == 50 ? ' selected' : '') . '>50</option>';
		$htmlCode .= '<option value="100"' . ($items == 100 ? ' selected' : '') . '>100</option>';
		$htmlCode .= '</select>';
		$htmlCode .= '</div>';
		$htmlCode .= '</div>';
		
		$htmlCode .= '<div class="two wide column">';
		$htmlCode .= '<div class="field">';
		$htmlCode .= '<label>&nbsp;</label>';
		$htmlCode .= '<button type="submit" class="ui primary button">' . __('Filter', 'live-support-tickets') . '</button>';
		$htmlCode .= '</div>';
		$htmlCode .= '</div>';
		
		// Add "List" button if account_id came from URL GET parameter (not shortcode attribute)
		if ($atts['account_id'] && isset($_GET['account_id'])) {
			$list_url = remove_query_arg('account_id');
			$htmlCode .= '<div class="two wide column">';
			$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>&nbsp;</label>';
			$htmlCode .= '<a href="' . esc_url($list_url) . '" class="ui button">' . __('List', 'live-support-tickets') . '</a>';
			$htmlCode .= '</div>';
			$htmlCode .= '</div>';
		}
		
		$htmlCode .= '</div>'; // end grid
		$htmlCode .= '</form>';
		$htmlCode .= '</div>'; // end segment

		// Query stats from database
		$offset = ($page - 1) * $items;
		
		if ($atts['account_id']) {
			// Show stats by interval for specific account
			$sql_where = "s.accountId = " . intval($atts['account_id']);
			$sql_where .= " AND DATE(s.intervalStart) >= '" . $mysqli->real_escape_string($start_date) . "'";
			$sql_where .= " AND DATE(s.intervalEnd) <= '" . $mysqli->real_escape_string($end_date) . "'";
			
			$group_by = '';
			$select_date = '';
			switch ($interval) {
				case 'hourly':
					$select_date = "DATE_FORMAT(s.intervalStart, '%Y-%m-%d %H:00') as period";
					$group_by = "DATE_FORMAT(s.intervalStart, '%Y-%m-%d %H')";
					break;
				case 'weekly':
					$select_date = "YEARWEEK(s.intervalStart) as period";
					$group_by = "YEARWEEK(s.intervalStart)";
					break;
				case 'monthly':
					$select_date = "DATE_FORMAT(s.intervalStart, '%Y-%m') as period";
					$group_by = "DATE_FORMAT(s.intervalStart, '%Y-%m')";
					break;
				default: // daily
					$select_date = "DATE(s.intervalStart) as period";
					$group_by = "DATE(s.intervalStart)";
					break;
			}
			
			$sql = "SELECT $select_date, 
					SUM(s.connects) as connects,
					SUM(s.disconnects) as disconnects,
					SUM(s.rejects) as rejects,
					MAX(s.maxVideoBitrate) as maxVideoBitrate,
					MAX(s.maxAudioBitrate) as maxAudioBitrate,
					MAX(s.maxPlayers) as maxPlayers,
					MAX(s.maxBroadcasters) as maxBroadcasters,
					SUM(s.duration) as duration,
					SUM(s.durationPlay) as durationPlay,
					a.name as account_name
					FROM stats s 
					LEFT JOIN accounts a ON s.accountId = a.id
					WHERE $sql_where
					GROUP BY $group_by
					ORDER BY $sort DESC
					LIMIT $items OFFSET $offset";
					
			$count_sql = "SELECT COUNT(DISTINCT $group_by) as total 
						  FROM stats s 
						  WHERE $sql_where";
		} else {
			// Show stats by account
			$sql_where = "DATE(s.intervalStart) >= '" . $mysqli->real_escape_string($start_date) . "'";
			$sql_where .= " AND DATE(s.intervalEnd) <= '" . $mysqli->real_escape_string($end_date) . "'";
			
			if ($atts['contact_id']) {
				$sql_where .= " AND a.contactId = " . intval($atts['contact_id']);
			}
			
			$sql = "SELECT a.name as account_name, a.id as account_id,
					SUM(s.connects) as connects,
					SUM(s.disconnects) as disconnects,
					SUM(s.rejects) as rejects,
					MAX(s.maxVideoBitrate) as maxVideoBitrate,
					MAX(s.maxAudioBitrate) as maxAudioBitrate,
					MAX(s.maxPlayers) as maxPlayers,
					MAX(s.maxBroadcasters) as maxBroadcasters,
					SUM(s.duration) as duration,
					SUM(s.durationPlay) as durationPlay
					FROM stats s 
					LEFT JOIN accounts a ON s.accountId = a.id
					WHERE $sql_where
					GROUP BY s.accountId
					ORDER BY $sort DESC
					LIMIT $items OFFSET $offset";
					
			$count_sql = "SELECT COUNT(DISTINCT s.accountId) as total 
						  FROM stats s 
						  LEFT JOIN accounts a ON s.accountId = a.id
						  WHERE $sql_where";
		}
		
		// Security check: if not admin and account_id is specified, verify account belongs to contact
		if (!current_user_can('manage_options') && $atts['account_id'] && $atts['contact_id']) {
			$security_sql = "SELECT a.id FROM accounts a WHERE a.id = " . intval($atts['account_id']) . " AND a.contactId = " . intval($atts['contact_id']);
			$security_result = $mysqli->query($security_sql);
			if (!$security_result || $security_result->num_rows === 0) {
				$htmlCode .= '<div class="ui negative message">';
				$htmlCode .= '<div class="header">' . __('Access Denied', 'live-support-tickets') . '</div>';
				$htmlCode .= '<p>' . __('You do not have permission to view statistics for this account.', 'live-support-tickets') . '</p>';
				$htmlCode .= '</div>';
				$mysqli->close();
				return $htmlCode;
			}
		}
		
		$result = $mysqli->query($sql);
		if (!$result) {
			$htmlCode .= '<div class="ui negative message">';
			$htmlCode .= '<div class="header">' . __('MySQL Query Error', 'live-support-tickets') . '</div>';
			if ( current_user_can( 'manage_options' ) ) {
				$htmlCode .= '<p>' . esc_html( $mysqli->error ) . '</p>';
			}
			$htmlCode .= '</div>';
			$mysqli->close();
			return $htmlCode;
		}

		$count_result = $mysqli->query($count_sql);
		if (!$count_result) {
			$htmlCode .= '<div class="ui negative message">';
			$htmlCode .= '<div class="header">' . __('MySQL Count Query Error', 'live-support-tickets') . '</div>';
			if ( current_user_can( 'manage_options' ) ) {
				$htmlCode .= '<p>' . esc_html( $mysqli->error ) . '</p>';
			}
			$htmlCode .= '</div>';
			$mysqli->close();
			return $htmlCode;
		}

		$total_rows = $count_result->fetch_assoc()['total'];
		
		// Build results table
		
		// Display account name header when showing individual account stats
		if ($atts['account_id']) {
			// Get account name for the header
			$account_name_sql = "SELECT name FROM accounts WHERE id = " . intval($atts['account_id']);
			$account_name_result = $mysqli->query($account_name_sql);
			if ($account_name_result && $account_name_result->num_rows > 0) {
				$account_name_row = $account_name_result->fetch_assoc();
				$htmlCode .= '<h3 class="ui header">' . esc_html($account_name_row['name']) . ' #' . intval($atts['account_id']) . '</h3>';
			}
		}
		
		if ($result && $result->num_rows > 0) {
			$htmlCode .= '<table class="ui striped table small">';
			$htmlCode .= '<thead>';
			$htmlCode .= '<tr>';
			
			if ($atts['account_id']) {
				// Create sortable header for Period
				$period_url = add_query_arg('sort', 'period');
				$period_class = ($sort == 'period') ? ' class="sorted descending"' : '';
				$htmlCode .= '<th' . $period_class . '><a href="' . esc_url($period_url) . '">' . __('Period', 'live-support-tickets') . '</a></th>';
			} else {
				// Create sortable header for Account
				$account_url = add_query_arg('sort', 'account_name');
				$account_class = ($sort == 'account_name') ? ' class="sorted descending"' : '';
				$htmlCode .= '<th' . $account_class . '><a href="' . esc_url($account_url) . '">' . __('Account', 'live-support-tickets') . '</a></th>';
			}
			
			// Create sortable headers for stats columns
			$connects_url = add_query_arg('sort', 'connects');
			$connects_class = ($sort == 'connects') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $connects_class . '><a href="' . esc_url($connects_url) . '">' . __('Connects', 'live-support-tickets') . '</a></th>';
			
			$disconnects_url = add_query_arg('sort', 'disconnects');
			$disconnects_class = ($sort == 'disconnects') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $disconnects_class . '><a href="' . esc_url($disconnects_url) . '">' . __('Disconnects', 'live-support-tickets') . '</a></th>';
			
			$rejects_url = add_query_arg('sort', 'rejects');
			$rejects_class = ($sort == 'rejects') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $rejects_class . '><a href="' . esc_url($rejects_url) . '">' . __('Rejects', 'live-support-tickets') . '</a></th>';
			
			$max_video_url = add_query_arg('sort', 'maxVideoBitrate');
			$max_video_class = ($sort == 'maxVideoBitrate') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $max_video_class . '><a href="' . esc_url($max_video_url) . '">' . __('Max Video Bitrate (kbps)', 'live-support-tickets') . '</a></th>';
			
			$max_audio_url = add_query_arg('sort', 'maxAudioBitrate');
			$max_audio_class = ($sort == 'maxAudioBitrate') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $max_audio_class . '><a href="' . esc_url($max_audio_url) . '">' . __('Max Audio Bitrate (kbps)', 'live-support-tickets') . '</a></th>';
			
			$max_players_url = add_query_arg('sort', 'maxPlayers');
			$max_players_class = ($sort == 'maxPlayers') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $max_players_class . '><a href="' . esc_url($max_players_url) . '">' . __('Max Players', 'live-support-tickets') . '</a></th>';
			
			$max_broadcasters_url = add_query_arg('sort', 'maxBroadcasters');
			$max_broadcasters_class = ($sort == 'maxBroadcasters') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $max_broadcasters_class . '><a href="' . esc_url($max_broadcasters_url) . '">' . __('Max Broadcasters', 'live-support-tickets') . '</a></th>';
			
			$duration_url = add_query_arg('sort', 'duration');
			$duration_class = ($sort == 'duration') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $duration_class . '><a href="' . esc_url($duration_url) . '">' . __('Duration (s)', 'live-support-tickets') . '</a></th>';
			
			$duration_play_url = add_query_arg('sort', 'durationPlay');
			$duration_play_class = ($sort == 'durationPlay') ? ' class="sorted descending"' : '';
			$htmlCode .= '<th' . $duration_play_class . '><a href="' . esc_url($duration_play_url) . '">' . __('Playback Duration (s)', 'live-support-tickets') . '</a></th>';
			
			$htmlCode .= '</tr>';
			$htmlCode .= '</thead>';
			$htmlCode .= '<tbody>';
			
			while ($row = $result->fetch_assoc()) {
				$htmlCode .= '<tr>';
				
				if ($atts['account_id']) {
					$htmlCode .= '<td>' . esc_html($row['period']) . '</td>';
				} else {
					// Create clickable account name that preserves all current filters
					$account_url = add_query_arg(array(
						'account_id' => intval($row['account_id']),
						'start_date' => $start_date,
						'end_date' => $end_date,
						'interval' => $interval,
						'items' => $items
					));
					$htmlCode .= '<td><a href="' . esc_url($account_url) . '" class="ui button mini primary">' . esc_html($row['account_name']) . '</a></td>';
				}
				
				$htmlCode .= '<td>' . intval($row['connects']) . '</td>';
				$htmlCode .= '<td>' . intval($row['disconnects']) . '</td>';
				$htmlCode .= '<td>' . intval($row['rejects']) . '</td>';
				$htmlCode .= '<td>' . intval($row['maxVideoBitrate']) . '</td>';
				$htmlCode .= '<td>' . intval($row['maxAudioBitrate']) . '</td>';
				$htmlCode .= '<td>' . intval($row['maxPlayers']) . '</td>';
				$htmlCode .= '<td>' . intval($row['maxBroadcasters']) . '</td>';
				$htmlCode .= '<td>' . intval($row['duration']) . '</td>';
				$htmlCode .= '<td>' . intval($row['durationPlay']) . '</td>';
				$htmlCode .= '</tr>';
			}
			
			$htmlCode .= '</tbody>';
			$htmlCode .= '</table>';
			
			// Pagination
			if ($total_rows > $items) {
				$total_pages = ceil($total_rows / $items);
				$htmlCode .= '<div class="ui pagination menu">';
				
				// Previous page
				if ($page > 1) {
					$prev_url = add_query_arg('page', $page - 1);
					$htmlCode .= '<a class="item" href="' . esc_url($prev_url) . '">' . __('Previous', 'live-support-tickets') . '</a>';
				}
				
				// Page numbers
				for ($i = 1; $i <= $total_pages; $i++) {
					$page_url = add_query_arg('page', $i);
					$active_class = ($i == $page) ? ' active' : '';
					$htmlCode .= '<a class="item' . $active_class . '" href="' . esc_url($page_url) . '">' . $i . '</a>';
				}
				
				// Next page
				if ($page < $total_pages) {
					$next_url = add_query_arg('page', $page + 1);
					$htmlCode .= '<a class="item" href="' . esc_url($next_url) . '">' . __('Next', 'live-support-tickets') . '</a>';
				}
				
			}
			
		} else {
			$htmlCode .= '<div class="ui warning message">';
			$htmlCode .= '<div class="header">' . __('No Statistics Found', 'live-support-tickets') . '</div>';
			$htmlCode .= '<p>' . __('No statistics found for the selected criteria.', 'live-support-tickets') . '</p>';
			
			if (defined('WP_DEBUG') && WP_DEBUG) {
				$htmlCode .= '<div class="ui small header">' . __('Debug Information:', 'live-support-tickets') . '</div>';
				$htmlCode .= '<ul>';
				$htmlCode .= '<li>' . __('Date range:', 'live-support-tickets') . ' ' . esc_html($start_date) . ' - ' . esc_html($end_date) . '</li>';
				$htmlCode .= '<li>' . __('Contact ID:', 'live-support-tickets') . ' ' . intval($atts['contact_id']) . '</li>';
				$htmlCode .= '<li>' . __('Account ID:', 'live-support-tickets') . ' ' . intval($atts['account_id']) . '</li>';
				$htmlCode .= '<li>' . __('Total rows in count query:', 'live-support-tickets') . ' ' . intval($total_rows) . '</li>';
				$htmlCode .= '</ul>';
				
				// Check if tables have any data at all
				$test_stats = $mysqli->query("SELECT COUNT(*) as total FROM stats");
				$test_accounts = $mysqli->query("SELECT COUNT(*) as total FROM accounts");
				
				if ($test_stats && $test_accounts) {
					$stats_count = $test_stats->fetch_assoc()['total'];
					$accounts_count = $test_accounts->fetch_assoc()['total'];
					$htmlCode .= '<p><strong>' . __('Table data check:', 'live-support-tickets') . '</strong></p>';
					$htmlCode .= '<ul>';
					$htmlCode .= '<li>' . __('Total records in stats table:', 'live-support-tickets') . ' ' . intval($stats_count) . '</li>';
					$htmlCode .= '<li>' . __('Total records in accounts table:', 'live-support-tickets') . ' ' . intval($accounts_count) . '</li>';
					$htmlCode .= '</ul>';
				}
			}
			
			$htmlCode .= '</div>';
		}
		
		// Debug information (remove in production)
		if (defined('WP_DEBUG') && WP_DEBUG) {
			$htmlCode .= '<div class="ui info message">';
			$htmlCode .= '<div class="header">' . __('Debug Information', 'live-support-tickets') . '</div>';
			$htmlCode .= '<p>' . __('Query executed successfully. Total rows found:', 'live-support-tickets') . ' ' . intval($total_rows) . '</p>';
			$htmlCode .= '<p>' . __('Result rows:', 'live-support-tickets') . ' ' . intval($result->num_rows) . '</p>';
			$htmlCode .= '<details><summary>' . __('Main Query', 'live-support-tickets') . '</summary><pre>' . esc_html($sql) . '</pre></details>';
			$htmlCode .= '<details><summary>' . __('Count Query', 'live-support-tickets') . '</summary><pre>' . esc_html($count_sql) . '</pre></details>';
			$htmlCode .= '</div>';
		}
		
		$htmlCode .= '</div>'; // end segment
		
		$mysqli->close();

		return $htmlCode;

}

	static function rolesUser( $csvRoles, $user)
{
	// user has any of the listed roles
	// if (self::rolesUser( $option['rolesDonate'], wp_get_current_user() )
	
	if (!$csvRoles) return true; //all allowed if not defined
	if (!$user) return false;
	if (!is_array($user->roles)) return false;
	
	$roles = explode(',', $csvRoles);
	foreach ($roles as $key => $value) $roles[$key] = trim($value);
	
	if ( self::any_in_array( $roles, $user->roles ) ) return true;
	
	return false;
}

static function any_in_array( $array1 = null, $array2 = null ) {

	if (!is_array($array1)) return false;
	if (!is_array($array2)) return false;
	
	foreach ( $array1 as $value ) {
		if ( in_array( $value, $array2 ) ) {
			return true;
		}
	}
		return false;
}

function vws_settings()
{
	//admin-ajax : retrieve logged in user session info, nonce, contact, app config

	$options = self::getOptions();
	$token   = sanitize_text_field( trim( wp_unslash( $_GET['token'] ?? '' ) ) );
	$format  = sanitize_key( wp_unslash( $_GET['format'] ?? '' ) );

	if ( ob_get_length() ) {
		ob_clean();
	}

	$send_ini_error = static function ( $message ) {
		header( 'Content-Type: text/plain; charset=' . get_option( 'blog_charset' ) );
		echo '[VideoWhisper Streaming Server Settings]' . PHP_EOL;
		echo 'error="' . esc_attr( $message ) . '"' . PHP_EOL . PHP_EOL;
		die();
	};

	if ( ! $token ) {
		if ( 'json' === $format ) {
			wp_send_json( array( 'error' => 'Token not provided.' ), 400 );
		}

		$send_ini_error( 'Token not provided.' );
	}

	if ( ! ( $options['accounts_db'] ?? false ) || ! ( $options['accounts_host'] ?? false ) ) {
		if ( 'json' === $format ) {
			wp_send_json( array( 'error' => 'Accounts db not configured.' ), 500 );
		}

		$send_ini_error( 'Accounts db not configured.' );
	}

	$settings = self::remoteGetSettings( $token, $options );
	if ( ! $settings ) {
		if ( 'json' === $format ) {
			wp_send_json( array( 'error' => 'Account not found for provided token.' ), 404 );
		}

		$send_ini_error( 'Account not found for provided token.' );
	}

	if ( ! empty( $options['accountsAPI'] ) ) {
		$accountsDB = self::openAccountsDatabase( $options );
		if ( ! $accountsDB->connect_error ) {
			$stmt = $accountsDB->prepare( 'SELECT `id` FROM `accounts` WHERE `token` = ? LIMIT 1' );
			if ( $stmt ) {
				$stmt->bind_param( 's', $token );
				$stmt->execute();
				$account = $stmt->get_result()->fetch_assoc();
				$stmt->close();

				if ( ! empty( $account['id'] ) && self::timeTo( 'updateAccountsBySettings' . intval( $account['id'] ), 180, $options ) ) {
					self::updateAccountsAPI( $options );
				}
			}
			$accountsDB->close();
		}
	}

	if ( 'json' === $format ) {
		wp_send_json( $settings );
	}

	header( 'Content-Type: text/plain; charset=' . get_option( 'blog_charset' ) );
	echo '[VideoWhisper Streaming Server Settings]' . PHP_EOL;
	foreach ( $settings as $key => $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			$value = wp_json_encode( $value );
		}

		echo esc_attr( $key ) . '="' . esc_attr( $value ) . '"' . PHP_EOL;
	}
	echo PHP_EOL;
	die();
}

static function register_url( $url ) {
	if( is_admin() ) {
		return $url;
	}

	$options = self::getOptions();
	$register_page = ( $options['p_videowhisper_support'] ?? false ) ? get_permalink( $options['p_videowhisper_support'] ) : $url;

	return $register_page;
}

static function login_url($login_url, $redirect, $force_reauth)
{
	$options = self::getOptions();
	$login_page = self::get_support_login_page_url( $options, $login_url );
	if ($redirect ?? false) $login_page = add_query_arg( 'redirect_to', $redirect, $login_page );
	return $login_page;
}

static function after_setup_theme() {
//handle contact login before output

$options = self::getOptions();
if (!isset($options['contactLogin']) || !$options['contactLogin']) return; //frontend contact login handling not enabled

//email login
	if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'GET' )
	if ( isset($_GET['lpin']) && isset($_GET['luid']) && isset($_GET['ltime']) )
	{
		$error  = '';
		$status = '';
		$url = '';

		$pin = sanitize_text_field( wp_unslash( $_GET['lpin'] ?? '' ) );
		$uid = intval( $_GET['luid'] );
		$ltime = intval( $_GET['ltime'] );

		//get user meta: vwSupport_pin, vwSupport_pin_time
		$lastPin = get_user_meta( $uid, 'vwSupport_pin', true );
		$lastPinTime = intval( get_user_meta( $uid, 'vwSupport_pin_time', true ) );

		$options = self::getOptions();

		if ( $lastPin && $lastPinTime && $lastPin == $pin && $lastPinTime == $ltime )
		{
			// Login user
			// Set current user
			wp_set_current_user( $uid );

			// Set authentication cookie
			wp_set_auth_cookie( $uid, true ); // Remember Me functionality

			// Mark this as a completed login for tracking
			$_REQUEST['vw_login_complete'] = 1;
			
			// Get the current user for role checking
			$current_user = get_user_by('id', $uid);
			
			$redirect_to = self::get_support_login_redirect_url( $current_user, $options );
			
			// Use the login_redirect filter to get the final URL
			$redirect_to = apply_filters('login_redirect', $redirect_to, '', $current_user);
			
			// Add a success parameter for tracking
			$redirect_to = add_query_arg('contact_login', 'success', $redirect_to);
			
			// Do the login action
			do_action('wp_login', $current_user->user_login, $current_user);
			
			// Redirect to the final destination
			wp_safe_redirect($redirect_to);
			exit();
		}
		else 
		{
			$error = 'Invalid login parameters.';
				wp_safe_redirect( add_query_arg( 'login_error', urlencode( $error ), get_permalink( $options['p_videowhisper_support_login'] ) ) );
		}

	}

//regular logout
	if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'GET' )
		if ( isset($_GET['logout']) && isset($_GET['verify']) && !isset($_GET['error']) )
		{
				$error  = '';
				$status = '';
				$url = '';

			$options = self::getOptions();
			if ($options['p_videowhisper_support_login']) $url = get_permalink( $options['p_videowhisper_support_login'] );

			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['verify'] ?? '' ) ), 'logout' . $_GET['logout'] ) )
			{
			wp_logout();
			}
			else
			{
				$error .=  '<li>' . __( 'Nonce incorrect for logout. Could be cache related: Try again!', 'live-support-tickets' ) . '</li>';

			}

				if ( $error ) {
					$status = 'warning';

					if (!$url) $url = wp_login_url();
					wp_safe_redirect( add_query_arg( 'login_error', urlencode( $error ),  $url ) );
				}
				else
				{
					if (!$url) $url = get_site_url();
					wp_safe_redirect( $url );
				}

			exit();
		}

//handle regular (user/pass) support login
		if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST' ) {
			if ( $_POST['videowhisper_support_login'] ?? false) {
				$error  = '';
				$status = '';

				$options = self::getOptions();

				// Before handling username/password login, check for global rate limiting by IP
				if (isset($_SERVER['REMOTE_ADDR'])) {
					$ip_address = \VWliveSupport::get_ip_address();
					$failed_login_count = get_transient('vws_failed_login_count_' . md5($ip_address));
					
					// If there have been too many global attempts from this IP, block for 30 minutes
					if ($failed_login_count && $failed_login_count > 20) {
						$error .= '<li>' . __('Too many login attempts from this IP address. Please try again later.', 'live-support-tickets') . '</li>';
						\VWliveSupport::log('Login blocked due to too many attempts from IP: ' . $ip_address, 1, $options);
						wp_safe_redirect(add_query_arg('login_error', urlencode($error), get_permalink($options['p_videowhisper_support_login'])));
						exit();
					}
				}

				$login = sanitize_text_field( wp_unslash( $_POST['login'] ?? '' ) );
				$password = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ?? '' ) : '';

				if ( ! $password ) {
					$error .= '<li>' . __( 'A password is required.', 'live-support-tickets' ) . '</li>';
				}
				if ( ! $login ) {
					$error .= '<li>' . __( 'A login (username) is required.', 'live-support-tickets' ) . '</li>';
				}

				if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['videowhisper'] ?? '' ) ), 'vw_login' ) ) {
					$error .=  '<li>' . __( 'Nonce incorrect for login. Could be cache related: Try again!' , 'live-support-tickets' ) . '</li>';
				}

				if ( self::recaptchaEnabled( $options ) ) {
					$recaptcha_response = sanitize_text_field( wp_unslash( $_POST['recaptcha_response'] ?? '' ) );
					$recaptcha = self::verifyRecaptchaV3( $recaptcha_response, 'login', $options );
					if ( is_wp_error( $recaptcha ) ) {
						$error .= '<li>' . esc_html( $recaptcha->get_error_message() ) . '</li>';
					}
				}

				if ( $error ) {
					$status = 'warning';
					wp_safe_redirect( add_query_arg( 'login_error', urlencode( $error ), get_permalink( $options['p_videowhisper_support_login'] ) ) );
				} else {
					// Try to get user by username to check for rate limiting
					// We do this before authentication to prevent username enumeration
					$user_by_login = get_user_by('login', $login);
					$user_by_email = get_user_by('email', $login);
					$target_user = $user_by_login ? $user_by_login : $user_by_email;
					
					if ($target_user) {
						// Check for rate limiting - attempts in last 15 minutes
						$attempts = intval(get_user_meta($target_user->ID, 'vwSupport_login_pass_attempts', true));
						$last_attempt = intval(get_user_meta($target_user->ID, 'vwSupport_login_pass_last', true));
						
						// Reset attempts if last attempt was more than 15 minutes ago
						if ((time() - $last_attempt) > 900) {
							$attempts = 0;
						}
						
						// Update attempt counter before login attempt
						update_user_meta($target_user->ID, 'vwSupport_login_pass_attempts', $attempts + 1);
						update_user_meta($target_user->ID, 'vwSupport_login_pass_last', time());
						
						// Limit to 5 attempts per 15 minutes per user
						if ($attempts >= 5) {
							$error = '<li>' . __('Too many login attempts for this account. Please try again later or use the email login option.', 'live-support-tickets') . '</li>';
							
							// Log the attempt
							\VWliveSupport::log('Login blocked for user ' . $login . ' due to too many attempts. IP: ' . \VWliveSupport::get_ip_address(), 1, $options);
							
							wp_safe_redirect(add_query_arg('login_error', urlencode($error), get_permalink($options['p_videowhisper_support_login'])));
							exit();
						}
					}

					$login_user = wp_signon(
						array(
							'user_login'    => $login,
							'user_password' => $password,
							'remember'      => true,
						),
						is_ssl()
					);

					if ( $login_user && !is_wp_error( $login_user ) ) {
						// Reset login attempt counters on successful login
						delete_user_meta($login_user->ID, 'vwSupport_login_pass_attempts');
						
						// Save login IP and timestamp
						update_user_meta($login_user->ID, 'videowhisper_ip_login', \VWliveSupport::get_ip_address());
						update_user_meta($login_user->ID, 'videowhisper_login_time', time());
						
						// Log successful login
						\VWliveSupport::log('Successful login for user: ' . $login_user->user_login . ' from IP: ' . \VWliveSupport::get_ip_address(), 2, $options);
						
						// Let WordPress handle redirection through login_redirect filter
						// Set current user and auth cookie to ensure login_redirect gets called with proper user
						wp_set_current_user($login_user->ID);
						wp_set_auth_cookie($login_user->ID, true);
						
						// Add a flag to track source of login
						$_REQUEST['vw_login_complete'] = 1;
						
						$redirect_to = self::get_support_login_redirect_url( $login_user, $options );
						
						// Let login_redirect filter process this
						$redirect_to = apply_filters('login_redirect', $redirect_to, '', $login_user);
						
						// Redirect
						wp_safe_redirect($redirect_to);
						exit();
					}

					if ( is_wp_error( $login_user ) ) {
						$status = 'warning';
						$error = $login_user->get_error_message() . "\n";
						
						// Track failed login by IP address
						$ip_address = \VWliveSupport::get_ip_address();
						$failed_login_count = get_transient('vws_failed_login_count_' . md5($ip_address)) ?: 0;
						$failed_login_count++;
						
						// Store for 30 minutes
						set_transient('vws_failed_login_count_' . md5($ip_address), $failed_login_count, 1800);
						
						// Log the failed attempt
						\VWliveSupport::log('Failed login attempt for username "' . $login . '" from IP ' . $ip_address . ' (attempt #' . $failed_login_count . ')', 1, $options);
						
						// Add a delay to slow down brute force attacks
						sleep(1);
						
						wp_safe_redirect( add_query_arg( 'login_error', urlencode( $error ), get_permalink( $options['p_videowhisper_support_login'] ) ) );
						exit();
					}
				}

				// end process login
			}
		}
}

/**
 * Add hook to catch all login methods and ensure redirection
 * This acts as a safety net if other redirection methods fail
 */
static function after_setup_theme_redirect() {
	// Only run this if a user is logged in
	if (!is_user_logged_in()) return;
	
	// Get current user
	$current_user = wp_get_current_user();
	if (!$current_user->exists()) return;
	
	// Get options
	$options = self::getOptions();
	
	// Skip if redirection isn't enabled
	if (!isset($options['redirectUser']) || !$options['redirectUser']) return;
	
	// Skip if we're already on an admin page
	if (is_admin()) return;
	
	// Skip if we've already processed this page load
	if (isset($GLOBALS['vw_redirect_processed'])) return;
	$GLOBALS['vw_redirect_processed'] = true;
	
	// Skip if this isn't a login event - look for our markers
	// Check for login markers or if this is the login.php page
	$is_login_event = false;
	if (isset($_REQUEST['vw_login_complete'])) {
		$is_login_event = true;
	} else if (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'wp-login.php') !== false) {
		$is_login_event = true;
	} else if (isset($_COOKIE['vw_login_complete'])) {
		$is_login_event = true;
		// Clear the cookie to prevent redirect loops
		setcookie('vw_login_complete', '', time() - 3600);
	}
	
	if (!$is_login_event) return;
	
	// Set a cookie for cross-page tracking
	setcookie('vw_login_complete', '1', time() + 60, '/');
	
	$redirect_to = self::get_support_login_redirect_url( $current_user, $options );
	
	// Apply login_redirect filter for consistency
	$redirect_to = apply_filters('login_redirect', $redirect_to, '', $current_user);
	
	// Add a parameter to identify this redirection
	$redirect_to = add_query_arg('vw_redirected', 'after_theme', $redirect_to);
	
	// Log and redirect
	\VWliveSupport::log('After theme redirect triggered for user: ' . $current_user->user_login . ' to ' . $redirect_to, 1, $options);
	
	wp_safe_redirect($redirect_to);
	exit();
}

	/**
	 * Inject a fallback meta description on known support/login pages, if none is already provided.
	 * Hooks into SEO plugin filters (Yoast, RankMath, AIOSEO, SEOPress) when available,
	 * otherwise outputs directly into wp_head.
	 * Called on the 'wp' action so the queried page ID is known before wp_head fires.
	 */
	function setup_meta_description() {
		if ( is_admin() || ! is_singular() ) return;

		$page_id = get_queried_object_id();
		if ( ! $page_id ) return;

		$options = self::getOptions();

		$page_descriptions = [];

		if ( ! empty( $options['p_videowhisper_support'] ) ) {
			$page_descriptions[ intval( $options['p_videowhisper_support'] ) ] =
				__( 'Contact forms, live support and CRM — submit support tickets, send messages and manage conversations securely through our customer support platform.', 'live-support-tickets' );
		}

		if ( ! empty( $options['p_videowhisper_support_login'] ) ) {
			$page_descriptions[ intval( $options['p_videowhisper_support_login'] ) ] =
				__( 'Log in with your email to access your support tickets, conversations and account on the customer support and CRM platform.', 'live-support-tickets' );
		}

		if ( ! empty( $options['p_videowhisper_support_conversations'] ) ) {
			$page_descriptions[ intval( $options['p_videowhisper_support_conversations'] ) ] =
				__( 'View and manage your support conversations and tickets through the customer relationship management platform.', 'live-support-tickets' );
		}

		if ( ! isset( $page_descriptions[ $page_id ] ) ) return;

		$description = $page_descriptions[ $page_id ];

		// Yoast SEO: fill in only when Yoast returns no description for this page
		if ( defined( 'WPSEO_VERSION' ) ) {
			add_filter( 'wpseo_metadesc', function( $meta_desc ) use ( $description ) {
				return empty( $meta_desc ) ? $description : $meta_desc;
			} );
			return;
		}

		// RankMath: fill in only when RankMath returns no description
		if ( defined( 'RANK_MATH_VERSION' ) ) {
			add_filter( 'rank_math/frontend/description', function( $meta_desc ) use ( $description ) {
				return empty( $meta_desc ) ? $description : $meta_desc;
			} );
			return;
		}

		// All in One SEO: fill in only when AIOSEO returns no description
		if ( defined( 'AIOSEO_VERSION' ) ) {
			add_filter( 'aioseo_description', function( $meta_desc ) use ( $description ) {
				return empty( $meta_desc ) ? $description : $meta_desc;
			} );
			return;
		}

		// SEOPress: fill in only when SEOPress returns no description
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			add_filter( 'seopress_titles_desc', function( $meta_desc ) use ( $description ) {
				return empty( $meta_desc ) ? $description : $meta_desc;
			} );
			return;
		}

		// Fallback: output meta description tag directly when no SEO plugin is active
		add_action( 'wp_head', function() use ( $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
		}, 1 );
	}

	static function videowhisper_support_login($atts)
	{
		//login by contact (email) with login link
		self::enqueueUI(
			array(
				'css' => self::getFomanticComponents( 'login_css' ),
				'js'  => array(),
			)
		);

		$options = self::getOptions();

		$current_user = wp_get_current_user();
		$uid = intval($current_user->ID);

		$atts = shortcode_atts( array(
			'withpassword' => '1',
		), $atts );

		$atts = array_map( 'esc_attr', $atts );

		$htmlCode = '';
		$error = '';

		//Logout button if already logged in

		if ( is_user_logged_in() ) {

			$htmlCode .= __( 'You are logged with email:', 'live-support-tickets' ) . ' '. esc_html( $current_user->user_email ) . '<BR>';	

			$htmlCode .= '<br><a class="ui button primary qbutton" href="' . wp_logout_url( home_url() ) . '">' . __( 'Logout', 'live-support-tickets' ) . '</a>';

			return $htmlCode;
		}

		//form to fill email and get login link by email, wp nonce for security
		if ( isset($_POST['vwSupport_email']) ) 
		if ( isset( $_POST['vwSupport_login_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vwSupport_login_nonce'] ?? '' ) ), 'vwSupport_login' ) ) {
			$email = sanitize_email( wp_unslash( $_POST['vwSupport_email'] ?? '' ) );

				//check if contact exists 
				global $wpdb;
				$table_contacts = $wpdb->prefix . 'vws_contacts';
				$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE contact = %s AND type = 'email' LIMIT 1", $table_contacts, $email ) );

				if (!$contact) $error .= '<p>'. __('Contact not found for :', 'live-support-tickets') . ' ' . esc_html( $email ) . '</p>';
				else
				{

			//get user by email
			$user = get_user_by( 'email', $email );
			if ($user)
			{
				// Check for rate limiting - attempts in last 15 minutes
				$attempts = intval( get_user_meta( $user->ID, 'vwSupport_login_attempts', true ) );
				$last_attempt = intval( get_user_meta( $user->ID, 'vwSupport_last_attempt', true ) );
				
				// Reset attempts if last attempt was more than 15 minutes ago
				if ((time() - $last_attempt) > 900) {
					$attempts = 0;
				}
				
				// Update attempt counter
				update_user_meta( $user->ID, 'vwSupport_login_attempts', $attempts + 1 );
				update_user_meta( $user->ID, 'vwSupport_last_attempt', time() );
				
				// Limit to 5 attempts per 15 minutes
				if ($attempts >= 5) {
					$error .= '<p>' . __('Too many login attempts. Please try again later.', 'live-support-tickets') . '</p>';
				}
				//warn if login pin was already generated in the last 30 minutes
				else 
				{
					$lastPinTime = intval( get_user_meta( $user->ID, 'vwSupport_pin_time', true ) );
					if ( $lastPinTime && (time() - $lastPinTime) < 1800 ) 
					{
						$error .= '<p>' . __('Login link was recently sent. Please check your email or try again later.', 'live-support-tickets') . '</p>';
					}
					else
					{
						$pin = self::pinGenerate();

						//save pin and time in user meta
						$ltime = time();
						update_user_meta( $user->ID, 'vwSupport_pin', $pin );
						update_user_meta( $user->ID, 'vwSupport_pin_time', $ltime );

						$loginURL = add_query_arg( [ 'lpin' => $pin, 'luid' =>  $user->ID , 'ltime' => $ltime ], get_permalink() );

						$subject = $options['notifyLoginSubject'];
						$messageNotify = $options['notifyLoginMessage'] . " \n" . $loginURL;
						$loginHtml = self::notificationHtmlContent( 'notifyLoginMessage', $options, array( '{url}' => $loginURL ), $loginURL );

						$notifyError = self::notifyContact($contact->id, $subject, $messageNotify, $options, true, 0, $loginHtml, 'login');

						//send email with login link
						
						$htmlCode .= '<div class="ui message success">' . __('Login link sent to:', 'live-support-tickets') . ' ' . esc_html( $email ) . '<br>' .  __('Access link is valid for 30 minutes.', 'live-support-tickets')  . '</div>';
					}
				}
			}
			else 
			{
				// User doesn't exist - check if contact is confirmed
				if ($contact->confirmed) {
					// Contact is confirmed but no user exists - this is an edge case
					// Try to create user or report error
					$error .= '<p>'. __('Email is confirmed but account setup incomplete. Please contact support.', 'live-support-tickets') . '</p>';
				} else {
					// Contact exists but not confirmed - send confirmation email with cooldown
					
					// Check for confirmation email cooldown per contact (last 30 minutes)
					$meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
					if (!is_array($meta)) $meta = [];
					$lastConfirmSent = intval($meta['last_confirm_sent'] ?? 0);
					
					if ($lastConfirmSent && (time() - $lastConfirmSent) < 1800) {
						// Recently sent - show message to check email
						$minutesAgo = round((time() - $lastConfirmSent) / 60);
						$error .= '<div class="ui message warning">';
						$error .= '<div class="header">' . __('Confirmation Email Recently Sent', 'live-support-tickets') . '</div>';
						$error .= '<p>' . sprintf(/* translators: %d: minutesAgo. */ __('A confirmation email was sent %d minutes ago to:', 'live-support-tickets'), $minutesAgo) . ' <strong>' . esc_html($email) . '</strong></p>';
						$error .= '<p>' . __('Please check your inbox and spam folder for the confirmation link. If you cannot find it, you can request a new one in 30 minutes.', 'live-support-tickets') . '</p>';
						$error .= '</div>';
					} else {
						// Send confirmation email
						$args = [ 'contact' => $contact->id, 'confirm' => $contact->pin ];
						$confirmURL = add_query_arg( $args , $options['appURL'] ) . '#vws';
						
						$subject = $options['notifyConfirmSubject'];
						$messageNotify = $options['notifyConfirmMessage'] . " \n" . $confirmURL;
						$replace = [ '{code}' => $contact->pin ];
						$subject = strtr($subject, $replace);
						$messageNotify = strtr($messageNotify, $replace);
						$confirmHtml = self::notificationHtmlContent( 'notifyConfirmMessage', $options, array( '{code}' => $contact->pin, '{url}' => $confirmURL ), $confirmURL );
						
						$notifyError = self::notifyContact($contact->id, $subject, $messageNotify, $options, true, 0, $confirmHtml, 'confirm');
						
						// Update last confirmation sent time
						$meta['last_confirm_sent'] = time();
						$metaS = maybe_serialize($meta);
						$wpdb->query($wpdb->prepare("UPDATE `$table_contacts` SET meta = %s WHERE id = %d", $metaS, $contact->id));
						
						// Show success message with instructions
						if (!$notifyError) {
							$htmlCode .= '<div class="ui message info">';
							$htmlCode .= '<div class="header">' . __('Email Not Confirmed', 'live-support-tickets') . '</div>';
							$htmlCode .= '<p>' . __('Your email address is registered but not yet confirmed.', 'live-support-tickets') . '</p>';
							$htmlCode .= '<p>' . __('A confirmation link has been sent to:', 'live-support-tickets') . ' <strong>' . esc_html($email) . '</strong></p>';
							$htmlCode .= '<p>' . __('Please check your inbox and spam folder, then click the confirmation link to complete your registration and log in.', 'live-support-tickets') . '</p>';
							$htmlCode .= '</div>';
						} else {
							$error .= '<p>' . __('Email is not confirmed and notification failed:', 'live-support-tickets') . ' ' . esc_html($notifyError) . '</p>';
						}
					}
				}
			}
			}

		} else $error .= '<p>Invalid nonce.</p>';
		
		if (isset($_GET['login_error'])) $error .= wp_kses(
			$_GET['login_error'],
			array(
				'a'      => array(
					'href'  => array(),
					'title' => array(),
				),
				'br'     => array(),
				'em'     => array(),
				'strong' => array(),
				'li'     => array(),
			)
		);

		if ( !isset($_POST['vwSupport_email']) || $error) 
		{
		if ($error) $htmlCode .= '<div class="ui message error">'. $error . '</div>';

		$htmlCode .= '<form class="ui form" method="post" action="' . esc_url( get_permalink() ) . '">';
		$htmlCode .= wp_nonce_field( 'vwSupport_login', 'vwSupport_login_nonce' );
		$htmlCode .= '<div class="field">';
		$htmlCode .= '<label>Email</label>';
		$htmlCode .= '<input type="email" name="vwSupport_email" required value="' .esc_attr($_POST['vwSupport_email'] ?? ''). '" placeholder="'. __( 'Email', 'live-support-tickets' ) . '">';
		$htmlCode .= '</div>';
		$htmlCode .= '<button class="ui button primary" type="submit">' . __('Get Login Link', 'live-support-tickets') . '</button>';
		$htmlCode .= '</form>';


if ($atts['withpassword'] == '1') {
	//include form to allow regular login with password, also with wp nonce
	$htmlCode .= '<p>' . __('Or Login with Password:', 'live-support-tickets') . '</p>';
	
	$status = '';	

	if ( $error ) {
		$status = 'warning';
	}

	// show form
	if ( $_SERVER['REQUEST_METHOD'] != 'POST' || $error ) {

		$htmlCode .= '<form defaultbutton="submitButton" class="ui ' . esc_attr( $options['interfaceClass'] ) . ' form ' . $status . '" method="post" enctype="multipart/form-data" action="' . esc_url( wp_nonce_url( get_permalink(), 'vw_login', 'videowhisper' ) ) . '" id="loginForm" name="loginForm" target="_top">';
		$htmlCode .= '<input type="hidden" name="vw_login_complete" value="1">';

		$recaptcha = self::recaptchaClientConfig( $options );
		if ( $recaptcha ) {
			wp_enqueue_script( 'google-recaptcha-v3', 'https://www.google.com/recaptcha/api.js?render=' . $recaptcha['siteKey'], array() );

			$htmlCode .= '<input type="hidden" name="recaptcha_response" id="recaptchaResponseLogin">';

			$htmlCode .= '<script>
function onLoginSubmitClick(e) {
	e.preventDefault();
	grecaptcha.ready(function() {
	  grecaptcha.execute("' . esc_js( $recaptcha['siteKey'] ) . '", {action: "login"}).then(function(token) {
	  var recaptchaResponse = document.getElementById("recaptchaResponseLogin");
	  recaptchaResponse.value = token;
	  console.log("VideoWhisper Login: Google reCaptcha v3 updated", token, recaptchaResponse);
	  var ticketForm = document.getElementById("loginForm");
	  ticketForm.submit();
	  });
	});
  }
</script>
<noscript>JavaScript is required to use <a href="https://paidvideochat.com/">PaidVideochat turnkey live cam site solution</a>. Contact <a href="https://videowhisper.com/">VideoWhisper Online Platforms</a> for clarifications.</noscript>';
		} else {
			// recaptcha disabled
			$htmlCode .= '<script>
function onLoginSubmitClick(e) {
  e.preventDefault();
	console.log("VideoWhisper Login: Google reCaptcha v3 disabled");
	   var ticketForm = document.getElementById("loginForm");
	  ticketForm.submit();
  }
</script>
<noscript>JavaScript is required to use <a href="https://paidvideochat.com/">PaidVideochat turnkey site solution</a>. Contact <a href="https://videowhisper.com/">VideoWhisper</a> for clarifications.</noscript>
';
		}

		if ( $error ) {
	
		}

//preserve inputs
$login_nonce = isset( $_GET['videowhisper'] ) && is_string( $_GET['videowhisper'] ) ? sanitize_text_field( wp_unslash( $_GET['videowhisper'] ?? '' ) ) : '';
$login = wp_verify_nonce( $login_nonce, 'vw_login' ) ? sanitize_text_field( wp_unslash( $_POST['login'] ?? '' ) ) : '';

		$htmlCode .= '<div class="field">
<div class="field">
<label>' . __( 'Username', 'live-support-tickets' ) . '</label>
<input type="text" name="login" value="' . esc_attr( $login ) . '" placeholder="">
</div>

<div class="field">
<label>' . __( 'Password', 'live-support-tickets' ) . '</label>
<input type="password" name="password" value="" placeholder="">
</div>
';

		$htmlCode .= '
<div class="field">
<input type="hidden" name="videowhisper_support_login" value="1">
<button id="submitButton" name="submitButton" class="ui submit button" onclick="onLoginSubmitClick(event)">
<i class="sign in icon"></i>
' . __( 'Login', 'live-support-tickets' ) . '
</button>
</div>
';

$htmlCode .= '<br/></form>';
// end show login form
}

	}
		
		}

		return $htmlCode;
	}

	static function videowhisper_support_organization( $atts )
	{
		$atts = shortcode_atts(
			array(
				'silent' => '0',
			),
			$atts,
			'videowhisper_support_organization'
		);

		$silent = '1' === (string) $atts['silent'];

		self::enqueueUI(
			array(
				'css' => self::getFomanticComponents( 'accounts_css' ),
				'js'  => array(),
			)
		);

		if ( ! is_user_logged_in() ) {
			if ( $silent ) {
				return '';
			}

			return '<i class="lock icon"></i>' . __( 'Login to Access!', 'live-support-tickets' ) . '<BR><a class="ui button primary qbutton" href="' . wp_login_url() . '">' . __( 'Login', 'live-support-tickets' ) . '</a>';
		}

		$options = self::getOptions();
		if ( ! ( $options['accounts_db'] ?? false ) || ! ( $options['accounts_host'] ?? false ) ) {
			return $silent ? '' : esc_html__( 'Accounts db not configured.', 'live-support-tickets' );
		}

		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';
		$contact        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE uid = %d", get_current_user_id() ) );

		if ( ! $contact ) {
			return $silent ? '' : esc_html__( 'No contact found!', 'live-support-tickets' );
		}

		$accountsDB = self::openAccountsDatabase( $options );
		if ( $accountsDB->connect_error ) {
			return $silent ? '' : '<div class="ui message error">' . esc_html__( 'Database connection failed.', 'live-support-tickets' ) . '</div>';
		}

		$contactId             = intval( $contact->id );
		// Reading the Organization tab never creates an organization or changes account links.
		$contactOrganizationId = intval( $contact->organizationId ?? 0 );

		if ( ! $contactOrganizationId ) {
			$accountsDB->close();
			return $silent ? '' : '<div class="ui message info">' . esc_html__( 'No organization found for your contact.', 'live-support-tickets' ) . '</div>';
		}

		$message = '';
		if ( isset( $_POST['vwSupport_editOrgName_nonce'] ) && is_string( $_POST['vwSupport_editOrgName_nonce'] ) && wp_verify_nonce( wp_unslash( $_POST['vwSupport_editOrgName_nonce'] ?? '' ), 'vwSupport_editOrgName' ) ) {
			$newOrgName = isset( $_POST['organizationName'] ) && is_string( $_POST['organizationName'] ) ? sanitize_text_field( wp_unslash( $_POST['organizationName'] ) ) : '';
			if ( $newOrgName ) {
				$stmt = $accountsDB->prepare( 'UPDATE organizations SET name = ? WHERE id = ?' );
				if ( $stmt ) {
					$stmt->bind_param( 'si', $newOrgName, $contactOrganizationId );
					$stmt->execute();
					$stmt->close();
					$message = '<div class="ui message success">' . esc_html__( 'Organization name updated.', 'live-support-tickets' ) . '</div>';
				}
			}
		}

		$stmt = $accountsDB->prepare( 'SELECT o.*, op.name AS planName, op.properties AS planProperties FROM organizations o LEFT JOIN organizationPlans op ON o.organizationPlanId = op.id WHERE o.id = ? LIMIT 1' );
		if ( ! $stmt ) {
			$accountsDB->close();
			return $silent ? '' : '';
		}

		$stmt->bind_param( 'i', $contactOrganizationId );
		$stmt->execute();
		$org = $stmt->get_result()->fetch_assoc();
		$stmt->close();
		try {
			$trial_store = new \VWS_Lifecycle_Store( $accountsDB );
			if ( $org && $trial_store->config()['enabled'] ) {
				$effective = $trial_store->organization_plan( $contactOrganizationId );
				if ( $effective ) { $org['planName'] = $effective['name']; $org['planProperties'] = $effective['properties']; }
			}
		} catch ( \VWS_Lifecycle_Error $e ) { $accountsDB->close(); return '<p>' . esc_html( $e->getMessage() ) . '</p>'; }
		$accountsDB->close();

		if ( ! $org ) {
			return $silent ? '' : '';
		}

		$baseUrl   = remove_query_arg( array( 'editOrg', 'orgNonce' ) );
		$anchor    = '#vwEditOrg';
		$actionUrl = $baseUrl . $anchor;
		$editUrl   = add_query_arg( array( 'editOrg' => '1', 'orgNonce' => wp_create_nonce( 'editOrgName' ) ), $baseUrl ) . $anchor;
		$contactLabel = sanitize_text_field( $contact->contact ?? '' );
		if ( ! $contactLabel ) {
			$contactLabel = sanitize_text_field( $contact->name ?? '' );
		}

		$planPropertiesLabel = '-';
		if ( ! empty( $org['planProperties'] ) ) {
			$orgPlanProps = json_decode( $org['planProperties'], true );
			if ( is_array( $orgPlanProps ) && ! empty( $orgPlanProps ) ) {
				$propParts = array();
				foreach ( $orgPlanProps as $propKey => $propValue ) {
					$propParts[] = esc_html( $propKey ) . ': ' . esc_html( is_scalar( $propValue ) ? (string) $propValue : wp_json_encode( $propValue ) );
				}
				$planPropertiesLabel = implode( ', ', $propParts );
			}
		}

		$htmlCode  = '<div class="ui segment" id="vwEditOrg">';
		$htmlCode .= '<h4 class="ui header"><i class="building icon"></i> ' . esc_html__( 'Organization', 'live-support-tickets' ) . '</h4>';
		$htmlCode .= $message;

		if ( isset( $_GET['editOrg'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['orgNonce'] ?? '' ) ), 'editOrgName' ) ) {
			$htmlCode .= '<form class="ui small form" method="post" action="' . esc_url( $actionUrl ) . '">';
			$htmlCode .= wp_nonce_field( 'vwSupport_editOrgName', 'vwSupport_editOrgName_nonce', true, false );
			$htmlCode .= '<div class="field"><label>' . esc_html__( 'Organization Name', 'live-support-tickets' ) . '</label>';
			$htmlCode .= '<input type="text" name="organizationName" value="' . esc_attr( stripslashes( $org['name'] ?? '' ) ) . '">';
			$htmlCode .= '</div>';
			$htmlCode .= '<button class="ui button primary small" type="submit">' . esc_html__( 'Save', 'live-support-tickets' ) . '</button>';
			$htmlCode .= ' <a class="ui button small" href="' . esc_url( $actionUrl ) . '">' . esc_html__( 'Cancel', 'live-support-tickets' ) . '</a>';
			$htmlCode .= '</form>';
		} else {
			$htmlCode .= '<table class="ui definition table small">';
			$htmlCode .= '<tr><td class="four wide">' . esc_html__( 'Contact', 'live-support-tickets' ) . '</td><td>' . esc_html( $contactLabel ) . '</td></tr>';
			$htmlCode .= '<tr><td>' . esc_html__( 'Name', 'live-support-tickets' ) . '</td><td>' . esc_html( stripslashes( $org['name'] ?? '' ) );
			$htmlCode .= ' <a href="' . esc_url( $editUrl ) . '"><i class="edit icon"></i> ' . esc_html__( 'Edit', 'live-support-tickets' ) . '</a>';
			$htmlCode .= '</td></tr>';
			$htmlCode .= '<tr><td>' . esc_html__( 'Plan', 'live-support-tickets' ) . '</td><td>' . esc_html( $org['planName'] ?? 'None' ) . '</td></tr>';
			$htmlCode .= '<tr><td>' . esc_html__( 'Plan Properties', 'live-support-tickets' ) . '</td><td>' . $planPropertiesLabel . '</td></tr>';
			$htmlCode .= '</table>';
		}

		$htmlCode .= \VWS_Organization_Contacts::render( (int) $contactId );
		$htmlCode .= '</div>';

		return $htmlCode;
	}

	/** Account sections execute only the selected owned view. */
	static function videowhisper_support_accounts( $atts ) {
		if ( ! is_user_logged_in() ) {
			try {
				$portal = \VWS_Lifecycle_Portal::render();
			} catch ( \VWS_Lifecycle_Error $error ) {
				$portal = '<p>' . esc_html( $error->getMessage() ) . '</p>';
			}
			return $portal . self::videowhisper_support_accounts_content( $atts );
		}
		nocache_headers();
		self::enqueueUI( array( 'css' => self::getFomanticComponents( 'accounts_css' ), 'js' => array() ) );
		wp_enqueue_style( 'vws-customer-accounts', plugins_url( 'static/css/customer-accounts.css', dirname( __DIR__ ) . '/live-support-tickets.php' ), array(), VWLS_VERSION );
		$sections = array(
			'accounts' => array(
				'label' => __( 'Accounts', 'live-support-tickets' ),
				'render' => static fn() => \VWS_Accounts_Portal::accounts( $atts ),
			),
			'organization' => array(
				'label' => __( 'Organization', 'live-support-tickets' ),
				'render' => static fn() => \VWS_Lifecycle_Customer::organization()
					. apply_filters( 'vws_crm_account_organization_panel_v1', self::videowhisper_support_organization( array() ) ),
			),
		);
		/** Add owned account sections. Only the selected section renders. */
		$extensions = apply_filters( 'vws_crm_account_sections_v1', array() );
		foreach ( (array) $extensions as $key => $section ) {
			if ( is_string( $key ) && sanitize_key( $key ) === $key && is_string( $section['label'] ?? null ) && is_callable( $section['render'] ?? null ) ) {
				$sections += array( $key => $section );
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.
		$tab = isset( $_GET['vws_account_tab'] ) && is_string( $_GET['vws_account_tab'] ) ? sanitize_key( wp_unslash( $_GET['vws_account_tab'] ) ) : 'accounts';
		if ( 'installs' === $tab ) {
			$tab = 'organization';
		}
		if ( ! isset( $sections[ $tab ] ) ) {
			$tab = 'accounts';
		}
		$base = remove_query_arg( array( 'vws_account_tab', 'statistics', 'nonce', 'schedule', 'watch', 'edit', 'streams', 'restream', 'test', 'editAccount', 'editOrg', 'orgNonce', 'accounts_page', 'account_search', 'restreams', 'testStream', 'configureApps', 'status', 'resetPin', 'vws_trial_account', 'trial_page', 'pro_saved', 'pro_install_plugin', 'pro_install_page' ) );
		$html = '<div class="vws-customer-accounts"><nav class="ui top attached tabular menu vws-accounts-tabs" aria-label="' . esc_attr__( 'Account sections', 'live-support-tickets' ) . '">';
		foreach ( $sections as $key => $section ) {
			$html .= '<a class="item' . ( $key === $tab ? ' active' : '' ) . '" ' . ( $key === $tab ? 'aria-current="page" ' : '' ) . 'href="' . esc_url( add_query_arg( 'vws_account_tab', $key, $base ) ) . '">' . esc_html( $section['label'] ) . '</a>';
		}
		return $html . '</nav><section class="ui bottom attached segment vws-accounts-panel">' . ( $sections[ $tab ]['render'] )() . '</section></div>';
	}

	static function videowhisper_support_accounts_content ($atts)
	{

		self::enqueueUI(
			array(
				'css' => self::getFomanticComponents( 'accounts_css' ),
				'js'  => array(),
			)
		);

		//list and manage accounts
		if ( ! is_user_logged_in() ) {				
			return '<i class="lock icon"></i>' . __( 'Login to Access!', 'live-support-tickets' ) . '<BR><a class="ui button primary qbutton" href="' . wp_login_url() . '">' . __( 'Login', 'live-support-tickets' ) . '</a>';
		}

		$options = self::getOptions();

		$current_user = wp_get_current_user();
		$uid = intval($current_user->ID);
		
		global $wpdb;
		$table_contacts = $wpdb->prefix . 'vws_contacts';

		//select row from table_contacts where uid property is current user id
		$contact = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table_contacts` WHERE uid = %d", $uid ) );
		if (!$contact) return 'No contact found!';

		$contactId = $contact->id;

		$htmlCode = '<h4>My Accounts</h4>';


			//if database name is set, test connection and list tables with row count
			if ($options['accounts_db'] && $options['accounts_host'])
			{
				$accountsDB = self::openAccountsDatabase( $options );
				if ($accountsDB->connect_error) $htmlCode .= '<BR><font color="red">Database connection failed: ' . $accountsDB->connect_error . '</font>';
				else
				{
					//display account stats shortcode
					if (isset($_GET['statistics']) && isset($_GET['nonce']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'statistics' ) )	
					{
						$accountId = intval( $_GET['statistics'] );
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

						if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';

						$backUrl = remove_query_arg(array('statistics', 'nonce', 'account_id', 'start_date', 'end_date', 'interval', 'items', 'sort', 'page'));
						$htmlCode .= '<a href="' . esc_url($backUrl) . '" class="ui button"><i class="arrow left icon"></i> Back to Accounts List</a>';
						$htmlCode .= do_shortcode( "[videowhisper_support_account_stats account_id='$accountId']" );
						return $htmlCode;
						
					}

					//display schedule management shortcode
				if (isset($_GET['schedule']) && isset($_GET['nonce']))	
				{
					$accountId = intval( $_GET['schedule'] );
					
					// Check if watching a channel (requires watch_schedule nonce)
					if (isset($_GET['watch']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'watch_schedule')) {
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

						if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';

						$scheduleFile = sanitize_file_name( wp_unslash( $_GET['watch'] ?? '' ) );
						
						// Load schedule to get channel name
						$accountToken = $account['token'] ?? '';
						$readResponse = self::callScheduleAPI('/api/schedules/read', $accountToken, array('filename' => $scheduleFile), 'GET');
						
						if ($readResponse && $readResponse['success']) {
							$scheduleData = $readResponse['data'];
							$channelName = $scheduleData['channel'] ?? 'Unknown';
							$channelId = $scheduleData['channelId'] ?? preg_replace('/[^a-z0-9_-]/i', '_', $channelName);
							
						
						// Normalize channel ID to match server-side normalization
						$channelId = self::normalizeStreamName($channelId);
							// Display channel view
							$htmlCode .= self::renderChannelView($account, $properties, $channelName, $channelId, $accountId, $scheduleFile, $options);
							return $htmlCode;
						} else {
							$errorMsg = $readResponse['error'] ?? 'Failed to load schedule file';
							return $htmlCode . '<div class="ui error message">' . esc_html($errorMsg) . '</div>';
						}
					}
					// Check if editing a specific schedule file (requires edit_schedule nonce)
					elseif (isset($_GET['edit']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'edit_schedule')) {
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

						if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';

						$scheduleFile = sanitize_file_name( wp_unslash( $_GET['edit'] ?? '' ) );
						return $htmlCode . do_shortcode( "[videowhisper_support_schedule_editor account_id='$accountId' file='$scheduleFile']");
					}
					// Check if viewing schedule list (requires schedule nonce)
					elseif (wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'schedule')) {
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

						if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';

						return $htmlCode . do_shortcode( "[videowhisper_support_schedule account_id='$accountId']");
					}
					// If no valid nonce for specific action, show error
					else {
						return $htmlCode . '<div class="ui error message">
							<div class="header">Invalid or Expired Link</div>
							<p>The link you followed is invalid or has expired. Please go back to the accounts page and click the Schedule button again.</p>
							<a href="' . esc_url(remove_query_arg(array('schedule', 'nonce', 'watch', 'edit'))) . '" class="ui button primary">Back to Accounts</a>
						</div>';
					}
				}
				
				// Display streams view
				if (isset($_GET['streams']) && isset($_GET['nonce']))
				{
					$accountId = intval($_GET['streams']);
					
					// Check if watching a stream (requires watch_stream nonce)
					if (isset($_GET['watch']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'watch_stream')) {
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

						if ($account['contactId'] != $contactId && !current_user_can('manage_options')) return 'Not permitted!';

						$streamName = sanitize_text_field( wp_unslash( $_GET['watch'] ?? '' ) );
						$channelName = $streamName;
						$channelId = preg_replace('/[^a-z0-9_-]/i', '_', $channelName);

						
						// Normalize channel ID to match server-side normalization
						$channelId = self::normalizeStreamName($channelId);
						// Display channel view for stream
						$htmlCode .= self::renderChannelView($account, $properties, $channelName, $channelId, $accountId, '', $options, 'stream');
						return $htmlCode;
					}
					// Check if viewing streams list (requires streams nonce)
					elseif (wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'streams')) {
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

						if ($account['contactId'] != $contactId && !current_user_can('manage_options')) return 'Not permitted!';

						// Fetch streams from API
						$accountToken = $account['token'] ?? '';
						$streamsResponse = self::callScheduleAPI('/api/streams/list', $accountToken, array(), 'GET');
						
						$htmlCode .= '<div class="ui segment">';
						$htmlCode .= '<h3 class="ui header"><i class="video icon"></i> Live Streams - ' . esc_html($account['name']) . '</h3>';
						
						// Back button and Refresh button with timer
						$htmlCode .= '<a href="' . esc_url(remove_query_arg(array('streams', 'nonce', 'watch'))) . '" class="ui button"><i class="arrow left icon"></i> Back to Accounts</a> ';
						$htmlCode .= '<button class="ui button teal" id="refreshStreamsBtn" title="Refresh streams list"><i class="sync icon"></i> Refresh</button>';
						$htmlCode .= ' <span id="streamsAgeDisplay" class="ui label basic">just now</span>';
						$htmlCode .= '<br><br>';
						
						if ($streamsResponse && $streamsResponse['success']) {
							$streams = $streamsResponse['streams'] ?? array();
							$totalStreams = $streamsResponse['totalStreams'] ?? count($streams);
							
							if (empty($streams)) {
								$htmlCode .= '<div class="ui info message"><i class="info circle icon"></i> No active streams found for this account.</div>';
							} else {
								$htmlCode .= '<div class="ui message"><i class="video icon"></i> ' . $totalStreams . ' active stream(s)</div>';
								
								$htmlCode .= '<table class="ui celled table">';
								$htmlCode .= '<thead><tr>';
								$htmlCode .= '<th>Stream</th>';
								$htmlCode .= '<th>Duration</th>';
								$htmlCode .= '<th>Video</th>';
								$htmlCode .= '<th>Audio</th>';
								$htmlCode .= '<th>Viewers</th>';
								$htmlCode .= '<th>Actions</th>';
								$htmlCode .= '</tr></thead>';
								$htmlCode .= '<tbody>';
								
								foreach ($streams as $stream) {
									$streamName = $stream['name'] ?? 'Unknown';
									$duration = $stream['durationFormatted'] ?? '0:00';
									$resolution = $stream['resolution'] ?? '';
									$videoCodec = $stream['videoCodec'] ?? '';
									$videoBitrate = floatval($stream['videoBitrate'] ?? 0);
									$fps = floatval($stream['fps'] ?? 0);
									$audioCodec = $stream['audioCodec'] ?? '';
									$audioBitrate = floatval($stream['audioBitrate'] ?? 0);
									$viewers = intval($stream['activeViewers'] ?? 0);
									$playbackPin = $stream['playbackPin'] ?? '';
									
									// Build video info with resolution
									$videoInfo = '';
									if ($resolution && $resolution !== 'Unknown') $videoInfo .= $resolution;
									if ($videoCodec && $videoCodec !== 'Unknown') $videoInfo .= ($videoInfo ? ' ' : '') . $videoCodec;
									if ($videoBitrate > 0) $videoInfo .= ' ' . round($videoBitrate) . 'kbps';
									if ($fps > 0) $videoInfo .= ' ' . round($fps) . 'fps';
									if (!$videoInfo) $videoInfo = 'N/A';
									
									// Build audio info - show None if no audio
									$audioInfo = '';
									if ($audioBitrate > 0) {
										if ($audioCodec && $audioCodec !== 'Unknown') $audioInfo .= $audioCodec . ' ';
										$audioInfo .= round($audioBitrate) . 'kbps';
									} else {
										$audioInfo = 'None';
									}
									
									// Watch button URL
									$watchUrl = add_query_arg(array(
										'streams' => $accountId,
										'watch' => $streamName,
										'nonce' => wp_create_nonce('watch_stream')
									));
									
									$htmlCode .= '<tr>';
									$htmlCode .= '<td><strong>' . esc_html($streamName) . '</strong></td>';
									$htmlCode .= '<td>' . esc_html($duration) . '</td>';
									$htmlCode .= '<td>' . esc_html($videoInfo) . '</td>';
									$htmlCode .= '<td>' . esc_html($audioInfo) . '</td>';
									$htmlCode .= '<td><i class="eye icon"></i> ' . intval($viewers) . '</td>';
									$htmlCode .= '<td>';
									$privacy = self::channelPreviewMode( $account, $streamName, true === ( $stream['restricted'] ?? false ) );
									if ( null !== $privacy && 'public' !== $privacy ) {
										if ( in_array( $privacy, array( 'restricted', 'pending' ), true ) ) $htmlCode .= '<span class="ui orange label">' . esc_html__( 'Restricted', 'live-support-tickets' ) . '</span>';
										$htmlCode .= self::channelPreviewLinks( $account, $streamName, $privacy );
									} else {
										$htmlCode .= '<a href="' . esc_url($watchUrl) . '" class="ui button primary mini"><i class="play icon"></i> Watch</a>';
										if ($playbackPin) $htmlCode .= ' <span class="ui label">PIN: ' . esc_html($playbackPin) . '</span>';
									}
									$htmlCode .= '</td>';
									$htmlCode .= '</tr>';
								}
								
								$htmlCode .= '</tbody></table>';
								
								// Display bitrate usage summary
								$bitrateUsage = isset($streamsResponse['bitrateUsage']) ? $streamsResponse['bitrateUsage'] : array();
								if (is_array($bitrateUsage) && count($bitrateUsage) > 0) {
									$total = isset($bitrateUsage['total']) ? $bitrateUsage['total'] : 0;
									$planLimit = isset($bitrateUsage['planLimit']) ? $bitrateUsage['planLimit'] : 0;
									$usagePercent = isset($bitrateUsage['usagePercent']) ? $bitrateUsage['usagePercent'] : 0;
									
									$htmlCode .= '<div class="ui segment">';
									$htmlCode .= '<h4 class="ui header"><i class="tachometer alternate icon"></i> Bitrate Usage</h4>';
									
									// Determine color based on usage percentage
									$progressColor = 'green';
									if ($usagePercent > 75) $progressColor = 'yellow';
									if ($usagePercent > 90) $progressColor = 'red';
									
									if ($planLimit > 0) {
										$htmlCode .= '<div class="ui ' . $progressColor . ' progress" data-percent="' . esc_attr($usagePercent) . '">';
										$htmlCode .= '<div class="bar" style="width: ' . min(100, $usagePercent) . '%;"></div>';
										$htmlCode .= '<div class="label">' . number_format($total) . ' / ' . number_format($planLimit) . ' kbps (' . $usagePercent . '%)</div>';
										$htmlCode .= '</div>';
									} else {
										$htmlCode .= '<p>Current usage: <strong>' . number_format($total) . ' kbps</strong> (No plan limit set)</p>';
									}
									
									$htmlCode .= '<p class="ui small text">';
									$htmlCode .= 'Video: ' . number_format(isset($bitrateUsage['video']) ? $bitrateUsage['video'] : 0) . ' kbps | ';
									$htmlCode .= 'Audio: ' . number_format(isset($bitrateUsage['audio']) ? $bitrateUsage['audio'] : 0) . ' kbps';
									$htmlCode .= '</p>';
									$htmlCode .= '</div>';
								}
							}
						} else {
							$errorMsg = $streamsResponse['error'] ?? 'Failed to fetch streams';
							$htmlCode .= '<div class="ui error message"><i class="exclamation triangle icon"></i> ' . esc_html($errorMsg) . '</div>';
						}
						
						// JavaScript for refresh button and age timer
						$htmlCode .= '<script>
(function() {
	var loadTime = Date.now();
	var ageDisplay = document.getElementById("streamsAgeDisplay");
	var refreshBtn = document.getElementById("refreshStreamsBtn");
	
	function updateAge() {
		var elapsed = Math.floor((Date.now() - loadTime) / 1000);
		var text = "";
		if (elapsed < 5) {
			text = "just now";
		} else if (elapsed < 60) {
			text = elapsed + "s ago";
		} else if (elapsed < 3600) {
			var mins = Math.floor(elapsed / 60);
			text = mins + "m ago";
		} else {
			var hours = Math.floor(elapsed / 3600);
			text = hours + "h ago";
		}
		if (ageDisplay) ageDisplay.textContent = text;
	}
	
	// Update every second
	setInterval(updateAge, 1000);
	
	// Refresh button click
	if (refreshBtn) {
		refreshBtn.addEventListener("click", function() {
			refreshBtn.classList.add("loading");
			window.location.reload();
		});
	}
})();
</script>';
						
						$htmlCode .= '</div>';
						return $htmlCode;
					}
					// If no valid nonce for specific action, show error
					else {
						return $htmlCode . '<div class="ui error message">
							<div class="header">Invalid or Expired Link</div>
							<p>The link you followed is invalid or has expired. Please go back to the accounts page and click the Streams button again.</p>
							<a href="' . esc_url(remove_query_arg(array('streams', 'nonce', 'watch'))) . '" class="ui button primary">Back to Accounts</a>
						</div>';
					}
				}
				
				// Display restreams view
				if (isset($_GET['restreams']) && isset($_GET['nonce']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'restreams'))
				{
					$accountId = intval($_GET['restreams']);
					$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
					$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

					if ($account['contactId'] != $contactId && !current_user_can('manage_options')) return 'Not permitted!';

					// Ensure pins exist and generate if missing
					$save = 0;
					if (!($properties['broadcastPin'] ?? false)) { $properties['broadcastPin'] = self::pinGenerate(); $save = 1; }
					if (!($properties['playbackPin'] ?? false)) { $properties['playbackPin'] = self::pinGenerate(); $save = 1; }
					if ( $save && ! self::updateAccountProperties( $accountsDB, $accountId, $properties ) ) return '<div class="ui error message">' . esc_html__( 'Account settings could not be saved. Retry or ask the site administrator to check the account database.', 'live-support-tickets' ) . '</div>';
					
					// Check if playing a specific stream (admin mode)
					$playingStream = isset($_GET['play']) ? sanitize_text_field( wp_unslash( $_GET['play'] ?? '' ) ) : '';
					if ($playingStream && isset($_GET['play_nonce']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['play_nonce'] ?? '' ) ), 'play_restream')) {
						// Show player view
						$broadcastPin = $properties['broadcastPin'] ?? '';
						
						$htmlCode .= '<div class="ui segment">';
						$htmlCode .= '<h3 class="ui header"><i class="play icon"></i> Admin Player - ' . esc_html($account['name']) . ' / ' . esc_html($playingStream) . '</h3>';
						
						// Back to restreams button
						$backUrl = remove_query_arg(array('play', 'play_nonce'));
						$htmlCode .= '<a href="' . esc_url($backUrl) . '" class="ui button"><i class="arrow left icon"></i> Back to Restreams List</a>';
						$htmlCode .= '<br><br>';
						$privacy = self::channelPreviewMode( $account, $playingStream );
						if ( null !== $privacy ) {
							$htmlCode .= self::channelPreviewLinks( $account, $playingStream, $privacy );
							if ( 'public' !== $privacy ) return $htmlCode . '</div>';
						}
						
						// Render the player using the shortcode
						$playerShortcode = '[videowhisper_support_restream account="' . esc_attr($account['name']) . '" stream="' . esc_attr($playingStream) . '" pin="' . esc_attr($broadcastPin) . '" admin="1" width="100%" height="500px"]';
						$htmlCode .= do_shortcode($playerShortcode);
						
						$htmlCode .= '</div>';
						return $htmlCode;
					}

					// Check if restream is enabled in plan
					$planId = $account['planId'];
					$planData = $accountsDB->query("SELECT * FROM plans WHERE id='$planId'")->fetch_assoc();
					$plan = $planData ? json_decode($planData['properties'], true) : array();

					if (empty($plan['restream']) || empty($properties['restreamURL'])) {
						return $htmlCode . '<div class="ui error message"><i class="exclamation triangle icon"></i> Restreaming is not enabled or configured for this account.</div>';
					}

					// Get restreams from API
					$accountToken = isset($account['token']) ? $account['token'] : '';
					$restreamsResponse = self::callScheduleAPI('/restreams', $accountToken, array(), 'GET');

					$htmlCode .= '<div class="ui segment">';
					$htmlCode .= '<h3 class="ui header"><i class="cloud download icon"></i> Restreams - ' . esc_html($account['name']) . '</h3>';

					// Back button and Refresh button with timer
					$htmlCode .= '<a href="' . esc_url(remove_query_arg(array('restreams', 'nonce'))) . '" class="ui button"><i class="arrow left icon"></i> Back to Accounts</a> ';
					$htmlCode .= '<button class="ui button teal" id="refreshRestreamsBtn" title="Refresh restreams list"><i class="sync icon"></i> Refresh</button>';
					$htmlCode .= ' <span id="restreamsAgeDisplay" class="ui label basic">just now</span>';
					$htmlCode .= '<br><br>';

					if ($restreamsResponse && isset($restreamsResponse['status']) && $restreamsResponse['status']['enabled']) {
						$restreams = isset($restreamsResponse['restreams'][$account['name']]) ? $restreamsResponse['restreams'][$account['name']] : array();
						$status = $restreamsResponse['status'];
						$processStats = isset($restreamsResponse['processStats']) ? $restreamsResponse['processStats'] : array();
						$planInfo = \VideoWhisper_Streaming_Properties_V1::normalize( isset($restreamsResponse['plan']) ? $restreamsResponse['plan'] : array() );

						$totalRestreams = count($restreams);
						
						// Count streams by status
						$statusCounts = array();
						foreach ($restreams as $rs) {
							$rsStatus = isset($rs['status']) ? $rs['status'] : 'unknown';
							if (!isset($statusCounts[$rsStatus])) $statusCounts[$rsStatus] = 0;
							$statusCounts[$rsStatus]++;
						}
						
						// Get individual status counts for display
						$activeCount = isset($statusCounts['active']) ? $statusCounts['active'] : 0;
						$activatingCount = isset($statusCounts['activating']) ? $statusCounts['activating'] : 0;
						$startedCount = isset($statusCounts['started']) ? $statusCounts['started'] : 0;
						$pausedCount = isset($statusCounts['paused']) ? $statusCounts['paused'] : 0;
						$retryCount = isset($statusCounts['retry']) ? $statusCounts['retry'] : 0;
						$failedCount = isset($statusCounts['failed']) ? $statusCounts['failed'] : 0;
						$rejectedCount = isset($statusCounts['rejected']) ? $statusCounts['rejected'] : 0;

						if (empty($restreams)) {
							$htmlCode .= '<div class="ui info message"><i class="info circle icon"></i> No restreams configured for this account.</div>';
						} else {
							// Build status summary message
							$statusParts = array();
							$statusParts[] = $totalRestreams . ' restream(s) configured';
							if ($activeCount > 0) $statusParts[] = '<span class="ui green label mini">' . $activeCount . ' active</span>';
							if ($activatingCount > 0) $statusParts[] = '<span class="ui yellow label mini">' . $activatingCount . ' activating</span>';
							if ($startedCount > 0) $statusParts[] = '<span class="ui yellow label mini">' . $startedCount . ' started</span>';
							if ($pausedCount > 0) $statusParts[] = '<span class="ui grey label mini">' . $pausedCount . ' paused</span>';
							if ($retryCount > 0) $statusParts[] = '<span class="ui orange label mini">' . $retryCount . ' retry</span>';
							if ($failedCount > 0) $statusParts[] = '<span class="ui red label mini">' . $failedCount . ' failed</span>';
							if ($rejectedCount > 0) $statusParts[] = '<span class="ui red label mini">' . $rejectedCount . ' rejected</span>';
							
							$htmlCode .= '<div class="ui message"><i class="cloud download icon"></i> ' . implode(' ', $statusParts) . '</div>';

							$htmlCode .= '<table class="ui celled table">';
							$htmlCode .= '<thead><tr>';
							$htmlCode .= '<th>Name</th>';
							$htmlCode .= '<th>Status</th>';
							$htmlCode .= '<th>Video</th>';
							$htmlCode .= '<th>Session</th>';
							$htmlCode .= '<th>Access</th>';
							$htmlCode .= '<th>Process</th>';
							$htmlCode .= '<th>Actions</th>';
							$htmlCode .= '</tr></thead>';
							$htmlCode .= '<tbody>';

							foreach ($restreams as $streamKey => $rs) {
								$name = isset($rs['name']) ? $rs['name'] : $streamKey;
								$rsStatus = isset($rs['status']) ? $rs['status'] : 'unknown';
								$streamInfo = isset($rs['streamInfo']) ? $rs['streamInfo'] : array();
								$processInfo = isset($rs['processInfo']) ? $rs['processInfo'] : array();
								$sessionDuration = isset($rs['currentSessionDuration']) ? intval($rs['currentSessionDuration']) : 0;
								$lastAccess = isset($rs['lastAccess']) ? intval($rs['lastAccess']) : 0;
								$errorMessage = isset($rs['errorMessage']) ? $rs['errorMessage'] : '';
								$planIssues = isset($rs['planIssues']) ? $rs['planIssues'] : array();

								// Build video info
								$videoInfo = '';
								if (!empty($streamInfo['videoWidth']) && !empty($streamInfo['videoHeight'])) {
									$videoInfo .= $streamInfo['videoWidth'] . '×' . $streamInfo['videoHeight'];
								}
								if (!empty($streamInfo['videoCodec'])) $videoInfo .= ' ' . $streamInfo['videoCodec'];
								if (!empty($streamInfo['videoBitrate'])) {
									$vbr = $streamInfo['videoBitrate'] > 1000 ? round($streamInfo['videoBitrate'] / 1000) . 'kbps' : $streamInfo['videoBitrate'] . 'bps';
									$videoInfo .= ' ' . $vbr;
								}
								if (!empty($streamInfo['frameRate'])) $videoInfo .= ' ' . round($streamInfo['frameRate']) . 'fps';
								if (!$videoInfo) $videoInfo = 'N/A';

								// Format session duration
								$sessionStr = '';
								if ($sessionDuration > 0) {
									$hours = floor($sessionDuration / 3600);
									$minutes = floor(($sessionDuration % 3600) / 60);
									$seconds = $sessionDuration % 60;
									$sessionStr = sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
								} else {
									$sessionStr = '–';
								}
								
								// Format lastAccess time
								$accessStr = '';
								if ($lastAccess > 0) {
									$accessTime = new \DateTime('@' . ($lastAccess / 1000));
									$accessStr = $accessTime->format('Y-m-d H:i:s');
								} else {
									$accessStr = '–';
								}

								// Build process info
								$processStr = '';
								if (!empty($processInfo)) {
									if (isset($processInfo['cpu'])) $processStr .= 'CPU: ' . $processInfo['cpu'] . '% ';
									if (isset($processInfo['memoryRSS'])) $processStr .= 'Mem: ' . round($processInfo['memoryRSS'] / 1024, 1) . 'MB ';
									if (isset($processInfo['duration'])) $processStr .= 'Dur: ' . $processInfo['duration'];
								}
								if (!$processStr) $processStr = '–';

								// Status label color
								$statusColor = 'grey';
								if ($rsStatus === 'active') $statusColor = 'green';
								elseif ($rsStatus === 'activating' || $rsStatus === 'started') $statusColor = 'yellow';
								elseif ($rsStatus === 'failed' || $rsStatus === 'rejected') $statusColor = 'red';
								elseif ($rsStatus === 'retry') $statusColor = 'orange';
								
								// Check if this is an error status requiring merged cells
								$isErrorStatus = in_array($rsStatus, array('failed', 'rejected', 'error'));
								$hasErrorInfo = !empty($errorMessage) || !empty($planIssues);

								$htmlCode .= '<tr>';
								$htmlCode .= '<td><strong>' . esc_html($name) . '</strong></td>';
								$htmlCode .= '<td><span class="ui label ' . $statusColor . '">' . esc_html($rsStatus) . '</span></td>';
								
								// For error status with error info, merge Video/Session/Access/Process cells
								if ($isErrorStatus && $hasErrorInfo) {
									$htmlCode .= '<td colspan="4" style="background-color: #fff6f6;">';
									if (!empty($errorMessage)) {
										$htmlCode .= '<div style="margin-bottom: 8px;"><i class="exclamation triangle icon red"></i> <strong>Error:</strong> ' . esc_html($errorMessage) . '</div>';
									}
									if (!empty($planIssues) && is_array($planIssues)) {
										$htmlCode .= '<div><i class="warning sign icon orange"></i> <strong>Plan Issues:</strong>';
										$htmlCode .= '<ul style="margin: 5px 0 0 20px; padding: 0;">';
										foreach ($planIssues as $issue) {
											$htmlCode .= '<li>' . esc_html($issue) . '</li>';
										}
										$htmlCode .= '</ul></div>';
									}
									$htmlCode .= '</td>';
								} else {
									// Normal display
									$htmlCode .= '<td style="font-size: 0.85em;">' . esc_html($videoInfo) . '</td>';
									$htmlCode .= '<td>' . esc_html($sessionStr) . '</td>';
									$htmlCode .= '<td style="font-size: 0.75em;">' . esc_html($accessStr) . '</td>';
									$htmlCode .= '<td><small>' . esc_html($processStr) . '</small></td>';
								}

								// Play and Visitor Player buttons
								$restreamPlayerPage = $options['p_videowhisper_support_restream'] ?? 0;
								$playbackPin = $properties['playbackPin'] ?? '';
								$broadcastPin = $properties['broadcastPin'] ?? '';
								$htmlCode .= '<td>';
								$privacy = self::channelPreviewMode( $account, $streamKey, true === ( $rs['restricted'] ?? false ) );
								if ( null !== $privacy && 'public' !== $privacy ) {
									if ( in_array( $privacy, array( 'restricted', 'pending' ), true ) ) $htmlCode .= '<span class="ui orange label">' . esc_html__( 'Restricted', 'live-support-tickets' ) . '</span>';
									$htmlCode .= self::channelPreviewLinks( $account, $streamKey, $privacy );
									$htmlCode .= '</td></tr>';
									continue;
								}
								
								// Play button - reloads page with player view at top
								if ($broadcastPin) {
									$playUrl = add_query_arg(
										array(
											'restreams' => $accountId,
											'nonce' => $_GET['nonce'],
											'play' => $streamKey,
											'play_nonce' => wp_create_nonce('play_restream')
										)
									);
									$htmlCode .= '<a href="' . esc_url($playUrl) . '" class="ui button mini teal" title="Admin player with troubleshooting"><i class="play icon"></i> Play</a>';
								} else {
									$htmlCode .= '<span class="ui label basic" title="Broadcast PIN not available"><i class="lock icon"></i> Play unavailable</span>';
								}
								
								// Visitor Player button - opens public page
								if ($restreamPlayerPage) {
									$visitorUrl = add_query_arg(array(
										'account' => urlencode($account['name']),
										'stream' => urlencode($streamKey),
										'pin' => urlencode($playbackPin)
									), get_permalink($restreamPlayerPage));
									$htmlCode .= ' <a href="' . esc_url($visitorUrl) . '" class="ui button mini purple" target="_blank"><i class="eye icon"></i> Visitor Player</a>';
								}
								
								$htmlCode .= '</td>';
								$htmlCode .= '</tr>';
							}
							
							$htmlCode .= '</tbody>';
							$htmlCode .= '</table>';
							
							// Add status clarification notes
							$htmlCode .= '<div class="ui info message">';
							$htmlCode .= '<div class="header"><i class="info circle icon"></i> Stream Status Meanings</div>';
							$htmlCode .= '<div class="ui list">';
							$htmlCode .= '<div class="item"><span class="ui green label mini">active</span> Stream is running and playback has been confirmed working</div>';
							$htmlCode .= '<div class="item"><span class="ui yellow label mini">started</span> Stream process is running, waiting for playback confirmation</div>';
							$htmlCode .= '<div class="item"><span class="ui yellow label mini">activating</span> Stream is starting up, initializing restream process</div>';
							$htmlCode .= '<div class="item"><span class="ui grey label mini">paused</span> Stream is stopped, can be activated on demand when accessed</div>';
							$htmlCode .= '<div class="item"><span class="ui orange label mini">retry</span> Stream encountered an issue and will retry automatically</div>';
							$htmlCode .= '<div class="item"><span class="ui red label mini">failed</span> Stream failed to start, in cooldown period before retry</div>';
							$htmlCode .= '<div class="item"><span class="ui red label mini">rejected</span> Stream rejected due to plan limits or configuration issues</div>';
							$htmlCode .= '</div>';
							$htmlCode .= '<p style="margin-top: 10px;"><small><strong>Note:</strong> Streams in <em>started</em> or <em>activating</em> status should automatically transition to <em>active</em> once playback is confirmed. If a stream remains stuck in these intermediate states for extended periods, check the stream logs or try using the Play button to confirm functionality.</small></p>';
							$htmlCode .= '</div>';
						}

						// Display process stats
						if (!empty($processStats)) {
							$htmlCode .= '<div class="ui segment">';
							$htmlCode .= '<h4 class="ui header"><i class="microchip icon"></i> Process Statistics</h4>';
							$htmlCode .= '<div class="ui statistics mini">';
							if (isset($processStats['totalCount'])) {
								$htmlCode .= '<div class="statistic"><div class="value">' . intval($processStats['totalCount']) . '</div><div class="label">Processes</div></div>';
							}
							if (isset($processStats['totalCPU'])) {
								$htmlCode .= '<div class="statistic"><div class="value">' . round($processStats['totalCPU'], 1) . '%</div><div class="label">CPU</div></div>';
							}
							if (isset($processStats['totalMemoryRSS'])) {
								$htmlCode .= '<div class="statistic"><div class="value">' . round($processStats['totalMemoryRSS'] / 1024, 1) . ' MB</div><div class="label">Memory</div></div>';
							}
							if (isset($processStats['totalTime'])) {
								$htmlCode .= '<div class="statistic"><div class="value">' . round($processStats['totalTime'] / 60, 1) . ' min</div><div class="label">Total Time</div></div>';
							}
							$htmlCode .= '</div>';
							$htmlCode .= '</div>';
						}

						// Display plan info
						if (!empty($planInfo)) {
							$htmlCode .= '<div class="ui segment">';
							$htmlCode .= '<h4 class="ui header"><i class="list icon"></i> Plan Limits</h4>';
							$htmlCode .= '<div class="ui list">';
							if (isset($planInfo['restreamMax'])) $htmlCode .= '<div class="item"><i class="right triangle icon"></i> Max Restreams: ' . intval($planInfo['restreamMax']) . '</div>';
							if (isset($planInfo['restreamConcurrent'])) $htmlCode .= '<div class="item"><i class="right triangle icon"></i> Concurrent: ' . intval($planInfo['restreamConcurrent']) . '</div>';
							if (isset($planInfo['bitrate'])) $htmlCode .= '<div class="item"><i class="right triangle icon"></i> Max Bitrate: ' . intval($planInfo['bitrate']) . ' kbps</div>';
							if (isset($planInfo['totalBitrate'])) $htmlCode .= '<div class="item"><i class="right triangle icon"></i> Total Bitrate: ' . intval($planInfo['totalBitrate']) . ' kbps</div>';
							if (isset($planInfo['width']) && isset($planInfo['height'])) $htmlCode .= '<div class="item"><i class="right triangle icon"></i> Max Resolution: ' . intval($planInfo['width']) . 'x' . intval($planInfo['height']) . '</div>';
							if (isset($planInfo['frameRate'])) $htmlCode .= '<div class="item"><i class="right triangle icon"></i> Max Framerate: ' . intval($planInfo['frameRate']) . ' fps</div>';
							$htmlCode .= '</div>';
							$htmlCode .= '</div>';
						}
					 
				} else {
					$errorMsg = isset($restreamsResponse['error']) ? $restreamsResponse['error'] : 'Failed to fetch restreams';
					$htmlCode .= '<div class="ui error message"><i class="exclamation triangle icon"></i> ' . esc_html($errorMsg) . '</div>';
				}

				// Enqueue restream status script for age/refresh UI
				wp_enqueue_script( 'vws-restream-status', dirname( plugin_dir_url( __FILE__ ) ) . '/static/scripts/restream-status.js', array(), '1.0.1', true );

				$htmlCode .= '</div>';
				return $htmlCode;
				}
				
				//get account status
				if (isset($_GET['status']) && isset($_GET['nonce']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'status' ) )	
				{
					$accountId = intval( $_GET['status'] );
					$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
					$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

					if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';

					$htmlCode .= '<div class="ui segment small"><p>Server status for account: ' . esc_html( $account['name'] ) . '</p>';

					if ($account['token']) $htmlCode .= esc_html( self::statusAccountsAPI($account['token'], $options) );
					else $htmlCode .= 'Missing account token!';

					$htmlCode .= '</div>';
			}
			
			// Configure Apps for account
			if (isset($_GET['configureApps']) && isset($_GET['nonce']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'configureApps' ) )	
			{
				$accountId = intval( $_GET['configureApps'] );
			
				$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
				$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

			if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';

			//if any pin is missing generate it and save it
			$save = 0;
			if (!($properties['broadcastPin'] ?? false)) { $properties['broadcastPin'] = self::pinGenerate(); $save = 1; }
			if (!($properties['playbackPin'] ?? false)) { $properties['playbackPin'] = self::pinGenerate(); $save = 1; }
			if ( $save && ! self::updateAccountProperties( $accountsDB, $accountId, $properties ) ) return '<div class="ui error message">' . esc_html__( 'Account settings could not be saved. Retry or ask the site administrator to check the account database.', 'live-support-tickets' ) . '</div>';

			//display info

			$settingsURL = add_query_arg(
				array(
					'action' => 'vws_settings',
					'token'  => $account['token'],
				),
				admin_url( 'admin-ajax.php' )
			);
			$settingsJsonURL = add_query_arg(
				array(
					'action' => 'vws_settings',
					'token'  => $account['token'],
					'format' => 'json',
				),
				admin_url( 'admin-ajax.php' )
			);

			$htmlCode .= '<div class="ui segment small"><p>Configure apps for account: ' . esc_html( $account['name'] ) . '</p>';

			$htmlCode .= '<div class="ui form">';
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Settings Import URL</label>';
						$htmlCode .= '<div class="ui action input">
                            <input type="text" class="copyInput" value="' . esc_attr( $settingsURL ) . '" readonly>
                            <button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
                                <i class="clipboard icon"></i>
                            </button>
                        </div>';
						$htmlCode .= '<small>Use this URL to automatically import all settings in solutions that support it.</small>';
						$htmlCode .= '</div>';

						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>JSON Import URL</label>';
						$htmlCode .= '<div class="ui action input">
	                            <input type="text" class="copyInput" value="' . esc_attr( $settingsJsonURL ) . '" readonly>
	                            <button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
	                                <i class="clipboard icon"></i>
	                            </button>
	                        </div>';
						$htmlCode .= '<small>Use this URL for integrations that expect the account settings as JSON.</small>';
						$htmlCode .= '</div>';

						$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>Account Name</label>';
			$htmlCode .= '<div class="ui action input">
                            <input type="text" class="copyInput" value="' . esc_attr( $account['name'] ) . '" readonly>
                            <button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
                                <i class="clipboard icon"></i>
                            </button>
                        </div>';
			$htmlCode .= '</div>';
						$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>Account Token</label>';
			$htmlCode .= '<div class="ui action input">
                            <input type="text" class="copyInput" value="' . esc_attr( $account['token'] ) . '" readonly>
                            <button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
                                <i class="clipboard icon"></i>
                            </button>
                        </div>';
			$htmlCode .= '<small>Account token is used in multiple applications/integrations for validating streams and requests.</small>';
			$htmlCode .= '</div>';
						if ($options['accountsWebRTC'])
			{
			$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>WebRTC Signaling Server</label>';
			$htmlCode .= '<div class="ui action input">
                            <input type="text" class="copyInput" value="' . esc_attr( $options['accountsWebRTC'] ) . '" readonly>
                            <button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
                                <i class="clipboard icon"></i>
                            </button>
                        </div>';

			$htmlCode .= '<small>VideoWhisper WebRTC Signaling Server is used for WebRTC live video streaming in HTML5 Videochat and solutions like <a href="https://paidvideochat.com">PaidVideochat</a>, <a href="https://broadcastlivevideo.com">BroadcastLiveVideo</a>.</small>';
			$htmlCode .= '</div>';
			}

			if ($options['accountsRTMP'])
			{
			$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>RTMP Server</label>';
						$htmlCode .= '<div class="ui action input">
                            <input type="text" class="copyInput" value="' . esc_attr( $options['accountsRTMP'] ) . '" readonly>
                            <button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
                                <i class="clipboard icon"></i>
                            </button>
                        </div>';

			$htmlCode .= '<small>RTMP Server is used for publishing streams with RTMP encoders like OBS, Larix Broadcaster mobile.</small>';
			$htmlCode .= '</div>';
			}

			if ($options['accountsHLS'])
			{
			$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>HLS Server</label>';
						$htmlCode .= '<div class="ui action input">
                            <input type="text" class="copyInput" value="' . esc_attr( $options['accountsHLS'] ) . '" readonly>
                            <button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
                                <i class="clipboard icon"></i>
                            </button>
                        </div>';
			$htmlCode .= '<small>HLS Server is used for playing RTMP streams.</small>';
			$htmlCode .= '</div>';
			}

			//broadcast pin
			$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>Broadcast PIN</label>';
						$htmlCode .= '<div class="ui action input">
							<input type="text" class="copyInput" value="' . esc_attr( $properties['broadcastPin'] ) . '" readonly>
							<button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
								<i class="clipboard icon"></i>
							</button>
						</div>';
			$htmlCode .= '<small>The master broadcast PIN enables RTMP publishing for any account stream as Account/Stream?pin=PIN.</small>';
			$htmlCode .= '</div>';

			//playback pin
			$htmlCode .= '<div class="field">';
			$htmlCode .= '<label>Playback PIN</label>';
						$htmlCode .= '<div class="ui action input">
							<input type="text" class="copyInput" value="' . esc_attr( $properties['playbackPin'] ) . '" readonly>
							<button type="button" name="copyToken" value="copy" class="copyToken ui right icon button">
								<i class="clipboard icon"></i>
							</button>
						</div>';
			$htmlCode .= '<small>The master Playback PIN enables HLS playback for any account stream as Account/Stream/index.m3u8?pin=PIN.</small>';
			$htmlCode .= '</div>';

			$htmlCode .= '</div></div>';

			//user heredoc to include JS
			$htmlCode .= '			<script>
			var popupTimer;

function delayPopup(popup) {
    popupTimer = setTimeout(function() { jQuery(popup).popup(\'hide\') }, 4200);
}

jQuery(document).ready(function () {
    jQuery(\'.copyToken\').click(function (){
        clearTimeout(popupTimer);

        var input = jQuery(this).closest(\'div\').find(\'.copyInput\');

        /* Select the text field */
        input.select();

        /* Copy the text inside the text field */
        document.execCommand("copy");

        jQuery(this)
            .popup({
                title    : \'Successfully copied to clipboard!\',
                content  : \'Paste this setting making sure no extra spaces are included.\',
                on: \'manual\',
                exclusive: true
            })
            .popup(\'show\')
        ;

        // Hide popup after 5 seconds
        delayPopup(this);


    });

});
</script>';

					}

					if (isset($_GET['resetPin']) && isset($_GET['nonce']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) ), 'resetPin' ) )
					{
						//retrieve account from accounts table
						$accountId = intval($_GET['resetPin']);

						//pins
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();

						if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';

						//get properties field, decode json if not empty, initialize array if empty
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();
						$properties['broadcastPin'] = self::pinGenerate();
						$properties['playbackPin'] = self::pinGenerate();
						//save properties back to account table
						if ( ! self::updateAccountProperties( $accountsDB, $accountId, $properties ) ) return '<div class="ui error message">' . esc_html__( 'Account settings could not be saved. Retry or ask the site administrator to check the account database.', 'live-support-tickets' ) . '</div>'; 

						$htmlCode .= '<div class="ui message success">Master PINs reset for: ' . esc_html( $account['name'] ) . '<br>';

						if ($options['accountsAPI']) if ( self::timeTo( 'updateAccountsByUser' . $current_user->ID, 180, $options ) ) $htmlCode .= 'Updated server: ' . self::updateAccountsAPI($options);
						else $htmlCode .= 'Server not updated (cooldown).';

						$htmlCode .= '</div>';
					}

					
					
						$nonce = isset($_POST['nonce']) ? $_POST['nonce'] : ( isset($_GET['nonce']) ? $_GET['nonce'] : '' );//get nonce from GET or POST form

						if (isset($_GET['testStream']) && $nonce && wp_verify_nonce( $nonce, 'testStream' ) )
						{
						$accountId = intval($_GET['testStream']);
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();

						if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';


						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();
						//if any pin is missing generate it and save it
						$save = 0;
						if (!$properties['broadcastPin']) { $properties['broadcastPin'] = self::pinGenerate(); $save = 1; }
						if (!$properties['playbackPin']) { $properties['playbackPin'] = self::pinGenerate(); $save = 1; }
						if ( $save && ! self::updateAccountProperties( $accountsDB, $accountId, $properties ) ) return '<div class="ui error message">' . esc_html__( 'Account settings could not be saved. Retry or ask the site administrator to check the account database.', 'live-support-tickets' ) . '</div>';

						$stream = sanitize_text_field( wp_unslash( $_POST['stream'] ?? '' ) );
						if (!$stream) $stream = 'test' . self::pinGenerate();
					
					// Normalize stream name to match server-side normalization
					$stream = self::normalizeStreamName($stream);

					//display form with an editable stream name and update button
					$htmlCode .= '<div class="ui segment small"><p>Testing stream for account: ' . esc_html( $account['name'] ) . '</p>';

					//include testStream in $_GET
					$actionURL = add_query_arg( 'testStream', $accountId, get_permalink() );
					$htmlCode .= '<form class="ui small form" method="post" action="' . $actionURL . '">';

					$htmlCode .= wp_nonce_field( 'testStream', 'nonce' );
					$htmlCode .= '<input type="hidden" name="accountId" value="' .  $accountId . '">';
					$htmlCode .= '<input type="hidden" name="stream" value="' . $stream . '">';

				$htmlCode .= '<div class="field">';
				$htmlCode .= '<label>Stream Name</label>';
				$htmlCode .= '<input type="text" name="stream" value="' . $stream . '">';
				$htmlCode .= '</div>';
				$htmlCode .= '<button class="ui button primary" type="submit">Update</button>';
				
				$htmlCode .= '</form>';

				//display streaming info
					$streamKey = $account['name'] . '/' . $stream . '?pin=' . $properties['broadcastPin'];
					$dashUrl = '';
					$hlsUrl = '';
					
					if (!empty($options['accountsDASH'])) {
						$dashUrl = trim($options['accountsDASH']) . '/' . $account['name'] . '/' . $stream . '/index.mpd?pin=' . $properties['playbackPin'];
					}
					
					if (!empty($options['accountsHLS'])) {
						$hlsUrl = trim($options['accountsHLS']) . '/' . $account['name'] . '/' . $stream . '/index.m3u8?pin=' . $properties['playbackPin'];
					}

					//display stream info with copy buttons
					$htmlCode .= '<h4>RTMP Broadcast Settings</h4>';
					
					$htmlCode .= '<div class="field" style="margin-bottom: 15px;">';
					$htmlCode .= '<label>Server <small>(OBS: Settings / Service: Custom... / Destination / Server)</small></label>';
					$htmlCode .= '<div class="ui action input fluid">';
					$htmlCode .= '<input type="text" id="rtmp-server-input" value="' . esc_attr($rtmpServer) . '" readonly>';
					$htmlCode .= '<button class="ui icon button" onclick="copyTestStreamInput(\'rtmp-server-input\')">';
					$htmlCode .= '<i class="copy icon"></i></button>';
					$htmlCode .= '</div>';
					$htmlCode .= '</div>';
					
					$htmlCode .= '<div class="field" style="margin-bottom: 20px;">';
					$htmlCode .= '<label>Stream Key <small>(OBS: Settings / Service: Custom... / Destination / Stream Key)</small></label>';
					$htmlCode .= '<div class="ui action input fluid">';
					$htmlCode .= '<input type="text" id="rtmp-key-input" value="' . esc_attr($streamKey) . '" readonly>';
					$htmlCode .= '<button class="ui icon button" onclick="copyTestStreamInput(\'rtmp-key-input\')">';
					$htmlCode .= '<i class="copy icon"></i></button>';
					$htmlCode .= '</div>';
					$htmlCode .= '</div>';

									// Visitor Player link
				$dashPageId = $options['p_videowhisper_support_dash'] ?? 0;
				if ($dashPageId) {
					$externalUrl = add_query_arg(array(
						'channel' => $account['name'] . '/'. $stream,
						'pin' => ($properties['playbackPin'] ?? '')
					), get_permalink($dashPageId));
					$htmlCode .= '<a href="' . esc_url($externalUrl) . '" class="ui button primary" target="_blank" style="margin-bottom: 15px;">';
					$htmlCode .= '<i class="external icon"></i> Visitor Player</a> Visitors can watch the live stream on this page, secured by PIN.';
				}

					$htmlCode .= '<h4>Preview</h4>';

					// Player switcher buttons
					$htmlCode .= '<div class="ui buttons" style="margin-bottom: 15px;">';
					$htmlCode .= '<button class="ui button primary" id="test-switch-to-dash" onclick="switchTestStreamPlayer(\'dash\')">';
					$htmlCode .= '<i class="play icon"></i> DASH Player</button>';
					$htmlCode .= '<button class="ui button" id="test-switch-to-hls" onclick="switchTestStreamPlayer(\'hls\')">';
					$htmlCode .= '<i class="play icon"></i> HLS Player</button>';
					$htmlCode .= '</div>';
					  
					// DASH Player section (default)
					if ($dashUrl) {
						$htmlCode .= '<div id="test-dash-player-section">';
						$htmlCode .= '<p>DASH Playback</p>';
						
						// DASH URL input with copy button
						$htmlCode .= '<div class="ui action input fluid" style="margin-bottom: 10px;">';
						$htmlCode .= '<input type="text" id="test-dash-url-input" value="' . esc_attr($dashUrl) . '" readonly>';
						$htmlCode .= '<button class="ui icon button" onclick="copyTestStreamInput(\'test-dash-url-input\')">';
						$htmlCode .= '<i class="copy icon"></i></button>';
						$htmlCode .= '</div>';
						
						// DASH player
						$htmlCode .= '<div id="test-dash-notice" style="color: orange; margin-bottom: 8px;">DASH Stream is not available yet. Waiting for stream...</div>';
						$htmlCode .= '<video id="test-dash-video" muted autoplay controls style="width: 100%; max-width: 720px; height: auto;"></video>';
						$htmlCode .= '</div>';
					}
					
					// HLS Player section (hidden by default)
					if ($hlsUrl) {
						$htmlCode .= '<div id="test-hls-player-section" style="display: none;">';
						$htmlCode .= '<p>HLS Playback</p>';
						
						// HLS URL input with copy button
						$htmlCode .= '<div class="ui action input fluid" style="margin-bottom: 10px;">';
						$htmlCode .= '<input type="text" id="test-hls-url-input" value="' . esc_attr($hlsUrl) . '" readonly>';
						$htmlCode .= '<button class="ui icon button" onclick="copyTestStreamInput(\'test-hls-url-input\')">';
						$htmlCode .= '<i class="copy icon"></i></button>';
						$htmlCode .= '</div>';
						
						// HLS player
						$htmlCode .= '<div id="test-hls-notice" style="color: orange; margin-bottom: 8px;">HLS Stream is not available yet. Waiting for stream...</div>';
						$htmlCode .= '<video id="test-hls-video" muted autoplay controls style="width: 100%; max-width: 720px; height: auto;">';
						$htmlCode .= '<source src="' . esc_url($hlsUrl) . '" type="application/x-mpegURL">';
						$htmlCode .= '</video>';
						$htmlCode .= '</div>';
					}
					
					// Add JavaScript for player switching and functionality
					wp_enqueue_script( 'dashjs', 'https://cdn.dashjs.org/latest/dash.all.min.js', array(), null, true );
					$htmlCode .= '<script>
var testCurrentPlayer = "dash";
var testDashPlayer = null;
var testDashRetryInterval = null;
var testHlsRetryInterval = null;

function switchTestStreamPlayer(type) {
	testCurrentPlayer = type;
	
	if (type === "dash") {
		document.getElementById("test-dash-player-section").style.display = "block";
		document.getElementById("test-hls-player-section").style.display = "none";
		document.getElementById("test-switch-to-dash").classList.add("primary");
		document.getElementById("test-switch-to-hls").classList.remove("primary");
		
		// Initialize DASH player if not already done
		if (!testDashPlayer) {
			initTestDashPlayer();
		}
	} else {
		document.getElementById("test-dash-player-section").style.display = "none";
		document.getElementById("test-hls-player-section").style.display = "block";
		document.getElementById("test-switch-to-hls").classList.add("primary");
		document.getElementById("test-switch-to-dash").classList.remove("primary");
		
		// Stop DASH player
		if (testDashPlayer) {
			testDashPlayer.pause();
		}
		
		// Start HLS player
		initTestHlsPlayer();
	}
}

function copyTestStreamInput(inputId) {
	var input = document.getElementById(inputId);
	input.select();
	input.setSelectionRange(0, 99999);
	document.execCommand("copy");
	
	// Show brief success message
	var button = event.target.closest("button");
	var icon = button.querySelector("i");
	icon.className = "check icon";
	setTimeout(function() {
		icon.className = "copy icon";
	}, 2000);
}

function initTestDashPlayer() {
	var dashVideo = document.getElementById("test-dash-video");
	var dashNotice = document.getElementById("test-dash-notice");
	var dashUrl = "' . esc_js($dashUrl) . '";
	
	if (!dashVideo || !window.dashjs) return;
	
	// Error recovery state
	var testDashRecoveryAttempt = 0;
	var testDashMaxRecoveryAttempts = 4;
	var testDashRecoveryDelays = [1000, 2000, 4000, 8000]; // Exponential backoff
	var testDashLastPlaybackTime = 0;
	var testDashRecoveryTimeout = null;
	
	function recoverTestDashPlayer(errorType) {
		if (testDashRecoveryAttempt >= testDashMaxRecoveryAttempts) {
			console.log("Test DASH player: Maximum recovery attempts reached");
			dashNotice.innerHTML = "<strong>Stream Error:</strong> Playback recovery failed. Please reload the page.";
			dashNotice.style.display = "";
			return;
		}
		
		var delay = testDashRecoveryDelays[testDashRecoveryAttempt] || 8000;
		testDashRecoveryAttempt++;
		
		console.log("Test DASH player: Attempting recovery " + testDashRecoveryAttempt + "/" + testDashMaxRecoveryAttempts + " in " + (delay/1000) + "s due to " + errorType);
		dashNotice.innerHTML = "<strong>Stream Recovery:</strong> Reconnecting... (attempt " + testDashRecoveryAttempt + "/" + testDashMaxRecoveryAttempts + ")";
		dashNotice.style.display = "";
		
		if (testDashRecoveryTimeout) clearTimeout(testDashRecoveryTimeout);
		
		testDashRecoveryTimeout = setTimeout(function() {
			try {
				// Save current playback position
				if (testDashPlayer && !testDashPlayer.isPaused()) {
					testDashLastPlaybackTime = testDashPlayer.time() || 0;
				}
				
				// Reset player
				if (testDashPlayer) {
					testDashPlayer.reset();
				}
				
				// Reinitialize
				testDashPlayer = dashjs.MediaPlayer().create();
				testDashPlayer.initialize(dashVideo, dashUrl, true);
				
				// Resume from saved position if available
				if (testDashLastPlaybackTime > 0) {
					testDashPlayer.seek(testDashLastPlaybackTime);
				}
				
				setupTestDashPlayerEvents();
			} catch(e) {
				console.log("Test DASH player recovery error:", e);
				recoverTestDashPlayer("exception");
			}
		}, delay);
	}
	
	function setupTestDashPlayerEvents() {
		testDashPlayer.on(dashjs.MediaPlayer.events.PLAYBACK_STARTED, function() {
			dashNotice.style.display = "none";
			clearInterval(testDashRetryInterval);
			testDashRecoveryAttempt = 0; // Reset recovery counter on successful playback
			testDashLastPlaybackTime = 0;
		});
		
		testDashPlayer.on(dashjs.MediaPlayer.events.ERROR, function(e) {
			var errorType = (e && e.error) ? e.error.code : "unknown";
			console.log("Test DASH player error:", errorType, e);
			
			// Critical errors that need recovery
			if (errorType.indexOf("MEDIA_ERR_DECODE") >= 0 || 
			    errorType.indexOf("MEDIA_ERR_SRC_NOT_SUPPORTED") >= 0 ||
			    errorType.indexOf("MANIFEST") >= 0) {
				recoverTestDashPlayer(errorType);
			} else {
				dashNotice.innerHTML = "<strong>Stream Notice:</strong> Minor playback issue detected...";
				dashNotice.style.display = "";
			}
		});
		
		// Monitor for stalls/freezes
		var lastTime = 0;
		var stallCount = 0;
		testDashPlayer.on(dashjs.MediaPlayer.events.PLAYBACK_TIME_UPDATED, function(e) {
			if (e && e.time) {
				if (lastTime === e.time && !testDashPlayer.isPaused()) {
					stallCount++;
					if (stallCount > 10) { // 10 seconds of no progress
						console.log("Test DASH player: Playback stalled, attempting recovery");
						recoverTestDashPlayer("stall");
						stallCount = 0;
					}
				} else {
					stallCount = 0;
				}
				lastTime = e.time;
			}
		});
		
		// Retry every 5 seconds if not playing
		testDashRetryInterval = setInterval(function() {
			if (testCurrentPlayer === "dash" && testDashPlayer && (testDashPlayer.isPaused() || testDashPlayer.time() === 0)) {
				testDashPlayer.attachSource(dashUrl);
			}
		}, 5000);
	}
	
	try {
		testDashPlayer = dashjs.MediaPlayer().create();
		testDashPlayer.initialize(dashVideo, dashUrl, true);
		setupTestDashPlayerEvents();
	} catch(e) {
		console.log("Test DASH player initialization error:", e);
		recoverTestDashPlayer("initialization");
	}
}

function initTestHlsPlayer() {
	var hlsVideo = document.getElementById("test-hls-video");
	var hlsNotice = document.getElementById("test-hls-notice");
	
	if (!hlsVideo) return;
	
	hlsVideo.load();
	hlsVideo.play().catch(function(){});
	
	hlsVideo.addEventListener("playing", function() {
		hlsNotice.style.display = "none";
		clearInterval(testHlsRetryInterval);
	});
	
	hlsVideo.addEventListener("error", function() {
		hlsNotice.style.display = "";
	});
	
	// Retry every 5 seconds if not playing
	clearInterval(testHlsRetryInterval);
	testHlsRetryInterval = setInterval(function() {
		if (testCurrentPlayer === "hls" && hlsVideo && (hlsVideo.readyState < 3 || hlsVideo.paused)) {
			hlsVideo.load();
			hlsVideo.play().catch(function(){});
		}
	}, 5000);
}

// Initialize DASH player on page load
if (window.dashjs) {
	initTestDashPlayer();
} else {
	setTimeout(initTestDashPlayer, 1000);
}
</script>';
						$htmlCode .= '</div>';

					}

					if (isset($_GET['editAccount']))
					{ //display form to edit these from properties field: streamUrl, broadcastPin, playbackPin
						$accountId = intval($_GET['editAccount']);
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();

						if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';


						//get properties field, decode json if not empty, initialize array if empty
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();

						$htmlCode .= '<div class="ui segment"><p>Editing account: ' . esc_html( $account['name'] ) . '</p>';
						//display form to edit these from properties field: streamUrl, broadcastPin, playbackPin
						$htmlCode .= '<form class="ui small form" method="post" action="' . get_permalink() . '">';
						$htmlCode .= wp_nonce_field( 'vwSupport_editAccount', 'vwSupport_editAccount_nonce' );
						$htmlCode .= '<input type="hidden" name="accountId" value="' . $accountId . '">';
						
						$htmlCode .= '<div class="ui form">';

						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Broadcast PIN</label>';
						$htmlCode .= '<input type="text" name="broadcastPin" value="' . ( $properties['broadcastPin'] ?? '')  . '">';
						$htmlCode .= '<small>The master broadcast PIN enables RTMP publishing for any account stream with ?pin=PIN.</small>';
						$htmlCode .= '</div>';

						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Playback PIN</label>';
						$htmlCode .= '<input type="text" name="playbackPin" value="' . ( $properties['playbackPin']??'') . '">';
						$htmlCode .= '<small>The master Playback PIN enables HLS playback for any account stream with ?pin=PIN.</small>';
						$htmlCode .= '</div>';
						
						//streamUrl
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Stream URL</label>';
						$htmlCode .= '<input type="text" name="streamUrl" value="' . ($properties['streamUrl'] ?? '') . '">';
						$htmlCode .= '<small>Stream URL is used to validate publishing/playback per stream basis by web server for RTMP. It is requested with account token & stream by POST. Should provide these properties json encoded: broadcastPin, playbackPin to validate broadcast and playback per stream.</small>';
						$htmlCode .= '</div>';

						//notifyUrl
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Notify URL</label>';
						$htmlCode .= '<input type="text" name="notifyUrl" value="' . ($properties['notifyUrl'] ?? '') . '">';
						$htmlCode .= '<small>Notify URL is used to send updated RTMP stream list on broadcast events like publish/done and periodic stream analysis. It is requested with account token by POST. Functionality is used by <a href="https://paidvideochat.com">PaidVideochat</a>, <a href="https://broadcastlivevideo.com">BroadcastLiveVideo</a> to list live rooms on website. </small>';
						$htmlCode .= '</div>';

						//loginURL
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Login URL</label>';
						$htmlCode .= '<input type="text" name="loginURL" value="' . ($properties['loginURL'] ?? '') . '">';
						$htmlCode .= '<small>Login URL is used for account / user / pin server authentication. It is requested with account token, user, pin by POST.</small>';
						$htmlCode .= '</div>';

						//restreamURL
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Restream URL</label>';
						$htmlCode .= '<input type="text" name="restreamURL" value="' . ($properties['restreamURL'] ?? '') . '">';
						$htmlCode .= '<small>Restream URL is used to provide a list of streams (in example RTSP) to restream, if available. It is requested with account token by POST.</small>';
						$htmlCode .= '</div>';

						//restreamMute
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Restream Mute</label>';
						$htmlCode .= '<select name="restreamMute">';
						$restreamMute = $properties['restreamMute'] ?? '';
						$htmlCode .= '<option value=""' . ($restreamMute == '' ? ' selected' : '') . '>No</option>';
						$htmlCode .= '<option value="1"' . ($restreamMute == '1' ? ' selected' : '') . '>Yes</option>';
						$htmlCode .= '</select>';
						$htmlCode .= '<small>Mute all restreams for this account by removing audio tracks. Video-only streams are useful for silent monitoring applications.</small>';
						$htmlCode .= '</div>';


						//restrictPublish
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Restrict Publish</label>';
						$htmlCode .= '<select name="restrictPublish">';
						$restrictPublish = $properties['restrictPublish'] ?? '';
						// username/prefix/suffix/contain
						$htmlCode .= '<option value=""' . ($restrictPublish == '' ? ' selected' : '') . '>No Restriction</option>';
						$htmlCode .= '<option value="username"' . ($restrictPublish == 'username' ? ' selected' : '') . '>Username</option>';
						$htmlCode .= '<option value="prefix"' . ($restrictPublish == 'prefix' ? ' selected' : '') . '>Prefix</option>';
						$htmlCode .= '<option value="suffix"' . ($restrictPublish == 'suffix' ? ' selected' : '') . '>Suffix</option>';
						$htmlCode .= '<option value="contain"' . ($restrictPublish == 'contain' ? ' selected' : '') . '>Contain</option>';
						$htmlCode .= '</select>';
						$htmlCode .= '<small>Restrict publishing WebRTC channes based on username: No restriction (default), same name as username or starting with username (prefix), ends with username (suffix), contains username (contain).</small>';
						$htmlCode .= '</div>';

						//record
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Record</label>';
						$htmlCode .= '<select name="record">';
						$record = $properties['record'] ?? '';
						$htmlCode .= '<option value=""' . ($record == '' ? ' selected' : '') . '>No</option>';
						$htmlCode .= '<option value="1"' . ($record == '1' ? ' selected' : '') . '>Yes</option>';
						$htmlCode .= '</select>';
						$htmlCode .= '<small>Enable recording for this account. This applies to streams published trough RTMP streaming server, including restreams but not WebRTC streams (P2P).</small>';
						$htmlCode .= '</div>';

						//recordUser (Web User) - read-only for non-admins
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Web User</label>';
						if (current_user_can('manage_options') || current_user_can('editor')) {
							$htmlCode .= '<input type="text" name="recordUser" value="' . ($properties['recordUser'] ?? '') . '" maxlength="32">';
							$htmlCode .= '<small>Web account username for recording and schedule access (max 32 characters). User [recordUser] and folder /home/[recordUser] must already exist.</small>';
						} else {
							$htmlCode .= '<input type="text" name="recordUser" value="' . ($properties['recordUser'] ?? '') . '" maxlength="32" readonly disabled>';
							$htmlCode .= '<small><strong>Administrator access required to modify Web User.</strong> This username is used for recording and schedule file access. Contact your site administrator to change this setting.</small>';
						}
						$htmlCode .= '</div>';

						//recordPath
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Record Path</label>';
						$htmlCode .= '<input type="text" name="recordPath" value="' . ($properties['recordPath'] ?? '') . '" maxlength="128">';
						$htmlCode .= '<small>Path relative to user home account for recordings (max 128 characters). Must be defined and folder /home/[recordUser]/[recordPath] must already exist. Ex: record</small>';
						$htmlCode .= '</div>';

						//recordClean
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Record Clean</label>';
						$htmlCode .= '<input type="number" name="recordClean" value="' . ($properties['recordClean'] ?? '') . '" min="0" max="9999" maxlength="4">';
						$htmlCode .= '<small>Clean recorded files after this number of days (max 4 digits). Leave 0 to disable cleanup (not recommended as recordings can fill your account fast). Ex: 30</small>';
						$htmlCode .= '</div>';

						//schedule
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Schedule</label>';
						$htmlCode .= '<select name="schedule">';
						$schedule = $properties['schedule'] ?? '';
						$htmlCode .= '<option value=""' . ($schedule == '' ? ' selected' : '') . '>No</option>';
						$htmlCode .= '<option value="1"' . ($schedule == '1' ? ' selected' : '') . '>Yes</option>';
						$htmlCode .= '</select>';
						$htmlCode .= '<small>Enable schedule feature for this account (also requires schedule enabled in plan). Allows automated scheduled playback with live override.</small>';
						$htmlCode .= '</div>';

						//schedulePath
						$htmlCode .= '<div class="field">';
						$htmlCode .= '<label>Schedule Path</label>';
						$htmlCode .= '<input type="text" name="schedulePath" value="' . ($properties['schedulePath'] ?? '') . '" maxlength="255">';
						$htmlCode .= '<small>Path relative to Web User home directory for schedule JSON files (max 255 characters). Directory /home/[recordUser]/[schedulePath] must exist and be readable by server. Requires Web User to be configured. Ex: schedules</small>';
						$htmlCode .= '</div>';

						//button
						$htmlCode .= '<button class="ui button primary" type="submit">Save</button>';
						$htmlCode .= '</div>';

						$htmlCode .= '</form></div>';
					}
					else if (isset($_POST['vwSupport_editAccount_nonce']) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vwSupport_editAccount_nonce'] ?? '' ) ), 'vwSupport_editAccount' ) )	
					{
						//retrieve account from accounts table
						$accountId = intval( $_POST['accountId'] ?? 0 );
						$account = $accountsDB->query("SELECT * FROM accounts WHERE id='$accountId'")->fetch_assoc();
						
						if ( $account['contactId'] != $contactId && !current_user_can( 'manage_options' ) ) return 'Not permitted!';

						
						//get properties field, decode json if not empty, initialize array if empty
						$properties = $account['properties'] ? json_decode($account['properties'], true) : array();
						
						//update properties from form
						$properties['broadcastPin'] = trim(sanitize_text_field( wp_unslash( $_POST['broadcastPin'] ?? '' ) ));
						$properties['playbackPin'] = trim(sanitize_text_field( wp_unslash( $_POST['playbackPin'] ?? '' ) ));
						$properties['streamUrl'] = trim(sanitize_text_field( wp_unslash( $_POST['streamUrl'] ?? '' ) ));
						$properties['notifyUrl'] = trim(sanitize_text_field( wp_unslash( $_POST['notifyUrl'] ?? '' ) ));
						$properties['loginURL'] = trim(sanitize_text_field( wp_unslash( $_POST['loginURL'] ?? '' ) ));
						$properties['restreamURL'] = trim(sanitize_text_field( wp_unslash( $_POST['restreamURL'] ?? '' ) ));
						$properties['restreamMute'] = sanitize_text_field( wp_unslash( $_POST['restreamMute'] ?? '' ) );
						$properties['restrictPublish'] = sanitize_text_field( wp_unslash( $_POST['restrictPublish'] ?? '' ) );
						$properties['record'] = sanitize_text_field( wp_unslash( $_POST['record'] ?? '' ) );
						// Only allow admins and editors to update recordUser
						if (current_user_can('manage_options') || current_user_can('editor')) {
							$properties['recordUser'] = trim(sanitize_text_field( wp_unslash( $_POST['recordUser'] ?? '' ) ));
						}
						// Keep existing recordUser value if not admin/editor (field was disabled)
						$properties['recordPath'] = trim(sanitize_text_field( wp_unslash( $_POST['recordPath'] ?? '' ) ));
						$properties['recordClean'] = trim(sanitize_text_field( wp_unslash( $_POST['recordClean'] ?? '' ) ));
						$properties['schedule'] = sanitize_text_field( wp_unslash( $_POST['schedule'] ?? '' ) );
						$properties['schedulePath'] = trim(sanitize_text_field( wp_unslash( $_POST['schedulePath'] ?? '' ) ));

						//save properties back to account table
						if ( ! self::updateAccountProperties( $accountsDB, $accountId, $properties ) ) return '<div class="ui error message">' . esc_html__( 'Account settings could not be saved. Retry or ask the site administrator to check the account database.', 'live-support-tickets' ) . '</div>';

						$htmlCode .= '<div class="ui message success">Account updated: ' . esc_html( $account['name'] ) . '<br>';
						$htmlCode .=  json_encode($properties) . '<br>';

						if ($options['accountsAPI']) if ( self::timeTo( 'updateAccountsByUser' . $current_user->ID, 180, $options ) ) $htmlCode .= 'Updated server: ' . self::updateAccountsAPI($options);
						else $htmlCode .= 'Server not updated (cooldown).';

						$htmlCode .= '</div>';
					}
					
						// Fetch plans from the plans table
						$plansList = $accountsDB->query("SELECT * FROM plans ORDER BY name ASC");

						//save name as $plans[id]
						$plans = array();
						if ($plansList) while ($plan = $plansList->fetch_assoc())
								$plans[$plan['id']] = $plan['name'];			

						// Fetch accounts for this contact with pagination.
						$accountsPerPage = 10;
						$accountsPage = isset($_GET['accounts_page']) ? max(1, intval($_GET['accounts_page'])) : 1;
						$accountsOffset = ( $accountsPage - 1 ) * $accountsPerPage;

						$totalAccounts = 0;
						$totalAccountsResult = $accountsDB->query("SELECT COUNT(*) AS total FROM accounts WHERE contactId='$contactId'");
						if ($totalAccountsResult) {
							$totalRow = $totalAccountsResult->fetch_assoc();
							$totalAccounts = intval($totalRow['total'] ?? 0);
						}

						$totalPages = max(1, (int) ceil($totalAccounts / $accountsPerPage));
						if ($accountsPage > $totalPages) {
							$accountsPage = $totalPages;
							$accountsOffset = ( $accountsPage - 1 ) * $accountsPerPage;
						}

						$accounts = $accountsDB->query("SELECT * FROM accounts WHERE contactId='$contactId' ORDER BY id DESC LIMIT $accountsPerPage OFFSET $accountsOffset");
						if ($accounts)
						{	
							$htmlCode .= "<div style='overflow-x:auto;'><table class='ui striped table small' style='table-layout:fixed;width:100%;'><colgroup><col style='width:12em'><col style='width:14em'><col style='width:7em'><col><col style='width:16em'></colgroup><tr><th>Account</th><th>Token</th><th>Plan</th><th>Properties</th><th>Actions</th></tr>";

							while ($account = $accounts->fetch_assoc())
							{
								$htmlCode .= "<tr>";
								$htmlCode .= "<td style='word-break:break-word;'>" . esc_html($account['name']) . "</td>";
								$htmlCode .= "<td style='word-break:break-all;'><small>" . esc_html($account['token']) . "</small></td>";
								//include plan name
								$htmlCode .= "<td><small>" . esc_html($plans[$account['planId']] ?? '#' . $account['planId']) . "</small></td>";

								$htmlCode .= "<td style='word-break:break-word;'><small>" . esc_html($account['properties']) . "</small></td><td style='vertical-align:top;'>";
								$htmlCode .= "<div style='display:flex;flex-wrap:wrap;gap:4px;'>";
								//edit from same page
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?editAccount=" . $account['id'] . "'>Edit</a>";
								//reset PIN button, with wp nonce in url for security
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?resetPin=" . $account['id'] . "&nonce=" . wp_create_nonce(  'resetPin' ) . "'>Reset PINs</a>";

								if ($options['accountsRTMP'] && $options['accountsHLS'])
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?testStream=" . $account['id'] . "&nonce=" . wp_create_nonce( 'testStream' ) . "'>RTMP to DASH/HLS</a>";

								if ($options['accountsRTMP'] || $options['accountsHLS'] || $options['accountsWebRTC'])
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?configureApps=" . $account['id'] . "&nonce=" . wp_create_nonce( 'configureApps' ) . "'>Configure Apps</a>";

								if ($options['accountsAPI'])
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?status=" . $account['id'] . "&nonce=" . wp_create_nonce( 'status' ) . "'>Status</a>";

								//include a button to show account statistics
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?statistics=" . $account['id'] . "&nonce=" . wp_create_nonce( 'statistics' ) . "'>Statistics</a>";
								// Add Schedule button if schedule is enabled and configured
								$properties = $account['properties'] ? json_decode($account['properties'], true) : array();
								$planId = $account['planId'];
								$planData = $accountsDB->query("SELECT * FROM plans WHERE id='$planId'")->fetch_assoc();
								$plan = $planData ? json_decode($planData['properties'], true) : array();

							if (!empty($plan['schedule']) && !empty($properties['schedule']) && !empty($properties['recordUser']) && !empty($properties['schedulePath'])) {
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?schedule=" . $account['id'] . "&nonce=" . wp_create_nonce('schedule') . "'><i class='calendar icon'></i> Schedule</a>";
							}

							// Add Streams button if API is configured
							if (!empty($options['accountsAPI'])) {
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?streams=" . $account['id'] . "&nonce=" . wp_create_nonce('streams') . "'><i class='video icon'></i> Streams</a>";
							}

							// Add Restreams button if enabled in plan and configured
							if (!empty($plan['restream']) && !empty($properties['restreamURL']) && !empty($options['accountsAPI'])) {
								$htmlCode .= "<a class='ui button tiny' style='margin:0;white-space:nowrap;' href='" . get_permalink() . "?restreams=" . $account['id'] . "&nonce=" . wp_create_nonce('restreams') . "'><i class='cloud download icon'></i> Restreams</a>";
							}
							$htmlCode .= "</div>";
							$htmlCode .= "</td></tr>";
						}
						
						$htmlCode .= "</table></div>";

							if ($totalAccounts > 0) {
								$fromAccount = $accountsOffset + 1;
								$toAccount = min($accountsOffset + $accountsPerPage, $totalAccounts);
								$htmlCode .= "<div class='ui message tiny'>Showing $fromAccount-$toAccount of $totalAccounts accounts.</div>";
							}

							if ($totalPages > 1) {
								$paginationBase = remove_query_arg( array( 'accounts_page' ) );
								$htmlCode .= "<div class='ui pagination menu small'>";

								if ($accountsPage > 1) {
									$prevUrl = add_query_arg( array( 'accounts_page' => $accountsPage - 1 ), $paginationBase );
									$htmlCode .= "<a class='item' href='" . esc_url($prevUrl) . "'>&laquo; Prev</a>";
								}

								for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++) {
									$pageUrl = add_query_arg( array( 'accounts_page' => $pageNumber ), $paginationBase );
									$activeClass = ($pageNumber === $accountsPage) ? ' active' : '';
									$htmlCode .= "<a class='item$activeClass' href='" . esc_url($pageUrl) . "'>" . intval($pageNumber) . "</a>";
								}

								if ($accountsPage < $totalPages) {
									$nextUrl = add_query_arg( array( 'accounts_page' => $accountsPage + 1 ), $paginationBase );
									$htmlCode .= "<a class='item' href='" . esc_url($nextUrl) . "'>Next &raquo;</a>";
								}

								$htmlCode .= "</div>";
							}
					}
					else {
						//get contact meta and remove 'Register' from forms, to allow registering a new account
						$meta = false;
						if ($contact->meta) $meta = unserialize( $contact->meta, array( 'allowed_classes' => false ) );
						if (is_array($meta)) if (array_key_exists('forms', $meta)) if (array_key_exists('Register', $meta['forms'])) {
							//unset form and save updated contact, escaping serialized meta array if necessary
							unset($meta['forms']['Register']);
							$metaS = maybe_serialize($meta);

							$wpdb->query(
								$wpdb->prepare(
									"UPDATE `$table_contacts` SET meta=%s WHERE id=%d",
									$metaS,
									$contactId
								)
							);

							self::log( 'videowhisper_support_accounts no accounts for ' . $contactId . ' - cleared Register meta: ' . $metaS, 5, $options);
						}

					return 'No accounts found for your contact, yet.';
				}



			}
		} else return 'Accounts db not configured.';


	return $htmlCode;
	
}

static function videowhisper_support_downloads( $atts )
{
	self::enqueueUI(
		array(
			'css' => self::getFomanticComponents( 'accounts_css' ),
			'js'  => array(),
		)
	);

	if ( ! is_user_logged_in() ) {
		return '<i class="lock icon"></i>' . __( 'Login to Access!', 'live-support-tickets' ) . '<BR><a class="ui button primary qbutton" href="' . wp_login_url() . '">' . __( 'Login', 'live-support-tickets' ) . '</a>';
	}

	$options = self::getOptions();
	$downloads = self::downloadsCatalog( $options );

	if ( empty( $downloads ) ) {
		return '<div class="ui message info">' . esc_html__( 'No downloads are available at this time.', 'live-support-tickets' ) . '</div>';
	}

	$contact = self::downloadContactByUser( get_current_user_id() );
	if ( ! $contact ) {
		return '<div class="ui message warning">' . esc_html__( 'No support contact was found for your account.', 'live-support-tickets' ) . '</div>';
	}

	$plan_info = self::downloadPlanInfo( $contact, $options );
	$planProperties = $plan_info['properties'];
	$planName = $plan_info['plan_name'];

	$allowedDownloads = array();
	foreach ( $downloads as $key => $download ) {
		if ( ! is_array( $download ) ) continue;
		if ( self::downloadIsDisabled( $download ) ) continue;

		$download_id = sanitize_text_field( (string) ( $download['id'] ?? $key ) );
		if ( ! $download_id ) continue;

		$file_path = self::downloadResolvePath( $download );
		if ( ! $file_path || ! is_readable( $file_path ) ) continue;

		if ( self::downloadIsAllowed( $download, $planProperties ) ) {
			$token = self::downloadTokenGenerate( $download_id, intval( $contact->id ), 900 );
			$download['id'] = $download_id;
			$download['file_size'] = self::downloadFileSize( $download );
			$download['file_size_human'] = self::downloadFileSizeLabel( $download );
			$download['secure_url'] = self::downloadEndpointUrl( $download_id, $token );
			$allowedDownloads[] = $download;
		}
	}

	if ( ! empty( $allowedDownloads ) ) {
		uasort( $allowedDownloads, function( $a, $b ) {
			$at = intval( $a['updated_time'] ?? $a['upload_time'] ?? 0 );
			$bt = intval( $b['updated_time'] ?? $b['upload_time'] ?? 0 );
			return $bt <=> $at;
		} );

		// Increment web counter for each available download (when rendered in shortcode)
		foreach ( $allowedDownloads as $dl_item ) {
			if ( ! empty( $dl_item['id'] ) ) {
				self::downloadIncrementCounter( $dl_item['id'], 'web', $options );
			}
		}
	}

	$typeLabels = array(
		'wp_plugin' => __( 'WP Plugin', 'live-support-tickets' ),
		'wp_theme'  => __( 'WP Theme', 'live-support-tickets' ),
		'generic'   => __( 'Generic', 'live-support-tickets' ),
	);

	$termsPageId = intval( $options['p_videowhisper_support_terms_of_use'] ?? 0 );
	$privacyPageId = intval( $options['p_videowhisper_support_privacy_policy'] ?? 0 );
	$supportTermsPageId = intval( $options['p_videowhisper_support_terms'] ?? 0 );

	if ( ! $privacyPageId ) {
		$privacyPageId = intval( get_option( 'wp_page_for_privacy_policy' ) );
	}

	$termsUrl = $termsPageId ? get_permalink( $termsPageId ) : '';
	$privacyUrl = $privacyPageId ? get_permalink( $privacyPageId ) : '';
	$supportTermsUrl = $supportTermsPageId ? get_permalink( $supportTermsPageId ) : '';

	$htmlCode = '<div class="ui segment">';
	$htmlCode .= '<h3 class="ui header"><i class="download icon"></i> ' . esc_html__( 'Downloads', 'live-support-tickets' ) . '</h3>';
	if ( $planName ) {
		$htmlCode .= '<p><small>' . esc_html__( 'Organization Plan:', 'live-support-tickets' ) . ' ' . esc_html( $planName ) . '</small></p>';
	} else {
		$htmlCode .= '<p><small>' . esc_html__( 'Public downloads are available. Plan-based items can be included by an owned account plan or your organization plan.', 'live-support-tickets' ) . '</small></p>';
	}

	if ( empty( $allowedDownloads ) ) {
		$htmlCode .= '<div class="ui message warning">' . esc_html__( 'No downloads are currently available for your account or organization plans.', 'live-support-tickets' ) . '</div>';
	} else {
		$htmlCode .= '<table class="ui celled striped table">';
		$htmlCode .= '<thead><tr><th>' . esc_html__( 'Name', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Version', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Type', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Description', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'File Size', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'File Date', 'live-support-tickets' ) . '</th><th>' . esc_html__( 'Download', 'live-support-tickets' ) . '</th></tr></thead>';
		$htmlCode .= '<tbody>';
		foreach ( $allowedDownloads as $item ) {
			$uploadTime = intval( $item['upload_time'] ?? 0 );
			$fileSizeLabel = sanitize_text_field( $item['file_size_human'] ?? self::downloadFileSizeLabel( $item ) );
			$typeKey = sanitize_text_field( $item['type'] ?? 'generic' );
			$typeLabel = $typeLabels[ $typeKey ] ?? $typeLabels['generic'];
			$repositoryUrl = self::downloadRepositoryUrl( $item );
			$homePageUrl = self::downloadHomePageUrl( $item );

			$htmlCode .= '<tr>';
			$htmlCode .= '<td><strong>' . esc_html( $item['name'] ?? '' ) . '</strong></td>';
			$htmlCode .= '<td>' . esc_html( $item['version'] ?? '' ) . '</td>';
			$htmlCode .= '<td>' . esc_html( $typeLabel ) . '</td>';
			$htmlCode .= '<td><small>' . nl2br( esc_html( $item['description'] ?? '' ) ) . '</small></td>';
			$htmlCode .= '<td><small>' . esc_html( $fileSizeLabel ) . '</small></td>';
			$htmlCode .= '<td><small>' . ( $uploadTime ? esc_html( date_i18n( 'Y-m-d H:i:s T', $uploadTime ) ) : '-' ) . '</small></td>';
			$htmlCode .= '<td>';
			$htmlCode .= '<a class="ui button tiny primary" href="' . esc_url( $item['secure_url'] ?? '' ) . '" rel="noopener noreferrer"><i class="download icon"></i> ' . esc_html__( 'Download', 'live-support-tickets' ) . '</a>';
			if ( $repositoryUrl ) {
				$htmlCode .= ' <a class="ui button tiny" href="' . esc_url( $repositoryUrl ) . '" target="_blank" rel="noopener noreferrer"><i class="wordpress icon"></i> ' . esc_html__( 'WP Repository', 'live-support-tickets' ) . '</a>';
			}
			if ( $homePageUrl ) {
				$htmlCode .= ' <a class="ui button tiny" href="' . esc_url( $homePageUrl ) . '" target="_blank" rel="noopener noreferrer"><i class="external alternate icon"></i> ' . esc_html__( 'Home Page', 'live-support-tickets' ) . '</a>';
			}
			$htmlCode .= '</td>';
			$htmlCode .= '</tr>';
		}
		$htmlCode .= '</tbody></table>';
	}

	$disclaimerLinks = array();
	if ( $termsUrl ) $disclaimerLinks[] = '<a href="' . esc_url( $termsUrl ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of Use', 'live-support-tickets' ) . '</a>';
	if ( $privacyUrl ) $disclaimerLinks[] = '<a href="' . esc_url( $privacyUrl ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'live-support-tickets' ) . '</a>';
	if ( $supportTermsUrl ) $disclaimerLinks[] = '<a href="' . esc_url( $supportTermsUrl ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support Terms', 'live-support-tickets' ) . '</a>';

	$htmlCode .= '<div class="ui warning message">';
	$htmlCode .= '<div class="header">' . esc_html__( 'Disclaimer', 'live-support-tickets' ) . '</div>';
	$htmlCode .= '<p>' . esc_html__( 'The site owner assumes full responsibility for using these downloads. Review code carefully and test on a non-production site before deployment.', 'live-support-tickets' ) . '</p>';
	if ( ! empty( $disclaimerLinks ) ) {
		$htmlCode .= '<p>' . implode( ' | ', $disclaimerLinks ) . '</p>';
	}
	$htmlCode .= '</div>';
	$htmlCode .= do_shortcode( '[videowhisper_support_organization silent="1"]' );

	$htmlCode .= '</div>';

	return $htmlCode;
}

static function videowhisper_support_micropayments( $atts ) 
{
	
	//allow selected roles to set custom conversation/message cost as user meta
	if ( ! is_user_logged_in() ) {
		self::enqueueUI(
			array(
				'css' => self::getFomanticComponents( 'micropayments_css' ),
				'js'  => array(),
			)
		);
			
		return '<i class="lock icon"></i>' . __( 'Login to Access!', 'live-support-tickets' ) . '<BR><a class="ui button primary qbutton" href="' . wp_login_url() . '">' . __( 'Login', 'live-support-tickets' ) . '</a>';
	}

	$options = self::getOptions();

	$allowedRoles = explode(',', $options['micropaymentsRoles']);
	//check current user role and reject if no it list
	if (!self::rolesUser($options['micropaymentsRoles'], wp_get_current_user() ) ) return 'Setting cost not allowed for your role.';

	$current_user = wp_get_current_user();

	//check nonce if form was submitted and save cost as user meta
	if ( isset( $_POST['vwSupport_setCost_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vwSupport_setCost_nonce'] ?? '' ) ), 'vwSupport_setCost' ) ) {
		$conversationCost = floatval( $_POST['vwSupport_conversation_cost'] ?? 0 );
		$messageCost = floatval( $_POST['vwSupport_message_cost'] ?? 0 );

		if (!$conversationCost) delete_user_meta( $current_user->ID, 'vwSupport_conversation_cost');
		else 
		{
			$conversationCost = max($conversationCost, floatval($options['micropaymentsConversationMin']));
			$conversationCost = min($conversationCost, floatval($options['micropaymentsConversationMax']));
			update_user_meta( $current_user->ID, 'vwSupport_conversation_cost', $conversationCost);
		}

		if (!$messageCost) delete_user_meta( $current_user->ID, 'vwSupport_message_cost');
		else 
		{
			$messageCost = max($messageCost, floatval($options['micropaymentsMessageMin']));
			$messageCost = min($messageCost, floatval($options['micropaymentsMessageMax']));
			update_user_meta( $current_user->ID, 'vwSupport_message_cost', $messageCost);
		}
	}

	$conversationCost = get_user_meta( $current_user->ID, 'vwSupport_conversation_cost', true);
	$conversationCost = floatval($conversationCost);
	if (!$conversationCost) $conversationCost = floatval($options['micropaymentsConversation']);
	$messageCost = get_user_meta( $current_user->ID, 'vwSupport_message_cost', true);
	$messageCost = floatval($messageCost);
	if (!$messageCost) $messageCost = floatval($options['micropaymentsMessage']);
	
	//post form to current page with wordpress nonce for security
	$htmlCode = '<form method="post" action="' . get_permalink() . '">';
	$htmlCode .= wp_nonce_field( 'vwSupport_setCost', 'vwSupport_setCost_nonce' );
	$htmlCode .= '<div class="ui form">';
	//conversation
	$htmlCode .= '<div class="field">';
	$htmlCode .= '<label>' . __('Conversation Price', 'live-support-tickets') . '</label>';
	$htmlCode .= '<input type="number" step="0.01" min="0" max="' . floatval($options['micropaymentsConversationMax']) .  '" name="vwSupport_conversation_cost" value="' . $conversationCost . '">';
	$htmlCode .= '</div>';
	//message
	$htmlCode .= '<div class="field">';
	$htmlCode .= '<label>' . __('Message Price', 'live-support-tickets') . '</label>';
	$htmlCode .= '<input type="number" step="0.01" min="0" max="' . floatval($options['micropaymentsMessageMax']) .  '" name="vwSupport_message_cost" value="' . $messageCost . '">';
	$htmlCode .= '</div>';
	//submit  button
	$htmlCode .= '<button class="ui button primary" type="submit">' . __('Set Prices', 'live-support-tickets') . '</button>';
	$htmlCode .= '</div>';
	$htmlCode .= '</form>'; 

	$htmlCode .= '<div class="ui basic segment ' . esc_attr( $options['interfaceClass'] ) . '">' . __('Set 0 to use defaults.', 'live-support-tickets') . '</div>';
	return $htmlCode;
	
	}
	
	static function videowhisper_support_conversations($atts)
	{
		//show conversations list in frontent for logged in users
		
		if ( ! is_user_logged_in() ) {
			self::enqueueUIStyles( self::getFomanticComponents( 'login_css' ), 'login_css' ); // CSS only needed for the login button styling
				
			return '<i class="lock icon"></i>' . __( 'Login to Access!', 'live-support-tickets' ) . '<BR><a class="ui button primary qbutton" href="' . wp_login_url() . '">' . __( 'Login', 'live-support-tickets' ) . '</a>';
		}

		return do_shortcode('[videowhisper_support params="list:1"]');
		
	}
	
	static function videowhisper_support_buttons( $atts ) {
	//displays support buttons with link to support page and user conversations
		$options = self::getOptions();

			
		$atts = shortcode_atts(
			array(
				'params'      => '',
			),
			$atts,
			'videowhisper_support_buttons'
		);
		
		if ( !isset($options['p_videowhisper_support']) || !$options['p_videowhisper_support']) return '<!-- VideoWhisper Support: Support page not setup from backend, yet. -->';
		
		$htmlCode = '<div class="videowhisperButtons">';
		$htmlCode .= '<a class="ui button icon small" data-position="left center" data-tooltip="' . __('Contact Support', 'live-support-tickets') . '" href="' . get_permalink( $options['p_videowhisper_support'] ) . '"><i class="icon comments"></i></a>';
		
		if ( is_user_logged_in() ) if ($options['p_videowhisper_support_conversations'] ) 
		{
		
		$current_user = wp_get_current_user();
		if ( self::timeTo( 'frontendCount' . $current_user->ID, 120, $options ) ) self::updateCounters($options, $current_user->ID);
			
		$tickets_new = intval( get_user_meta( $current_user->ID, 'vwSupport_new', true) );
		
		if ($tickets_new) $htmlCode .= '<a class="ui right labeled button small" data-position="left center" data-tooltip="' . __('My Conversations', 'live-support-tickets') .': ' . $tickets_new . ' ' .  __('New', 'live-support-tickets') . '" href="' . get_permalink( $options['p_videowhisper_support_conversations'] ) . '"><div class="ui button icon small"><i class="icon envelope"></i></div><div class="ui basic left pointing label small">' . $tickets_new . '</div></a>';
		}
	
		$htmlCode .='</div><STYLE>
		.videowhisperButtons {
			position: fixed;
			bottom: 32px;
			right: 32px; 
		}
		</STYLE>
		';
		
		return $htmlCode;
	}

	/** Parse documented shortcode parameters as data, never executable JavaScript. */
	static function supportAppParameters( $raw ) {
		if ( ! is_string( $raw ) ) return array();
		$raw = trim( $raw );
		if ( '' === $raw ) return array();
		$decoded = json_decode( $raw, true );
		if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ) {
			$result = $decoded;
		} else {
			$result = array(); $offset = 0;
			$pattern = '\\G\\s*([A-Za-z_][A-Za-z0-9_]*)\\s*:\\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*"|true|false|null|-?\\d+(?:\\.\\d+)?(?:[eE][+-]?\\d+)?)\\s*(,|$)';
			while ( $offset < strlen( $raw ) ) {
				if ( ! preg_match( '~' . $pattern . '~', $raw, $match, 0, $offset ) ) return array();
				$value = $match[2];
				$result[ $match[1] ] = "'" === $value[0] ? stripcslashes( substr( $value, 1, -1 ) ) : json_decode( $value, true );
				$offset += strlen( $match[0] );
			}
		}
		// The shortcode cannot replace the trusted backend or JavaScript object internals.
		unset( $result['server'], $result['__proto__'], $result['constructor'], $result['prototype'] );
		return $result;
	}

	static function videowhisper_support( $atts ) {

	$options = self::getOptions();

	self::enqueueUIStyles( self::getFomanticComponents( 'app_css' ), 'app_css' ); // React app uses semantic-ui-react; only CSS needed, not semantic.min.js

	$atts = shortcode_atts(
		array(
			'inline' => false,
			'params'      => '',
			'css' => $options['customCSS'] ?? '',
		),
		$atts,
		'videowhisper_support'
	);
	$cssCode = str_ireplace( '</style', '<\\/style', (string) $atts['css'] );

	$inline = boolval( $atts['inline'] );

	$review = $inline ? null : apply_filters( 'vws_crm_support_view_v1', null );
	if ( is_string( $review ) ) {
		return $review;
	}


	// Note: fomantic-ui CSS already enqueued non-blocking by enqueueUIStyles() above

	$k = 0;
	$static_css_dir = dirname( dirname( __FILE__ ) ) . '/static/css/';
	$static_js_dir  = dirname( dirname( __FILE__ ) ) . '/static/js/';
	$static_css_url = dirname( plugin_dir_url( __FILE__ ) ) . '/static/css/';
	$static_js_url  = dirname( plugin_dir_url( __FILE__ ) ) . '/static/js/';

	$main_css_files      = array();
	$standalone_cssfiles = array();
	$CSSfiles            = scandir( $static_css_dir );
	foreach ( $CSSfiles as $filename ) {
		if ( ! strpos( $filename, '.css' ) || strpos( $filename, '.css.map' ) ) {
			continue;
		}

		$filePath = $static_css_dir . $filename;
		if ( ! file_exists( $filePath ) || filesize( $filePath ) <= 0 ) {
			continue;
		}

		if ( preg_match( '/^main\..+\.css$/', $filename ) ) {
			$main_css_files[] = $filename;
			continue;
		}

		if ( preg_match( '/\.chunk\.css$/', $filename ) ) {
			continue;
		}

		$standalone_cssfiles[] = $filename;
	}

	if ( count( $main_css_files ) > 1 ) {
		usort(
			$main_css_files,
			function ( $left, $right ) use ( $static_css_dir ) {
				return filemtime( $static_css_dir . $right ) <=> filemtime( $static_css_dir . $left );
			}
		);
	}

	foreach ( $standalone_cssfiles as $filename ) {
		$filePath = $static_css_dir . $filename;
		wp_enqueue_style( 'vw-support-app' . ++$k, $static_css_url . $filename, array(), (string) filemtime( $filePath ) );
	}
	if ( ! empty( $main_css_files ) ) {
		$filename = $main_css_files[0];
		$filePath = $static_css_dir . $filename;
		wp_enqueue_style( 'vw-support-app' . ++$k, $static_css_url . $filename, array(), (string) filemtime( $filePath ) );
	}

	$main_js_files       = array();
	$runtime_js_files    = array();
	$standalone_jsfiles  = array();
	$countMain           = 0;
	$countRuntime        = 0;
	$JSfiles             = scandir( $static_js_dir );
	foreach ( $JSfiles as $filename ) {
		if ( ! strpos( $filename, '.js' ) || strpos( $filename, '.js.map' ) || strpos( $filename, '.txt' ) ) {
			continue;
		}

		$filePath = $static_js_dir . $filename;
		if ( ! file_exists( $filePath ) || filesize( $filePath ) === 0 ) {
			continue;
		}

		if ( preg_match( '/^main\..+\.js$/', $filename ) ) {
			$main_js_files[] = $filename;
			$countMain++;
			continue;
		}

		if ( preg_match( '/^runtime(?:-main)?\..+\.js$/', $filename ) ) {
			$runtime_js_files[] = $filename;
			$countRuntime++;
			continue;
		}

		if ( preg_match( '/\.chunk\.js$/', $filename ) ) {
			continue;
		}

		$standalone_jsfiles[] = $filename;
	}

	if ( count( $main_js_files ) > 1 ) {
		usort(
			$main_js_files,
			function ( $left, $right ) use ( $static_js_dir ) {
				return filemtime( $static_js_dir . $right ) <=> filemtime( $static_js_dir . $left );
			}
		);
	}
	if ( count( $runtime_js_files ) > 1 ) {
		usort(
			$runtime_js_files,
			function ( $left, $right ) use ( $static_js_dir ) {
				return filemtime( $static_js_dir . $right ) <=> filemtime( $static_js_dir . $left );
			}
		);
	}

	foreach ( $standalone_jsfiles as $filename ) {
		$filePath = $static_js_dir . $filename;
		wp_enqueue_script( 'vw-support-app' . ++$k, $static_js_url . $filename, array(), (string) filemtime( $filePath ), true );
	}
	if ( ! empty( $runtime_js_files ) ) {
		$filename = $runtime_js_files[0];
		$filePath = $static_js_dir . $filename;
		wp_enqueue_script( 'vw-support-app' . ++$k, $static_js_url . $filename, array(), (string) filemtime( $filePath ), true );
	}
	if ( ! empty( $main_js_files ) ) {
		$filename = $main_js_files[0];
		$filePath = $static_js_dir . $filename;
		wp_enqueue_script( 'vw-support-app' . ++$k, $static_js_url . $filename, array( 'react', 'react-dom', 'react-jsx-runtime' ), (string) filemtime( $filePath ), true );
	}
	
	$htmlCode = '';
	
	if ( $countMain > 1 || $countRuntime > 1 ) {
		$htmlCode .= '<div class="ui segment red">Warning: Possible duplicate JS files in application folder! Only latest versions should be deployed.</div>';
	}

	$serverURL = get_site_url() . '/';

	$params = self::supportAppParameters( $atts['params'] );

	// Enable React devMode for admins if setting is active
	if (($options['devModeAdmins'] ?? false) && current_user_can('administrator')) {
		$params['devMode'] = true;
	}

	// FansPaysite theme integration: signal to the React app that the theme is active.
	// The app will observe html[data-theme] for runtime dark/light switching.
	$fanspaysiteActive = ! empty( $options['fanspaysiteIntegration'] ) && function_exists( 'fanspaysite_get_current_theme_mode' );
	if ( $fanspaysiteActive ) {
		$params['fanspaysite'] = 1;
	}

	$htmlCode .= '<!--VideoWhisper.com - Live Support Tickets --><a id="vws"></a>';

	if ($inline) 
	{
		$params['inline'] = 1;
		
		// This button will toggle the visibility of the React app
		$htmlCode = '<div id="toggleSupportApp" data-tooltip="' . __('Toggle Support Dialog', 'live-support-tickets') . '" class="ui button icon small" style="position: fixed; bottom: 32px; right: 32px; z-index: 999;">';
		$htmlCode .= '<i class="icon comments"></i> ' .  __('Support', 'live-support-tickets') . '</div>';

		$htmlCode .= '<script>
jQuery(document).ready(function($) {
	$(\'#toggleSupportApp\').click(function() {
		$(\'#videowhisperSupportContainer\').toggle();
	});
});
</script>
<style>
@media (max-width: 768px) {
	#videowhisperSupportContainer {
		max-width: 100%;
		width: 100%;
	}
}
</style>';

		// Container for the ReactJS app inline floating
		$htmlCode .= '<div id="videowhisperSupportContainer" style="display: none; position: fixed; bottom: 70px; right: 32px; width: 100%; max-width: 500px; max-height: 480px; z-index: 998; overflow-y: auto; overflow-x: hidden;">';
	}
	else 
	{
		// Container for the ReactJS app block
		$htmlCode .= '<div id="videowhisperSupportContainer" style="display: block; position: relative; z-index: 102 !important">';
	}
 
	$htmlCode .= '<div id="videowhisperSupport"></div>';

	$htmlCode .= '<div style="display: block; height: 20px" class="ui hidden divider"></div>';

	$isList = false;
	$isList = ! empty( $params['list'] );

	if (current_user_can('administrator') && !$isList) $htmlCode .= '<div class="ui message warning tiny ' . esc_attr( $options['interfaceClass'] ) . '">Clarification for site admins: This application handles conversations on your own website. Support inquiries are available in <a href="' . admin_url( 'admin.php?page=vw-support-conversations' ) . '">Support Backend</a>. If you want to contact VideoWhisper, please use contact forms on <a href="https://consult.videowhisper.com/">VideoWhisper Website</a>.</div>';

	if ($options['demoMode'] ?? true) if (!$isList) $htmlCode .= '<div class="ui message warning tiny ' . esc_attr( $options['interfaceClass'] ) . '">Demo Mode Configured: Conversations and messages are not monitored on this setup. The Contact Forms / Live Support / CRM plugin is currently configured for demo mode, in backend of this setup.  If you need to contact plugin developers, <a href="https://consult.videowhisper.com/">Consult VideoWhisper</a>.</div>';

	if (!is_user_logged_in()) $htmlCode .= '<div class="ui message tiny ' . esc_attr( $options['interfaceClass'] ) . '">' . __( 'If you already have an account, login first.', 'live-support-tickets' ) . '<BR><a class="ui button secondary small qbutton" href="' . wp_login_url() . '"><i class="unlock icon"></i>' . __( 'Login', 'live-support-tickets' ) . '</a></div>';
			
	$htmlCode .= '</div>';

	$htmlCode .= '<script>window.VideoWhisperSupport = ' . wp_json_encode( array_merge( $params, array( 'server' => $serverURL ) ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';</script>';

	// FansPaysite: observe html[data-theme] and dispatch vws-theme-change so the React app
	// can re-derive dark/light state at runtime when the user switches the theme toggle.
	if ( $fanspaysiteActive ) {
		$htmlCode .= '<script>
(function() {
	var vwp = window.VideoWhisperSupport;
	if (!vwp || !vwp.fanspaysite) return;
	var observer = new MutationObserver(function(mutations) {
		mutations.forEach(function(m) {
			if (m.attributeName === \'data-theme\') {
				var isDark = document.documentElement.getAttribute(\'data-theme\') === \'dark\';
				document.dispatchEvent(new CustomEvent(\'vws-theme-change\', { detail: { dark: isDark } }));
			}
		});
	});
	observer.observe(document.documentElement, { attributes: true, attributeFilter: [\'data-theme\'] });
})();
</script>';
	}

	// Build container CSS — FansPaysite integration uses CSS variable tokens for colors.
	$containerBgCss = $fanspaysiteActive
		? 'background-color: var(--fanspaysite-background-color, var(--background-color, #eee)); color: var(--fanspaysite-text-color, var(--text-color, #333));'
		: 'background-color: #eee;';

	$htmlCode .= '<style>
#videowhisperSupportContainer
{
	border-radius: 4px;
	padding: 2px;
	' . $containerBgCss . '
	/* Reserve space so elements below don\'t shift while React loads */
	min-height: 300px;
	contain: layout;
}

#videowhisperSupport
{
	min-height: 280px;
}

' . $cssCode . '
</style>';

	return $htmlCode;
	}

	/**
	 * Shortcode: [videowhisper_support_dash channel="" pin=""]
	 * Displays DASH player for external visitors without requiring login
	 * Channel and pin can be passed as shortcode attributes or GET parameters
	 */
	static function videowhisper_support_dash( $atts ) {
		$options = self::getOptions();
		
		// Get attributes from shortcode or GET parameters
		$atts = shortcode_atts( array(
			'channel' => sanitize_text_field( wp_unslash( $_GET['channel'] ?? '' ) ),
			'pin' => sanitize_text_field( wp_unslash( $_GET['pin'] ?? '' ) ),
		), $atts );
		
		$channel = sanitize_text_field($atts['channel']);
		$pin = sanitize_text_field($atts['pin']);
		
		if (empty($channel)) {
			return '<div class="ui message error">Channel name is required.</div>';
		}
		
		// Build DASH URL
		$dashUrl = '';
		if (!empty($options['accountsDASH'])) {
			$dashUrl = trim($options['accountsDASH']) . '/' . $channel . '/index.mpd';
			if (!empty($pin)) {
				$dashUrl .= '?pin=' . urlencode($pin);
			}
		} else {
			return '<div class="ui message error">DASH streaming is not configured.</div>';
		}
		
		self::enqueueUI(
			array(
				'css' => self::getFomanticComponents( 'dash_css' ),
				'js'  => array(),
			)
		);
		
		$htmlCode = '<div class="ui segment">';
		$htmlCode .= '<h3 class="ui header">';
		$htmlCode .= '<i class="play circle icon"></i>';
		$htmlCode .= '<div class="content">Live Stream';
		$htmlCode .= '<div class="sub header">' . esc_html($channel) . '</div>';
		$htmlCode .= '</div>';
		$htmlCode .= '</h3>';
		
	// DASH player
	$htmlCode .= '<div id="dash-notice" style="color: orange; margin-bottom: 8px;">DASH Stream is not available yet. Waiting for stream...</div>';
	$htmlCode .= '<video id="dash-video" muted autoplay controls style="width: 100%; max-width: 1280px; height: auto; margin-bottom: 15px;"></video>';
	
	// Build properly encoded page URL
	$pageUrl = add_query_arg(array(
		'channel' => $channel,
		'pin' => $pin
	), get_permalink());
	
	// Page URL display with copy button
	$htmlCode .= '<h4 style="margin-bottom: 8px;">Share Page URL:</h4>';
	$htmlCode .= '<div class="ui action input fluid" style="margin-bottom: 10px;">';
	$htmlCode .= '<input type="text" id="page-url-input" value="' . esc_attr($pageUrl) . '" readonly>';
	$htmlCode .= '<button class="ui icon button" onclick="copyToClipboard(\'page-url-input\')">';
	$htmlCode .= '<i class="copy icon"></i></button>';
	$htmlCode .= '</div>';
	
	// DASH URL display with copy button
	$htmlCode .= '<h4 style="margin-bottom: 8px;">DASH Stream URL:</h4>';
	$htmlCode .= '<div class="ui action input fluid" style="margin-bottom: 10px;">';
	$htmlCode .= '<input type="text" id="dash-url-input" value="' . esc_attr($dashUrl) . '" readonly>';
	$htmlCode .= '<button class="ui icon button" onclick="copyToClipboard(\'dash-url-input\')">';
	$htmlCode .= '<i class="copy icon"></i></button>';
	$htmlCode .= '</div>';
	
	$htmlCode .= '</div>'; // Close segment
	
	// Add dash.js and initialization script
	wp_enqueue_script( 'dashjs', 'https://cdn.dashjs.org/latest/dash.all.min.js', array(), null, true );
	$htmlCode .= '<script>
var dashPlayer = null;
var dashRetryInterval = null;

function initDashPlayer() {
	var video = document.getElementById("dash-video");
	var url = ' . json_encode($dashUrl) . ';
	var notice = document.getElementById("dash-notice");
	
	if (!dashPlayer) {
		dashPlayer = dashjs.MediaPlayer().create();
	}
	
	dashPlayer.initialize(video, url, true);
	
	// Error handling with retry
	dashPlayer.on(dashjs.MediaPlayer.events.ERROR, function(e) {
		console.error("DASH error:", e);
		notice.textContent = "Stream not available. Retrying...";
		
		if (!dashRetryInterval) {
			dashRetryInterval = setInterval(function() {
				console.log("Retrying DASH stream...");
				dashPlayer.attachSource(url);
			}, 5000);
		}
	});
	
	// Stream started successfully
	dashPlayer.on(dashjs.MediaPlayer.events.STREAM_INITIALIZED, function() {
		console.log("DASH stream initialized");
		notice.style.display = "none";
		if (dashRetryInterval) {
			clearInterval(dashRetryInterval);
			dashRetryInterval = null;
		}
	});
	
	// Playback started
	dashPlayer.on(dashjs.MediaPlayer.events.PLAYBACK_STARTED, function() {
		console.log("DASH playback started");
		notice.style.display = "none";
	});
}

function copyToClipboard(elementId) {
	var copyText = document.getElementById(elementId);
	copyText.select();
	copyText.setSelectionRange(0, 99999);
	document.execCommand("copy");
	alert("URL copied to clipboard!");
}

// Initialize player on page load
document.addEventListener("DOMContentLoaded", function() {
	initDashPlayer();
});
</script>';
		
		return $htmlCode;
	}

	/**
	 * Shortcode: [videowhisper_support_restream account="" stream="" pin=""]
	 * Displays VWS Restream Player for restream channels with full API integration
	 * Supports automatic stream activation, status monitoring, HLS/DASH protocols
	 * Parameters can be passed as shortcode attributes or GET parameters
	 */
	static function videowhisper_support_restream( $atts ) {
		$options = self::getOptions();
		
		// Get attributes from shortcode or GET parameters
		$atts = shortcode_atts( array(
			'account' => sanitize_text_field( wp_unslash( $_GET['account'] ?? '' ) ),
			'stream' => sanitize_text_field( wp_unslash( $_GET['stream'] ?? '' ) ),
			'pin' => sanitize_text_field( wp_unslash( $_GET['pin'] ?? '' ) ),
			'admin' => sanitize_text_field( wp_unslash( $_GET['admin'] ?? '' ) ),
			'width' => '100%',
			'height' => '450px',
			'ping_interval' => '180', // Ping interval in seconds (default 3 minutes)
			'protocol' => 'dash', // auto, hls, dash
		), $atts );
		
		$account = sanitize_text_field($atts['account']);
		$stream = sanitize_text_field($atts['stream']);
		$pin = sanitize_text_field($atts['pin']);
		$admin = sanitize_text_field($atts['admin']);
		$width = esc_attr($atts['width']);
		$height = esc_attr($atts['height']);
		$pingInterval = intval($atts['ping_interval']) * 1000; // Convert to milliseconds
		$protocol = esc_attr($atts['protocol']);
		
		if (empty($account) || empty($stream)) {
			return '<div class="ui message error">Account and stream name are required.</div>';
		}
		
		// Validate stream name format
		if ( ! preg_match( '/^[a-zA-Z0-9_.-]+$/', $stream ) || substr_count($stream, '.') > 1 ) {
			return '<div class="ui message error">Invalid stream name format.</div>';
		}
		
		// Get restream API URL from options
		$restreamURL = rtrim($options['accountsAPI'] ?? '', '/') . '/restream';
		if (empty($options['accountsAPI'])) {
			return '<div class="ui message error">Streaming server is not configured.</div>';
		}
		
		// Build stream name with account prefix
		$fullStreamName = $account . '/' . $stream;
		
		self::enqueueUI(
			array(
				'css' => self::getFomanticComponents( 'restream_css' ),
				'js'  => array(),
			)
		);
		
		// Generate unique container ID
		$containerId = 'vws-restream-' . sanitize_key($account . '-' . $stream . '-' . wp_rand());
		
		// Build page URL for sharing
		$pageUrlArgs = array(
			'account' => $account,
			'stream' => $stream
		);
		if (!empty($pin)) {
			$pageUrlArgs['pin'] = $pin;
		}
		if (!empty($admin)) {
			$pageUrlArgs['admin'] = $admin;
		}
		$pageUrl = add_query_arg($pageUrlArgs, get_permalink());
		
		$htmlCode = '<div class="ui segment">';
		$htmlCode .= '<h3 class="ui header">';
		$htmlCode .= '<i class="cloud download icon"></i>';
		$htmlCode .= '<div class="content">Restream';
		$htmlCode .= '<div class="sub header">' . esc_html($account) . ' / ' . esc_html($stream) . '</div>';
		$htmlCode .= '</div>';
		$htmlCode .= '</h3>';
		
		// Player container
		$htmlCode .= '<div id="' . esc_attr($containerId) . '" style="width: ' . $width . '; min-height: ' . $height . ';"></div>';
		
		// Share URLs section (hidden in admin mode)
		if (empty($admin)) {
			$htmlCode .= '<div style="margin-top: 15px;">';
			
			// Page URL display with copy button
			$htmlCode .= '<h4 style="margin-bottom: 8px;">Share Page URL:</h4>';
			$htmlCode .= '<div class="ui action input fluid" style="margin-bottom: 10px;">';
			$htmlCode .= '<input type="text" id="' . esc_attr($containerId) . '-page-url" value="' . esc_attr($pageUrl) . '" readonly>';
			$htmlCode .= '<button class="ui icon button" onclick="copyRestreamUrl(\'' . esc_attr($containerId) . '-page-url\')">';
			$htmlCode .= '<i class="copy icon"></i></button>';
			$htmlCode .= '</div>';
			
			$htmlCode .= '</div>'; // Close share URLs section
		}
		$htmlCode .= '</div>'; // Close segment
		
		// Enqueue VWSRestreamPlayer script
		wp_enqueue_script( 'vws-restream-player', dirname( plugin_dir_url( __FILE__ ) ) . '/static/scripts/vws-restream-player.js', array(), '1.0.0', true );
		
		// Player initialization script
		$htmlCode .= '<script>
(function() {
	var containerId = ' . json_encode($containerId) . ';
	var playerOptions = {
		restreamURL: ' . json_encode($restreamURL) . ',
		stream: ' . json_encode($fullStreamName) . ',
		pin: ' . json_encode($pin) . ',
		protocol: ' . json_encode($protocol) . ',
		admin: ' . json_encode(!empty($admin)) . ',
		autoplay: true,
		muted: true,
		controls: true,
		pingInterval: ' . $pingInterval . ',
		responsive: true
	};
	
	function initPlayer() {
		if (typeof VWSRestreamPlayer !== "undefined") {
			new VWSRestreamPlayer(containerId, playerOptions);
		} else {
			// Wait for script to load
			setTimeout(initPlayer, 100);
		}
	}
	
	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", initPlayer);
	} else {
		initPlayer();
	}
})();

function copyRestreamUrl(elementId) {
	var copyText = document.getElementById(elementId);
	copyText.select();
	copyText.setSelectionRange(0, 99999);
	document.execCommand("copy");
	alert("URL copied to clipboard!");
}
</script>';
		
		return $htmlCode;
	}
	
	/**
	 * AJAX handler to render inline restream player
	 */
	static function ajaxRenderRestreamPlayer() {
		// Verify nonce
		if (!isset($_POST['nonce']) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'vws_render_restream')) {
			wp_send_json_error('Invalid nonce');
		}
		
		// Get parameters
		$account = sanitize_text_field( wp_unslash( $_POST['account'] ?? '' ) );
		$stream = sanitize_text_field( wp_unslash( $_POST['stream'] ?? '' ) );
		$pin = sanitize_text_field( wp_unslash( $_POST['pin'] ?? '' ) );
		$admin = sanitize_text_field( wp_unslash( $_POST['admin'] ?? '' ) );
		
		if (empty($account) || empty($stream) || empty($pin)) {
			wp_send_json_error('Missing parameters');
		}
		
		// Render the shortcode
		$shortcode = '[videowhisper_support_restream account="' . esc_attr($account) . '" stream="' . esc_attr($stream) . '" pin="' . esc_attr($pin) . '" admin="' . esc_attr($admin) . '" width="100%" height="500px"]';
		
		$output = do_shortcode($shortcode);
		
		wp_send_json_success($output);
	}
	
	static function getFomanticComponents( $set = 'shortcode_css' ) {
		$sets = array(
			'app_css' => array(
				'reset', 'site', 'button', 'checkbox', 'dimmer', 'divider', 'dropdown', 'flag',
				'form', 'header', 'icon', 'image', 'input', 'label', 'list', 'loader', 'menu',
				'message', 'modal', 'popup', 'progress', 'segment', 'table', 'transition'
			),
			'login_css' => array(
				'reset', 'site', 'button', 'form', 'icon', 'input', 'message'
			),
			'shortcode_css' => array(
				'reset', 'site', 'button', 'checkbox', 'comment', 'dimmer', 'divider', 'dropdown',
				'flag', 'form', 'grid', 'header', 'icon', 'image', 'input', 'label', 'list',
				'loader', 'menu', 'message', 'modal', 'popup', 'segment', 'statistic', 'table', 'transition'
			),
			'shortcode_js' => array(
				'site', 'transition', 'dropdown', 'dimmer', 'modal', 'checkbox', 'popup', 'tab'
			),
			'schedule_css' => array(
				'reset', 'site', 'button', 'dimmer', 'divider', 'dropdown', 'form', 'grid',
				'header', 'icon', 'input', 'label', 'loader', 'message', 'modal', 'segment',
				'statistic', 'table', 'transition'
			),
			'schedule_js' => array(
				'dropdown', 'dimmer', 'modal'
			),
			'schedule_editor_css' => array(
				'reset', 'site', 'accordion', 'button', 'checkbox', 'dimmer', 'divider', 'dropdown',
				'form', 'header', 'icon', 'input', 'label', 'loader', 'message', 'modal',
				'segment', 'table', 'transition'
			),
			'schedule_editor_js' => array(
				'accordion', 'checkbox', 'dropdown', 'dimmer', 'modal'
			),
			'account_stats_css' => array(
				'reset', 'site', 'button', 'divider', 'dropdown', 'form', 'grid', 'header',
				'icon', 'input', 'label', 'message', 'segment', 'statistic', 'table'
			),
			'account_stats_js' => array(
				'dropdown'
			),
			'accounts_css' => array(
				'reset', 'site', 'button', 'divider', 'form', 'grid', 'header', 'icon',
				'input', 'label', 'message', 'segment', 'table'
			),
			'micropayments_css' => array(
				'reset', 'site', 'button', 'form', 'header', 'icon', 'input', 'label', 'message', 'segment'
			),
			'dash_css' => array(
				'reset', 'site', 'button', 'header', 'icon', 'input', 'label', 'message', 'segment'
			),
			'restream_css' => array(
				'reset', 'site', 'button', 'header', 'icon', 'input', 'label', 'message', 'segment'
			),
		);

		if ( isset( $sets[ $set ] ) ) {
			return $sets[ $set ];
		}

		if ( substr( $set, -3 ) === '_js' ) {
			return $sets['shortcode_js'];
		}

		return $sets['shortcode_css'];
	}

	static function normalizeFomanticComponentList( $components ) {
		if ( empty( $components ) ) {
			return array();
		}

		if ( is_string( $components ) ) {
			$components = preg_split( '/[\s,]+/', $components );
		}

		if ( ! is_array( $components ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $components as $component ) {
			$component = sanitize_key( $component );
			if ( ! empty( $component ) ) {
				$normalized[] = $component;
			}
		}

		return array_values( array_unique( $normalized ) );
	}

	static function sortFomanticComponents( $components ) {
		$preferredOrder = array(
			'reset', 'site', 'icon', 'transition', 'dropdown', 'button', 'input', 'form',
			'checkbox', 'loader', 'dimmer', 'modal', 'popup', 'menu', 'header', 'segment',
			'divider', 'label', 'message', 'table', 'flag', 'image', 'progress', 'list',
			'grid', 'statistic', 'comment', 'tab'
		);

		$orderMap = array_flip( $preferredOrder );
		usort( $components, function( $a, $b ) use ( $orderMap ) {
			$posA = isset( $orderMap[ $a ] ) ? $orderMap[ $a ] : 999;
			$posB = isset( $orderMap[ $b ] ) ? $orderMap[ $b ] : 999;
			if ( $posA === $posB ) {
				return strcmp( $a, $b );
			}
			return ( $posA < $posB ) ? -1 : 1;
		} );

		return $components;
	}

	static function resolveFomanticComponentAssetUrl( $component, $type, $useCDN ) {
		$extension = ( 'js' === $type ) ? 'js' : 'css';

		$localPath = dirname( dirname( __FILE__ ) ) . '/semantic/components/' . $component . '.min.' . $extension;
		$localUrl  = dirname( plugin_dir_url( __FILE__ ) ) . '/semantic/components/' . $component . '.min.' . $extension;
		$fallbackLocalUrl = dirname( plugin_dir_url( __FILE__ ) ) . '/semantic/semantic.min.' . $extension;

		if ( file_exists( $localPath ) ) {
			return $localUrl;
		}

		return $fallbackLocalUrl;
	}

	static function enqueueFomanticCssComponents( $components, $options = array() ) {
		$components = self::sortFomanticComponents( self::normalizeFomanticComponentList( $components ) );
		if ( empty( $components ) ) {
			return;
		}

		$useCDN = ! empty( $options['useCDN'] );

		$fansIntegration = ! empty( $options['fanspaysiteIntegration'] ) && function_exists( 'fanspaysite_enqueue_fomantic_components' );
		if ( $fansIntegration ) {
			$sharedCss = array(
				'site', 'reset', 'menu', 'dropdown', 'button', 'divider',
				'image', 'label', 'comment', 'header', 'segment', 'form',
				'message', 'transition'
			);
			$requestedSharedCss = array_values( array_intersect( $components, $sharedCss ) );
			if ( ! empty( $requestedSharedCss ) ) {
				fanspaysite_enqueue_fomantic_components( $requestedSharedCss, array() );
			}
			$components = array_values( array_diff( $components, $requestedSharedCss ) );
		}

		foreach ( $components as $component ) {
			$handle = 'vws-fomantic-css-' . $component;
			$url    = self::resolveFomanticComponentAssetUrl( $component, 'css', $useCDN );

			if ( ! wp_style_is( $handle, 'registered' ) ) {
				wp_register_style( $handle, $url, array(), '2.9.4' );
			}

			wp_enqueue_style( $handle );
		}
	}

	static function enqueueFomanticJsComponents( $components, $options = array() ) {
		$components = self::normalizeFomanticComponentList( $components );
		if ( empty( $components ) ) {
			return;
		}

		$components[] = 'site';
		$components[] = 'transition';
		$components = self::sortFomanticComponents( array_values( array_unique( $components ) ) );

		$useCDN = ! empty( $options['useCDN'] );

		wp_enqueue_script( 'jquery' );

		$fansIntegration = ! empty( $options['fanspaysiteIntegration'] ) && function_exists( 'fanspaysite_enqueue_fomantic_components' );
		if ( $fansIntegration ) {
			$sharedJs = array(
				'site'       => array( 'jquery' ),
				'transition' => array( 'jquery', 'fomantic-site' ),
				'dropdown'   => array( 'jquery', 'fomantic-transition' ),
			);

			$requestedSharedJs = array();
			foreach ( $sharedJs as $component => $deps ) {
				if ( in_array( $component, $components, true ) ) {
					$requestedSharedJs[ $component ] = $deps;
				}
			}

			if ( ! empty( $requestedSharedJs ) ) {
				fanspaysite_enqueue_fomantic_components( array(), $requestedSharedJs );
			}

			$components = array_values( array_diff( $components, array_keys( $requestedSharedJs ) ) );
		}

		$siteHandle       = ( $fansIntegration && wp_script_is( 'fomantic-site', 'registered' ) ) ? 'fomantic-site' : 'vws-fomantic-js-site';
		$transitionHandle = ( $fansIntegration && wp_script_is( 'fomantic-transition', 'registered' ) ) ? 'fomantic-transition' : 'vws-fomantic-js-transition';

		foreach ( $components as $component ) {
			$handle = 'vws-fomantic-js-' . $component;
			$url    = self::resolveFomanticComponentAssetUrl( $component, 'js', $useCDN );

			$deps = array( 'jquery' );
			if ( 'site' !== $component ) {
				$deps[] = $siteHandle;
			}
			if ( ! in_array( $component, array( 'site', 'transition' ), true ) ) {
				$deps[] = $transitionHandle;
			}

			$deps = array_values( array_unique( $deps ) );

			if ( ! wp_script_is( $handle, 'registered' ) ) {
				wp_register_script( $handle, $url, $deps, '2.9.4', true );
			}

			wp_enqueue_script( $handle );
		}
	}

	// Enqueue only Fomantic CSS components.
	// Use this for React app shortcode and CSS-only shortcode contexts.
	static function enqueueUIStyles( $components = array(), $set = 'shortcode_css' ) {
		$options = self::getOptions();

		$components = self::normalizeFomanticComponentList( $components );
		if ( empty( $components ) ) {
			$components = self::getFomanticComponents( $set );
		}

		self::enqueueFomanticCssComponents( $components, $options );
	}

	// Enqueue Fomantic CSS + optional JS component subsets.
	// Use this for PHP-rendered shortcodes and pass component lists per shortcode.
	static function enqueueUI( $components = array() ) {
		$cssComponents = array();
		$jsComponents  = null;

		$hasExplicitSets = is_array( $components ) && ( array_key_exists( 'css', $components ) || array_key_exists( 'js', $components ) );
		if ( $hasExplicitSets ) {
			$cssComponents = self::normalizeFomanticComponentList( $components['css'] ?? array() );
			$jsComponents  = self::normalizeFomanticComponentList( $components['js'] ?? array() );
		} else {
			$cssComponents = self::normalizeFomanticComponentList( $components );
		}

		if ( empty( $cssComponents ) ) {
			$cssComponents = self::getFomanticComponents( 'shortcode_css' );
		}

		if ( null === $jsComponents ) {
			$jsComponents = self::getFomanticComponents( 'shortcode_js' );
		}

		self::enqueueUIStyles( $cssComponents, 'shortcode_css' );

		if ( ! empty( $jsComponents ) ) {
			self::enqueueFomanticJsComponents( $jsComponents, self::getOptions() );
		}
	}
	
}
