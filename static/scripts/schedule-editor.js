/**
 * VideoWhisper Schedule Editor
 * Visual editor for schedule JSON with program/source management
 * Supports programs with multiple sources (live streams + VOD backup)
 */

const VWScheduleEditor = (function($) {
    'use strict';

    let scheduleData = null;
    let currentFile = '';
    let callbacks = {};
    let userHome = '/home/';
    let rtmpServer = '';
    let accountName = '';
    let broadcastPin = '';

    /**
     * Initialize the editor
     * @param {Object} data - Initial schedule data or null for new schedule
     * @param {Object} opts - Options including callbacks and userHome
     */
    function init(data, opts) {
        scheduleData = data || createDefaultSchedule();
        callbacks = opts.callbacks || {};
        userHome = opts.userHome || '/home/';
        currentFile = opts.filename || '';
        rtmpServer = opts.rtmpServer || '';
        accountName = opts.accountName || '';
        broadcastPin = opts.broadcastPin || '';
        
        render();
        attachEventHandlers();
    } 

    /**
     * Create default schedule structure
     */
    function createDefaultSchedule() {
        return {
            version: 1,
            enabled: true,
            channelId: 'channel1',
            channel: 'Channel 1',
            timezone: 'UTC',
            output: [{type: 'local', comment: 'Publishes to local NGINX RTMP server'}],
            defaultFiller: {
                enabled: false,
                sources: [{type: 'folder', path: 'vod/filler', order: 'random', loop: true}]
            },
            programs: [],
            exceptions: []
        };
    }

    /**
     * Render the editor UI
     */
    function render() {
        const container = $('#schedule-editor-container');
        if (!container.length) return;

        let html = '<div class="ui segments">';
        
        // Basic Info Section
        html += renderBasicInfo();
        
        // Programs Section
        html += renderPrograms();
        
        // Default Filler Section
        html += renderDefaultFiller();
        
        // JSON Preview (read-only)
        html += renderJSONPreview();
        
        // Action Buttons
        html += renderActions();
        
        html += '</div>';
        container.html(html);
        
        // Initialize Semantic UI components with onChange callbacks
        // Find all select elements BEFORE Fomantic wraps them
        $('select.source-type').each(function() {
            const $select = $(this);
            const programIndex = parseInt($select.data('program'));
            const sourceIndex = parseInt($select.data('source'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(programIndex) && !isNaN(sourceIndex)) {
                        const program = scheduleData.programs[programIndex];
                        if (program && program.sources && program.sources[sourceIndex]) {
                            const source = program.sources[sourceIndex];
                            source.type = value;
                            
                            // Clear fields not used by this type
                            if (source.type === 'local') {
                                delete source.path;
                                delete source.order;
                                delete source.loop;
                            } else {
                                delete source.name;
                            }
                            
                            updateJSONPreview();
                            // Delay render to avoid destroying dropdown during animation
                            setTimeout(() => render(), 0);
                        }
                    }
                }
            });
        });
        
        $('select.filler-source-type').each(function() {
            const $select = $(this);
            const sourceIndex = parseInt($select.data('source'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(sourceIndex) && scheduleData.defaultFiller && scheduleData.defaultFiller.sources && scheduleData.defaultFiller.sources[sourceIndex]) {
                        const source = scheduleData.defaultFiller.sources[sourceIndex];
                        source.type = value;
                        
                        if (source.type === 'file') {
                            delete source.order;
                            delete source.loop;
                        }
                        
                        updateJSONPreview();
                        setTimeout(() => render(), 0);
                    }
                }
            });
        });
        
        $('select.program-rule-type').each(function() {
            const $select = $(this);
            const index = parseInt($select.data('index'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(index)) {
                        const program = scheduleData.programs[index];
                        if (program) {
                            if (!program.rule) program.rule = {};
                            program.rule.type = value;
                            updateJSONPreview();
                            setTimeout(() => render(), 0);
                        }
                    }
                }
            });
        });
        
        $('select.program-behavior-live-available').each(function() {
            const $select = $(this);
            const index = parseInt($select.data('index'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(index)) {
                        const program = scheduleData.programs[index];
                        if (program) {
                            if (!program.behavior) program.behavior = {};
                            program.behavior.onLiveAvailable = value;
                            updateJSONPreview();
                        }
                    }
                }
            });
        });
        
        $('select.program-behavior-live-lost').each(function() {
            const $select = $(this);
            const index = parseInt($select.data('index'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(index)) {
                        const program = scheduleData.programs[index];
                        if (program) {
                            if (!program.behavior) program.behavior = {};
                            program.behavior.onLiveLost = value;
                            updateJSONPreview();
                        }
                    }
                }
            });
        });
        
        $('select.program-behavior-hard-stop').each(function() {
            const $select = $(this);
            const index = parseInt($select.data('index'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(index)) {
                        const program = scheduleData.programs[index];
                        if (program) {
                            if (!program.behavior) program.behavior = {};
                            program.behavior.hardStopAfterDuration = value === 'true';
                            updateJSONPreview();
                        }
                    }
                }
            });
        });
        
        $('select.source-order').each(function() {
            const $select = $(this);
            const programIndex = parseInt($select.data('program'));
            const sourceIndex = parseInt($select.data('source'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(programIndex) && !isNaN(sourceIndex)) {
                        const program = scheduleData.programs[programIndex];
                        if (program && program.sources && program.sources[sourceIndex]) {
                            const source = program.sources[sourceIndex];
                            source.order = value;
                            updateJSONPreview();
                        }
                    }
                }
            });
        });
        
        $('select.source-loop').each(function() {
            const $select = $(this);
            const programIndex = parseInt($select.data('program'));
            const sourceIndex = parseInt($select.data('source'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(programIndex) && !isNaN(sourceIndex)) {
                        const program = scheduleData.programs[programIndex];
                        if (program && program.sources && program.sources[sourceIndex]) {
                            const source = program.sources[sourceIndex];
                            source.loop = value === 'true';
                            updateJSONPreview();
                        }
                    }
                }
            });
        });
        
        $('select.filler-source-order').each(function() {
            const $select = $(this);
            const sourceIndex = parseInt($select.data('source'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(sourceIndex) && scheduleData.defaultFiller && scheduleData.defaultFiller.sources && scheduleData.defaultFiller.sources[sourceIndex]) {
                        const source = scheduleData.defaultFiller.sources[sourceIndex];
                        source.order = value;
                        updateJSONPreview();
                    }
                }
            });
        });
        
        $('select.filler-source-loop').each(function() {
            const $select = $(this);
            const sourceIndex = parseInt($select.data('source'));
            
            $select.dropdown({
                onChange: function(value, text, $selectedItem) {
                    if (!isNaN(sourceIndex) && scheduleData.defaultFiller && scheduleData.defaultFiller.sources && scheduleData.defaultFiller.sources[sourceIndex]) {
                        const source = scheduleData.defaultFiller.sources[sourceIndex];
                        source.loop = value === 'true';
                        updateJSONPreview();
                    }
                }
            });
        });
        
        // Initialize any remaining dropdowns without special handlers
        $('select#schedule-timezone').dropdown({
            onChange: function(value, text, $selectedItem) {
                scheduleData.timezone = value;
                updateJSONPreview();
                updateCurrentTime(); // Update time display for new timezone
            }
        });
        
        $('.ui.checkbox').checkbox();
        
        // Initialize RTMP broadcasting accordions
        $('.ui.accordion').accordion();
        
        updateJSONPreview();
        updateCurrentTime();
    }

    /**
     * Render basic information section
     */
    function renderBasicInfo() {
        let html = '<div class="ui segment">';
        html += '<h3 class="ui header"><i class="info circle icon"></i> Basic Information</h3>';
        
        // Display current channel prominently
        html += '<div class="ui message blue">';
        html += '<div class="header"><i class="tv icon"></i> Channel: ' + escapeHtml(scheduleData.channel) + '</div>';
        html += '</div>';
        
        html += '<div class="ui form">';
        
        // Enable/Disable toggle for entire schedule
        html += '<div class="field">';
        html += '<div class="ui toggle checkbox">';
        html += '<input type="checkbox" id="schedule-enabled"' + (scheduleData.enabled !== false ? ' checked' : '') + '>';
        html += '<label><strong>Schedule Enabled</strong></label>';
        html += '</div>';
        html += '</div>';
        
        html += '<div class="two fields">';
        html += '<div class="field">';
        html += '<label>Channel Name</label>';
        html += '<input type="text" id="schedule-channel" placeholder="My Channel" value="' + escapeHtml(scheduleData.channel || '') + '">';
        html += '</div>';
        // Channel ID field hidden - auto-generated from channel name 
        // html += '<div class="field">';
        // html += '<label>Channel ID <span style="color: #999; font-weight: normal;">(auto-generated)</span></label>';
        // html += '<input type="text" id="schedule-channelId" placeholder="channel1" value="' + escapeHtml(scheduleData.channelId || '') + '" readonly style="background: #f9f9f9;">';
        // html += '</div>';
        html += '</div>';
        
        html += '<div class="fields">';
        html += '<div class="ten wide field">';
        html += '<label>Timezone</label>';
        html += '<select id="schedule-timezone" class="ui dropdown">';
        const timezones = ['UTC', 'America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles', 
                          'Europe/London', 'Europe/Paris', 'Europe/Berlin', 'Asia/Tokyo', 'Asia/Shanghai', 'Australia/Sydney'];
        timezones.forEach(tz => {
            html += '<option value="' + tz + '"' + (scheduleData.timezone === tz ? ' selected' : '') + '>' + tz + '</option>';
        });
        html += '</select>';
        html += '</div>';
        html += '<div class="six wide field">';
        html += '<label>Current Time</label>';
        html += '<div id="current-time" style="padding: 8px; background: #f0f0f0; border-radius: 4px; font-family: monospace;">--:--:--</div>';
        html += '</div>';
        html += '</div>';
        
        html += '</div></div>';
        return html;
    }

    /**
     * Render programs section
     */
    function renderPrograms() {
        let html = '<div class="ui segment">';
        html += '<h3 class="ui header"><i class="calendar icon"></i> Programs';
        html += '<button class="ui primary button mini right floated" id="add-program"><i class="plus icon"></i> Add Program</button>';
        html += '</h3>';
        
        if (!scheduleData.programs || scheduleData.programs.length === 0) {
            html += '<div class="ui message">No programs defined. Click "Add Program" to create one.</div>';
        } else {
            scheduleData.programs.forEach((program, index) => {
                html += renderProgram(program, index);
            });
        }
        
        html += '</div>';
        return html;
    }

    /**
     * Render a single program
     */
    function renderProgram(program, index) {
        let html = '<div class="ui segment program-item" data-index="' + index + '">';
        html += '<div class="ui form">';
        
        // Header with delete button
        html += '<h4 class="ui header">';
        html += '<i class="play circle icon"></i> #' + (index + 1) + ': ' + escapeHtml(program.title || program.id || 'Untitled');
        html += '<button class="ui red button mini right floated delete-program" data-index="' + index + '"><i class="trash icon"></i> Delete</button>';
        html += '</h4>';
        
        // Basic program fields
        html += '<div class="field">';
        html += '<label>Title</label>';
        html += '<input type="text" class="program-title" placeholder="Daily Show" value="' + escapeHtml(program.title || '') + '" data-index="' + index + '">';
        html += '</div>';
        
        // Schedule rule
        const ruleType = program.rule?.type || 'weekly';
        html += '<div class="fields">';
        html += '<div class="four wide field">';
        html += '<label>Schedule Type</label>';
        html += '<select class="ui dropdown program-rule-type" data-index="' + index + '">';
        html += '<option value="daily"' + (ruleType === 'daily' ? ' selected' : '') + '>Daily</option>';
        html += '<option value="weekly"' + (ruleType === 'weekly' ? ' selected' : '') + '>Weekly</option>';
        html += '<option value="datetime"' + (ruleType === 'datetime' ? ' selected' : '') + '>One-Time Event</option>';
        html += '</select>'; 
        html += '</div>';
        
        if (ruleType === 'daily') {
            html += '<div class="twelve wide field"></div>';
            html += '</div>';
            html += '<div class="fields">';
            html += '<div class="four wide field">';
            html += '<label>Time (24h)</label>';
            html += '<input type="time" class="program-rule-time" value="' + escapeHtml(program.rule?.time || '12:00') + '" data-index="' + index + '">';
            html += '</div>';
            html += '<div class="two wide field" style="padding-top: 24px;">';
            html += '<button type="button" class="ui button small set-time-now" data-index="' + index + '"><i class="clock icon"></i> Now</button>';
            html += '</div>';
            html += '<div class="ten wide field"></div>';
        } else if (ruleType === 'weekly') {
            html += '<div class="twelve wide field">';
            html += '<label>Days <span style="float: right;">';
            html += '<button type="button" class="ui mini basic button select-all-days" data-index="' + index + '">All</button> ';
            html += '<button type="button" class="ui mini basic button select-no-days" data-index="' + index + '">None</button>';
            html += '</span></label>';
            const days = program.rule?.days || [];
            const dayButtons = [
                {code: 'MO', label: 'Mon'},
                {code: 'TU', label: 'Tue'},
                {code: 'WE', label: 'Wed'},
                {code: 'TH', label: 'Thu'},
                {code: 'FR', label: 'Fri'},
                {code: 'SA', label: 'Sat'},
                {code: 'SU', label: 'Sun'}
            ];
            html += '<div class="ui buttons">';
            dayButtons.forEach(day => {
                const active = days.indexOf(day.code) !== -1;
                const activeClass = active ? ' active' : '';
                const greenStyle = active ? ' style="background-color: #21ba45 !important; color: white !important;"' : '';
                html += '<button type="button" class="ui button toggle-day' + activeClass + '"' + greenStyle + ' data-index="' + index + '" data-day="' + day.code + '">' + day.label + '</button>';
            });
            html += '</div>';
            html += '</div>';
            html += '</div>';
            html += '<div class="fields">';
            html += '<div class="four wide field">';
            html += '<label>Time (24h)</label>';
            html += '<input type="time" class="program-rule-time" value="' + escapeHtml(program.rule?.time || '12:00') + '" data-index="' + index + '">';
            html += '</div>';
            html += '<div class="two wide field" style="padding-top: 24px;">';
            html += '<button type="button" class="ui button small set-time-now" data-index="' + index + '"><i class="clock icon"></i> Now</button>';
            html += '</div>';
            html += '<div class="ten wide field"></div>';
        } else {
            html += '<div class="eight wide field">';
            html += '<label>Start Date & Time</label>';
            html += '<input type="datetime-local" class="program-rule-start" value="' + escapeHtml(program.rule?.start || '') + '" data-index="' + index + '">';
            html += '</div>';
            html += '<div class="four wide field"></div>';
        }
        html += '</div>';
        
        html += '<div class="field">';
        html += '<label>Duration (minutes)</label>';
        html += '<input type="number" class="program-duration" min="1" value="' + (program.durationMinutes || 60) + '" data-index="' + index + '">';
        html += '</div>';
        
        // Sources
        html += '<div class="ui segment secondary">';
        html += '<h5 class="ui header"><i class="list icon"></i> Sources (priority order)';
        html += '<button class="ui primary button tiny right floated add-source" data-program="' + index + '"><i class="plus icon"></i> Add Source</button>';
        html += '</h5>';
        html += '<div class="ui message mini info"><i class="info circle icon"></i> Sources are tried in order. First available source is used.</div>';
        
        if (!program.sources || program.sources.length === 0) {
            html += '<div class="ui message warning mini">No sources configured. Add a live stream or VOD source.</div>';
        } else {
            program.sources.forEach((source, sourceIndex) => {
                html += renderSource(source, index, sourceIndex);
            });
        }
        html += '</div>';
        
        // Behavior settings
        html += '<div class="ui segment secondary">';
        html += '<h5 class="ui header"><i class="settings icon"></i> Behavior</h5>';
        html += '<div class="three fields">';
        html += '<div class="field">';
        html += '<label>When Live Becomes Available</label>';
        html += '<select class="ui dropdown program-behavior-live-available" data-index="' + index + '">';
        html += '<option value="cutover"' + (program.behavior?.onLiveAvailable === 'cutover' ? ' selected' : '') + '>Switch to Live</option>';
        html += '<option value="ignore"' + (program.behavior?.onLiveAvailable === 'ignore' ? ' selected' : '') + '>Ignore</option>';
        html += '</select>';
        html += '</div>';
        html += '<div class="field">';
        html += '<label>When Live Is Lost</label>';
        html += '<select class="ui dropdown program-behavior-live-lost" data-index="' + index + '">';
        html += '<option value="fallback"' + (program.behavior?.onLiveLost === 'fallback' ? ' selected' : '') + '>Switch to VOD</option>';
        html += '<option value="stop"' + (program.behavior?.onLiveLost === 'stop' ? ' selected' : '') + '>Stop</option>';
        html += '</select>';
        html += '</div>';
        html += '<div class="field">';
        html += '<label>Hard Stop After Duration</label>';
        html += '<select class="ui dropdown program-behavior-hard-stop" data-index="' + index + '">';
        html += '<option value="true"' + (program.behavior?.hardStopAfterDuration ? ' selected' : '') + '>Yes</option>';
        html += '<option value="false"' + (!program.behavior?.hardStopAfterDuration ? ' selected' : '') + '>No</option>';
        html += '</select>';
        html += '</div>';
        html += '</div>';
        html += '</div>';
        
        html += '</div></div>';
        return html;
    }

    /**
     * Render a source
     */
    function renderSource(source, programIndex, sourceIndex) {
        const program = scheduleData.programs[programIndex];
        const totalSources = program.sources ? program.sources.length : 0;
        
        let html = '<div class="ui segment tertiary source-item" data-program="' + programIndex + '" data-source="' + sourceIndex + '">';
        html += '<div class="ui form">';
        html += '<div class="fields">';
        html += '<div class="one wide field" style="padding-top: 30px; text-align: center;">';
        html += '<strong>' + (sourceIndex + 1) + '</strong>';
        html += '<div style="margin-top: 5px;">';
        if (sourceIndex > 0) {
            html += '<button class="ui icon button mini compact move-source-up" data-program="' + programIndex + '" data-source="' + sourceIndex + '" title="Move up"><i class="arrow up icon"></i></button>';
        }
        if (sourceIndex < totalSources - 1) {
            html += '<button class="ui icon button mini compact move-source-down" data-program="' + programIndex + '" data-source="' + sourceIndex + '" title="Move down"><i class="arrow down icon"></i></button>';
        }
        html += '</div>';
        html += '</div>';
        html += '<div class="six wide field">';
        html += '<label>Source Type</label>';
        html += '<select class="ui dropdown source-type" data-program="' + programIndex + '" data-source="' + sourceIndex + '">';
        html += '<option value="local"' + (source.type === 'local' ? ' selected' : '') + '>Live Stream (RTMP)</option>';
        html += '<option value="file"' + (source.type === 'file' ? ' selected' : '') + '>Video File</option>';
        html += '<option value="folder"' + (source.type === 'folder' ? ' selected' : '') + '>Video Folder</option>';
        html += '</select>';
        html += '</div>';
        
        if (source.type === 'local') {
            html += '<div class="eight wide field">';
            html += '<label>Stream Key</label>';
            html += '<input type="text" class="source-name" placeholder="livestream" value="' + escapeHtml(source.name || '') + '" data-program="' + programIndex + '" data-source="' + sourceIndex + '">';
            html += '</div>';
        } else if (source.type === 'file') {
            html += '<div class="eight wide field">';
            html += '<label>File Path</label>';
            html += '<input type="text" class="source-path" placeholder="vod/video.mp4" value="' + escapeHtml(source.path || '') + '" data-program="' + programIndex + '" data-source="' + sourceIndex + '">';
            html += '</div>';
        } else {
            html += '<div class="eight wide field">';
            html += '<label>Folder Path</label>';
            html += '<input type="text" class="source-path" placeholder="vod/folder" value="' + escapeHtml(source.path || '') + '" data-program="' + programIndex + '" data-source="' + sourceIndex + '">';
            html += '</div>';
        }
        
        html += '<div class="one wide field" style="padding-top: 30px;">';
        html += '<button class="ui red icon button mini delete-source" data-program="' + programIndex + '" data-source="' + sourceIndex + '"><i class="trash icon"></i></button>';
        html += '</div>';
        html += '</div>';
        
        // RTMP Broadcasting Details for live sources
        if (source.type === 'local' && rtmpServer && accountName) {
            const streamKey = accountName + '/' + (source.name || 'livestream') + (broadcastPin ? '?pin=' + broadcastPin : '');
            html += '<div class="ui accordion" style="margin-top: 10px;">';
            html += '<div class="title">';
            html += '<i class="dropdown icon"></i>';
            html += '<strong>RTMP Broadcasting Details</strong> (Click to show/hide)';
            html += '</div>';
            html += '<div class="content">';
            html += '<div class="ui message info">';
            html += '<p><strong>Configure these settings in your broadcasting software (OBS, etc.):</strong></p>';
            html += '<div class="ui form">';
            html += '<div class="field">';
            html += '<label>RTMP Server URL</label>';
            html += '<div class="ui action input">';
            html += '<input type="text" readonly value="' + escapeHtml(rtmpServer) + '" id="rtmp-server-' + programIndex + '-' + sourceIndex + '">';
            html += '<button class="ui icon button" onclick="copyRTMPValue(\'rtmp-server-' + programIndex + '-' + sourceIndex + '\'); return false;" title="Copy to clipboard">';
            html += '<i class="copy icon"></i>';
            html += '</button>';
            html += '</div>';
            html += '</div>';
            html += '<div class="field">';
            html += '<label>Stream Key (includes PIN)</label>';
            html += '<div class="ui action input">';
            html += '<input type="text" readonly value="' + escapeHtml(streamKey) + '" id="stream-key-' + programIndex + '-' + sourceIndex + '">';
            html += '<button class="ui icon button" onclick="copyRTMPValue(\'stream-key-' + programIndex + '-' + sourceIndex + '\'); return false;" title="Copy to clipboard">';
            html += '<i class="copy icon"></i>';
            html += '</button>';
            html += '</div>';
            html += '</div>';
            html += '</div>';
            html += '</div>';
            html += '</div>';
            html += '</div>';
        }
        
        if (source.type === 'folder') {
            html += '<div class="fields">';
            html += '<div class="one wide field"></div>';
            html += '<div class="five wide field">';
            html += '<label>Play Order</label>';
            html += '<select class="ui dropdown source-order" data-program="' + programIndex + '" data-source="' + sourceIndex + '">';
            html += '<option value="alphabetical"' + (source.order === 'alphabetical' ? ' selected' : '') + '>Alphabetical</option>';
            html += '<option value="random"' + (source.order === 'random' ? ' selected' : '') + '>Random</option>';
            html += '<option value="date"' + (source.order === 'date' ? ' selected' : '') + '>By Date</option>';
            html += '</select>';
            html += '</div>';
            html += '<div class="five wide field">';
            html += '<label>Loop Folder</label>';
            html += '<select class="ui dropdown source-loop" data-program="' + programIndex + '" data-source="' + sourceIndex + '">';
            html += '<option value="true"' + (source.loop ? ' selected' : '') + '>Yes</option>';
            html += '<option value="false"' + (!source.loop ? ' selected' : '') + '>No</option>';
            html += '</select>';
            html += '</div>';
            html += '<div class="five wide field"></div>';
            html += '</div>';
        }
        
        html += '</div></div>';
        return html;
    }

    /**
     * Render default filler section
     */
    function renderDefaultFiller() {
        if (!scheduleData.defaultFiller) {
            scheduleData.defaultFiller = {
                enabled: false,
                sources: []
            };
        }
        const filler = scheduleData.defaultFiller;
        let html = '<div class="ui segment">';
        html += '<h3 class="ui header"><i class="film icon"></i> Default Filler';
        html += '<div class="sub header">Plays when no program is scheduled</div>';
        html += '</h3>';
        html += '<div class="ui form">';
        html += '<div class="field">';
        html += '<div class="ui toggle checkbox">';
        html += '<input type="checkbox" id="filler-enabled"' + (filler.enabled ? ' checked' : '') + '>';
        html += '<label>Enable default filler</label>';
        html += '</div>';
        html += '</div>';
        
        if (filler.enabled) {
            html += '<div class="ui segment secondary">';
            html += '<h4 class="ui header"><i class="list icon"></i> Filler Sources';
            html += '<button class="ui primary button tiny right floated add-filler-source"><i class="plus icon"></i> Add Source</button>';
            html += '</h4>';
            
            if (!filler.sources || filler.sources.length === 0) {
                html += '<div class="ui message mini">No filler sources configured. Add a source below.</div>';
            } else {
                filler.sources.forEach((source, index) => {
                    const totalFillerSources = filler.sources.length;
                    html += '<div class="ui segment tertiary source-item">';
                    html += '<div class="ui top attached label">';
                    html += '<i class="video icon"></i> Source ' + (index + 1);
                    
                    // Reorder buttons
                    if (index > 0) {
                        html += '<button type="button" class="ui mini basic icon button right floated move-filler-source-up" data-source="' + index + '" title="Move up">';
                        html += '<i class="arrow up icon"></i>';
                        html += '</button>';
                    }
                    if (index < totalFillerSources - 1) {
                        html += '<button type="button" class="ui mini basic icon button right floated move-filler-source-down" data-source="' + index + '" title="Move down">';
                        html += '<i class="arrow down icon"></i>';
                        html += '</button>';
                    }
                    
                    html += '<button type="button" class="ui mini basic icon button right floated delete-filler-source" data-source="' + index + '">';
                    html += '<i class="trash icon"></i>';
                    html += '</button>';
                    html += '</div>';
                    
                    html += '<div class="ui form">';
                    html += '<div class="fields">';
                    html += '<div class="four wide field">';
                    html += '<label>Type</label>';
                    html += '<select class="ui dropdown filler-source-type" data-source="' + index + '">';
                    html += '<option value="local"' + (source.type === 'local' ? ' selected' : '') + '>Live Stream</option>';
                    html += '<option value="file"' + (source.type === 'file' ? ' selected' : '') + '>Video File</option>';
                    html += '<option value="folder"' + (source.type === 'folder' ? ' selected' : '') + '>Video Folder</option>';
                    html += '</select>';
                    html += '</div>';
                    
                    if (source.type === 'local') {
                        html += '<div class="twelve wide field">';
                        html += '<label>Stream Key</label>';
                        html += '<input type="text" class="filler-source-name" data-source="' + index + '" value="' + escapeHtml(source.name || '') + '" placeholder="livestream">';
                        html += '</div>';
                    } else if (source.type === 'file') {
                        html += '<div class="twelve wide field">';
                        html += '<label>File Path</label>';
                        html += '<input type="text" class="filler-source-path" data-source="' + index + '" value="' + escapeHtml(source.path || '') + '" placeholder="vod/video.mp4">';
                        html += '</div>';
                    } else {
                        html += '<div class="twelve wide field">';
                        html += '<label>Folder Path</label>';
                        html += '<input type="text" class="filler-source-path" data-source="' + index + '" value="' + escapeHtml(source.path || '') + '" placeholder="vod/folder">';
                        html += '</div>';
                    }
                    html += '</div>';
                    
                    // RTMP Broadcasting Details for live sources in filler
                    if (source.type === 'local' && rtmpServer && accountName) {
                        const streamKey = accountName + '/' + (source.name || 'livestream') + (broadcastPin ? '?pin=' + broadcastPin : '');
                        html += '<div class="ui accordion" style="margin-top: 10px;">';
                        html += '<div class="title">';
                        html += '<i class="dropdown icon"></i>';
                        html += '<strong>RTMP Broadcasting Details</strong> (Click to show/hide)';
                        html += '</div>';
                        html += '<div class="content">';
                        html += '<div class="ui message info">';
                        html += '<p><strong>Configure these settings in your broadcasting software (OBS, etc.):</strong></p>';
                        html += '<div class="ui form">';
                        html += '<div class="field">';
                        html += '<label>RTMP Server URL</label>';
                        html += '<div class="ui action input">';
                        html += '<input type="text" readonly value="' + escapeHtml(rtmpServer) + '" id="rtmp-server-filler-' + index + '">';
                        html += '<button class="ui icon button" onclick="copyRTMPValue(\'rtmp-server-filler-' + index + '\'); return false;" title="Copy to clipboard">';
                        html += '<i class="copy icon"></i>';
                        html += '</button>';
                        html += '</div>';
                        html += '</div>';
                        html += '<div class="field">';
                        html += '<label>Stream Key (includes PIN)</label>';
                        html += '<div class="ui action input">';
                        html += '<input type="text" readonly value="' + escapeHtml(streamKey) + '" id="stream-key-filler-' + index + '">';
                        html += '<button class="ui icon button" onclick="copyRTMPValue(\'stream-key-filler-' + index + '\'); return false;" title="Copy to clipboard">';
                        html += '<i class="copy icon"></i>';
                        html += '</button>';
                        html += '</div>';
                        html += '</div>';
                        html += '</div>';
                        html += '</div>';
                        html += '</div>';
                        html += '</div>';
                    }
                    
                    if (source.type === 'folder') {
                        html += '<div class="fields">';
                        html += '<div class="eight wide field">';
                        html += '<label>Playback Order</label>';
                        html += '<select class="ui dropdown filler-source-order" data-source="' + index + '">';
                        html += '<option value="alphabetical"' + (source.order === 'alphabetical' ? ' selected' : '') + '>Alphabetical</option>';
                        html += '<option value="random"' + (source.order === 'random' ? ' selected' : '') + '>Random</option>';
                        html += '<option value="date"' + (source.order === 'date' ? ' selected' : '') + '>Date Modified</option>';
                        html += '</select>';
                        html += '</div>';
                        html += '<div class="eight wide field">';
                        html += '<div class="ui checkbox">';
                        html += '<input type="checkbox" class="filler-source-loop" data-source="' + index + '"' + (source.loop ? ' checked' : '') + '>';
                        html += '<label>Loop folder</label>';
                        html += '</div>';
                        html += '</div>';
                        html += '</div>';
                    }
                    
                    html += '</div></div>';
                });
            }
            html += '</div>';
        }
        
        html += '</div>';
        html += '</div>';
        return html;
    }

    /**
     * Render JSON preview (read-only)
     */
    function renderJSONPreview() {
        let html = '<div class="ui segment">';
        html += '<h3 class="ui header"><i class="code icon"></i> JSON Preview (Read-Only)';
        html += '<button class="ui button mini right floated" id="copy-json"><i class="copy icon"></i> Copy</button>';
        html += '</h3>';
        html += '<pre id="json-preview" style="background: #f4f4f4; padding: 15px; border-radius: 4px; max-height: 400px; overflow-y: auto; font-size: 12px;"></pre>';
        html += '<div id="validation-warnings" style="margin-top: 15px;"></div>';
        html += '</div>';
        return html;
    }

    /**
     * Render action buttons
     */
    function renderActions() {
        let html = '<div class="ui segment">';
        html += '<button class="ui primary large button" id="save-schedule"><i class="save icon"></i> Save Schedule</button>';
        html += '<button class="ui button" id="cancel-edit"><i class="cancel icon"></i> Cancel</button>';
        html += '</div>';
        return html;
    }

    /**
     * Attach event handlers
     */
    function attachEventHandlers() {
        // Basic info changes
        $(document).on('input', '#schedule-channel', function() {
            scheduleData.channel = $(this).val();
            // Auto-generate channelId from channel name (filename-safe string)
            const channelId = $(this).val().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
            scheduleData.channelId = channelId;
            updateJSONPreview();
        });
        
        $(document).on('change', '#schedule-timezone', function() {
            scheduleData.timezone = $(this).val();
            updateJSONPreview();
            updateCurrentTime(); // Update time display for new timezone
        });
        
        // Add program
        $(document).on('click', '#add-program', function() {
            if (!scheduleData.programs) scheduleData.programs = [];
            const programNum = scheduleData.programs.length + 1;
            const programTitle = 'New Program ' + programNum;
            const programId = (programNum + '_' + programTitle).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
            
            // Generate default stream key from channel name
            const defaultStreamKey = (scheduleData.channel || 'channel') + '-live';
            
            scheduleData.programs.push({
                id: programId,
                title: programTitle,
                rule: {type: 'weekly', days: ['MO', 'TU', 'WE', 'TH', 'FR'], time: '12:00'},
                durationMinutes: 60,
                sources: [
                    {type: 'local', name: defaultStreamKey},
                    {type: 'folder', path: 'vod/backup', order: 'alphabetical', loop: true}
                ],
                behavior: {onLiveAvailable: 'cutover', onLiveLost: 'fallback', hardStopAfterDuration: true}
            });
            render();
        });
        
        // Delete program
        $(document).on('click', '.delete-program', function() {
            const index = $(this).data('index');
            if (confirm('Delete this program?')) {
                scheduleData.programs.splice(index, 1);
                render();
            }
        });
        
        // Program field changes
        $(document).on('input change', '.program-title, .program-rule-time, .program-rule-start, .program-duration', function() {
            updateProgramField($(this));
        });
        
        $(document).on('change', '.program-rule-type, .program-behavior-live-available, .program-behavior-live-lost, .program-behavior-hard-stop', function() {
            updateProgramField($(this));
        });
        
        // Day toggle buttons
        $(document).on('click', '.toggle-day', function() {
            const $btn = $(this);
            const programIndex = parseInt($btn.data('index'));
            const dayCode = $btn.data('day');
            const program = scheduleData.programs[programIndex];
            
            if (!program.rule.days) program.rule.days = [];
            
            const idx = program.rule.days.indexOf(dayCode);
            if (idx !== -1) {
                program.rule.days.splice(idx, 1);
                $btn.removeClass('active');
                $btn.css({ 'background-color': '', 'color': '' });
            } else {
                program.rule.days.push(dayCode);
                $btn.addClass('active');
                $btn.css({ 'background-color': '#21ba45', 'color': 'white' });
            }
            
            updateJSONPreview();
        });
        
        // Select all days
        $(document).on('click', '.select-all-days', function() {
            const programIndex = parseInt($(this).data('index'));
            const program = scheduleData.programs[programIndex];
            if (!program.rule) program.rule = {};
            program.rule.days = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];
            render();
        });
        
        // Select no days
        $(document).on('click', '.select-no-days', function() {
            const programIndex = parseInt($(this).data('index'));
            const program = scheduleData.programs[programIndex];
            if (!program.rule) program.rule = {};
            program.rule.days = [];
            render();
        });
        
        // Set time to now
        $(document).on('click', '.set-time-now', function() {
            const programIndex = parseInt($(this).data('index'));
            const program = scheduleData.programs[programIndex];
            const timezone = scheduleData.timezone || 'UTC';
            
            try {
                const now = new Date();
                const timeStr = now.toLocaleTimeString('en-US', {
                    timeZone: timezone,
                    hour12: false,
                    hour: '2-digit',
                    minute: '2-digit'
                });
                
                if (!program.rule) program.rule = {};
                program.rule.time = timeStr;
                
                // Update the input field
                $('.program-rule-time[data-index="' + programIndex + '"]').val(timeStr);
                updateJSONPreview();
            } catch (error) {
                // Fallback to local time if timezone is invalid
                const now = new Date();
                const hours = String(now.getHours()).padStart(2, '0');
                const minutes = String(now.getMinutes()).padStart(2, '0');
                const timeString = hours + ':' + minutes;
                
                if (!program.rule) program.rule = {};
                program.rule.time = timeString;
                
                $('.program-rule-time[data-index="' + programIndex + '"]').val(timeString);
                updateJSONPreview();
            }
        });
        
        // Add source
        $(document).on('click', '.add-source', function() {
            const programIndex = $(this).data('program');
            if (!scheduleData.programs[programIndex].sources) {
                scheduleData.programs[programIndex].sources = [];
            }
            // Generate default stream key from channel name
            const defaultStreamKey = (scheduleData.channel || 'channel') + '-live';
            scheduleData.programs[programIndex].sources.push({
                type: 'local',
                name: defaultStreamKey
            });
            render();
        });
        
        // Delete source
        $(document).on('click', '.delete-source', function() {
            const programIndex = $(this).data('program');
            const sourceIndex = $(this).data('source');
            if (confirm('Delete this source?')) {
                scheduleData.programs[programIndex].sources.splice(sourceIndex, 1);
                render();
            }
        });
        
        // Move source up
        $(document).on('click', '.move-source-up', function() {
            const programIndex = $(this).data('program');
            const sourceIndex = $(this).data('source');
            if (sourceIndex > 0) {
                const program = scheduleData.programs[programIndex];
                const temp = program.sources[sourceIndex];
                program.sources[sourceIndex] = program.sources[sourceIndex - 1];
                program.sources[sourceIndex - 1] = temp;
                render();
            }
        });
        
        // Move source down
        $(document).on('click', '.move-source-down', function() {
            const programIndex = $(this).data('program');
            const sourceIndex = $(this).data('source');
            const program = scheduleData.programs[programIndex];
            if (sourceIndex < program.sources.length - 1) {
                const temp = program.sources[sourceIndex];
                program.sources[sourceIndex] = program.sources[sourceIndex + 1];
                program.sources[sourceIndex + 1] = temp;
                render();
            }
        });
        
        // Source type changes (separate handler to ensure it fires)
        $(document).on('change', '.source-type', function() {
            updateSourceField($(this));
        });
        
        // Source field changes
        $(document).on('input change', '.source-name, .source-path, .source-order, .source-loop', function() {
            updateSourceField($(this));
        });
        
        // Schedule enabled toggle
        $(document).on('change', '#schedule-enabled', function() {
            scheduleData.enabled = $(this).is(':checked');
            updateJSONPreview();
        });
        
        // Filler checkbox
        $(document).on('change', '#filler-enabled', function() {
            if (!scheduleData.defaultFiller) scheduleData.defaultFiller = {enabled: false, sources: []};
            scheduleData.defaultFiller.enabled = $(this).is(':checked');
            render();
            updateJSONPreview();
        });
        
        // Schedule enabled toggle
        $(document).on('change', '#schedule-enabled', function() {
            scheduleData.enabled = $(this).is(':checked');
            updateJSONPreview();
        });
        
        // Add filler source
        $(document).on('click', '.add-filler-source', function() {
            if (!scheduleData.defaultFiller) scheduleData.defaultFiller = {enabled: true, sources: []};
            if (!scheduleData.defaultFiller.sources) scheduleData.defaultFiller.sources = [];
            scheduleData.defaultFiller.sources.push({
                type: 'folder',
                path: 'vod/filler',
                order: 'random',
                loop: true
            });
            render();
            updateJSONPreview();
        });
        
        // Delete filler source
        $(document).on('click', '.delete-filler-source', function() {
            const sourceIndex = parseInt($(this).data('source'));
            if (confirm('Delete this filler source?')) {
                scheduleData.defaultFiller.sources.splice(sourceIndex, 1);
                render();
                updateJSONPreview();
            }
        });
        
        // Move filler source up
        $(document).on('click', '.move-filler-source-up', function() {
            const sourceIndex = parseInt($(this).data('source'));
            if (sourceIndex > 0 && scheduleData.defaultFiller && scheduleData.defaultFiller.sources) {
                const temp = scheduleData.defaultFiller.sources[sourceIndex];
                scheduleData.defaultFiller.sources[sourceIndex] = scheduleData.defaultFiller.sources[sourceIndex - 1];
                scheduleData.defaultFiller.sources[sourceIndex - 1] = temp;
                render();
                updateJSONPreview();
            }
        });
        
        // Move filler source down
        $(document).on('click', '.move-filler-source-down', function() {
            const sourceIndex = parseInt($(this).data('source'));
            if (scheduleData.defaultFiller && scheduleData.defaultFiller.sources && sourceIndex < scheduleData.defaultFiller.sources.length - 1) {
                const temp = scheduleData.defaultFiller.sources[sourceIndex];
                scheduleData.defaultFiller.sources[sourceIndex] = scheduleData.defaultFiller.sources[sourceIndex + 1];
                scheduleData.defaultFiller.sources[sourceIndex + 1] = temp;
                render();
                updateJSONPreview();
            }
        });
        
        // Filler source type
        $(document).on('change', '.filler-source-type', function() {
            const $field = $(this);
            const sourceIndex = parseInt($field.data('source'));
            
            if (!scheduleData.defaultFiller || !scheduleData.defaultFiller.sources || !scheduleData.defaultFiller.sources[sourceIndex]) return;
            
            const source = scheduleData.defaultFiller.sources[sourceIndex];
            const newType = $field.val();
            
            source.type = newType;
            if (newType === 'local') {
                delete source.path;
                delete source.order;
                delete source.loop;
                if (!source.name) source.name = 'livestream';
            } else if (newType === 'file') {
                delete source.name;
                delete source.order;
                delete source.loop;
            } else {
                delete source.name;
            }
            
            render();
            updateJSONPreview();
        });
        
        // Filler source fields
        $(document).on('input change', '.filler-source-name, .filler-source-path, .filler-source-order', function() {
            const $field = $(this);
            const sourceIndex = parseInt($field.data('source'));
            
            if (!scheduleData.defaultFiller || !scheduleData.defaultFiller.sources || !scheduleData.defaultFiller.sources[sourceIndex]) return;
            
            const source = scheduleData.defaultFiller.sources[sourceIndex];
            
            if ($field.hasClass('filler-source-name')) {
                source.name = $field.val();
            } else if ($field.hasClass('filler-source-path')) {
                source.path = $field.val();
            } else if ($field.hasClass('filler-source-order')) {
                source.order = $field.val();
            }
            
            updateJSONPreview();
        });
        
        $(document).on('change', '.filler-source-loop', function() {
            const $field = $(this);
            const sourceIndex = parseInt($field.data('source'));
            
            if (!scheduleData.defaultFiller || !scheduleData.defaultFiller.sources || !scheduleData.defaultFiller.sources[sourceIndex]) return;
            
            const source = scheduleData.defaultFiller.sources[sourceIndex];
            source.loop = $field.is(':checked');
            updateJSONPreview();
        });
        
        // Save button
        $(document).on('click', '#save-schedule', function() {
            if (callbacks.onSave) {
                callbacks.onSave(scheduleData, currentFile || 'schedule.json');
            }
        });
        
        // Cancel button
        $(document).on('click', '#cancel-edit', function() {
            if (callbacks.onCancel) {
                callbacks.onCancel();
            }
        });
        
        // Copy JSON
        $(document).on('click', '#copy-json', function() {
            const text = $('#json-preview').text();
            const $temp = $('<textarea>');
            $('body').append($temp);
            $temp.val(text).select();
            document.execCommand('copy');
            $temp.remove();
            
            const $btn = $(this);
            const originalHTML = $btn.html();
            $btn.html('<i class="check icon"></i> Copied!');
            setTimeout(() => $btn.html(originalHTML), 2000);
        });
    }
    
    /**
     * Update program field
     */
    function updateProgramField($field) {
        const index = $field.data('index');
        const program = scheduleData.programs[index];
        
        if (!program) return;
        
        if ($field.hasClass('program-title')) {
            program.title = $field.val();
            // Auto-generate ID from title
            const newId = ((index + 1) + '_' + $field.val()).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
            program.id = newId;
        } else if ($field.hasClass('program-rule-type')) {
            if (!program.rule) program.rule = {};
            program.rule.type = $field.val();
            render(); // Re-render to show correct fields
            return;
        } else if ($field.hasClass('program-rule-time')) {
            if (!program.rule) program.rule = {};
            program.rule.time = $field.val();
        } else if ($field.hasClass('program-rule-start')) {
            if (!program.rule) program.rule = {};
            program.rule.start = $field.val();
        } else if ($field.hasClass('program-duration')) {
            program.durationMinutes = parseInt($field.val()) || 60;
        } else if ($field.hasClass('program-behavior-live-available')) {
            if (!program.behavior) program.behavior = {};
            program.behavior.onLiveAvailable = $field.val();
        } else if ($field.hasClass('program-behavior-live-lost')) {
            if (!program.behavior) program.behavior = {};
            program.behavior.onLiveLost = $field.val();
        } else if ($field.hasClass('program-behavior-hard-stop')) {
            if (!program.behavior) program.behavior = {};
            program.behavior.hardStopAfterDuration = $field.val() === 'true';
        }
        
        updateJSONPreview();
    }
    
    /**
     * Update source field
     */
    function updateSourceField($field) {
        const programIndex = $field.data('program');
        const sourceIndex = $field.data('source');
        const program = scheduleData.programs[programIndex];
        
        if (!program || !program.sources || !program.sources[sourceIndex]) return;
        
        const source = program.sources[sourceIndex];
        
        if ($field.hasClass('source-type')) {
            source.type = $field.val();
            // Clear fields not used by this type
            if (source.type === 'local') {
                delete source.path;
                delete source.order;
                delete source.loop;
            } else {
                delete source.name;
            }
            render(); // Re-render to show correct fields
            return;
        } else if ($field.hasClass('source-name')) {
            source.name = $field.val();
        } else if ($field.hasClass('source-path')) {
            source.path = $field.val();
        } else if ($field.hasClass('source-order')) {
            source.order = $field.val();
        } else if ($field.hasClass('source-loop')) {
            source.loop = $field.val() === 'true';
        }
        
        updateJSONPreview();
    }

    /**
     * Update JSON preview and validation warnings
     */
    function updateJSONPreview() {
        // Clean up rule objects based on type before displaying
        if (scheduleData.programs) {
            scheduleData.programs.forEach(program => {
                if (program.rule) {
                    if (program.rule.type === 'daily') {
                        // Daily schedules don't need days array (runs every day)
                        delete program.rule.days;
                        delete program.rule.start; // Use time, not start
                    } else if (program.rule.type === 'weekly') {
                        // Weekly schedules don't need start datetime (use time + days)
                        delete program.rule.start;
                    } else if (program.rule.type === 'datetime') {
                        // One-time events don't need time or days (use start datetime)
                        delete program.rule.time;
                        delete program.rule.days;
                    }
                }
            });
        }
        
        if (scheduleData.exceptions) {
            scheduleData.exceptions.forEach(exception => {
                if (exception.rule) {
                    if (exception.rule.type === 'daily') {
                        delete exception.rule.days;
                        delete exception.rule.start;
                    } else if (exception.rule.type === 'weekly') {
                        delete exception.rule.start;
                    } else if (exception.rule.type === 'datetime') {
                        delete exception.rule.time;
                        delete exception.rule.days;
                    }
                }
            });
        }
        
        $('#json-preview').text(JSON.stringify(scheduleData, null, 2));
        updateValidationWarnings();
    }
    
    /**
     * Update current time display
     */
    let timeUpdateInterval = null;
    
    function updateCurrentTime() {
        // Clear existing interval
        if (timeUpdateInterval) {
            clearInterval(timeUpdateInterval);
        }
        
        const timezone = scheduleData.timezone || 'UTC';
        
        const updateTime = () => {
            try {
                const now = new Date();
                const timeStr = now.toLocaleTimeString('en-US', {
                    timeZone: timezone,
                    hour12: false,
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit'
                });
                $('#current-time').text(timeStr);
            } catch (error) {
                // Fallback if timezone is invalid
                const now = new Date();
                const hours = String(now.getHours()).padStart(2, '0');
                const minutes = String(now.getMinutes()).padStart(2, '0');
                const seconds = String(now.getSeconds()).padStart(2, '0');
                $('#current-time').text(hours + ':' + minutes + ':' + seconds);
            }
        };
        
        updateTime();
        // Update every second
        timeUpdateInterval = setInterval(updateTime, 1000);
    }
    
    /**
     * Check for validation issues and display warnings
     */
    function updateValidationWarnings() {
        const warnings = [];
        const channelName = (scheduleData.channel || '').toLowerCase();
        
        if (!scheduleData.programs) {
            $('#validation-warnings').html('');
            return;
        }
        
        // Check for stream keys matching channel name
        scheduleData.programs.forEach((program, programIndex) => {
            if (!program.sources) return;
            
            program.sources.forEach((source, sourceIndex) => {
                if (source.type === 'local' && source.name) {
                    const streamName = source.name.toLowerCase();
                    
                    if (streamName === channelName) {
                        warnings.push({
                            type: 'conflict',
                            message: 'Program "' + escapeHtml(program.title || program.id) + '", Source #' + (sourceIndex + 1) + 
                                   ': Stream key "' + escapeHtml(source.name) + '" matches the channel name (already in use). Use a different stream key!'
                        });
                    }
                }
            });
        });
        
        // Render warnings
        if (warnings.length > 0) {
            let html = '<div class="ui warning message">';
            html += '<div class="header"><i class="warning icon"></i> Validation Warnings</div>';
            html += '<ul class="list">';
            warnings.forEach(warning => {
                html += '<li>' + warning.message + '</li>';
            });
            html += '</ul>';
            html += '</div>';
            $('#validation-warnings').html(html);
        } else {
            $('#validation-warnings').html('');
        }
    }

    /**
     * Escape HTML
     */
    function escapeHtml(text) {
        if (!text) return '';
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }

    /**
     * Get current schedule data
     */
    function getData() {
        return scheduleData;
    }

    // Public API
    return {
        init: init,
        getData: getData
    };

})(jQuery);

/**
 * Global function to copy RTMP values to clipboard
 */
function copyRTMPValue(inputId) {
    const input = document.getElementById(inputId);
    if (input) {
        input.select();
        input.setSelectionRange(0, 99999); // For mobile devices
        
        try {
            document.execCommand('copy');
            // Show feedback
            const button = input.nextElementSibling;
            if (button) {
                const originalHTML = button.innerHTML;
                button.innerHTML = '<i class="check icon"></i>';
                button.classList.add('green');
                setTimeout(() => {
                    button.innerHTML = originalHTML;
                    button.classList.remove('green');
                }, 2000);
            }
        } catch (err) {
            console.error('Failed to copy:', err);
            alert('Failed to copy to clipboard');
        }
    }
}
