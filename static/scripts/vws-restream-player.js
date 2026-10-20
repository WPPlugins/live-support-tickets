/**
 * VideoWhisper Restream Player
 * Handles Restream from VideoWhisper Server, HLS and DASH playback with automatic retry and controls
 * Version: 1.0.0
 */

class VWSRestreamPlayer {
    constructor(container, options = {}) {
        console.log('VWSRestreamPlayer constructor called with:', container, options);
        
        this.container = typeof container === 'string' ? document.getElementById(container) : container;
        this.options = {
            restreamURL: options.restreamURL || '',
            stream: options.stream || '',
            pin: options.pin || '',
            protocol: options.protocol || 'auto', // auto, hls, dash
            retryInterval: options.retryInterval || 5000, // 5 seconds
            maxRetries: options.maxRetries || 60, // 5 minutes total
            autoplay: options.autoplay !== false,
            muted: options.muted !== false,
            pingInterval: options.pingInterval || 180000, // 3 minutes default
            admin: options.admin || false,
            ...options
        };
        
        console.log('VWSRestreamPlayer options:', this.options);
        
        this.video = null;
        this.hls = null; // HLS.js instance
        this.dashPlayer = null; // Dash.js instance
        this.currentProtocol = null; // Currently active protocol
        this.retryCount = 0;
        this.retryTimer = null;
        this.loadingTimeout = null; // Timeout for stream loading
        this.pingTimer = null; // Timer for periodic ping during playback
        this.isPlaying = false;
        this.isMuted = this.options.muted;
        this.lastServerResponse = null; // Store last response for admin debug info
        
        this.init();
    }
    
    init() {
        console.log('VWSRestreamPlayer init called, container:', this.container);
        
        if (!this.container) {
            console.error('VWSRestreamPlayer: Container not found');
            return;
        }
        
        this.determineProtocol();
        this.createUI();
        this.checkStream();
    }
    
    determineProtocol() {
        if (this.options.protocol === 'auto') {
            const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
            this.currentProtocol = isSafari ? 'hls' : 'dash';
        } else if (this.options.protocol === 'hls' || this.options.protocol === 'dash') {
            this.currentProtocol = this.options.protocol;
        } else {
            const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
            this.currentProtocol = isSafari ? 'hls' : 'dash';
        }
        
        if (!this.currentProtocol) {
            this.currentProtocol = 'hls';
        }
        
        console.log(`VWSRestreamPlayer: Determined protocol: ${this.currentProtocol}`);
    }
    
    createUI() {
        const protocolDisplay = this.currentProtocol ? this.currentProtocol.toUpperCase() : 'AUTO';
        
        let adminBannerHTML = '';
        if (this.options.admin) {
            adminBannerHTML = `
                <div class="vws-admin-banner" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 10px 15px; border-radius: 4px; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
                    <div style="font-weight: bold; font-size: 14px;"><i style="font-style: italic;">🔧</i> ADMIN MODE - Troubleshooting View</div>
                    <div style="font-size: 12px; opacity: 0.8;">Advanced status information below</div>
                </div>
            `;
        }
        
        this.container.innerHTML = adminBannerHTML + `
            <div class="vws-restream-player" style="position: relative; width: 100%; height: 400px; background: #000; display: flex; align-items: center; justify-content: center; border-radius: 4px;">
                <video class="vws-video" style="width: 100%; height: 100%; display: none;" 
                       ${this.options.autoplay ? 'autoplay' : ''} 
                       ${this.options.muted ? 'muted' : ''} 
                       playsinline
                       webkit-playsinline
                       preload="metadata"
                       crossorigin="anonymous"
                       controls>
                </video>
                
                <!-- Protocol Toggle Button -->
                <div class="vws-protocol-toggle" style="position: absolute; top: 10px; right: 10px; z-index: 1000; display: block;">
                    <button type="button" class="protocol-btn" style="padding: 5px 10px; background: rgba(0,0,0,0.7); color: white; border: 1px solid #555; border-radius: 4px; cursor: pointer; font-size: 12px; display: block;" title="Click to switch between HLS and DASH protocols">
                        ${protocolDisplay}
                    </button>
                </div>
                
                <div class="vws-loading" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); color: white; text-align: center;">
                    <div class="spinner" style="border: 4px solid #f3f3f3; border-top: 4px solid #3498db; border-radius: 50%; width: 40px; height: 40px; animation: vwsSpin 2s linear infinite; margin: 0 auto 20px;"></div>
                    <div class="status">Checking stream...</div>
                    <div class="info" style="margin-top: 10px; font-size: 14px; opacity: 0.8;"></div>
                    <div class="retry-counter" style="margin-top: 10px; font-size: 12px; opacity: 0.6;"></div>
                    <div class="loading-admin-details" style="margin-top: 15px; padding: 10px; background: rgba(0,0,0,0.8); border-radius: 4px; text-align: left; font-size: 12px; color: #ccc; display: none; max-width: 400px; max-height: 300px; overflow-y: auto;">
                        <div class="loading-admin-title" style="font-weight: bold; margin-bottom: 8px; color: #3498db;">Server Response:</div>
                        <div class="loading-admin-content" style="font-family: monospace; font-size: 10px; white-space: pre-wrap; max-height: 200px; overflow-y: auto; background: rgba(0,0,0,0.5); padding: 5px; border-radius: 2px;"></div>
                    </div>
                </div>
                
                <div class="vws-error" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); color: #ff6b6b; text-align: center; display: none; max-width: 90%; padding: 20px;">
                    <div style="font-size: 18px; margin-bottom: 10px;">⚠️ Stream Error</div>
                    <div class="error-message"></div>
                    <div class="admin-details" style="margin-top: 15px; padding: 10px; background: rgba(0,0,0,0.8); border-radius: 4px; text-align: left; font-size: 12px; color: #ccc; display: none; max-height: 300px; overflow-y: auto;">
                        <div class="admin-title" style="font-weight: bold; margin-bottom: 8px; color: #ff6b6b;">Debug Information:</div>
                        <div class="admin-content" style="max-height: 250px; overflow-y: auto;"></div>
                    </div>
                    <button type="button" class="retry-btn" style="margin-top: 15px; padding: 8px 16px; background: #3498db; color: white; border: none; border-radius: 4px; cursor: pointer;">Retry</button>
                </div>
                
                <div class="vws-tap-to-play" style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); color: white; text-align: center; display: none; cursor: pointer; background: rgba(0,0,0,0.7); padding: 20px; border-radius: 8px;">
                    <div style="font-size: 48px; margin-bottom: 10px;">▶️</div>
                    <div>Tap to Play</div>
                </div>
            </div>
            
            <!-- Admin Status Panel (visible in admin mode) -->` + (this.options.admin ? `
            <div class="vws-admin-status-panel" style="background: #f5f5f5; border: 1px solid #ddd; border-top: 3px solid #667eea; padding: 15px; margin-top: 10px; border-radius: 4px;">
                <div style="font-weight: bold; color: #333; margin-bottom: 10px; display: flex; align-items: center;">
                    <span style="color: #667eea; font-size: 16px; margin-right: 5px;">ℹ️</span>
                    Stream Status & Debug Information
                </div>
                <div class="vws-admin-status-content" style="background: white; padding: 10px; border-radius: 3px; font-family: monospace; font-size: 12px; color: #333; max-height: 250px; overflow-y: auto; border: 1px solid #eee;">
                    <div style="color: #999;">Waiting for stream status...</div>
                </div>
            </div>
            ` : ``) + `
            
            <style>
                @keyframes vwsSpin {
                    0% { transform: rotate(0deg); }
                    100% { transform: rotate(360deg); }
                }
                
                .vws-restream-player button:hover {
                    opacity: 0.8;
                }
                
                .vws-restream-player .retry-btn:hover {
                    background: #2980b9;
                }
                
                .vws-restream-player .protocol-btn:hover {
                    background: rgba(52, 152, 219, 0.8);
                }
            </style>
        `;
        
        this.video = this.container.querySelector('.vws-video');
        this.loadingEl = this.container.querySelector('.vws-loading');
        this.errorEl = this.container.querySelector('.vws-error');
        this.tapToPlayEl = this.container.querySelector('.vws-tap-to-play');
        this.protocolBtn = this.container.querySelector('.protocol-btn');
        
        this.setupEventListeners();
    }
    
