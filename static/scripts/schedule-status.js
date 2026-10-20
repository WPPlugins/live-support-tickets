/**
 * Schedule Status Management
 * Handles real-time status updates for schedules
 */
jQuery(document).ready(function($) {
	// Variables will be passed via wp_localize_script as vwScheduleStatus object
	if (typeof vwScheduleStatus === 'undefined') return;
	var accountToken = vwScheduleStatus.accountToken;
	var serverUrl = vwScheduleStatus.serverUrl;
	var accountName = vwScheduleStatus.accountName;
	var rtmpServer = vwScheduleStatus.rtmpServer;
	var broadcastPin = vwScheduleStatus.broadcastPin;
	var refreshInterval = 10000; // 10 seconds
	var cacheCooldown = 3000; // 3 seconds
	var statusCache = null;
	var lastFetchTime = 0;
	var refreshTimer = null;
	
	// Load cached status from localStorage
	function loadCachedStatus() {
		try {
			var cached = localStorage.getItem('schedule_status_cache');
			if (cached) {
				var data = JSON.parse(cached);
				var age = Date.now() - data.timestamp;
				
				// Use cache if less than cooldown period old
				if (age < cacheCooldown) {
					return data.status;
				}
			}
		} catch (e) {
			console.error('Error loading cached status:', e);
		}
		return null;
	}
	
	// Save status to localStorage cache
	function saveCachedStatus(status) {
		try {
			var data = {
				timestamp: Date.now(),
				status: status
			};
			localStorage.setItem('schedule_status_cache', JSON.stringify(data));
		} catch (e) {
			console.error('Error saving cached status:', e);
		}
	}
	
	// Fetch schedule status from server
	function fetchScheduleStatus() {
		var now = Date.now();
		
		// Check if we're within cooldown period
		if (now - lastFetchTime < cacheCooldown && statusCache) {
			updateStatusDisplay(statusCache);
			return;
		}
		
		$.ajax({
			url: serverUrl + '/api/schedules/status?token=' + encodeURIComponent(accountToken),
			method: 'GET',
			dataType: 'json',
			success: function(response) {
				if (response.success) {
					statusCache = response.schedules;
					lastFetchTime = Date.now();
					saveCachedStatus(statusCache);
					updateStatusDisplay(statusCache);
				}
			},
			error: function(xhr, status, error) {
				console.error('Failed to fetch schedule status:', error);
				// Show error in status cells
				$('.status-cell').html('<span class="ui label red mini">Offline</span>');
			}
		});
	}
	
	// Update status display in table
	function updateStatusDisplay(schedules) {
		$('#schedules-table-body tr').each(function() {
			var $row = $(this);
			var fileName = $row.data('file');
			
			// Skip rows without a file data attribute
			if (!fileName) {
				return;
			}
			
			var channelId = fileName.replace('.json', '');
			var status = schedules[channelId];
			
			if (status) {
				// Update status cell
				var statusHtml = '';
				if (!status.enabled) {
					statusHtml = '<span class="ui label grey mini"><i class="pause icon"></i>Disabled</span>';
				} else if (status.errors.length > 0) {
					statusHtml = '<span class="ui label red mini"><i class="exclamation triangle icon"></i>Error</span>';
					// Add error messages below the label
					statusHtml += '<div class="ui message red mini" style="margin-top: 5px; padding: 5px;">';
					status.errors.forEach(function(error) {
						statusHtml += '<div><i class="exclamation circle icon"></i>' + error + '</div>';
					});
					statusHtml += '</div>';
				} else if (status.warnings.length > 0) {
					statusHtml = '<span class="ui label yellow mini"><i class="warning icon"></i>Warning</span>';
					// Add warning messages below the label
					statusHtml += '<div class="ui message yellow mini" style="margin-top: 5px; padding: 5px;">';
					status.warnings.forEach(function(warning) {
						statusHtml += '<div><i class="info circle icon"></i>' + warning + '</div>';
					});
					statusHtml += '</div>';
				} else if (status.state === 'PLAYING_LIVE' || status.state === 'PLAYING_VOD' || status.state === 'FALLBACK_VOD') {
					statusHtml = '<span class="ui label green mini"><i class="circle icon"></i>Active</span>';
				} else {
					statusHtml = '<span class="ui label blue mini"><i class="clock icon"></i>Idle</span>';
				}
				$row.find('.status-cell').html(statusHtml);
				
				// Update scheduled cell
				if (status.enabled) {
					var scheduledHtml = status.scheduledProgram;
					if (status.isException) {
						scheduledHtml += ' <span class="ui label mini orange">Exception</span>';
					}
					$row.find('.scheduled-cell').html(scheduledHtml);
				} else {
					// Show broadcast button when disabled
					var broadcastBtn = '<button class="ui button mini violet broadcast-settings-btn" data-file="' + fileName + '" title="Show RTMP broadcast settings">';
					broadcastBtn += '<i class="broadcast tower icon down"></i>Broadcast</button>';
					$row.find('.scheduled-cell').html(broadcastBtn);
				}
				
				// Update playing cell
				$row.find('.playing-cell').html(status.playing);
				
				// Update process cell
				var processHtml = '-';
				if (status.process && status.process.running) {
					processHtml = '<div style="font-size: 0.9em;">';
					processHtml += '<div><strong>PID:</strong> ' + status.process.pid + '</div>';
					processHtml += '<div><strong>CPU:</strong> ' + status.process.cpu + '%</div>';
					processHtml += '<div><strong>MEM:</strong> ' + Math.round(status.process.memory / 1024) + ' MB</div>';
					processHtml += '<div><strong>Time:</strong> ' + status.process.duration + '</div>';
					processHtml += '</div>';
				}
				$row.find('.process-cell').html(processHtml);
				
				// Update toggle button
				var $toggleBtn = $row.find('.toggle-schedule-btn');
				$toggleBtn.data('enabled', status.enabled);
				
				if (status.enabled) {
					$toggleBtn.removeClass('green').addClass('orange');
					$toggleBtn.find('i').removeClass('toggle off').addClass('toggle on');
					$toggleBtn.find('.toggle-text').text('Disable');
					// Remove broadcast settings row when enabled
					$row.find('.broadcast-settings-row').remove();
				} else {
					$toggleBtn.removeClass('orange').addClass('green');
					$toggleBtn.find('i').removeClass('toggle on').addClass('toggle off');
					$toggleBtn.find('.toggle-text').text('Enable');
				}
			}
		});
	}
	
	// Show/hide broadcast settings
	$(document).on('click', '.broadcast-settings-btn', function() {
		var $btn = $(this);
		var $row = $btn.closest('tr');
		var fileName = $btn.data('file');
		var channelId = fileName.replace('.json', '');
		var $settingsRow = $('#broadcast-settings-' + channelId);
		
		if ($settingsRow.length) {
			// Toggle visibility
			$settingsRow.toggle();
			var isVisible = $settingsRow.is(':visible');
			$btn.find('i').toggleClass('down', !isVisible).toggleClass('up', isVisible);
		} else {
			// Create broadcast settings row
			var streamKey = accountName + '/' + channelId + '?pin=' + broadcastPin;
			
			var settingsHtml = '<tr id="broadcast-settings-' + channelId + '" class="broadcast-settings-row">';
			settingsHtml += '<td colspan="8" style="background-color: #f9fafb; padding: 15px;">';
			settingsHtml += '<div class="ui message blue">';
			settingsHtml += '<div class="header"><i class="broadcast tower icon"></i>Direct Broadcast Settings</div>';
			settingsHtml += '<p style="margin-top: 10px;">While schedule is disabled, you can broadcast this channel directly with these settings:</p>';
			
			settingsHtml += '<div class="ui form" style="margin-top: 15px;">';
			
			// RTMP Server
			settingsHtml += '<div class="field">';
			settingsHtml += '<label><strong>RTMP Server</strong> <small>(OBS: Settings → Stream → Service: Custom / Server)</small></label>';
			settingsHtml += '<div class="ui action input fluid">';
			settingsHtml += '<input type="text" class="broadcast-rtmp-server" value="' + rtmpServer + '" readonly>';
			settingsHtml += '<button class="ui icon button" onclick="copyBroadcastInput(\'' + channelId + '\', \'server\')">';
			settingsHtml += '<i class="copy icon"></i></button>';
			settingsHtml += '</div>';
			settingsHtml += '</div>';
			
			// Stream Key
			settingsHtml += '<div class="field">';
			settingsHtml += '<label><strong>Stream Key</strong> <small>(OBS: Settings → Stream → Stream Key)</small></label>';
			settingsHtml += '<div class="ui action input fluid">';
			settingsHtml += '<input type="text" class="broadcast-stream-key" value="' + streamKey + '" readonly>';
			settingsHtml += '<button class="ui icon button" onclick="copyBroadcastInput(\'' + channelId + '\', \'key\')">';
			settingsHtml += '<i class="copy icon"></i></button>';
			settingsHtml += '</div>';
			settingsHtml += '</div>';
			
			settingsHtml += '</div>'; // end form
			settingsHtml += '</div>'; // end message
			settingsHtml += '</td>';
			settingsHtml += '</tr>';
			
			$row.after(settingsHtml);
			$btn.find('i').removeClass('down').addClass('up');
		}
	});
	
	// Reload schedule - forces server-side reload and restart
	$(document).on('click', '.reload-schedule-btn', function() {
		var $btn = $(this);
		var fileName = $btn.data('file');
		
		$btn.addClass('loading disabled');
		
		$.ajax({
			url: serverUrl + '/update-schedule?token=' + encodeURIComponent(accountToken),
			method: 'GET',
			dataType: 'json',
			success: function(response) {
				if (response.success) {
					// Clear cache and refresh status immediately
					statusCache = null;
					lastFetchTime = 0;
					localStorage.removeItem('schedule_status_cache');
					fetchScheduleStatus();
					
					// Show success message temporarily
					var originalHTML = $btn.html();
					$btn.html('<i class="check icon"></i>Reloaded');
					setTimeout(function() {
						$btn.html(originalHTML);
					}, 2000);
				} else {
					alert('Failed to reload schedule: ' + (response.error || 'Unknown error'));
				}
			},
			error: function(xhr, status, error) {
				console.error('Failed to reload schedule:', error);
				alert('Failed to reload schedule. Server may be offline.');
			},
			complete: function() {
				$btn.removeClass('loading disabled');
			}
		});
	});
	
	// Toggle schedule enabled/disabled
	$(document).on('click', '.toggle-schedule-btn', function() {
		var $btn = $(this);
		var fileName = $btn.data('file');
		var currentEnabled = $btn.data('enabled');
		var newEnabled = !currentEnabled;
		
		$btn.addClass('loading disabled');
		
		$.ajax({
			url: serverUrl + '/api/schedules/toggle',
			method: 'POST',
			contentType: 'application/json',
			data: JSON.stringify({
				token: accountToken,
				filename: fileName,
				enabled: newEnabled
			}),
			dataType: 'json',
			success: function(response) {
				if (response.success) {
					// Update button state
					$btn.data('enabled', newEnabled);
					
					if (newEnabled) {
						$btn.removeClass('green').addClass('orange');
						$btn.find('i').removeClass('toggle off').addClass('toggle on');
						$btn.find('.toggle-text').text('Disable');
					} else {
						$btn.removeClass('orange').addClass('green');
						$btn.find('i').removeClass('toggle on').addClass('toggle off');
						$btn.find('.toggle-text').text('Enable');
					}
					
					// Refresh status immediately
					fetchScheduleStatus();
				} else {
					alert('Failed to toggle schedule: ' + (response.error || 'Unknown error'));
				}
			},
			error: function(xhr, status, error) {
				console.error('Failed to toggle schedule:', error);
				alert('Failed to toggle schedule. Server may be offline.');
			},
			complete: function() {
				$btn.removeClass('loading disabled');
			}
		});
	});
	
	// Create schedule modal
	$('#createScheduleBtn').click(function() {
		$('#createScheduleModal').modal('show');
	});
	
	// Refresh status button - force immediate refresh
	$('#refreshStatusBtn').click(function() {
		var $btn = $(this);
		$btn.addClass('loading disabled');
		
		// Clear cache and fetch fresh status
		statusCache = null;
		lastFetchTime = 0;
		localStorage.removeItem('schedule_status_cache');
		
		fetchScheduleStatus();
		
		// Remove loading state after a short delay
		setTimeout(function() {
			$btn.removeClass('loading disabled');
		}, 1000);
	});
	
	$('#submitCreateSchedule').click(function() {
		$('#createScheduleForm').submit();
	});
	
	// Delete schedule confirmation
	$('.delete-schedule-btn').click(function() {
		var fileName = $(this).data('file');
		$('#deleteScheduleFileName').text(fileName);
		$('#deleteScheduleFileInput').val(fileName);
		$('#deleteScheduleModal').modal('show');
	});
	
	$('#confirmDeleteSchedule').click(function() {
		$('#deleteScheduleForm').submit();
	});
	
	// Initial status fetch - try cache first
	var cachedStatus = loadCachedStatus();
	if (cachedStatus) {
		statusCache = cachedStatus;
		updateStatusDisplay(cachedStatus);
	}
	
	// Fetch fresh status
	fetchScheduleStatus();
	
	// Start auto-refresh
	refreshTimer = setInterval(fetchScheduleStatus, refreshInterval);
	
	// Stop refresh when leaving page
	$(window).on('beforeunload', function() {
		if (refreshTimer) {
			clearInterval(refreshTimer);
		}
	});
});

// Copy broadcast input to clipboard (global function for inline onclick)
function copyBroadcastInput(channelId, type) {
	var input;
	if (type === 'server') {
		input = jQuery('#broadcast-settings-' + channelId).find('.broadcast-rtmp-server')[0];
	} else {
		input = jQuery('#broadcast-settings-' + channelId).find('.broadcast-stream-key')[0];
	}
	
	if (input) {
		input.select();
		input.setSelectionRange(0, 99999); // For mobile devices
		
		try {
			document.execCommand('copy');
			// Show temporary success feedback
			jQuery(input).next('button').html('<i class="check icon"></i>');
			setTimeout(function() {
				jQuery(input).next('button').html('<i class="copy icon"></i>');
			}, 1500);
		} catch (err) {
			console.error('Failed to copy:', err);
		}
	}
}