    setupEventListeners() {
        if (this.video) {
            this.video.addEventListener('loadstart', () => {
                this.showLoading('Loading stream...');
            });
            
            this.video.addEventListener('canplay', () => {
                this.onVideoReady();
            });
            
            this.video.addEventListener('error', (e) => {
                console.error('Video error:', e);
                
                const mediaError = this.video.error;
                if (mediaError) {
                    console.error('Media error details:', {
                        code: mediaError.code,
                        message: mediaError.message
                    });
                    
                    if (mediaError.code === mediaError.MEDIA_ERR_NETWORK) {
                        let friendlyMessage = 'Stream starting... (video not ready yet)';
                        if (this.lastServerResponse) {
                            if (this.lastServerResponse.status === 'activating') {
                                friendlyMessage = 'Stream activating on server, video not ready yet. Retrying shortly...';
                            } else if (this.lastServerResponse.status === 'started') {
                                friendlyMessage = 'Stream started on server, video not ready yet. Retrying shortly...';
                            } else if (this.lastServerResponse.status === 'active') {
                                friendlyMessage = 'Stream active on server, video not ready yet. Retrying shortly...';
                            }
                        }
                        
                        this.showLoading(friendlyMessage);
                        if (this.options.admin) {
                            this.showAdminDetails(this.lastServerResponse);
                        }
                        this.scheduleRetry();
                        return;
                    }
                }
                
                if (this.lastServerResponse && 
                    (this.lastServerResponse.status === 'activating' || 
                     this.lastServerResponse.status === 'started' || 
                     this.lastServerResponse.status === 'active')) {
                    let friendlyMessage = 'Stream ' + this.lastServerResponse.status + ', playback not ready yet. Retrying shortly...';
                    this.showLoading(friendlyMessage);
                    if (this.options.admin) {
                        this.showAdminDetails(this.lastServerResponse);
                    }
                    this.scheduleRetry();
                    return;
                }
                
                this.showError('Failed to load video stream');
            });
            
            this.video.addEventListener('play', () => {
                this.isPlaying = true;
                this.hideLoading();
                this.startPingTimer();
            });
            
            this.video.addEventListener('pause', () => {
                this.isPlaying = false;
                this.stopPingTimer();
            });
            
            this.video.addEventListener('ended', () => {
                this.isPlaying = false;
                this.stopPingTimer();
            });
        }
        
        if (this.protocolBtn) {
            this.protocolBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.toggleProtocol();
            });
        }
        
        if (this.tapToPlayEl) {
            this.tapToPlayEl.addEventListener('click', () => {
                this.playVideo();
            });
        }
        
        const retryBtn = this.container.querySelector('.retry-btn');
        if (retryBtn) {
            retryBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                this.hideError();
                this.checkStream();
            });
        }
    }
    
    toggleProtocol() {
        this.currentProtocol = this.currentProtocol === 'hls' ? 'dash' : 'hls';
        
        if (this.protocolBtn) {
            this.protocolBtn.textContent = this.currentProtocol.toUpperCase();
        }
        
        console.log(`VWSRestreamPlayer: Switched to protocol: ${this.currentProtocol}`);
        
        this.destroy();
        this.checkStream();
    }
    
    async checkStream() {
        this.clearRetryTimer();
        this.showLoading('Checking stream...');
        
        try {
            const url = `${this.options.restreamURL}?command=play&stream=${encodeURIComponent(this.options.stream)}&pin=${encodeURIComponent(this.options.pin)}&tc=${Date.now()}`;
            const response = await fetch(url);
            const data = await response.json();
            
            this.lastServerResponse = data;
            
            if (data.error) {
                this.showError(data.error, data);
                return;
            }
            
            if (data.plan_issues && data.plan_issues.length > 0) {
                const planIssueMessages = data.plan_issues.map(issue => issue.message).join(', ');
                this.showError(`Plan Limits Exceeded: ${planIssueMessages}`, data);
                return;
            }
            
            if (data.status === 'rejected') {
                let errorMessage = 'Stream Rejected';
                let errorDetails = [];
                
                if (data.plan_issues && data.plan_issues.length > 0) {
                    const planMessages = data.plan_issues.map(issue => issue.message);
                    errorDetails.push(...planMessages);
                }
                
                if (data.lastLimits && data.lastLimits.length > 0) {
                    const limitMessages = data.lastLimits.map(limit => limit.message || limit);
                    errorDetails.push(...limitMessages);
                }
                
                if (data.ffmpegError) {
                    errorDetails.push(`FFmpeg: ${data.ffmpegError}`);
                }
                
                if (errorDetails.length > 0) {
                    errorMessage += `: ${errorDetails.join(', ')}`;
                }
                
                this.showError(errorMessage, data);
                return;
            }
            
            this.updateStreamInfo(data);
            
            if (data.status === 'active' && (data.hls_url || data.dash_url)) {
                this.loadStream(data);
            } else if (data.status === 'started' && (data.hls_url || data.dash_url)) {
                const streamingTime = data.streaming_time || 0;
                
                if (streamingTime >= 3) {
                    console.log(`Stream has been streaming for ${streamingTime}s, attempting to load...`);
                    this.loadStream(data);
                } else {
                    this.showLoading(`Stream starting... (${streamingTime}s streaming)`);
                    if (this.options.admin) {
                        this.showAdminDetails(data);
                    }
                    this.scheduleRetry();
                }
            } else if (data.status === 'activating') {
                const activationTime = data.activation_time || 0;
                
                if (activationTime >= 5 && (data.hls_url || data.dash_url)) {
                    console.log(`Stream has been activating for ${activationTime}s, attempting playback to help activation...`);
                    this.showLoading(`Attempting to activate stream... (${activationTime}s)`);
                    if (this.options.admin) {
                        this.showAdminDetails(data);
                    }
                    this.loadStream(data);
                } else {
                    this.showLoading(`Starting stream... (${activationTime}s)`);
                    if (this.options.admin) {
                        this.showAdminDetails(data);
                    }
                    this.scheduleRetry();
                }
            } else if (data.status === 'retry' && data.reject_cooldown) {
                this.showRetryCountdown(data.reject_cooldown, data);
            } else if (data.status === 'failed' && data.reject_cooldown) {
                this.showRetryCountdown(data.reject_cooldown, data, true);
            } else if (data.status === 'rejected' && data.reject_cooldown) {
                this.showRetryCountdown(data.reject_cooldown, data, false, 'rejected');
            } else if (data.status === 'paused' && data.reject_cooldown && data.reject_cooldown > 0) {
                this.showRetryCountdown(data.reject_cooldown, data, false, 'paused');
            } else if (data.status === 'paused' && data.error_message) {
                this.showError(data.error_message, data);
            } else {
                this.showLoading(`Stream ${data.status}...`);
                if (this.options.admin) {
                    this.showAdminDetails(data);
                }
                this.scheduleRetry();
            }
            
        } catch (error) {
            console.error('Failed to check stream:', error);
            this.showError('Failed to connect to stream service', this.lastServerResponse);
        }
    }
    
    loadStream(streamData) {
        this.showLoading('Loading video...');
        this.clearLoadingTimeout();
        
        let timeoutDuration = 15000;
        if (this.lastServerResponse && this.lastServerResponse.status === 'activating') {
            timeoutDuration = 8000;
            console.log('Using shorter timeout for activating stream');
        }
        
        this.loadingTimeout = setTimeout(() => {
            console.log(`Stream loading timeout (${timeoutDuration/1000}s) - checking stream status again...`);
            this.showLoading('Stream loading timeout, retrying...');
            this.scheduleRetry();
        }, timeoutDuration);
        
        const timestamp = '&tc=' + Date.now();
        
        if (this.currentProtocol === 'dash' && streamData.dash_url) {
            this.loadDashStream(streamData.dash_url + timestamp);
        } else if (this.currentProtocol === 'hls' && streamData.hls_url) {
            this.loadHlsStream(streamData.hls_url + timestamp);
        } else {
            if (this.currentProtocol === 'dash' && streamData.hls_url) {
                console.log('DASH not available, falling back to HLS');
                this.currentProtocol = 'hls';
                if (this.protocolBtn) {
                    this.protocolBtn.textContent = 'HLS';
                }
                this.loadHlsStream(streamData.hls_url + timestamp);
            } else if (this.currentProtocol === 'hls' && streamData.dash_url) {
                console.log('HLS not available, falling back to DASH');
                this.currentProtocol = 'dash';
                if (this.protocolBtn) {
                    this.protocolBtn.textContent = 'DASH';
                }
                this.loadDashStream(streamData.dash_url + timestamp);
            } else {
                this.showError('No compatible stream format available');
            }
        }
    }
    
    loadHlsStream(hlsUrl) {
        console.log('Loading HLS stream:', hlsUrl);
        
        const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
        
        if (isSafari || this.video.canPlayType('application/vnd.apple.mpegurl')) {
            console.log('Using native HLS support');
            this.video.src = hlsUrl;
            
            if (isSafari) {
                this.video.preload = 'metadata';
                this.video.playsInline = true;
            }
            
            this.video.addEventListener('loadedmetadata', () => {
                console.log('Native HLS metadata loaded');
                this.clearLoadingTimeout();
                this.onVideoReady();
            }, { once: true });
            
            this.video.addEventListener('canplay', () => {
                console.log('Native HLS can play');
                this.clearLoadingTimeout();
                this.onVideoReady();
            }, { once: true });
            
            this.video.load();
            
            if (isSafari) {
                setTimeout(() => {
                    if (this.video.readyState === 0) {
                        console.log('Safari native HLS timeout, trying HLS.js fallback');
                        this.loadHlsJs(hlsUrl);
                    }
                }, 10000);
            }
        } else {
            this.loadHlsJs(hlsUrl);
        }
    }
    
    loadDashStream(dashUrl) {
        console.log('Loading DASH stream:', dashUrl);
        
        if (this.video.canPlayType('application/dash+xml')) {
            console.log('Using native DASH support');
            this.video.src = dashUrl;
            this.video.load();
            
            this.video.addEventListener('loadedmetadata', () => {
                console.log('Native DASH metadata loaded');
                this.clearLoadingTimeout();
                this.onVideoReady();
            }, { once: true });
        } else {
            this.loadDashJs(dashUrl);
        }
    }
    
    loadHlsJs(hlsUrl) {
        if (window.Hls && Hls.isSupported()) {
            console.log('Using HLS.js for playback');
            
            if (this.hls) {
                this.hls.destroy();
            }
            
            const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);
            
            const hlsConfig = {
                debug: false,
                enableWorker: true,
                fragLoadingTimeOut: 20000,
                manifestLoadingTimeOut: 15000,
                fragLoadingMaxRetry: 4,
                levelLoadingMaxRetry: 4,
                fragLoadingMaxRetryTimeout: 64000,
                levelLoadingMaxRetryTimeout: 64000,
                startFragPrefetch: true,
                liveDurationInfinity: true,
                liveMaxLatencyDuration: 30,
                liveSyncDuration: 3,
                liveBackBufferLength: 10,
                maxBufferLength: 30,
                maxMaxBufferLength: 60,
            };
            
            if (isSafari) {
                hlsConfig.maxBufferLength = 15;
                hlsConfig.maxMaxBufferLength = 30;
                hlsConfig.fragLoadingTimeOut = 15000;
                hlsConfig.manifestLoadingTimeOut = 10000;
            }
            
            const hls = new Hls(hlsConfig);
            
            hls.loadSource(hlsUrl);
            hls.attachMedia(this.video);
            
            hls.on(Hls.Events.MANIFEST_PARSED, () => {
                console.log('HLS manifest parsed');
                this.clearLoadingTimeout();
                this.onVideoReady();
            });
            
            hls.on(Hls.Events.ERROR, (event, data) => {
                console.error('HLS error:', data);
                if (data.fatal) {
                    if (this.lastServerResponse && 
                        (this.lastServerResponse.status === 'activating' || 
                         this.lastServerResponse.status === 'started' || 
                         this.lastServerResponse.status === 'active')) {
                        console.log('HLS error during stream activation/active - continuing retry cycle');
                        
                        let friendlyMessage = 'Stream ' + this.lastServerResponse.status + ', playback not ready yet. Retrying shortly...';
                        this.showLoading(friendlyMessage);
                        if (this.options.admin) {
                            this.showAdminDetails(this.lastServerResponse);
                        }
                        this.scheduleRetry();
                        return;
                    }
                    
                    let errorMessage = 'Stream playback error';
                    switch (data.type) {
                        case Hls.ErrorTypes.NETWORK_ERROR:
                            if (data.details === 'manifestLoadError' && data.response && data.response.code === 404) {
                                console.log('HLS 404 error - stream may not be ready yet, checking stream status...');
                                
                                let friendlyMessage = 'Stream starting... (HLS not ready yet)';
                                if (this.lastServerResponse) {
                                    friendlyMessage = 'Stream ' + (this.lastServerResponse.status || 'starting') + ', HLS not ready yet. Retrying shortly...';
                                }
                                
                                this.showLoading(friendlyMessage);
                                if (this.options.admin) {
                                    this.showAdminDetails(this.lastServerResponse);
                                }
                                this.scheduleRetry();
                                return;
                            }
                            errorMessage = 'Network error loading stream';
                            console.log('HLS Network error, trying to recover...');
                            hls.startLoad();
                            return;
                        case Hls.ErrorTypes.MEDIA_ERROR:
                            errorMessage = 'Media error playing stream';
                            console.log('HLS Media error, trying to recover...');
                            hls.recoverMediaError();
                            return;
                        default:
                            errorMessage = `Stream playback error: ${data.details}`;
                            break;
                    }
                    this.showError(errorMessage, this.lastServerResponse);
                }
            });
            
            this.hls = hls;
        } else {
            this.loadHlsLibrary().then(() => {
                this.loadHlsJs(hlsUrl);
            }).catch(() => {
                this.showError('HLS playback not supported in this browser', this.lastServerResponse);
            });
        }
    }
    
    loadDashJs(dashUrl) {
        if (window.dashjs) {
            console.log('Using dash.js for playback');
            
            if (this.dashPlayer) {
                this.dashPlayer.destroy();
            }
            
            const dashPlayer = window.dashjs.MediaPlayer().create();
            
            try {
                dashPlayer.updateSettings({
                    'streaming': {
                        'retryIntervals': {
                            'MPD': 500,
                            'XLinkExpansion': 500
                        },
                        'retryAttempts': {
                            'MPD': 3,
                            'XLinkExpansion': 1
                        },
                        'delay': {
                            'liveDelay': 4
                        },
                        'timeShiftBuffer': {
                            'calcFromSegmentTimeline': true
                        },
                        'buffer': {
                            'bufferTimeAtTopQuality': 30,
                            'bufferTimeAtTopQualityLongForm': 60
                        }
                    },
                    'debug': {
                        'logLevel': window.dashjs.Debug.LOG_LEVEL_WARNING
                    }
                });
            } catch (configError) {
                console.warn('Some DASH configuration options not supported, using defaults:', configError.message);
            }
            
            dashPlayer.on(window.dashjs.MediaPlayer.events.STREAM_INITIALIZED, () => {
                console.log('DASH stream initialized');
                this.clearLoadingTimeout();
                this.onVideoReady();
            });
            
            dashPlayer.on(window.dashjs.MediaPlayer.events.PLAYBACK_METADATA_LOADED, () => {
                console.log('DASH metadata loaded');
                this.clearLoadingTimeout();
                this.onVideoReady();
            });
            
            dashPlayer.on(window.dashjs.MediaPlayer.events.ERROR, (e) => {
                console.error('DASH error:', e);
                
                if (this.lastServerResponse && 
                    (this.lastServerResponse.status === 'activating' || 
                     this.lastServerResponse.status === 'started' || 
                     this.lastServerResponse.status === 'active')) {
                    console.log('DASH error during stream activation/active - continuing retry cycle');
                    
                    let friendlyMessage = 'Stream ' + this.lastServerResponse.status + ', playback not ready yet. Retrying shortly...';
                    this.showLoading(friendlyMessage);
                    if (this.options.admin) {
                        this.showAdminDetails(this.lastServerResponse);
                    }
                    this.scheduleRetry();
                    return;
                }
                
                this.showError(`DASH playback error: ${e.error}`, this.lastServerResponse);
            });
            
            dashPlayer.initialize(this.video, dashUrl, this.options.autoplay);
            
            this.dashPlayer = dashPlayer;
        } else {
            this.loadDashLibrary().then(() => {
                this.loadDashJs(dashUrl);
            }).catch(() => {
                this.showError('DASH playback not supported in this browser', this.lastServerResponse);
            });
        }
    }
    
    loadHlsLibrary() {
        return new Promise((resolve, reject) => {
            if (window.Hls) {
                console.log('HLS.js already loaded');
                resolve();
                return;
            }
            
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/hls.js@latest';
            
            script.onload = () => {
                console.log('HLS.js loaded successfully');
                if (window.Hls && Hls.isSupported()) {
                    resolve();
                } else {
                    reject(new Error('HLS.js not supported'));
                }
            };
            script.onerror = () => {
                console.error('Failed to load HLS.js');
                reject(new Error('Failed to load HLS.js'));
            };
            document.head.appendChild(script);
        });
    }
    
    loadDashLibrary() {
        return new Promise((resolve, reject) => {
            if (window.dashjs) {
                console.log('Dash.js already loaded');
                resolve();
                return;
            }
            
            const script = document.createElement('script');
            script.src = 'https://cdn.dashjs.org/latest/dash.all.min.js';
            
            script.onload = () => {
                console.log('Dash.js loaded successfully');
                if (window.dashjs) {
                    resolve();
                } else {
                    reject(new Error('dash.js not supported'));
                }
            };
            script.onerror = () => {
                console.error('Failed to load Dash.js');
                reject(new Error('Failed to load dash.js'));
            };
            document.head.appendChild(script);
        });
    }
        
    async playVideo() {
        try {
            await this.video.play();
            this.hideTapToPlay();
        } catch (error) {
            console.warn('Autoplay failed:', error);
            this.showTapToPlay();
        }
    }
    
    onVideoReady() {
        this.hideLoading();
        
        if (this.options.autoplay) {
            this.playVideo();
        } else {
            this.showTapToPlay();
        }
        
        this.video.style.display = 'block';
        
        // In admin mode, continue polling status to update the status panel
        if (this.options.admin) {
            this.startStatusPolling();
        }
    }
    
    scheduleRetry() {
        if (this.retryCount >= this.options.maxRetries) {
            this.showError('Maximum retry attempts reached', this.lastServerResponse);
            return;
        }
        
        this.retryCount++;
        
        let retryInterval = this.options.retryInterval;
        if (this.lastServerResponse && this.lastServerResponse.status === 'activating') {
            retryInterval = Math.min(3000, this.options.retryInterval);
            console.log('Using shorter retry interval for activating stream');
        }
        
        let countdown = Math.ceil(retryInterval / 1000);
        
        const updateCountdown = () => {
            const counterEl = this.container.querySelector('.retry-counter');
            if (counterEl) {
                counterEl.textContent = `Retrying in ${countdown}s... (${this.retryCount}/${this.options.maxRetries})`;
            }
            
            countdown--;
            if (countdown >= 0) {
                setTimeout(updateCountdown, 1000);
            }
        };
        
        updateCountdown();
        
        this.retryTimer = setTimeout(() => {
            this.checkStream();
        }, retryInterval);
    }
    
    showRetryCountdown(cooldownSeconds, serverData, isFailed = false, status = null) {
        this.hideError();
        this.hideTapToPlay();
        
        let statusMessage = '';
        if (status === 'rejected') {
            statusMessage = 'Stream rejected (plan limits), retrying in';
        } else if (status === 'paused') {
            statusMessage = 'Stream in cooldown, retrying in';
        } else if (isFailed) {
            statusMessage = 'Stream failed, retrying in';
        } else {
            statusMessage = 'Stream in cooldown, retrying in';
        }
        
        this.showLoading(`${statusMessage} ${cooldownSeconds}s...`);
        
        if (this.options.admin && serverData) {
            this.showAdminDetails(serverData);
        }
        
        let countdown = cooldownSeconds;
        const updateCountdown = () => {
            const statusEl = this.container.querySelector('.vws-loading .status');
            if (statusEl && countdown > 0) {
                statusEl.textContent = `${statusMessage} ${countdown}s...`;
                countdown--;
                setTimeout(updateCountdown, 1000);
            } else if (countdown <= 0) {
                this.checkStream();
            }
        };
        
        updateCountdown();
    }
    
    clearRetryTimer() {
        if (this.retryTimer) {
            clearTimeout(this.retryTimer);
            this.retryTimer = null;
        }
    }
    
    clearLoadingTimeout() {
        if (this.loadingTimeout) {
            clearTimeout(this.loadingTimeout);
            this.loadingTimeout = null;
        }
    }
    
    startStatusPolling() {
        // Poll status every 5 seconds in admin mode (only updates status panel, doesn't affect playback)
        this.stopStatusPolling();
        
        this.statusPollInterval = setInterval(async () => {
            try {
                const url = `${this.options.restreamURL}?command=play&stream=${encodeURIComponent(this.options.stream)}&pin=${encodeURIComponent(this.options.pin)}&tc=${Date.now()}`;
                const response = await fetch(url);
                const data = await response.json();
                
                // Only update the admin status panel, don't affect playback
                if (this.options.admin && data && !data.error) {
                    const statusPanelEl = this.container.querySelector('.vws-admin-status-content');
                    if (statusPanelEl) {
                        let statusHTML = '';
                        statusHTML += `<div><strong>Stream:</strong> ${this.options.stream}</div>`;
                        statusHTML += `<div><strong>Status:</strong> <span style="color: ${this.getStatusColor(data.status || 'unknown')}; font-weight: bold;">${data.status || 'unknown'}</span></div>`;
                        
                        if (data.error_message) {
                            statusHTML += `<div style="color: #d32f2f; margin-top: 5px;"><strong>❌ Error:</strong> ${data.error_message}</div>`;
                        }
                        
                        if (data.ffmpegError) {
                            statusHTML += `<div style="color: #f57c00; margin-top: 5px;"><strong>⚠️ FFmpeg Error:</strong> ${data.ffmpegError}</div>`;
                        }
                        
                        if (data.streaming_time) {
                            statusHTML += `<div style="margin-top: 5px;"><strong>⏱️ Streaming Time:</strong> ${data.streaming_time}s</div>`;
                        }
                        
                        if (data.stream_info && data.stream_info.videoCodec) {
                            const info = data.stream_info;
                            let videoStr = info.videoCodec;
                            if (info.videoWidth && info.videoHeight) videoStr += ` ${info.videoWidth}x${info.videoHeight}`;
                            if (info.frameRate) videoStr += ` @ ${info.frameRate}fps`;
                            statusHTML += `<div style="margin-top: 5px;"><strong>📹 Video:</strong> ${videoStr}</div>`;
                        }
                        
                        if (data.stream_info && data.stream_info.totalBitrate) {
                            const bitrateMbps = (data.stream_info.totalBitrate / 1000000).toFixed(2);
                            statusHTML += `<div style="margin-top: 5px;"><strong>📊 Bitrate:</strong> ${bitrateMbps} Mbps</div>`;
                        }
                        
                        if (data.process_info) {
                            const proc = data.process_info;
                            if (proc.cpu !== undefined) statusHTML += `<div style="margin-top: 5px;"><strong>💻 CPU:</strong> ${proc.cpu}%</div>`;
                            if (proc.memoryRSS !== undefined) statusHTML += `<div style="margin-top: 5px;"><strong>🧠 Memory:</strong> ${Math.round(proc.memoryRSS / 1024)} MB</div>`;
                        }
                        
                        statusHTML += `<div style="margin-top: 10px; font-size: 10px; color: #999;">Last updated: ${new Date().toLocaleTimeString()}</div>`;
                        
                        statusPanelEl.innerHTML = statusHTML;
                    }
                }
            } catch (error) {
                console.warn('Status polling failed:', error);
            }
        }, 5000);
    }
    
    stopStatusPolling() {
        if (this.statusPollInterval) {
            clearInterval(this.statusPollInterval);
            this.statusPollInterval = null;
        }
    }
    
    updateStreamInfo(data) {
        const infoEl = this.container.querySelector('.vws-loading .info');
        if (infoEl && data.stream_info) {
            const info = data.stream_info;
            const resolution = info.videoWidth && info.videoHeight ? `${info.videoWidth}x${info.videoHeight}` : '';
            const fps = info.frameRate ? `${info.frameRate}fps` : '';
            const codec = info.videoCodec || '';
            
            let bitrate = '';
            if (info.videoBitrate && info.videoBitrate > 0) {
                bitrate = `${Math.round(info.videoBitrate / 1000)}kbps`;
            } else if (info.totalBitrate && info.totalBitrate > 0) {
                bitrate = `${Math.round(info.totalBitrate / 1000)}kbps`;
            }
            
            const details = [resolution, fps, codec, bitrate].filter(Boolean).join(' • ');
            infoEl.textContent = details;
        }
    }
    
    showLoading(message) {
        this.hideError();
        this.hideTapToPlay();
        
        const statusEl = this.container.querySelector('.vws-loading .status');
        if (statusEl) statusEl.textContent = message;
        
        this.loadingEl.style.display = 'block';
        this.video.style.display = 'none';
    }
    
    hideLoading() {
        this.loadingEl.style.display = 'none';
        
        const loadingAdminDetailsEl = this.container.querySelector('.loading-admin-details');
        if (loadingAdminDetailsEl) {
            loadingAdminDetailsEl.style.display = 'none';
        }
    }
    
    showError(message, serverData = null) {
        this.hideLoading();
        this.hideTapToPlay();
        
        let displayMessage = message;
        let additionalInfo = '';
        
        if (serverData) {
            if (serverData.reject_cooldown && serverData.reject_cooldown > 0) {
                const minutes = Math.ceil(serverData.reject_cooldown / 60);
                additionalInfo += `<div style="margin-top: 10px; color: #ffa500;">Stream will retry in ${minutes} minute${minutes !== 1 ? 's' : ''}.</div>`;
            }
            
            if (serverData.stream_info) {
                const info = serverData.stream_info;
                let streamDetails = [];
                
                if (info.videoCodec) {
                    streamDetails.push(info.videoCodec.toUpperCase());
                }
                
                if (info.videoWidth && info.videoHeight) {
                    streamDetails.push(`${info.videoWidth}x${info.videoHeight}`);
                }
                if (info.frameRate) {
                    streamDetails.push(`${info.frameRate}fps`);
                }
                if (info.videoBitrate && info.videoBitrate > 0) {
                    streamDetails.push(`${Math.round(info.videoBitrate / 1000)}kbps`);
                }
                
                if (streamDetails.length > 0) {
                    additionalInfo += `<div style="margin-top: 10px; color: #ccc; font-size: 14px;">Stream: ${streamDetails.join(' • ')}</div>`;
                }
            }
            
            if (serverData.plan_issues && serverData.plan_issues.length > 0) {
                additionalInfo += `<div style="margin-top: 10px; color: #ff6b6b; font-size: 14px;">Plan Issues:</div>`;
                serverData.plan_issues.forEach(issue => {
                    additionalInfo += `<div style="color: #ff6b6b; font-size: 13px; margin-left: 10px;">• ${issue.message}</div>`;
                });
            }
            
            if (serverData.lastLimits && serverData.lastLimits.length > 0) {
                additionalInfo += `<div style="margin-top: 10px; color: #ff9500; font-size: 14px;">Last Known Limit Issues:</div>`;
                serverData.lastLimits.forEach(limit => {
                    const message = limit.message || limit;
                    additionalInfo += `<div style="color: #ff9500; font-size: 13px; margin-left: 10px;">• ${message}</div>`;
                });
            }
            
            if (serverData.ffmpegError) {
                additionalInfo += `<div style="margin-top: 10px; color: #e74c3c; font-size: 14px;">FFmpeg Error:</div>`;
                additionalInfo += `<div style="color: #e74c3c; font-size: 13px; margin-left: 10px;">${serverData.ffmpegError}</div>`;
            }
        }
        
        const errorMsgEl = this.container.querySelector('.error-message');
        if (errorMsgEl) {
            errorMsgEl.innerHTML = displayMessage + additionalInfo;
        }
        
        if (this.options.admin && serverData) {
            this.showAdminDetails(serverData);
        }
        
        this.errorEl.style.display = 'block';
        this.video.style.display = 'none';
    }
    
    showAdminDetails(data) {
        const adminDetailsEl = this.container.querySelector('.admin-details');
        const adminContentEl = this.container.querySelector('.admin-content');
        
        if (adminDetailsEl && adminContentEl) {
            let details = '';
            
            details += `<div><strong>Stream:</strong> ${this.options.stream}</div>`;
            details += `<div><strong>Status:</strong> ${data.status || 'unknown'}</div>`;
            
            if (data.error_message) {
                details += `<div><strong>Error Message:</strong> ${data.error_message}</div>`;
            }
            
            if (data.ffmpegError) {
                details += `<div><strong>FFmpeg Error:</strong> ${data.ffmpegError}</div>`;
            }
            
            if (data.plan_issues && data.plan_issues.length > 0) {
                details += `<div><strong>Plan Issues:</strong></div>`;
                data.plan_issues.forEach(issue => {
                    details += `<div style="color: #ff6b6b;">&nbsp;&nbsp;• ${issue.message}</div>`;
                });
            }
            
            if (data.lastLimits && data.lastLimits.length > 0) {
                details += `<div><strong>Last Known Limit Issues:</strong></div>`;
                data.lastLimits.forEach(limit => {
                    const message = limit.message || limit;
                    details += `<div style="color: #ff9500;">&nbsp;&nbsp;• ${message}</div>`;
                });
            }
            
            if (data.reject_cooldown) {
                details += `<div><strong>Cooldown:</strong> ${data.reject_cooldown}s remaining</div>`;
            }
            
            if (data.restart_count) {
                details += `<div><strong>Restart Count:</strong> ${data.restart_count}</div>`;
            }
            
            if (data.activation_time) {
                details += `<div><strong>Activation Time:</strong> ${data.activation_time}s</div>`;
            }
            
            if (data.streaming_time) {
                details += `<div><strong>Streaming Time:</strong> ${data.streaming_time}s</div>`;
            }
            
            if (data.stream_info) {
                details += `<div><strong>Stream Info:</strong></div>`;
                const info = data.stream_info;
                if (info.videoCodec) details += `<div>&nbsp;&nbsp;Video: ${info.videoCodec}`;
                if (info.videoWidth && info.videoHeight) details += ` ${info.videoWidth}x${info.videoHeight}`;
                if (info.frameRate) details += ` @ ${info.frameRate}fps`;
                details += `</div>`;
                
                if (info.audioCodec) details += `<div>&nbsp;&nbsp;Audio: ${info.audioCodec}</div>`;
                if (info.totalBitrate) details += `<div>&nbsp;&nbsp;Total Bitrate: ${Math.round(info.totalBitrate/1000)}kbps</div>`;
                if (info.videoBitrate) details += `<div>&nbsp;&nbsp;Video Bitrate: ${Math.round(info.videoBitrate/1000)}kbps</div>`;
                if (info.audioBitrate) details += `<div>&nbsp;&nbsp;Audio Bitrate: ${Math.round(info.audioBitrate/1000)}kbps</div>`;
            }
            
            details += `<div style="margin-top: 10px;"><strong>Full Response:</strong></div>`;
            details += `<div style="font-family: monospace; font-size: 10px; white-space: pre-wrap; max-height: 100px; overflow-y: auto; background: rgba(0,0,0,0.5); padding: 5px; border-radius: 2px;">${JSON.stringify(data, null, 2)}</div>`;
            
            adminContentEl.innerHTML = details;
            adminDetailsEl.style.display = 'block';
        }
        
        // Also update persistent admin status panel if in admin mode
        if (this.options.admin) {
            const statusPanelEl = this.container.querySelector('.vws-admin-status-content');
            if (statusPanelEl) {
                let statusHTML = '';
                statusHTML += `<div><strong>Stream:</strong> ${this.options.stream}</div>`;
                statusHTML += `<div><strong>Status:</strong> <span style="color: ${this.getStatusColor(data.status || 'unknown')}; font-weight: bold;">${data.status || 'unknown'}</span></div>`;
                
                if (data.error_message) {
                    statusHTML += `<div style="color: #d32f2f; margin-top: 5px;"><strong>❌ Error:</strong> ${data.error_message}</div>`;
                }
                
                if (data.ffmpegError) {
                    statusHTML += `<div style="color: #f57c00; margin-top: 5px;"><strong>⚠️ FFmpeg Error:</strong> ${data.ffmpegError}</div>`;
                }
                
                if (data.streaming_time) {
                    statusHTML += `<div style="margin-top: 5px;"><strong>⏱️ Streaming Time:</strong> ${data.streaming_time}s</div>`;
                }
                
                if (data.stream_info && data.stream_info.videoCodec) {
                    const info = data.stream_info;
                    let videoStr = info.videoCodec;
                    if (info.videoWidth && info.videoHeight) videoStr += ` ${info.videoWidth}x${info.videoHeight}`;
                    if (info.frameRate) videoStr += ` @ ${info.frameRate}fps`;
                    statusHTML += `<div style="margin-top: 5px;"><strong>📹 Video:</strong> ${videoStr}</div>`;
                }
                
                if (data.stream_info && data.stream_info.totalBitrate) {
                    const bitrateMbps = (data.stream_info.totalBitrate / 1000000).toFixed(2);
                    statusHTML += `<div style="margin-top: 5px;"><strong>📊 Bitrate:</strong> ${bitrateMbps} Mbps</div>`;
                }
                
                statusPanelEl.innerHTML = statusHTML;
            }
        }
        
        const loadingAdminDetailsEl = this.container.querySelector('.loading-admin-details');
        const loadingAdminContentEl = this.container.querySelector('.loading-admin-content');
        
        if (loadingAdminDetailsEl && loadingAdminContentEl) {
            loadingAdminContentEl.textContent = JSON.stringify(data, null, 2);
            loadingAdminDetailsEl.style.display = 'block';
        }
    }
    
    getStatusColor(status) {
        switch(status) {
            case 'active': return '#4caf50';
            case 'activating': return '#ff9800';
            case 'started': return '#ff9800';
            case 'failed': return '#d32f2f';
            case 'rejected': return '#d32f2f';
            case 'retry': return '#f57c00';
            default: return '#666';
        }
    }
    
    hideError() {
        this.errorEl.style.display = 'none';
    }
    
    showTapToPlay() {
        this.tapToPlayEl.style.display = 'block';
    }
    
    hideTapToPlay() {
        this.tapToPlayEl.style.display = 'none';
    }
    
    showPause(message = 'Stream paused') {
        this.showLoading(message);
        setTimeout(() => {
            if (this.container && this.container.querySelector('.vws-loading')) {
                this.hideLoading();
            }
        }, 3000);
    }
    
    startPingTimer() {
        this.stopPingTimer();
        
        if (this.options.pingInterval > 0) {
            console.log(`VWSRestreamPlayer: Starting ping timer (${this.options.pingInterval}ms intervals)`);
            this.pingTimer = setInterval(() => {
                this.sendPing();
            }, this.options.pingInterval);
        }
    }
    
    stopPingTimer() {
        if (this.pingTimer) {
            console.log('VWSRestreamPlayer: Stopping ping timer');
            clearInterval(this.pingTimer);
            this.pingTimer = null;
        }
    }
    
    async sendPing() {
        if (!this.isPlaying) {
            console.log('VWSRestreamPlayer: Skipping ping - not playing');
            return;
        }
        
        try {
            const url = `${this.options.restreamURL}?command=ping&stream=${encodeURIComponent(this.options.stream)}&pin=${encodeURIComponent(this.options.pin)}&tc=${Date.now()}`;
            console.log('VWSRestreamPlayer: Sending ping to keep stream active');
            
            const response = await fetch(url);
            const data = await response.json();
            
            if (data.error) {
                console.warn('VWSRestreamPlayer: Ping error:', data.error);
            } else {
                console.log('VWSRestreamPlayer: Ping successful, stream status:', data.status);
                this.lastServerResponse = data;
            }
        } catch (error) {
            console.warn('VWSRestreamPlayer: Ping failed:', error.message);
        }
    }
    
    destroy() {
        this.clearRetryTimer();
        this.clearLoadingTimeout();
        this.stopPingTimer();
        this.stopStatusPolling();
        
        if (this.hls) {
            this.hls.destroy();
            this.hls = null;
        }
        
        if (this.dashPlayer) {
            this.dashPlayer.destroy();
            this.dashPlayer = null;
        }
        
        if (this.video) {
            this.video.pause();
            this.video.src = '';
        }
    }
}

// Make it globally available
window.VWSRestreamPlayer = VWSRestreamPlayer;
