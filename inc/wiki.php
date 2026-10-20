<?php
namespace VideoWhisper\LiveSupport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Wiki {


	function wiki_init() {
		$options = self::getOptions();
		$slug    = sanitize_title( $options['wikiSlug'] ?? 'support-wiki' );
		if ( ! $slug ) {
			$slug = 'support-wiki';
		}

		register_post_type(
			self::WIKI_POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Edit Wiki', 'live-support-tickets' ),
					'singular_name' => __( 'Wiki Page', 'live-support-tickets' ),
					'menu_name'     => __( 'Edit Wiki', 'live-support-tickets' ),
					'all_items'     => __( 'Edit Wiki', 'live-support-tickets' ),
					'add_new_item'  => __( 'Add Wiki Page', 'live-support-tickets' ),
					'edit_item'     => __( 'Edit Wiki Page', 'live-support-tickets' ),
				),
				'public'            => true,
				'show_ui'           => true,
				'show_in_menu'      => 'vw-support',
				'show_in_rest'      => true,
				'hierarchical'      => true,
				'has_archive'       => $slug,
				'rewrite'           => array( 'slug' => $slug, 'with_front' => false ),
				'menu_icon'         => 'dashicons-book-alt',
				'supports'          => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'page-attributes' ),
				'taxonomies'        => array( 'category', 'post_tag' ),
				'capability_type'   => 'page',
				'map_meta_cap'      => true,
			)
		);

		add_rewrite_tag( '%vws_wiki_md%', '1' );
		add_rewrite_tag( '%vws_wiki_root%', '1' );
		add_rewrite_tag( '%vws_wiki_category%', '1' );
		add_rewrite_tag( '%vws_wiki_md_root%', '1' );
		add_rewrite_tag( '%vws_wiki_md_category%', '1' );
		add_rewrite_tag( '%vws_wiki_md_path%', '(.+)' );
		add_rewrite_rule( '^' . $slug . '/?$', 'index.php?post_type=' . self::WIKI_POST_TYPE . '&vws_wiki_root=1', 'top' );
		add_rewrite_rule( '^' . self::WIKI_CATEGORY_ROUTE . '/(.+?)/?$', 'index.php?category_name=$matches[1]&post_type=' . self::WIKI_POST_TYPE . '&vws_wiki_category=1', 'top' );
		add_rewrite_rule( '^' . self::WIKI_MD_ROUTE . '/?$', 'index.php?vws_wiki_md_root=1', 'top' );
		add_rewrite_rule( '^' . self::WIKI_MD_ROUTE . '/(.+?)/?$', 'index.php?vws_wiki_md=1&vws_wiki_md_path=$matches[1]', 'top' );
		add_rewrite_rule( '^' . self::WIKI_MD_CATEGORY_ROUTE . '/(.+?)/?$', 'index.php?category_name=$matches[1]&vws_wiki_md_category=1', 'top' );

		$rewrite_version = get_option( 'vws_wiki_rewrite_version', '' );
		if ( self::WIKI_REWRITE_VERSION !== $rewrite_version ) {
			update_option( 'vws_wiki_rewrite_version', self::WIKI_REWRITE_VERSION, false );
			flush_rewrite_rules( false );
		}

		register_post_meta(
			self::WIKI_POST_TYPE,
			self::WIKI_META_ACCESS,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
				'auth_callback'     => function() {
					return current_user_can( 'edit_pages' );
				},
			)
		);

		register_post_meta(
			self::WIKI_POST_TYPE,
			self::WIKI_META_EXCERPT,
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'sanitize_textarea_field',
				'show_in_rest'      => true,
				'auth_callback'     => function() {
					return current_user_can( 'edit_pages' );
				},
			)
		);

		register_post_meta(
			self::WIKI_POST_TYPE,
			self::WIKI_META_CONTENT,
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'wp_kses_post',
				'show_in_rest'      => true,
				'auth_callback'     => function() {
					return current_user_can( 'edit_pages' );
				},
			)
		);

		register_post_meta(
			self::WIKI_POST_TYPE,
			self::WIKI_META_AGENTIC_PRIMARY,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'show_in_rest'      => true,
				'auth_callback'     => function() {
					return current_user_can( 'edit_pages' );
				},
			)
		);
	}

	function wiki_plugins_loaded() {
		add_shortcode( 'videowhisper_support_markdown', array( $this, 'wiki_markdown_shortcode' ) );
		add_shortcode( 'vws_markdown', array( $this, 'wiki_markdown_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'wiki_enqueue_markdown_styles_if_needed' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'wiki_enqueue_public_assets_if_needed' ) );
		add_action( 'add_meta_boxes', array( $this, 'wiki_add_meta_boxes' ) );
		add_action( 'save_post_' . self::WIKI_POST_TYPE, array( $this, 'wiki_save_post' ), 10, 2 );
		add_filter( 'the_content', array( $this, 'wiki_the_content' ), 20 );
		add_filter( 'get_the_archive_description', array( $this, 'wiki_archive_description' ), 20 );
		add_filter( 'get_the_archive_title', array( $this, 'wiki_archive_title' ), 20 );
		add_filter( 'redirect_canonical', array( $this, 'wiki_redirect_canonical' ), 20, 2 );
		add_filter( 'pre_handle_404', array( $this, 'wiki_pre_handle_404' ), 10, 2 );
		add_filter( 'wp_kses_allowed_html', array( $this, 'wiki_filter_allowed_html' ), 20, 2 );
		add_filter( 'term_link', array( $this, 'wiki_term_link' ), 20, 3 );
		add_action( 'template_redirect', array( $this, 'wiki_template_redirect' ) );
		add_action( 'pre_get_posts', array( $this, 'wiki_filter_public_queries' ) );
		add_action( 'fanspaysite_post_card_meta', array( $this, 'wiki_archive_card_meta' ), 20, 3 );
		add_filter( 'rest_' . self::WIKI_POST_TYPE . '_query', array( $this, 'wiki_filter_rest_query' ), 10, 2 );
		add_filter( 'vwsm_mcp_site_context', array( $this, 'wiki_site_manager_context' ) );
		add_filter( 'vwsm_allowed_content_types', array( $this, 'wiki_site_manager_allowed_types' ), 10, 2 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'wiki_site_manager_content_response' ), 20, 3 );
		add_action( 'admin_head', array( $this, 'wiki_render_editor_styles' ) );
		add_action( 'admin_footer', array( $this, 'wiki_render_editor_ui' ) );
	}

	function wiki_enqueue_markdown_styles_if_needed() {
		if ( is_admin() ) {
			return;
		}

		if ( is_singular( self::WIKI_POST_TYPE ) ) {
			$this->wiki_enqueue_markdown_styles();
			return;
		}

		if ( $this->wiki_should_render_search_ui() ) {
			$this->wiki_enqueue_markdown_styles();
			return;
		}

		$post = get_post();
		if ( ! $post || empty( $post->post_content ) ) {
			return;
		}

		if ( has_shortcode( $post->post_content, 'videowhisper_support_markdown' ) || has_shortcode( $post->post_content, 'vws_markdown' ) ) {
			$this->wiki_enqueue_markdown_styles();
		}
	}

	function wiki_enqueue_public_assets_if_needed() {
		if ( is_admin() || ! $this->wiki_should_render_search_ui() ) {
			return;
		}

		wp_enqueue_script( 'jquery' );
	}

	function wiki_rest_routes() {
		register_rest_route(
			'video-live-support/v1',
			'/wiki',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'wiki_rest_search' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	static function wiki_generate_token() {
		if ( function_exists( 'wp_generate_password' ) ) {
			return wp_generate_password( 48, false, false );
		}

		try {
			return bin2hex( random_bytes( 24 ) );
		} catch ( \Exception $e ) {
			return md5( uniqid( 'vws_wiki_', true ) . wp_rand() );
		}
	}

	static function wiki_get_token( $ensure = false ) {
		$options = get_option( 'VWsupportOptions' );
		$options = is_array( $options ) ? $options : array();
		$token   = trim( (string) ( $options['wikiToken'] ?? '' ) );

		if ( '' === $token && $ensure && current_user_can( 'edit_pages' ) ) {
			$token = self::wiki_generate_token();
			$options['wikiToken'] = $token;
			update_option( 'VWsupportOptions', $options );
		}

		return $token;
	}

	protected function wiki_request_token() {
		$token = '';
		if ( isset( $_GET[ self::WIKI_TOKEN_PARAM ] ) ) {
			$token = sanitize_text_field( wp_unslash( $_GET[ self::WIKI_TOKEN_PARAM ] ) );
		} elseif ( isset( $_GET['vws_wiki_token'] ) ) {
			$token = sanitize_text_field( wp_unslash( $_GET['vws_wiki_token'] ) );
		}

		return trim( $token );
	}

	protected function wiki_request_has_valid_token() {
		$request_token = $this->wiki_request_token();
		$saved_token   = self::wiki_get_token( false );

		return '' !== $request_token && '' !== $saved_token && hash_equals( $saved_token, $request_token );
	}

	protected function wiki_request_access_context() {
		if ( current_user_can( 'edit_pages' ) ) {
			return true;
		}

		return $this->wiki_request_has_valid_token() ? 'token' : false;
	}

	static function wiki_admin_page_url( $post_id = 0 ) {
		$args = array( 'page' => 'vw-support-wiki' );
		if ( $post_id ) {
			$args['wiki_id'] = absint( $post_id );
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	function wiki_add_meta_boxes() {
		add_meta_box(
			'vws_wiki_settings',
			__( 'Wiki Settings', 'live-support-tickets' ),
			array( $this, 'wiki_render_meta_box' ),
			self::WIKI_POST_TYPE,
			'side',
			'high'
		);
	}

	function wiki_render_meta_box( $post ) {
		wp_nonce_field( 'vws_wiki_save', 'vws_wiki_nonce' );
		$internal = (bool) get_post_meta( $post->ID, self::WIKI_META_ACCESS, true );
		$agentic_primary = $this->wiki_is_agentic_primary( $post->ID );
		?>
		<p>
			<strong><?php esc_html_e( 'Access', 'live-support-tickets' ); ?></strong>
		</p>
		<p class="description">
			<?php esc_html_e( 'Use the standard WordPress Visibility/Status control. Set this wiki page to Private to make it internal.', 'live-support-tickets' ); ?>
			<?php if ( $internal ) : ?>
				<?php esc_html_e( 'This page has a legacy internal flag; saving it will migrate that flag to Private status.', 'live-support-tickets' ); ?>
			<?php endif; ?>
		</p>
		<p>
			<strong><?php esc_html_e( 'Agentic editing', 'live-support-tickets' ); ?></strong>
		</p>
		<p class="description">
			<?php esc_html_e( 'Use the Agentic tabs in the main content and excerpt editors to manage support-facing markdown and summaries.', 'live-support-tickets' ); ?>
			<?php if ( $agentic_primary ) : ?>
				<?php esc_html_e( 'Agentic-first mode is currently enabled for this page.', 'live-support-tickets' ); ?>
			<?php endif; ?>
		</p>
		<?php
	}

	protected function wiki_is_agentic_primary( $post_id ) {
		return '0' !== (string) get_post_meta( $post_id, self::WIKI_META_AGENTIC_PRIMARY, true );
	}

	protected function wiki_is_admin_editor_screen() {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		return $screen && 'post' === $screen->base && self::WIKI_POST_TYPE === $screen->post_type;
	}

	function wiki_render_editor_styles() {
		if ( ! $this->wiki_is_admin_editor_screen() ) {
			return;
		}
		?>
		<style id="vws-wiki-agentic-editor-styles">
			.switch-agentic-markdown.active,
			.switch-agentic-markdown[aria-pressed="true"],
			#wp-content-wrap.markdown-active .switch-agentic-markdown {
				background: #f0f0f1;
				border-bottom-color: #f0f0f1;
				color: #1d2327;
			}

			.vws-agentic-tabs {
				display: flex;
				gap: 6px;
				margin: 0 0 12px;
			}

			.vws-agentic-pane[hidden],
			.vws-agentic-editor-panel[hidden] {
				display: none !important;
			}

			.vws-agentic-editor-panel {
				border: 1px solid #c3c4c7;
				background: #fff;
				padding: 12px;
				margin-top: 0;
			}

			.vws-agentic-editor-panel textarea,
			.vws-agentic-pane textarea {
				width: 100%;
				max-width: 100%;
				box-sizing: border-box;
			}

			.vws-agentic-primary-toggle {
				border: 1px solid #dcdcde;
				border-top: 0;
				background: #f6f7f7;
				padding: 10px 12px;
			}

			.vws-agentic-primary-toggle p {
				margin: 6px 0 0;
			}
		</style>
		<?php
	}

	function wiki_render_editor_ui() {
		if ( ! $this->wiki_is_admin_editor_screen() ) {
			return;
		}

		global $post;

		if ( ! $post || self::WIKI_POST_TYPE !== $post->post_type ) {
			return;
		}

		$config = array(
			'agenticPrimary'        => $this->wiki_is_agentic_primary( $post->ID ),
			'agenticContent'        => (string) get_post_meta( $post->ID, self::WIKI_META_CONTENT, true ),
			'agenticExcerpt'        => (string) get_post_meta( $post->ID, self::WIKI_META_EXCERPT, true ),
			'contentTabLabel'       => __( 'Markdown', 'live-support-tickets' ),
			'contentHeading'        => __( 'Agentic content markdown', 'live-support-tickets' ),
			'contentDescription'    => __( 'Use markdown for the support-facing version of this wiki page. In agentic-first mode, the normal WordPress content is cleared on save and the public page is rendered from this markdown.', 'live-support-tickets' ),
			'toggleLabel'           => __( 'Use agentic markdown and excerpt as the primary content for this wiki page.', 'live-support-tickets' ),
			'toggleDescription'     => __( 'Recommended for support wiki pages. Uncheck to keep separate regular WordPress content and excerpt fields for this post.', 'live-support-tickets' ),
			'excerptRegularLabel'   => __( 'Regular', 'live-support-tickets' ),
			'excerptAgenticLabel'   => __( 'Agentic', 'live-support-tickets' ),
			'excerptHeading'        => __( 'Agentic excerpt', 'live-support-tickets' ),
			'excerptDescription'    => __( 'Short support-facing summary. Keep it under 55 words.', 'live-support-tickets' ),
		);
		?>
		<script>
		(function() {
			if (window.vwsWikiEditorReady) {
				return;
			}
			window.vwsWikiEditorReady = true;

			const config = <?php echo wp_json_encode( $config ); ?>;
			const doc = document;
			const form = doc.getElementById('post');
			const contentWrap = doc.getElementById('wp-content-wrap');
			const contentTextarea = doc.getElementById('content');
			const regularEditorContainer = doc.getElementById('wp-content-editor-container');
			let primaryCheckbox = null;
			let showContentMode = function() {};
			let showExcerptMode = function() {};

			const setClassicEditorContent = function(value) {
				if (contentTextarea) {
					contentTextarea.value = value;
				}

				if (window.tinymce) {
					const editor = window.tinymce.get('content');
					if (editor) {
						editor.setContent(value);
					}
				}
			};

			const detectRegularMode = function(preferredMode) {
				if (preferredMode === 'html' || preferredMode === 'tmce') {
					return preferredMode;
				}

				if (contentWrap.classList.contains('html-active')) {
					return 'html';
				}

				if (contentWrap.classList.contains('tmce-active')) {
					return 'tmce';
				}

				const pressedButton = regularButtons.find(function(button) {
					return button.getAttribute('aria-pressed') === 'true';
				});

				if (pressedButton && pressedButton.id === 'content-html') {
					return 'html';
				}

				return 'tmce';
			};

			if (contentWrap && contentTextarea) {
				const tabs = contentWrap.querySelector('.wp-editor-tabs');
				const regularButtons = tabs ? Array.from(tabs.querySelectorAll('.wp-switch-editor')) : [];
				const agenticButton = doc.createElement('button');
				agenticButton.type = 'button';
				agenticButton.id = 'content-agentic-markdown';
				agenticButton.className = 'wp-switch-editor switch-agentic-markdown';
				agenticButton.textContent = config.contentTabLabel;

				const panel = doc.createElement('div');
				panel.id = 'vws-wiki-agentic-content-panel';
				panel.className = 'vws-agentic-editor-panel';
				panel.hidden = true;
				panel.innerHTML = '' +
					'<p><label for="vws_wiki_agentic_content_editor"><strong>' + config.contentHeading + '</strong></label></p>' +
					'<textarea id="vws_wiki_agentic_content_editor" name="vws_wiki_agentic_content" rows="16">' +
						(config.agenticContent || '').replace(/[&<>]/g, function(char) {
							return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[char];
						}) +
					'</textarea>' +
					'<p class="description">' + config.contentDescription + '</p>';

				const toggle = doc.createElement('div');
				toggle.className = 'vws-agentic-primary-toggle';
				toggle.innerHTML = '' +
					'<input type="hidden" name="vws_wiki_agentic_primary_present" value="1">' +
					'<label><input type="checkbox" id="vws_wiki_agentic_primary" name="vws_wiki_agentic_primary" value="1"' + (config.agenticPrimary ? ' checked' : '') + '> ' + config.toggleLabel + '</label>' +
					'<p class="description">' + config.toggleDescription + '</p>';

				primaryCheckbox = toggle.querySelector('input');
				contentWrap.insertAdjacentElement('afterend', panel);
				panel.insertAdjacentElement('afterend', toggle);

				if (tabs) {
					tabs.appendChild(agenticButton);
				}

				const preserveEditorViewport = function(callback) {
					const beforeTop = contentWrap.getBoundingClientRect().top;
					const beforeScrollY = window.pageYOffset || doc.documentElement.scrollTop || 0;

					callback();

					window.requestAnimationFrame(function() {
						const afterTop = contentWrap.getBoundingClientRect().top;
						const delta = afterTop - beforeTop;

						if (Math.abs(delta) > 1) {
							window.scrollTo(window.pageXOffset || 0, beforeScrollY + delta);
						}
					});
				};

				const setRegularButtonState = function(preferredMode) {
					const regularMode = detectRegularMode(preferredMode);
					contentWrap.classList.remove('tmce-active', 'html-active', 'markdown-active');
					contentWrap.classList.add(regularMode === 'html' ? 'html-active' : 'tmce-active');

					regularButtons.forEach(function(button) {
						button.setAttribute('aria-pressed', 'false');
						button.classList.remove('active');
					});

					const activeButton = regularMode === 'html' ? doc.getElementById('content-html') : doc.getElementById('content-tmce');
					if (activeButton) {
						activeButton.setAttribute('aria-pressed', 'true');
						activeButton.classList.add('active');
					}
				};

				const clearRegularButtonState = function() {
					regularButtons.forEach(function(button) {
						button.setAttribute('aria-pressed', 'false');
						button.classList.remove('active');
					});
				};

				showContentMode = function(mode) {
					const showAgentic = mode === 'agentic';
					preserveEditorViewport(function() {
						clearRegularButtonState();
						if (regularEditorContainer) {
							regularEditorContainer.style.display = showAgentic ? 'none' : '';
						}
						panel.hidden = !showAgentic;
						agenticButton.setAttribute('aria-pressed', showAgentic ? 'true' : 'false');
						agenticButton.classList.toggle('active', showAgentic);

						if (showAgentic) {
							contentWrap.classList.remove('tmce-active', 'html-active', 'markdown-active');
							contentWrap.classList.add('markdown-active');
						} else {
							setRegularButtonState(mode);
						}
					});
				};

				agenticButton.addEventListener('click', function() {
					showContentMode('agentic');
				});

				regularButtons.forEach(function(button) {
					button.addEventListener('click', function() {
						const regularMode = button.id === 'content-html' ? 'html' : 'tmce';
						window.setTimeout(function() {
							showContentMode(regularMode);
						}, 0);
					});
				});

				showContentMode(config.agenticPrimary ? 'agentic' : detectRegularMode());
			}

			const excerptBox = doc.getElementById('postexcerpt');
			if (excerptBox) {
				const inside = excerptBox.querySelector('.inside');
				if (inside && !inside.querySelector('.vws-agentic-tabs')) {
					const nodes = Array.from(inside.childNodes);
					const tabs = doc.createElement('div');
					tabs.className = 'vws-agentic-tabs';
					tabs.innerHTML = '' +
						'<button type="button" class="button button-secondary vws-excerpt-regular">' + config.excerptRegularLabel + '</button>' +
						'<button type="button" class="button button-secondary vws-excerpt-agentic">' + config.excerptAgenticLabel + '</button>';

					const regularPane = doc.createElement('div');
					regularPane.className = 'vws-agentic-pane';
					const agenticPane = doc.createElement('div');
					agenticPane.className = 'vws-agentic-pane';
					agenticPane.hidden = true;
					agenticPane.innerHTML = '' +
						'<p><label for="vws_wiki_agentic_excerpt_editor"><strong>' + config.excerptHeading + '</strong></label></p>' +
						'<textarea id="vws_wiki_agentic_excerpt_editor" name="vws_wiki_agentic_excerpt" rows="4">' +
							(config.agenticExcerpt || '').replace(/[&<>]/g, function(char) {
								return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[char];
							}) +
						'</textarea>' +
						'<p class="description">' + config.excerptDescription + '</p>';

					nodes.forEach(function(node) {
						regularPane.appendChild(node);
					});

					inside.innerHTML = '';
					inside.appendChild(tabs);
					inside.appendChild(regularPane);
					inside.appendChild(agenticPane);

					const regularButton = tabs.querySelector('.vws-excerpt-regular');
					const agenticButton = tabs.querySelector('.vws-excerpt-agentic');

					showExcerptMode = function(mode) {
						const showAgentic = mode === 'agentic';
						regularPane.hidden = showAgentic;
						agenticPane.hidden = !showAgentic;
						regularButton.classList.toggle('button-primary', !showAgentic);
						regularButton.classList.toggle('button-secondary', showAgentic);
						agenticButton.classList.toggle('button-primary', showAgentic);
						agenticButton.classList.toggle('button-secondary', !showAgentic);
					};

					regularButton.addEventListener('click', function() {
						showExcerptMode('regular');
					});
					agenticButton.addEventListener('click', function() {
						showExcerptMode('agentic');
					});

					showExcerptMode(config.agenticPrimary ? 'agentic' : 'regular');
				}
			}

			if (primaryCheckbox) {
				primaryCheckbox.addEventListener('change', function() {
					showContentMode(primaryCheckbox.checked ? 'agentic' : 'regular');
					showExcerptMode(primaryCheckbox.checked ? 'agentic' : 'regular');
				});
			}

			if (form) {
				form.addEventListener('submit', function() {
					if (!primaryCheckbox || !primaryCheckbox.checked) {
						return;
					}

					setClassicEditorContent('');

					const regularExcerpt = doc.getElementById('excerpt');
					const agenticExcerpt = doc.getElementById('vws_wiki_agentic_excerpt_editor');

					if (regularExcerpt && agenticExcerpt) {
						regularExcerpt.value = agenticExcerpt.value || '';
					}
				});
			}
		}());
		</script>
		<?php
	}

	function wiki_save_post( $post_id, $post ) {
		if ( ! $post || self::WIKI_POST_TYPE !== $post->post_type ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( empty( $_POST['vws_wiki_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vws_wiki_nonce'] ) ), 'vws_wiki_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$legacy_internal = (bool) get_post_meta( $post_id, self::WIKI_META_ACCESS, true );
		if ( $legacy_internal ) {
			$this->wiki_migrate_legacy_internal_post( $post_id );
			delete_post_meta( $post_id, self::WIKI_META_ACCESS );
		}

		$excerpt = isset( $_POST['vws_wiki_agentic_excerpt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['vws_wiki_agentic_excerpt'] ) ) : '';
		$excerpt = wp_trim_words( $excerpt, 55, '' );
		self::wiki_update_meta( $post_id, self::WIKI_META_EXCERPT, $excerpt );

		$content = isset( $_POST['vws_wiki_agentic_content'] ) ? wp_kses_post( wp_unslash( $_POST['vws_wiki_agentic_content'] ) ) : '';
		self::wiki_update_meta( $post_id, self::WIKI_META_CONTENT, $content );

		$agentic_primary = $this->wiki_is_agentic_primary( $post_id );
		if ( isset( $_POST['vws_wiki_agentic_primary_present'] ) ) {
			$agentic_primary = ! empty( $_POST['vws_wiki_agentic_primary'] );
			update_post_meta( $post_id, self::WIKI_META_AGENTIC_PRIMARY, $agentic_primary ? '1' : '0' );
		}

		if ( $agentic_primary ) {
			$this->wiki_sync_primary_content( $post_id, $excerpt );
		}
	}

	protected function wiki_sync_primary_content( $post_id, $excerpt ) {
		static $syncing = false;

		if ( $syncing ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post || self::WIKI_POST_TYPE !== $post->post_type ) {
			return;
		}

		$updates = array(
			'ID' => $post_id,
		);
		$needs_update = false;

		if ( '' !== (string) $post->post_content ) {
			$updates['post_content'] = '';
			$needs_update = true;
		}

		if ( (string) $post->post_excerpt !== (string) $excerpt ) {
			$updates['post_excerpt'] = $excerpt;
			$needs_update = true;
		}

		if ( ! $needs_update ) {
			return;
		}

		$syncing = true;
		wp_update_post( wp_slash( $updates ) );
		$syncing = false;
	}

	static function wiki_update_meta( $post_id, $key, $value ) {
		if ( '' === (string) $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}

	protected function wiki_migrate_legacy_internal_post( $post_id ) {
		static $migrating = false;

		if ( $migrating ) {
			return;
		}

		$post = get_post( $post_id );
		if ( ! $post || self::WIKI_POST_TYPE !== $post->post_type || 'private' === $post->post_status ) {
			return;
		}

		$migrating = true;
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => 'private',
			)
		);
		$migrating = false;
	}

	function wiki_template_redirect() {
		if ( get_query_var( 'vws_wiki_root' ) ) {
			status_header( 200 );
		}

		if ( get_query_var( 'vws_wiki_md_root' ) ) {
			$this->wiki_render_markdown_root_endpoint();
			exit;
		}

		if ( get_query_var( 'vws_wiki_md_category' ) ) {
			$this->wiki_render_markdown_category_endpoint();
			exit;
		}

		if ( get_query_var( 'vws_wiki_md' ) ) {
			$this->wiki_render_markdown_endpoint();
			exit;
		}

		if ( ! is_singular( self::WIKI_POST_TYPE ) ) {
			return;
		}
		if ( ! self::wiki_can_access_post( get_queried_object_id() ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	function wiki_pre_handle_404( $preempt, $query ) {
		if ( $query instanceof \WP_Query && $query->get( 'vws_wiki_root' ) ) {
			return true;
		}

		return $preempt;
	}

	function wiki_filter_public_queries( $query ) {
		if ( is_admin() || ! $query instanceof \WP_Query ) {
			return;
		}

		$can_edit_pages = current_user_can( 'edit_pages' );

		if ( $query->get( 'vws_wiki_root' ) ) {
			$query->set( 'post_type', self::WIKI_POST_TYPE );
			$query->set( 'post_parent', 0 );
			$query->set( 'orderby', array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
			$query->set( 'order', 'ASC' );
			$meta_query = (array) $query->get( 'meta_query' );
			$meta_query[] = self::wiki_public_meta_query_clause();
			$query->set( 'meta_query', $meta_query );
		}

		if ( $query->get( 'vws_wiki_category' ) ) {
			$query->set( 'post_type', self::WIKI_POST_TYPE );
		}

		$post_type = $query->get( 'post_type' );
		$is_wiki_archive = $query->is_main_query() && ( $query->is_category() || $query->is_tag() );
		if ( $is_wiki_archive ) {
			if ( empty( $post_type ) ) {
				$query->set( 'post_type', array( 'post', self::WIKI_POST_TYPE ) );
				$post_type = $query->get( 'post_type' );
			} elseif ( is_array( $post_type ) && ! in_array( self::WIKI_POST_TYPE, $post_type, true ) ) {
				$post_type[] = self::WIKI_POST_TYPE;
				$query->set( 'post_type', array_values( array_unique( $post_type ) ) );
				$post_type = $query->get( 'post_type' );
			} elseif ( is_string( $post_type ) && self::WIKI_POST_TYPE !== $post_type ) {
				$query->set( 'post_type', array( $post_type, self::WIKI_POST_TYPE ) );
				$post_type = $query->get( 'post_type' );
			}
		}

		$is_wiki = self::WIKI_POST_TYPE === $post_type || ( is_array( $post_type ) && in_array( self::WIKI_POST_TYPE, $post_type, true ) );
		if ( ! $is_wiki && ! is_post_type_archive( self::WIKI_POST_TYPE ) && ! is_singular( self::WIKI_POST_TYPE ) && ! $is_wiki_archive ) {
			return;
		}

		if ( $can_edit_pages ) {
			return;
		}

		$meta_query = (array) $query->get( 'meta_query' );
		$meta_query[] = self::wiki_public_meta_query_clause();
		$query->set( 'meta_query', $meta_query );
	}

	function wiki_filter_rest_query( $args, $request ) {
		unset( $request );
		if ( current_user_can( 'edit_pages' ) ) {
			return $args;
		}
		if ( empty( $args['meta_query'] ) || ! is_array( $args['meta_query'] ) ) {
			$args['meta_query'] = array();
		}
		$args['meta_query'][] = self::wiki_public_meta_query_clause();
		return $args;
	}

	function wiki_the_content( $content ) {
		if ( ! is_singular( self::WIKI_POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id = get_the_ID();
		if ( ! self::wiki_can_access_post( $post_id ) ) {
			return '';
		}

		$body = trim( (string) $content );
		if ( '' === wp_strip_all_tags( $body ) ) {
			$agentic = trim( (string) get_post_meta( $post_id, self::WIKI_META_CONTENT, true ) );
			if ( '' !== $agentic ) {
				$body = $this->wiki_render_markdown( $agentic );
			}
		}
		$body = $this->wiki_enhance_rendered_html( $body );
		$body = $this->wiki_expand_short_table_url_links( $body );

		return $this->wiki_render_search_interface( 'page' ) . $this->wiki_render_breadcrumbs( $post_id ) . '<div class="vws-wiki-content vws-markdown">' . $body . '</div>' . $this->wiki_render_children( $post_id ) . $this->wiki_render_excerpt_section( $post_id );
	}

	function wiki_filter_allowed_html( $tags, $context ) {
		if ( 'post' !== $context || ! is_array( $tags ) ) {
			return $tags;
		}

		$main_tags = array( 'a', 'article', 'blockquote', 'code', 'div', 'figcaption', 'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'img', 'li', 'ol', 'p', 'pre', 'section', 'span', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul' );
		foreach ( $main_tags as $tag ) {
			if ( empty( $tags[ $tag ] ) || ! is_array( $tags[ $tag ] ) ) {
				$tags[ $tag ] = array();
			}
			$tags[ $tag ]['class'] = true;
			$tags[ $tag ]['style'] = true;
		}

		return $tags;
	}

	function wiki_archive_description( $description ) {
		if ( ! $this->wiki_should_render_search_ui() || ! is_main_query() ) {
			return $description;
		}

		if ( get_query_var( 'vws_wiki_root' ) ) {
			return $this->wiki_render_search_interface( 'archive' ) . $this->wiki_render_root_archive_intro();
		}

		if ( $this->wiki_is_special_category_archive() ) {
			return $this->wiki_render_search_interface( 'archive' ) . $this->wiki_render_special_category_archive_intro();
		}

		return $this->wiki_render_search_interface( 'archive' ) . $description;
	}

	function wiki_archive_title( $title ) {
		if ( get_query_var( 'vws_wiki_root' ) ) {
			return __( 'Support Wiki', 'live-support-tickets' );
		}

		if ( ! $this->wiki_is_special_category_archive() ) {
			return $title;
		}

		$term = $this->wiki_get_current_category_term();
		if ( ! $term ) {
			return $title;
		}

		return sprintf( /* translators: %s: term. */ __( 'Wiki Category: %s', 'live-support-tickets' ), $term->name );
	}

	function wiki_redirect_canonical( $redirect_url, $requested_url ) {
		unset( $requested_url );
		if ( get_query_var( 'vws_wiki_root' ) || get_query_var( 'vws_wiki_md_root' ) || get_query_var( 'vws_wiki_category' ) || get_query_var( 'vws_wiki_md_category' ) ) {
			return false;
		}

		return $redirect_url;
	}

	function wiki_term_link( $termlink, $term, $taxonomy ) {
		if ( is_admin() || 'category' !== $taxonomy || ! $term instanceof \WP_Term ) {
			return $termlink;
		}

		$post = get_post();
		if ( ! $post || self::WIKI_POST_TYPE !== $post->post_type ) {
			return $termlink;
		}

		$special_url = self::wiki_category_url( $term );
		return $special_url ? $special_url : $termlink;
	}

	function wiki_markdown_shortcode( $atts = array(), $content = null ) {
		$atts = shortcode_atts(
			array(
				'class' => 'vws-markdown',
			),
			$atts,
			'videowhisper_support_markdown'
		);

		$class = $this->wiki_sanitize_class_list( (string) $atts['class'] );
		if ( ! $class ) {
			$class = 'vws-markdown';
		}

		return '<div class="' . esc_attr( $class ) . '">' . $this->wiki_render_markdown( $content ) . '</div>';
	}

	protected function wiki_render_breadcrumbs( $post_id ) {
		$ancestors = array_reverse( get_post_ancestors( $post_id ) );
		if ( empty( $ancestors ) ) {
			return '';
		}

		$parts = array();
		foreach ( $ancestors as $ancestor_id ) {
			if ( ! self::wiki_can_access_post( $ancestor_id ) ) {
				continue;
			}
			$parts[] = '<a class="section" href="' . esc_url( get_permalink( $ancestor_id ) ) . '">' . esc_html( get_the_title( $ancestor_id ) ) . '</a>';
		}

		if ( empty( $parts ) ) {
			return '';
		}

		$parts[] = '<span class="active section">' . esc_html( get_the_title( $post_id ) ) . '</span>';

		return '<nav class="ui breadcrumb vws-wiki-breadcrumbs" aria-label="' . esc_attr__( 'Wiki breadcrumbs', 'live-support-tickets' ) . '">' . implode( '<span class="divider">/</span>', $parts ) . '</nav>';
	}

	protected function wiki_render_children( $post_id ) {
		$children = self::wiki_get_children( $post_id, current_user_can( 'edit_pages' ) );
		if ( empty( $children ) ) {
			return '';
		}

		return $this->wiki_render_item_cards( $children, __( 'More In This Section', 'live-support-tickets' ), 'children' );
	}

	protected function wiki_render_item_cards( $items, $heading = '', $context = 'cards' ) {
		if ( empty( $items ) || ! is_array( $items ) ) {
			return '';
		}

		$html = '<section class="vws-wiki-card-section vws-wiki-card-section-' . esc_attr( $context ) . '">';
		if ( '' !== $heading ) {
			$html .= '<h2 class="ui header">' . esc_html( $heading ) . '</h2>';
		}
		$html .= '<div class="vws-wiki-card-grid">';

		foreach ( $items as $item ) {
			$is_internal = self::wiki_item_is_restricted( $item );
			$status_label = self::wiki_item_status_label( $item );
			$classes = 'vws-wiki-card' . ( $is_internal ? ' vws-wiki-card-internal' : '' );
			$html .= '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( $item['url'] ?? '' ) . '">';
			$html .= '<span class="vws-wiki-card-title">' . esc_html( $item['title'] ?? '' ) . '</span>';
			if ( $is_internal && '' !== $status_label ) {
				$html .= '<span class="vws-wiki-card-label">' . esc_html( $status_label ) . '</span>';
			}

			if ( ! empty( $item['breadcrumb_items'] ) && is_array( $item['breadcrumb_items'] ) ) {
				$crumbs = array();
				foreach ( $item['breadcrumb_items'] as $crumb ) {
					if ( intval( $crumb['id'] ?? 0 ) === intval( $item['id'] ?? 0 ) ) {
						continue;
					}
					$crumbs[] = esc_html( $crumb['title'] ?? '' );
				}
				if ( ! empty( $crumbs ) ) {
					$html .= '<span class="vws-wiki-card-path">' . implode( ' / ', $crumbs ) . '</span>';
				}
			}

			if ( ! empty( $item['excerpt'] ) ) {
				$html .= '<span class="vws-wiki-card-excerpt">' . esc_html( $item['excerpt'] ) . '</span>';
			}
			if ( ! empty( $item['public_children'] ) || ! empty( $item['internal_children'] ) ) {
				$count = current_user_can( 'edit_pages' )
					? sprintf( /* translators: %1$d: public children, %2$d: internal children. */ __( '%1$d public, %2$d internal subitems', 'live-support-tickets' ), intval( $item['public_children'] ?? 0 ), intval( $item['internal_children'] ?? 0 ) )
					: sprintf( /* translators: %d: public children. */ _n( '%d subitem', '%d subitems', intval( $item['public_children'] ?? 0 ), 'live-support-tickets' ), intval( $item['public_children'] ?? 0 ) );
				$html .= '<span class="vws-wiki-card-count">' . esc_html( $count ) . '</span>';
			}
			$html .= '</a>';
		}

		$html .= '</div></section>';
		return $html;
	}

	static function wiki_post_is_restricted( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return false;
		}

		return 'private' === $post->post_status || (bool) get_post_meta( $post->ID, self::WIKI_META_ACCESS, true );
	}

	static function wiki_item_is_restricted( $item ) {
		return ! empty( $item['private'] ) || ! empty( $item['internal'] ) || 'private' === ( $item['post_status'] ?? '' );
	}

	static function wiki_item_status_label( $item ) {
		$status = (string) ( $item['post_status'] ?? '' );
		if ( '' !== $status && 'publish' !== $status ) {
			$status_object = get_post_status_object( $status );
			return $status_object ? $status_object->label : ucfirst( $status );
		}

		return ! empty( $item['internal'] ) ? __( 'Internal', 'live-support-tickets' ) : '';
	}

	static function wiki_can_access_post( $post_id, $admin = null ) {
		$post = get_post( $post_id );
		if ( ! $post || self::WIKI_POST_TYPE !== $post->post_type ) {
			return false;
		}
		if ( null === $admin ) {
			$admin = current_user_can( 'edit_pages' );
		}
		if ( true === $admin ) {
			return true;
		}
		if ( 'token' === $admin ) {
			return in_array( $post->post_status, array( 'publish', 'private' ), true );
		}
		if ( 'publish' !== $post->post_status ) {
			return false;
		}
		return ! self::wiki_post_is_restricted( $post );
	}

	static function wiki_get_children( $parent_id, $admin = false ) {
		$query = new \WP_Query(
			array(
				'post_type'      => self::WIKI_POST_TYPE,
				'post_parent'    => absint( $parent_id ),
				'post_status'    => true === $admin ? array( 'publish', 'private', 'draft', 'pending' ) : ( 'token' === $admin ? array( 'publish', 'private' ) : array( 'publish' ) ),
				'posts_per_page' => 50,
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! self::wiki_can_access_post( $post->ID, $admin ) ) {
				continue;
			}
			$items[] = self::wiki_format_item( $post, $admin );
		}
		wp_reset_postdata();

		return $items;
	}

	static function wiki_format_item( $post, $admin = false ) {
		$post = get_post( $post );
		$excerpt = trim( (string) get_post_meta( $post->ID, self::WIKI_META_EXCERPT, true ) );
		if ( '' === $excerpt ) {
			$excerpt = trim( (string) $post->post_excerpt );
		}
		if ( '' === $excerpt ) {
			$excerpt = wp_trim_words( wp_strip_all_tags( $post->post_content ), 55, '' );
		}
		$public_children   = self::wiki_count_children( $post->ID, false );
		$internal_children = $admin ? self::wiki_count_children( $post->ID, true ) : 0;
		$is_internal       = self::wiki_post_is_restricted( $post );
		$is_legacy_internal = (bool) get_post_meta( $post->ID, self::WIKI_META_ACCESS, true );
		$is_private        = 'private' === $post->post_status;

		return array(
			'id'                => intval( $post->ID ),
			'title'             => get_the_title( $post ),
			'url'               => get_permalink( $post ),
			'excerpt'           => wp_trim_words( $excerpt, 55, '' ),
			'internal'          => $is_internal,
			'legacy_internal'   => $is_legacy_internal,
			'private'           => $is_private,
			'post_status'       => $post->post_status,
			'breadcrumbs'       => self::wiki_breadcrumb_labels( $post->ID, $admin ),
			'breadcrumb_items'  => self::wiki_breadcrumb_items( $post->ID, $admin ),
			'public_children'   => $public_children,
			'internal_children' => $internal_children,
		);
	}

	static function wiki_count_children( $parent_id, $internal = false ) {
		$query = new \WP_Query(
			array(
				'post_type'      => self::WIKI_POST_TYPE,
				'post_parent'    => absint( $parent_id ),
				'post_status'    => array( 'publish', 'private' ),
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$count = 0;
		foreach ( $query->posts as $child_id ) {
			$restricted = self::wiki_post_is_restricted( $child_id );
			if ( $internal ? $restricted : ! $restricted ) {
				$count++;
			}
		}

		return $count;
	}

	static function wiki_public_meta_query_clause() {
		return array(
			'relation' => 'OR',
			array(
				'key'     => self::WIKI_META_ACCESS,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::WIKI_META_ACCESS,
				'value'   => '1',
				'compare' => '!=',
			),
		);
	}

	static function wiki_breadcrumb_labels( $post_id, $admin = false ) {
		$labels = array();
		foreach ( array_reverse( get_post_ancestors( $post_id ) ) as $ancestor_id ) {
			if ( self::wiki_can_access_post( $ancestor_id, $admin ) ) {
				$labels[] = get_the_title( $ancestor_id );
			}
		}
		$labels[] = get_the_title( $post_id );
		return $labels;
	}

	static function wiki_breadcrumb_items( $post_id, $admin = false ) {
		$items = array();
		foreach ( array_reverse( get_post_ancestors( $post_id ) ) as $ancestor_id ) {
			if ( self::wiki_can_access_post( $ancestor_id, $admin ) ) {
				$items[] = array(
					'id'    => intval( $ancestor_id ),
					'title' => get_the_title( $ancestor_id ),
					'url'   => get_permalink( $ancestor_id ),
				);
			}
		}
		$items[] = array(
			'id'    => intval( $post_id ),
			'title' => get_the_title( $post_id ),
			'url'   => get_permalink( $post_id ),
		);
		return $items;
	}

	static function wiki_term_path( $term ) {
		$term = get_term( $term, 'category' );
		if ( ! $term || is_wp_error( $term ) ) {
			return '';
		}

		$slugs     = array();
		$ancestors = array_reverse( get_ancestors( $term->term_id, 'category', 'taxonomy' ) );
		foreach ( $ancestors as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, 'category' );
			if ( $ancestor && ! is_wp_error( $ancestor ) ) {
				$slugs[] = $ancestor->slug;
			}
		}
		$slugs[] = $term->slug;

		return trim( implode( '/', array_filter( $slugs ) ), '/' );
	}

	static function wiki_category_url( $term ) {
		$path = self::wiki_term_path( $term );
		return $path ? home_url( '/' . self::WIKI_CATEGORY_ROUTE . '/' . $path . '/' ) : '';
	}

	static function wiki_markdown_category_url( $term ) {
		$path = self::wiki_term_path( $term );
		return $path ? home_url( '/' . self::WIKI_MD_CATEGORY_ROUTE . '/' . $path . '/' ) : '';
	}

	protected function wiki_is_special_category_archive() {
		return (bool) get_query_var( 'vws_wiki_category' );
	}

	protected function wiki_get_current_category_term() {
		$term = get_queried_object();
		if ( $term instanceof \WP_Term && 'category' === $term->taxonomy ) {
			return $term;
		}

		$path = trim( (string) get_query_var( 'category_name' ), '/' );
		if ( '' === $path ) {
			return null;
		}

		$term = get_category_by_path( $path, false );
		return $term instanceof \WP_Term ? $term : null;
	}

	protected function wiki_get_category_items( $term, $admin = false ) {
		$term = get_term( $term, 'category' );
		if ( ! $term || is_wp_error( $term ) ) {
			return array();
		}

		$query = new \WP_Query(
			array(
				'post_type'      => self::WIKI_POST_TYPE,
				'post_status'    => true === $admin ? array( 'publish', 'private', 'draft', 'pending' ) : ( 'token' === $admin ? array( 'publish', 'private' ) : array( 'publish' ) ),
				'posts_per_page' => 200,
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'tax_query'      => array(
					array(
						'taxonomy'         => 'category',
						'field'            => 'term_id',
						'terms'            => array( intval( $term->term_id ) ),
						'include_children' => true,
					),
				),
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( self::wiki_can_access_post( $post->ID, $admin ) ) {
				$items[] = $this->wiki_prepare_site_manager_item( self::wiki_format_item( $post, $admin ) );
			}
		}
		wp_reset_postdata();

		return $items;
	}

	protected function wiki_get_top_level_items( $admin = false ) {
		$query = new \WP_Query(
			array(
				'post_type'      => self::WIKI_POST_TYPE,
				'post_parent'    => 0,
				'post_status'    => true === $admin ? array( 'publish', 'private', 'draft', 'pending' ) : ( 'token' === $admin ? array( 'publish', 'private' ) : array( 'publish' ) ),
				'posts_per_page' => 200,
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( self::wiki_can_access_post( $post->ID, $admin ) ) {
				$items[] = self::wiki_format_item( $post, $admin );
			}
		}
		wp_reset_postdata();

		return $items;
	}

	protected function wiki_render_root_archive_intro() {
		$items = $this->wiki_get_top_level_items( current_user_can( 'edit_pages' ) );
		$html  = '<div class="vws-wiki-archive-intro">';
		$html .= '<p>' . esc_html__( 'Browse top-level wiki pages and drill into each section for support details, product context, and internal notes when available to your role.', 'live-support-tickets' ) . '</p>';

		if ( empty( $items ) ) {
			$html .= '<div class="vws-wiki-empty">' . esc_html__( 'No public wiki pages are available yet.', 'live-support-tickets' ) . '</div>';
		} else {
			$html .= $this->wiki_render_item_cards( $items, __( 'Top Wiki Pages', 'live-support-tickets' ), 'top' );
		}

		if ( ! empty( self::getOptions()['wikiAgenticBrowsing'] ) ) {
			$md_url = home_url( '/' . self::WIKI_MD_ROUTE . '/' );
			$html .= '<p class="vws-wiki-agentic-link"><a class="ui tiny basic button" href="' . esc_url( $md_url ) . '">' . esc_html__( 'Agentic Markdown Index', 'live-support-tickets' ) . '</a></p>';
		}

		$html .= '</div>';
		return $html;
	}

	protected function wiki_render_special_category_archive_intro() {
		$term = $this->wiki_get_current_category_term();
		if ( ! $term ) {
			return '';
		}

		$description = trim( wp_strip_all_tags( (string) term_description( $term ) ) );
		$html        = '<div class="ui segment vws-wiki-archive-intro">';
		if ( '' !== $description ) {
			$html .= '<p>' . esc_html( $description ) . '</p>';
		}

		if ( ! empty( self::getOptions()['wikiAgenticBrowsing'] ) ) {
			$md_url = self::wiki_markdown_category_url( $term );
			if ( $md_url ) {
				$html .= '<p class="vws-wiki-agentic-link"><a class="ui tiny basic button" href="' . esc_url( $md_url ) . '">' . esc_html__( 'Agentic Markdown Category', 'live-support-tickets' ) . '</a></p>';
			}
		}

		$html .= '</div>';
		return $html;
	}

	function wiki_archive_card_meta( $post_id, $format, $mode ) {
		unset( $format, $mode );
		if ( ! $this->wiki_is_special_category_archive() || self::WIKI_POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		$items = self::wiki_breadcrumb_items( $post_id, current_user_can( 'edit_pages' ) );
		if ( count( $items ) < 2 ) {
			return;
		}

		$crumbs = array();
		foreach ( $items as $item ) {
			if ( intval( $item['id'] ?? 0 ) === intval( $post_id ) ) {
				continue;
			}
			$crumbs[] = '<a class="section" href="' . esc_url( $item['url'] ?? '' ) . '">' . esc_html( $item['title'] ?? '' ) . '</a>';
		}

		if ( empty( $crumbs ) ) {
			return;
		}

		echo '<div class="ui mini breadcrumb vws-wiki-archive-card-breadcrumbs">' . implode( '<span class="divider">/</span>', $crumbs ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	function wiki_rest_search( \WP_REST_Request $request ) {
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$page   = max( 1, absint( $request->get_param( 'page' ) ?: 1 ) );
		$admin  = current_user_can( 'edit_pages' );

		$query = new \WP_Query(
			array(
				'post_type'      => self::WIKI_POST_TYPE,
				'post_status'    => $admin ? array( 'publish', 'private', 'draft', 'pending' ) : array( 'publish' ),
				's'              => $search,
				'posts_per_page' => 20,
				'paged'          => $page,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( self::wiki_can_access_post( $post->ID, $admin ) ) {
				$item = self::wiki_format_item( $post, $admin );
				$item['agentic_content'] = (string) get_post_meta( $post->ID, self::WIKI_META_CONTENT, true );
				$items[] = $item;
			}
		}

		return rest_ensure_response(
			array(
				'items'       => $items,
				'total'       => intval( $query->found_posts ),
				'total_pages' => intval( $query->max_num_pages ),
			)
		);
	}

	function wiki_site_manager_allowed_types( $types, $settings ) {
		unset( $settings );
		$types[] = self::WIKI_POST_TYPE;
		return array_values( array_unique( array_map( 'sanitize_key', $types ) ) );
	}

	function wiki_site_manager_context( $context ) {
		$context = is_array( $context ) ? $context : array();
		$admin   = current_user_can( 'edit_pages' );

		$query = new \WP_Query(
			array(
				'post_type'      => self::WIKI_POST_TYPE,
				'post_parent'    => 0,
				'post_status'    => $admin ? array( 'publish', 'private', 'draft', 'pending' ) : array( 'publish' ),
				'posts_per_page' => 20,
				'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( self::wiki_can_access_post( $post->ID, $admin ) ) {
				$items[] = self::wiki_format_item( $post, $admin );
			}
		}

		$context['support_wiki'] = array(
			'post_type'    => self::WIKI_POST_TYPE,
			'rewrite_slug' => sanitize_title( self::getOptions()['wikiSlug'] ?? 'support-wiki' ),
			'access'       => $admin ? 'admin' : 'public',
			'top_items'    => $items,
			'instructions' => __( 'Use the support wiki for progressive CRM/business context. Start with top_items, then retrieve specific vws_wiki content by title/search/id when a support answer needs detail.', 'live-support-tickets' ),
		);

		return $context;
	}

	function wiki_site_manager_content_response( $response, $handler, $request ) {
		unset( $handler );
		if ( ! $request instanceof \WP_REST_Request || is_wp_error( $response ) || ! $response instanceof \WP_REST_Response ) {
			return $response;
		}
		$route = (string) $request->get_route();
		if ( 0 !== strpos( $route, '/videowhisper-site-manager/v1/content' ) && '/videowhisper-site-manager/v1/mcp' !== $route ) {
			return $response;
		}

		$data = $response->get_data();
		if ( '/videowhisper-site-manager/v1/mcp' === $route && ! empty( $data['result']['content'][0]['text'] ) ) {
			$decoded = json_decode( $data['result']['content'][0]['text'], true );
			if ( is_array( $decoded ) ) {
				$decoded = $this->wiki_append_to_payload( $decoded );
				$data['result']['content'][0]['text'] = wp_json_encode( $decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			}
		} elseif ( is_array( $data ) ) {
			$data = $this->wiki_append_to_payload( $data );
		}

		$response->set_data( $data );
		return $response;
	}

	protected function wiki_append_to_payload( array $payload ) {
		if ( $this->wiki_payload_is_record( $payload ) ) {
			return $this->wiki_append_to_record( $payload );
		}
		foreach ( array( 'post', 'current' ) as $key ) {
			if ( isset( $payload[ $key ] ) && is_array( $payload[ $key ] ) && $this->wiki_payload_is_record( $payload[ $key ] ) ) {
				$payload[ $key ] = $this->wiki_append_to_record( $payload[ $key ] );
			}
		}
		if ( isset( $payload['items'] ) && is_array( $payload['items'] ) ) {
			foreach ( $payload['items'] as $index => $item ) {
				if ( is_array( $item ) && $this->wiki_payload_is_record( $item ) ) {
					$payload['items'][ $index ] = $this->wiki_append_to_record( $item );
				}
			}
		}
		return $payload;
	}

	protected function wiki_payload_is_record( array $record ) {
		return ! empty( $record['id'] ) && ( $record['type'] ?? '' ) === self::WIKI_POST_TYPE;
	}

	protected function wiki_append_to_record( array $record ) {
		$post_id = absint( $record['id'] ?? 0 );
		if ( ! $post_id ) {
			return $record;
		}
		$record['wiki_internal'] = self::wiki_post_is_restricted( $post_id );
		$record['wiki_breadcrumbs'] = self::wiki_breadcrumb_labels( $post_id, current_user_can( 'edit_pages' ) );
		$record['wiki_breadcrumb_items'] = self::wiki_breadcrumb_items( $post_id, current_user_can( 'edit_pages' ) );
		$record['wiki_sub_items'] = self::wiki_get_children( $post_id, current_user_can( 'edit_pages' ) );
		$record['wiki_public_subitem_count'] = self::wiki_count_children( $post_id, false );
		$record['wiki_internal_subitem_count'] = current_user_can( 'edit_pages' ) ? self::wiki_count_children( $post_id, true ) : 0;
		return $this->wiki_prepare_site_manager_item( $record );
	}

	protected function wiki_prepare_site_manager_item( array $record ) {
		$internal = ! empty( $record['wiki_internal'] ) || ! empty( $record['internal'] ) || ! empty( $record['private'] ) || 'private' === ( $record['post_status'] ?? '' );
		if ( $internal ) {
			unset( $record['url'], $record['url_markdown'] );
			return $record;
		}

		$post_id = absint( $record['id'] ?? 0 );
		if ( $post_id > 0 ) {
			$record['url'] = get_permalink( $post_id );
			if ( ! empty( self::getOptions()['wikiAgenticBrowsing'] ) ) {
				$markdown_url = self::wiki_markdown_endpoint_url( $post_id );
				if ( $markdown_url ) {
					$record['url_markdown'] = $markdown_url;
				}
			}
		}

		return $record;
	}

	protected function wiki_render_markdown( $markdown ) {
		$this->wiki_enqueue_markdown_styles();

		$markdown     = $this->wiki_normalize_markdown_content( (string) $markdown );
		$lines        = explode( "\n", $markdown );
		$html         = array();
		$paragraph    = array();
		$list         = '';
		$table_header = array();
		$table_rows   = array();
		$in_code      = false;
		$code         = array();

		$flush_paragraph = function() use ( &$html, &$paragraph ) {
			if ( empty( $paragraph ) ) {
				return;
			}
			$html[]    = '<p class="vws-wiki-paragraph">' . $this->wiki_render_markdown_inline( implode( ' ', $paragraph ) ) . '</p>';
			$paragraph = array();
		};

		$close_list = function() use ( &$html, &$list ) {
			if ( '' === $list ) {
				return;
			}
			$html[] = '</' . $list . '>';
			$list   = '';
		};

		$flush_table = function() use ( &$html, &$table_header, &$table_rows ) {
			if ( empty( $table_header ) ) {
				return;
			}

			$html[] = '<table class="ui table vws-wiki-table">';
			$html[] = '<thead><tr>';
			foreach ( $table_header as $cell ) {
				$html[] = '<th scope="col">' . $this->wiki_render_markdown_inline( $cell ) . '</th>';
			}
			$html[] = '</tr></thead>';

			if ( ! empty( $table_rows ) ) {
				$html[] = '<tbody>';
				foreach ( $table_rows as $row ) {
					$html[] = '<tr>';
					foreach ( $row as $cell ) {
						$html[] = '<td>' . $this->wiki_render_markdown_table_cell( $cell ) . '</td>';
					}
					$html[] = '</tr>';
				}
				$html[] = '</tbody>';
			}

			$html[]       = '</table>';
			$table_header = array();
			$table_rows   = array();
		};

		foreach ( $lines as $line ) {
			if ( preg_match( '/^\s*```/', $line ) ) {
				if ( $in_code ) {
					$html[]  = '<pre class="ui segment vws-wiki-code"><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
					$code    = array();
					$in_code = false;
				} else {
					$flush_paragraph();
					$close_list();
					$flush_table();
					$in_code = true;
				}
				continue;
			}
			if ( $in_code ) {
				$code[] = $line;
				continue;
			}

			$trimmed = trim( $line );
			if ( '' === $trimmed ) {
				$flush_paragraph();
				$close_list();
				$flush_table();
				continue;
			}
			if ( preg_match( '/^(?:-{3,}|\*{3,}|_{3,}|\x{2013}{3,}|\x{2014}{1,})$/u', $trimmed ) ) {
				$flush_paragraph();
				$close_list();
				$flush_table();
				$html[] = '<hr class="ui divider" />';
				continue;
			}
			if ( preg_match( '/^(#{1,6})\s+(.+)$/', $trimmed, $matches ) ) {
				$flush_paragraph();
				$close_list();
				$flush_table();
				$level  = strlen( $matches[1] );
				$html[] = '<h' . $level . ' class="ui header">' . $this->wiki_render_markdown_inline( $matches[2] ) . '</h' . $level . '>';
				continue;
			}
			if ( preg_match( '/^>\s?(.*)$/', $trimmed, $matches ) ) {
				$flush_paragraph();
				$close_list();
				$flush_table();
				$quote = trim( $matches[1] );
				if ( preg_match( '/^(.+?)\s+(?:--|\x{2013}|\x{2014})\s+(.+)$/u', $quote, $quote_matches ) ) {
					$html[] = '<blockquote class="ui message vws-wiki-quote"><p class="vws-wiki-paragraph">' . $this->wiki_render_markdown_inline( $quote_matches[1] ) . '</p><cite>' . $this->wiki_render_markdown_inline( $quote_matches[2] ) . '</cite></blockquote>';
				} elseif ( preg_match( '/^(?:--|\x{2013}|\x{2014})\s+(.+)$/u', $quote, $quote_matches ) ) {
					$html[] = '<blockquote class="ui message vws-wiki-quote"><cite>' . $this->wiki_render_markdown_inline( $quote_matches[1] ) . '</cite></blockquote>';
				} else {
					$html[] = '<blockquote class="ui message vws-wiki-quote"><p class="vws-wiki-paragraph">' . $this->wiki_render_markdown_inline( $quote ) . '</p></blockquote>';
				}
				continue;
			}
			if ( preg_match( '/^!\[([^\]]*)\]\(((?:https?:\/\/|\/|\.\/|\.\.\/)[^)\s]+)(?:\s+"([^"]*)")?\)$/', $trimmed, $matches ) ) {
				$flush_paragraph();
				$close_list();
				$flush_table();
				$html[] = $this->wiki_render_markdown_image_figure( $matches[1], $matches[2], $matches[3] ?? '' );
				continue;
			}
			if ( preg_match( '/^[-*+]\s+(.+)$/', $trimmed, $matches ) ) {
				$flush_paragraph();
				$flush_table();
				if ( 'ul' !== $list ) {
					$close_list();
					$html[] = '<ul class="ui list">';
					$list   = 'ul';
				}
				$html[] = '<li>' . $this->wiki_render_markdown_inline( $matches[1] ) . '</li>';
				continue;
			}
			if ( preg_match( '/^\d+\.\s+(.+)$/', $trimmed, $matches ) ) {
				$flush_paragraph();
				$flush_table();
				if ( 'ol' !== $list ) {
					$close_list();
					$html[] = '<ol class="ui list">';
					$list   = 'ol';
				}
				$html[] = '<li>' . $this->wiki_render_markdown_inline( $matches[1] ) . '</li>';
				continue;
			}
			if ( $this->wiki_is_markdown_table_row( $trimmed ) ) {
				$flush_paragraph();
				$close_list();
				$cells = $this->wiki_parse_markdown_table_row( $trimmed );

				if ( empty( $table_header ) ) {
					$table_header = $cells;
					continue;
				}
				if ( $this->wiki_is_markdown_table_separator_row( $trimmed ) ) {
					continue;
				}

				$table_rows[] = $cells;
				continue;
			}

			$flush_table();
			$close_list();
			$paragraph[] = $trimmed;
		}

		if ( $in_code ) {
			$html[] = '<pre class="ui segment vws-wiki-code"><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
		}
		$flush_paragraph();
		$close_list();
		$flush_table();

		return wp_kses( implode( "\n", $html ), $this->wiki_markdown_allowed_html() );
	}

	protected function wiki_enhance_rendered_html( $html ) {
		$html = (string) $html;
		if ( '' === trim( $html ) || false === strpos( $html, '<' ) ) {
			return $html;
		}

		if ( class_exists( '\WP_HTML_Tag_Processor' ) ) {
			$processor = new \WP_HTML_Tag_Processor( $html );
			while ( $processor->next_tag() ) {
				$tag = strtolower( (string) $processor->get_tag() );
				foreach ( $this->wiki_rendered_html_classes_for_tag( $tag ) as $class ) {
					$processor->add_class( $class );
				}
			}
			return $processor->get_updated_html();
		}

		return preg_replace_callback(
			'/<([a-z1-6]+)(\s[^>]*)?>/i',
			function( $matches ) {
				$tag = strtolower( $matches[1] );
				$classes = $this->wiki_rendered_html_classes_for_tag( $tag );
				if ( empty( $classes ) ) {
					return $matches[0];
				}

				$attrs = $matches[2] ?? '';
				if ( preg_match( '/\sclass=(["\'])(.*?)\1/i', $attrs, $class_matches ) ) {
					$existing = preg_split( '/\s+/', trim( $class_matches[2] ) );
					$existing = is_array( $existing ) ? $existing : array();
					$new_classes = implode( ' ', array_values( array_unique( array_filter( array_merge( $existing, $classes ) ) ) ) );
					$attrs = preg_replace( '/\sclass=(["\'])(.*?)\1/i', ' class="' . esc_attr( $new_classes ) . '"', $attrs, 1 );
					return '<' . $matches[1] . $attrs . '>';
				}

				return '<' . $matches[1] . ' class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $attrs . '>';
			},
			$html
		);
	}

	protected function wiki_rendered_html_classes_for_tag( $tag ) {
		switch ( $tag ) {
			case 'table':
				return array( 'ui', 'table', 'vws-wiki-table' );
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				return array( 'ui', 'header' );
			case 'blockquote':
				return array( 'ui', 'message', 'vws-wiki-quote' );
			case 'pre':
				return array( 'vws-wiki-code' );
			case 'ul':
			case 'ol':
				return array( 'ui', 'list' );
			case 'figure':
				return array( 'ui', 'image', 'vws-wiki-figure' );
			default:
				return array();
		}
	}

	protected function wiki_expand_short_table_url_links( $html ) {
		return preg_replace_callback(
			'~(<td\b[^>]*>\s*<a\b([^>]*)\bhref=(["\'])(https?://[^"\']+)\3([^>]*)>)(.*?)(</a>\s*</td>)~is',
			function( $matches ) {
				$href = html_entity_decode( $matches[4], ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) );
				$label = trim( wp_strip_all_tags( html_entity_decode( $matches[6], ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) ) );
				$path = trim( (string) wp_parse_url( $href, PHP_URL_PATH ), '/' );
				$basename = $path ? basename( $path ) : '';

				if ( '' === $label || '' === $basename || $label !== $basename ) {
					return $matches[0];
				}

				return $matches[1] . esc_html( $href ) . $matches[7];
			},
			(string) $html
		);
	}

	protected function wiki_normalize_markdown_content( $content ) {
		$content = shortcode_unautop( (string) $content );
		$content = preg_replace( '#<br\s*/?>#i', "\n", $content );
		$content = preg_replace( '#</p>\s*<p>#i', "\n", $content );
		$content = preg_replace( '#<p[^>]*>#i', '', $content );
		$content = preg_replace( '#</p>#i', '', $content );
		$content = str_replace( array( '&nbsp;', '&#160;' ), ' ', $content );
		$content = wp_kses( $content, array() );
		$content = html_entity_decode( trim( $content ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) );
		$content = str_replace( array( "\r\n", "\r" ), "\n", $content );
		$content = $this->wiki_normalize_markdown_table_spacing( $content );

		return preg_replace( '/^[\x{2013}\x{2014}\-]{3,}$/mu', '---', (string) $content );
	}

	protected function wiki_normalize_markdown_table_spacing( $content ) {
		$lines      = explode( "\n", (string) $content );
		$normalized = array();
		$total      = count( $lines );

		for ( $index = 0; $index < $total; $index++ ) {
			$line = (string) $lines[ $index ];
			if ( '' !== trim( $line ) ) {
				$normalized[] = $line;
				continue;
			}
			if ( empty( $normalized ) ) {
				$normalized[] = $line;
				continue;
			}

			$previous = trim( (string) $normalized[ count( $normalized ) - 1 ] );
			$next     = '';
			for ( $look_ahead = $index + 1; $look_ahead < $total; $look_ahead++ ) {
				if ( '' !== trim( (string) $lines[ $look_ahead ] ) ) {
					$next = trim( (string) $lines[ $look_ahead ] );
					break;
				}
			}
			if ( '' !== $next && $this->wiki_is_markdown_table_row( $previous ) && $this->wiki_is_markdown_table_row( $next ) ) {
				continue;
			}

			$normalized[] = $line;
		}

		return implode( "\n", $normalized );
	}

	protected function wiki_is_markdown_table_row( $line ) {
		$line = trim( (string) $line );
		if ( '' === $line || false === strpos( $line, '|' ) ) {
			return false;
		}

		return count( $this->wiki_parse_markdown_table_row( $line ) ) >= 2;
	}

	protected function wiki_is_markdown_table_separator_row( $line ) {
		$cells = $this->wiki_parse_markdown_table_row( $line );
		if ( empty( $cells ) ) {
			return false;
		}
		foreach ( $cells as $cell ) {
			$cell = str_replace( array( "\xE2\x80\x93", "\xE2\x80\x94", '–', '—' ), '-', trim( (string) $cell ) );
			if ( ! preg_match( '/^:?-{3,}:?$/', $cell ) ) {
				return false;
			}
		}

		return true;
	}

	protected function wiki_parse_markdown_table_row( $line ) {
		$line = trim( (string) $line );
		if ( '|' === substr( $line, 0, 1 ) ) {
			$line = substr( $line, 1 );
		}
		if ( '|' === substr( $line, -1 ) ) {
			$line = substr( $line, 0, -1 );
		}

		$cells = preg_split( '/(?<!\\\\)\|/', $line );
		$cells = array_map(
			static function( $cell ) {
				return trim( str_replace( '\\|', '|', (string) $cell ) );
			},
			is_array( $cells ) ? $cells : array()
		);

		return array_values( $cells );
	}

	protected function wiki_enqueue_markdown_styles() {
		if ( is_admin() ) {
			return;
		}

		$path    = dirname( __DIR__ ) . '/assets/css/support-markdown.css';
		$version = file_exists( $path ) ? (string) filemtime( $path ) : '1.12.3';

		wp_enqueue_style(
			'vws-support-markdown',
			dirname( plugin_dir_url( __FILE__ ) ) . '/assets/css/support-markdown.css',
			array(),
			$version
		);
	}

	protected function wiki_render_markdown_image_figure( $alt, $url, $title = '' ) {
		$url = $this->wiki_markdown_url_attr( $url, array( 'http', 'https' ), false );
		if ( '' === $url ) {
			return '';
		}

		$alt   = trim( wp_strip_all_tags( html_entity_decode( (string) $alt, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) ) );
		$title = trim( wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) ) );
		$image = '<img src="' . $url . '" alt="' . esc_attr( $alt ) . '" class="ui image" loading="lazy" decoding="async" />';

		if ( '' === $title ) {
			return '<figure class="ui image vws-wiki-figure">' . $image . '</figure>';
		}

		return '<figure class="ui image vws-wiki-figure">' . $image . '<figcaption>' . esc_html( $title ) . '</figcaption></figure>';
	}

	protected function wiki_render_markdown_image_tag( $alt, $url, $title = '' ) {
		$url = $this->wiki_markdown_url_attr( $url, array( 'http', 'https' ), false );
		if ( '' === $url ) {
			return '';
		}

		$alt   = trim( wp_strip_all_tags( html_entity_decode( (string) $alt, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) ) );
		$title = trim( wp_strip_all_tags( html_entity_decode( (string) $title, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) ) );
		$image = '<img src="' . $url . '" alt="' . esc_attr( $alt ) . '" class="ui image" loading="lazy" decoding="async"';
		if ( '' !== $title ) {
			$image .= ' title="' . esc_attr( $title ) . '"';
		}
		$image .= ' />';

		return $image;
	}

	protected function wiki_markdown_url_attr( $url, array $allowed_protocols = array( 'http', 'https', 'mailto' ), $allow_fragment = true ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) );
		if ( '' === $url || preg_match( '/[\x00-\x1F\x7F\s<>"\']/', $url ) ) {
			return '';
		}

		if ( preg_match( '/^(#|\/(?!\/)|\.\/|\.\.\/)/', $url ) ) {
			if ( '#' === substr( $url, 0, 1 ) && ! $allow_fragment ) {
				return '';
			}

			return esc_attr( $url );
		}

		return esc_url( $url, $allowed_protocols );
	}

	protected function wiki_markdown_allowed_html() {
		return array(
			'a'          => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
				'class'  => true,
			),
			'blockquote' => array( 'class' => true ),
			'br'         => array(),
			'code'       => array( 'class' => true ),
			'cite'       => array( 'class' => true ),
			'div'        => array( 'class' => true ),
			'em'         => array(),
			'figcaption' => array( 'class' => true ),
			'figure'     => array( 'class' => true ),
			'h1'         => array( 'class' => true ),
			'h2'         => array( 'class' => true ),
			'h3'         => array( 'class' => true ),
			'h4'         => array( 'class' => true ),
			'h5'         => array( 'class' => true ),
			'h6'         => array( 'class' => true ),
			'hr'         => array( 'class' => true ),
			'img'        => array(
				'alt'      => true,
				'class'    => true,
				'decoding' => true,
				'height'   => true,
				'loading'  => true,
				'src'      => true,
				'title'    => true,
				'width'    => true,
			),
			'li'         => array( 'class' => true ),
			'ol'         => array( 'class' => true ),
			'p'          => array( 'class' => true ),
			'pre'        => array( 'class' => true ),
			'strong'     => array(),
			'table'      => array( 'class' => true ),
			'tbody'      => array(),
			'td'         => array(
				'class'   => true,
				'colspan' => true,
				'rowspan' => true,
			),
			'th'         => array(
				'class'   => true,
				'colspan' => true,
				'rowspan' => true,
				'scope'   => true,
			),
			'thead'      => array(),
			'tr'         => array( 'class' => true ),
			'ul'         => array( 'class' => true ),
		);
	}

	protected function wiki_sanitize_class_list( $classes ) {
		$tokens = preg_split( '/\s+/', trim( (string) $classes ) );
		$tokens = array_map( 'sanitize_html_class', is_array( $tokens ) ? $tokens : array() );
		$tokens = array_filter( $tokens );

		return implode( ' ', array_values( array_unique( $tokens ) ) );
	}

	protected function wiki_should_render_search_ui() {
		return is_singular( self::WIKI_POST_TYPE ) || is_post_type_archive( self::WIKI_POST_TYPE ) || is_category() || is_tag() || get_query_var( 'vws_wiki_root' ) || get_query_var( 'vws_wiki_category' );
	}

	protected function wiki_render_search_interface( $context = 'page' ) {
		static $script_rendered = false;

		$placeholder = 'archive' === $context
			? __( 'Search this wiki category', 'live-support-tickets' )
			: __( 'Search the support wiki', 'live-support-tickets' );

		$html  = '<section class="ui segment vws-wiki-search" data-vws-wiki-search="1">';
		$html .= '<div class="ui icon input fluid vws-wiki-search-field"><input type="search" class="vws-wiki-search-input" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off" /><i class="search icon"></i></div>';
		$html .= '<div class="vws-wiki-search-results" hidden></div>';
		$html .= '</section>';

		if ( $script_rendered ) {
			return $html;
		}

		$script_rendered = true;
		$endpoint        = esc_url_raw( rest_url( 'video-live-support/v1/wiki' ) );
		$no_results      = __( 'No wiki pages matched your search.', 'live-support-tickets' );
		$search_label    = __( 'Quick wiki search', 'live-support-tickets' );

		$html .= '<script>(function(){if(window.vwsWikiSearchInit){return;}window.vwsWikiSearchInit=true;const endpoint=' . wp_json_encode( $endpoint ) . ';const noResults=' . wp_json_encode( $no_results ) . ';const label=' . wp_json_encode( $search_label ) . ';const escapeHtml=function(value){return String(value||"").replace(/[&<>"\']/g,function(char){return({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","\'":"&#039;"})[char];});};const renderResults=function(panel,items){const box=panel.querySelector(".vws-wiki-search-results");if(!box){return;}if(!items.length){box.innerHTML="<div class=\"ui message tiny\">"+escapeHtml(noResults)+"</div>";box.hidden=false;return;}box.innerHTML="<div class=\"ui relaxed divided items\">"+items.map(function(item){const crumbs=Array.isArray(item.breadcrumbs)&&item.breadcrumbs.length?"<div class=\"meta\">"+escapeHtml(item.breadcrumbs.join(" / "))+"</div>":"";const excerpt=item.excerpt?"<div class=\"description\">"+escapeHtml(item.excerpt)+"</div>":"";return "<div class=\"item\"><div class=\"content\"><a class=\"header\" href=\""+escapeHtml(item.url)+"\">"+escapeHtml(item.title)+"</a>"+crumbs+excerpt+"</div></div>";}).join("")+"</div>";box.hidden=false;};const requestSearch=function(panel,term){const box=panel.querySelector(".vws-wiki-search-results");if(!box){return;}if(!term){box.hidden=true;box.innerHTML="";return;}box.hidden=false;box.innerHTML="<div class=\"ui active inline loader\"></div>";fetch(endpoint+"?search="+encodeURIComponent(term),{credentials:"same-origin"}).then(function(response){return response.json();}).then(function(data){renderResults(panel,Array.isArray(data.items)?data.items:[]);}).catch(function(){box.innerHTML="<div class=\"ui message tiny\">"+escapeHtml(noResults)+"</div>";});};Array.prototype.slice.call(document.querySelectorAll("[data-vws-wiki-search=\"1\"]")).forEach(function(panel){const input=panel.querySelector(".vws-wiki-search-input");if(!input){return;}let timer=0;input.setAttribute("aria-label",label);input.addEventListener("input",function(){window.clearTimeout(timer);const term=input.value.trim();timer=window.setTimeout(function(){requestSearch(panel,term);},180);});document.addEventListener("click",function(event){if(!panel.contains(event.target)){const box=panel.querySelector(".vws-wiki-search-results");if(box&&box.children.length){box.hidden=true;}}});});})();</script>';
		$html .= '<style>.vws-wiki-search{position:relative;margin-bottom:1.25rem}.vws-wiki-search-field{display:flex!important;width:100%!important;align-items:center}.vws-wiki-search-field input.vws-wiki-search-input{width:100%!important;font-size:1.18rem;line-height:1.45;padding:1rem 3rem 1rem 1rem}.vws-wiki-search-field>.search.icon{font-size:1.1rem}.vws-wiki-search-results{margin-top:.75rem}.vws-wiki-search-results[hidden]{display:none}.vws-wiki-search .items .meta{font-size:.85em;opacity:.8;margin:.2em 0}.vws-wiki-search .items .description{margin-top:.35em}.vws-wiki-archive-intro{margin-bottom:1.25rem}.vws-wiki-archive-card-breadcrumbs{display:block;margin-top:.65rem}.vws-wiki-agentic-link{margin-top:1.25rem}</style>';

		return $html;
	}

	protected function wiki_render_agentic_markdown_link( $post_id ) {
		$options = self::getOptions();
		if ( empty( $options['wikiAgenticBrowsing'] ) ) {
			return '';
		}

		$url = self::wiki_markdown_endpoint_url( $post_id );
		if ( ! $url ) {
			return '';
		}

		return '<p class="vws-wiki-agentic-link"><a class="ui tiny basic button" href="' . esc_url( $url ) . '">' . esc_html__( 'Agentic Markdown', 'live-support-tickets' ) . '</a></p>';
	}

	protected function wiki_render_excerpt_section( $post_id ) {
		$excerpt = trim( (string) get_post_meta( $post_id, self::WIKI_META_EXCERPT, true ) );
		if ( '' === $excerpt ) {
			$excerpt = trim( (string) get_post_field( 'post_excerpt', $post_id ) );
		}

		$agentic_link = $this->wiki_render_agentic_markdown_link( $post_id );
		if ( '' === $excerpt && '' === $agentic_link ) {
			return '';
		}

		$html = '<section class="vws-wiki-excerpt-section">';
		$html .= '<h2 class="ui header">' . esc_html__( 'Excerpt', 'live-support-tickets' ) . '</h2>';
		if ( '' !== $excerpt ) {
			$html .= '<p>' . esc_html( $excerpt ) . '</p>';
		}
		$html .= $agentic_link;
		$html .= '</section>';

		return $html;
	}

	protected function wiki_render_markdown_endpoint() {
		$options = self::getOptions();
		$access = $this->wiki_request_access_context();
		if ( empty( $options['wikiAgenticBrowsing'] ) && 'token' !== $access ) {
			status_header( 404 );
			nocache_headers();
			echo esc_html__( 'Agentic markdown browsing is disabled.', 'live-support-tickets' );
			return;
		}

		$path = trim( (string) get_query_var( 'vws_wiki_md_path' ), '/' );
		$post = $path ? get_page_by_path( $path, OBJECT, self::WIKI_POST_TYPE ) : null;
		if ( ! $post || ! self::wiki_can_access_post( $post->ID, $access ) ) {
			status_header( 404 );
			nocache_headers();
			echo esc_html__( 'Wiki markdown page not found.', 'live-support-tickets' );
			return;
		}

		$token    = 'token' === $access ? $this->wiki_request_token() : '';
		$markdown = $this->wiki_get_agentic_markdown( $post, $access, $token );
		if ( '' === trim( $markdown ) ) {
			$markdown = '# ' . get_the_title( $post );
		}

		header( 'Content-Type: text/markdown; charset=' . get_bloginfo( 'charset' ) );
		nocache_headers();
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	protected function wiki_render_markdown_category_endpoint() {
		$options = self::getOptions();
		$access = $this->wiki_request_access_context();
		if ( empty( $options['wikiAgenticBrowsing'] ) && 'token' !== $access ) {
			status_header( 404 );
			nocache_headers();
			echo esc_html__( 'Agentic markdown browsing is disabled.', 'live-support-tickets' );
			return;
		}

		$term = $this->wiki_get_current_category_term();
		if ( ! $term ) {
			status_header( 404 );
			nocache_headers();
			echo esc_html__( 'Wiki category markdown page not found.', 'live-support-tickets' );
			return;
		}

		$token       = 'token' === $access ? $this->wiki_request_token() : '';
		$items       = $this->wiki_get_category_items( $term, $access );
		$archive_url = self::wiki_category_url( $term );
		$sections    = array(
			sprintf( '# %s', sprintf( /* translators: %s: term. */ __( 'Wiki Category: %s', 'live-support-tickets' ), $term->name ) ),
		);

		$description = trim( wp_strip_all_tags( (string) term_description( $term ) ) );
		if ( '' !== $description ) {
			$description_lines = preg_split( '/\r\n|\r|\n/', $description );
			$description_lines = array_map( 'trim', is_array( $description_lines ) ? $description_lines : array() );
			$description_lines = array_filter( $description_lines, 'strlen' );
			if ( ! empty( $description_lines ) ) {
				$sections[] = '> ' . implode( "\n> ", $description_lines );
			}
		}

		if ( $archive_url ) {
			$sections[] = '[' . __( 'View HTML wiki archive', 'live-support-tickets' ) . '](' . $archive_url . ')';
		}

		if ( empty( $items ) ) {
			$sections[] = __( 'No wiki pages matched this category.', 'live-support-tickets' );
		} else {
			$lines = array( '## Pages in this category' );
			foreach ( $items as $item ) {
				$markdown_url = self::wiki_markdown_endpoint_url( intval( $item['id'] ?? 0 ), $token );
				$line         = '- ' . ( $item['title'] ?? '' );
				if ( $markdown_url ) {
					$line = '- [' . ( $item['title'] ?? '' ) . '](' . $markdown_url . ')';
				}
				if ( ! empty( $item['breadcrumb_items'] ) && is_array( $item['breadcrumb_items'] ) ) {
					$crumbs = array();
					foreach ( $item['breadcrumb_items'] as $crumb ) {
						if ( intval( $crumb['id'] ?? 0 ) === intval( $item['id'] ?? 0 ) ) {
							continue;
						}
						$crumb_url = self::wiki_markdown_endpoint_url( intval( $crumb['id'] ?? 0 ), $token );
						$crumbs[]  = $crumb_url ? '[' . ( $crumb['title'] ?? '' ) . '](' . $crumb_url . ')' : ( $crumb['title'] ?? '' );
					}
					if ( ! empty( $crumbs ) ) {
						$line .= ' - ' . implode( ' / ', $crumbs );
					}
				}
				if ( ! empty( $item['excerpt'] ) ) {
					$line .= ' - ' . $item['excerpt'];
				}
				$lines[] = $line;
			}
			$sections[] = implode( "\n", $lines );
		}

		header( 'Content-Type: text/markdown; charset=' . get_bloginfo( 'charset' ) );
		nocache_headers();
		echo implode( "\n\n", array_filter( $sections, 'strlen' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	protected function wiki_render_markdown_root_endpoint() {
		$options = self::getOptions();
		$access = $this->wiki_request_access_context();
		if ( empty( $options['wikiAgenticBrowsing'] ) && 'token' !== $access ) {
			status_header( 404 );
			nocache_headers();
			echo esc_html__( 'Agentic markdown browsing is disabled.', 'live-support-tickets' );
			return;
		}

		$token    = 'token' === $access ? $this->wiki_request_token() : '';
		$items    = $this->wiki_get_top_level_items( $access );
		$title    = __( 'Support Wiki', 'live-support-tickets' );
		$wiki_url = home_url( '/' . sanitize_title( self::getOptions()['wikiSlug'] ?? 'support-wiki' ) . '/' );
		$sections = array( '# ' . $title );

		if ( $wiki_url ) {
			$sections[] = '[' . __( 'View HTML wiki index', 'live-support-tickets' ) . '](' . $wiki_url . ')';
		}

		if ( empty( $items ) ) {
			$sections[] = __( 'No public wiki pages are available.', 'live-support-tickets' );
		} else {
			$lines = array( '## Top Wiki Pages' );
			foreach ( $items as $item ) {
				$markdown_url = self::wiki_markdown_endpoint_url( intval( $item['id'] ?? 0 ), $token );
				$line         = '- ' . ( $item['title'] ?? '' );
				if ( $markdown_url ) {
					$line = '- [' . ( $item['title'] ?? '' ) . '](' . $markdown_url . ')';
				}
				if ( ! empty( $item['excerpt'] ) ) {
					$line .= ' - ' . $item['excerpt'];
				}
				$lines[] = $line;
			}
			$sections[] = implode( "\n", $lines );
		}

		header( 'Content-Type: text/markdown; charset=' . get_bloginfo( 'charset' ) );
		nocache_headers();
		echo implode( "\n\n", array_filter( $sections, 'strlen' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	protected function wiki_get_agentic_markdown( $post, $admin = null, $token = '' ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}
		if ( null === $admin ) {
			$admin = current_user_can( 'edit_pages' );
		}

		$markdown = trim( (string) get_post_meta( $post->ID, self::WIKI_META_CONTENT, true ) );
		if ( '' === $markdown ) {
			$markdown = trim( wp_strip_all_tags( (string) $post->post_content ) );
		}

		$sections = array( '# ' . get_the_title( $post ) );
		$breadcrumbs = self::wiki_breadcrumb_items( $post->ID, $admin );
		if ( count( $breadcrumbs ) > 1 ) {
			$crumbs = array();
			foreach ( $breadcrumbs as $crumb ) {
				if ( intval( $crumb['id'] ?? 0 ) === intval( $post->ID ) ) {
					continue;
				}
				$crumb_url = self::wiki_markdown_endpoint_url( intval( $crumb['id'] ?? 0 ), $token );
				if ( $crumb_url ) {
					$crumbs[] = '[' . ( $crumb['title'] ?? '' ) . '](' . $crumb_url . ')';
				}
			}
			if ( ! empty( $crumbs ) ) {
				$sections[] = 'Path: ' . implode( ' / ', $crumbs );
			}
		}

		$excerpt = trim( (string) get_post_meta( $post->ID, self::WIKI_META_EXCERPT, true ) );
		if ( '' === $excerpt ) {
			$excerpt = trim( (string) $post->post_excerpt );
		}
		if ( '' !== $excerpt ) {
			$excerpt_lines = preg_split( '/\r\n|\r|\n/', $excerpt );
			$excerpt_lines = array_map( 'trim', is_array( $excerpt_lines ) ? $excerpt_lines : array() );
			$excerpt_lines = array_filter( $excerpt_lines, 'strlen' );
			if ( ! empty( $excerpt_lines ) ) {
				$sections[] = '> ' . implode( "\n> ", $excerpt_lines );
			}
		}

		if ( '' !== $markdown ) {
			$sections[] = $markdown;
		}

		$children = self::wiki_get_children( $post->ID, $admin );
		if ( ! empty( $children ) ) {
			$child_lines = array( '## More in this section' );
			foreach ( $children as $child ) {
				$child_url = self::wiki_markdown_endpoint_url( intval( $child['id'] ), $token );
				$line      = '- ' . $child['title'];
				if ( $child_url ) {
					$line = '- [' . $child['title'] . '](' . $child_url . ')';
				}
				if ( ! empty( $child['excerpt'] ) ) {
					$line .= ' - ' . $child['excerpt'];
				}
				$child_lines[] = $line;
			}
			$sections[] = implode( "\n", $child_lines );
		}

		$markdown = implode( "\n\n", array_filter( $sections, 'strlen' ) );
		return $this->wiki_rewrite_local_markdown_links( $markdown, $token );
	}

	static function wiki_markdown_endpoint_url( $post_id, $token = '' ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return '';
		}

		$path = get_page_uri( $post_id );
		if ( ! $path ) {
			$post = get_post( $post_id );
			$path = $post ? $post->post_name : '';
		}

		$url = $path ? home_url( '/' . self::WIKI_MD_ROUTE . '/' . trim( $path, '/' ) . '/' ) : '';
		if ( $url && '' !== (string) $token ) {
			$url = add_query_arg( self::WIKI_TOKEN_PARAM, rawurlencode( (string) $token ), $url );
		}

		return $url;
	}

	protected function wiki_rewrite_local_markdown_links( $markdown, $token = '' ) {
		$home     = trailingslashit( home_url() );
		$callback = function( $url ) use ( $home, $token ) {
			$url = trim( (string) $url );
			if ( '' === $url || 0 === strpos( $url, '#' ) || 0 === strpos( $url, 'mailto:' ) ) {
				return $url;
			}

			$normalized = $url;
			if ( 0 === strpos( $normalized, '/' ) ) {
				$normalized = home_url( $normalized );
			} elseif ( 0 === strpos( $normalized, './' ) || 0 === strpos( $normalized, '../' ) ) {
				return $url;
			}

			if ( 0 !== strpos( $normalized, $home ) ) {
				return $url;
			}

			$post_id = url_to_postid( $normalized );
			if ( $post_id < 1 ) {
				return $url;
			}

			$post = get_post( $post_id );
			if ( ! $post || self::WIKI_POST_TYPE !== $post->post_type ) {
				return $url;
			}

			$md_url = self::wiki_markdown_endpoint_url( $post_id, $token );
			return $md_url ? $md_url : $url;
		};

		$markdown = preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)([^)]*)\)/',
			function( $matches ) use ( $callback ) {
				return '[' . $matches[1] . '](' . $callback( $matches[2] ) . ( $matches[3] ?? '' ) . ')';
			},
			$markdown
		);

		$markdown = preg_replace_callback(
			"~(?<!\\()(?<![\"'])\\bhttps?://[^\\s<)]+~",
			function( $matches ) use ( $callback ) {
				return $callback( $matches[0] );
			},
			$markdown
		);

		return $markdown;
	}

	protected function wiki_post_id_from_local_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || 0 === strpos( $url, '#' ) || 0 === strpos( $url, 'mailto:' ) ) {
			return 0;
		}

		if ( 0 === strpos( $url, '/' ) ) {
			$url = home_url( $url );
		}

		$home = wp_parse_url( home_url() );
		$info = wp_parse_url( $url );
		if ( empty( $info['host'] ) || empty( $home['host'] ) || strtolower( $info['host'] ) !== strtolower( $home['host'] ) ) {
			return 0;
		}

		$path     = trim( $info['path'] ?? '', '/' );
		$md_route = trim( self::WIKI_MD_ROUTE, '/' );
		if ( $path === $md_route ) {
			return 0;
		}
		if ( 0 === strpos( $path, $md_route . '/' ) ) {
			$wiki_path = trim( substr( $path, strlen( $md_route ) + 1 ), '/' );
			$post      = $wiki_path ? get_page_by_path( $wiki_path, OBJECT, self::WIKI_POST_TYPE ) : null;
			return $post ? intval( $post->ID ) : 0;
		}

		$post_id = url_to_postid( $url );
		if ( $post_id < 1 ) {
			return 0;
		}

		return self::WIKI_POST_TYPE === get_post_type( $post_id ) ? intval( $post_id ) : 0;
	}

	protected function wiki_rewrite_markdown_links_to_admin( $markdown ) {
		$callback = function( $url ) {
			$post_id = $this->wiki_post_id_from_local_url( $url );
			return $post_id ? self::wiki_admin_page_url( $post_id ) : $url;
		};

		$markdown = preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)([^)]*)\)/',
			function( $matches ) use ( $callback ) {
				return '[' . $matches[1] . '](' . $callback( $matches[2] ) . ( $matches[3] ?? '' ) . ')';
			},
			$markdown
		);

		$markdown = preg_replace_callback(
			"~(?<!\\()(?<![\"'])\\bhttps?://[^\\s<)]+~",
			function( $matches ) use ( $callback ) {
				return $callback( $matches[0] );
			},
			$markdown
		);

		return $markdown;
	}

	function wiki_render_admin_browser() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'You do not have permission to browse the wiki.', 'live-support-tickets' ) );
		}

		$token = self::wiki_get_token( true );
		$post_id = absint( $_GET['wiki_id'] ?? 0 );
		$post = $post_id ? get_post( $post_id ) : null;
		if ( $post && ( self::WIKI_POST_TYPE !== $post->post_type || ! self::wiki_can_access_post( $post->ID, true ) ) ) {
			$post = null;
			$post_id = 0;
		}

		$top_items = $this->wiki_get_top_level_items( true );
		if ( ! $post && ! empty( $top_items[0]['id'] ) ) {
			$post_id = intval( $top_items[0]['id'] );
			$post = get_post( $post_id );
		}

		$markdown = $post ? $this->wiki_get_agentic_markdown( $post, true, $token ) : '';
		$display_markdown = $post ? $this->wiki_rewrite_markdown_links_to_admin( $markdown ) : '';
		$markdown_url = $post ? self::wiki_markdown_endpoint_url( $post->ID, $token ) : '';
		$frontend_url = $post ? get_permalink( $post ) : '';
		$edit_url = $post ? get_edit_post_link( $post->ID, '' ) : '';
		$children = $post ? self::wiki_get_children( $post->ID, true ) : array();
		$breadcrumbs = $post ? self::wiki_breadcrumb_items( $post->ID, true ) : array();
		$status_object = $post ? get_post_status_object( $post->post_status ) : null;
		$status_label = $status_object ? $status_object->label : ( $post ? $post->post_status : '' );
		$search_endpoint = rest_url( 'video-live-support/v1/wiki' );
		$admin_base = self::wiki_admin_page_url();
		?>
		<div class="wrap vws-admin-wiki">
			<h1><?php esc_html_e( 'Wiki', 'live-support-tickets' ); ?></h1>
			<div class="vws-admin-wiki-layout">
				<aside class="vws-admin-wiki-sidebar">
					<div class="vws-admin-wiki-search" data-vws-admin-wiki-search="1">
						<label class="screen-reader-text" for="vws-admin-wiki-search-input"><?php esc_html_e( 'Search wiki pages', 'live-support-tickets' ); ?></label>
						<input type="search" id="vws-admin-wiki-search-input" class="regular-text" placeholder="<?php esc_attr_e( 'Search wiki pages...', 'live-support-tickets' ); ?>" autocomplete="off" />
						<div class="vws-admin-wiki-search-results" hidden></div>
					</div>
					<h2><?php esc_html_e( 'Top Pages', 'live-support-tickets' ); ?></h2>
					<ul class="vws-admin-wiki-list">
						<?php foreach ( $top_items as $item ) : ?>
							<li>
								<a class="<?php echo intval( $item['id'] ) === $post_id ? 'is-active' : ''; ?>" href="<?php echo esc_url( self::wiki_admin_page_url( intval( $item['id'] ) ) ); ?>">
									<?php echo esc_html( $item['title'] ); ?>
								</a>
								<?php if ( self::wiki_item_is_restricted( $item ) ) : ?>
									<span><?php echo esc_html( self::wiki_item_status_label( $item ) ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</aside>

				<main class="vws-admin-wiki-main">
					<?php if ( $post ) : ?>
						<div class="vws-admin-wiki-toolbar">
							<div>
								<?php if ( ! empty( $breadcrumbs ) ) : ?>
									<nav class="vws-admin-wiki-crumbs" aria-label="<?php esc_attr_e( 'Wiki breadcrumbs', 'live-support-tickets' ); ?>">
										<?php foreach ( $breadcrumbs as $index => $crumb ) : ?>
											<?php if ( $index > 0 ) : ?><span>/</span><?php endif; ?>
											<a href="<?php echo esc_url( self::wiki_admin_page_url( intval( $crumb['id'] ?? 0 ) ) ); ?>"><?php echo esc_html( $crumb['title'] ?? '' ); ?></a>
										<?php endforeach; ?>
									</nav>
								<?php endif; ?>
								<h2><?php echo esc_html( get_the_title( $post ) ); ?></h2>
								<div class="vws-admin-wiki-meta">
									<span><?php echo esc_html( $status_label ); ?></span>
									<?php if ( get_post_meta( $post->ID, self::WIKI_META_ACCESS, true ) && 'private' !== $post->post_status ) : ?>
										<span><?php esc_html_e( 'Internal', 'live-support-tickets' ); ?></span>
									<?php endif; ?>
								</div>
							</div>
							<div class="vws-admin-wiki-actions">
								<?php if ( $edit_url ) : ?>
									<a class="button button-primary" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit Page', 'live-support-tickets' ); ?></a>
								<?php endif; ?>
								<?php if ( $frontend_url ) : ?>
									<a class="button" href="<?php echo esc_url( $frontend_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Frontend Open', 'live-support-tickets' ); ?></a>
								<?php endif; ?>
								<button type="button" class="button vws-copy-button" data-copy-target="vws-admin-wiki-markdown-source"><?php esc_html_e( 'Copy Markdown', 'live-support-tickets' ); ?></button>
								<button type="button" class="button vws-copy-value" data-copy-value="<?php echo esc_attr( $markdown_url ); ?>"><?php esc_html_e( 'Copy URL', 'live-support-tickets' ); ?></button>
							</div>
						</div>

						<textarea id="vws-admin-wiki-markdown-source" class="vws-admin-wiki-copy-source" readonly><?php echo esc_textarea( $markdown ); ?></textarea>
						<div class="vws-admin-wiki-content vws-markdown">
							<?php echo $this->wiki_render_markdown( $display_markdown ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>

						<?php if ( ! empty( $children ) ) : ?>
							<section class="vws-admin-wiki-related">
								<h2><?php esc_html_e( 'More In This Section', 'live-support-tickets' ); ?></h2>
								<div class="vws-admin-wiki-child-grid">
									<?php foreach ( $children as $child ) : ?>
										<?php $child_restricted = self::wiki_item_is_restricted( $child ); ?>
										<a class="<?php echo $child_restricted ? 'vws-admin-wiki-child-internal' : ''; ?>" href="<?php echo esc_url( self::wiki_admin_page_url( intval( $child['id'] ) ) ); ?>">
											<strong><?php echo esc_html( $child['title'] ); ?></strong>
											<?php if ( $child_restricted ) : ?><span class="vws-admin-wiki-private-label"><?php echo esc_html( self::wiki_item_status_label( $child ) ); ?></span><?php endif; ?>
											<?php if ( ! empty( $child['excerpt'] ) ) : ?><small><?php echo esc_html( $child['excerpt'] ); ?></small><?php endif; ?>
										</a>
									<?php endforeach; ?>
								</div>
							</section>
						<?php endif; ?>
					<?php else : ?>
						<div class="notice notice-info inline"><p><?php esc_html_e( 'No wiki pages are available yet.', 'live-support-tickets' ); ?></p></div>
					<?php endif; ?>
				</main>
			</div>
		</div>
		<style>
			.vws-admin-wiki-layout{display:grid;grid-template-columns:minmax(0,1fr);gap:20px;align-items:start}
			.vws-admin-wiki-sidebar,.vws-admin-wiki-main{background:#fff;border:1px solid #dcdcde;border-radius:6px;box-shadow:0 1px 1px rgba(0,0,0,.04)}
			.vws-admin-wiki-sidebar{display:flex;gap:16px;align-items:flex-start;padding:16px}
			.vws-admin-wiki-sidebar h2{font-size:13px;text-transform:uppercase;letter-spacing:.04em;color:#646970;margin:8px 0}
			.vws-admin-wiki-search{position:relative;flex:0 1 360px;min-width:240px}
			.vws-admin-wiki-search input{width:100%;max-width:100%;min-height:36px}
			.vws-admin-wiki-search-results{position:absolute;z-index:30;left:0;right:0;top:calc(100% + 6px);background:#fff;border:1px solid #c3c4c7;border-radius:6px;box-shadow:0 10px 24px rgba(0,0,0,.14);max-height:420px;overflow:auto}
			.vws-admin-wiki-search-results[hidden],.vws-admin-wiki-copy-source{display:none}
			.vws-admin-wiki-search-result{display:block;padding:10px 12px;text-decoration:none;border-bottom:1px solid #f0f0f1}
			.vws-admin-wiki-search-result:hover{background:#f6f7f7}
			.vws-admin-wiki-search-result strong{display:block;color:#1d2327}
			.vws-admin-wiki-search-result small{display:block;color:#646970;margin-top:3px}
			.vws-admin-wiki-list{display:flex;flex-wrap:wrap;gap:8px;margin:0;align-items:center}
			.vws-admin-wiki-list li{margin:0}
			.vws-admin-wiki-list a{display:block;padding:8px 10px;text-decoration:none;border:1px solid #dcdcde;border-radius:6px;background:#fff}
			.vws-admin-wiki-list a.is-active{background:#e7f0fb;color:#0a4b78;font-weight:600}
			.vws-admin-wiki-list span,.vws-admin-wiki-meta span,.vws-admin-wiki-child-grid span{display:inline-block;margin-left:6px;padding:1px 6px;border-radius:999px;background:#f0f0f1;color:#50575e;font-size:11px;line-height:1.7}
			.vws-admin-wiki-main{padding:0;overflow:hidden}
			.vws-admin-wiki-toolbar{display:flex;justify-content:space-between;gap:18px;padding:20px 22px;border-bottom:1px solid #dcdcde;background:#f6f7f7}
			.vws-admin-wiki-toolbar h2{font-size:24px;line-height:1.25;margin:6px 0 4px}
			.vws-admin-wiki-crumbs{font-size:13px;color:#646970}
			.vws-admin-wiki-crumbs a{text-decoration:none}
			.vws-admin-wiki-crumbs span{margin:0 6px;color:#8c8f94}
			.vws-admin-wiki-actions{display:flex;flex-wrap:wrap;gap:8px;align-content:flex-start;justify-content:flex-end}
			.vws-admin-wiki-content{padding:24px 28px;font-size:15px;line-height:1.65}
			.vws-admin-wiki-content h1,.vws-admin-wiki-content h2,.vws-admin-wiki-content h3{line-height:1.25}
			.vws-admin-wiki-content table{border-collapse:collapse;width:100%;margin:16px 0}
			.vws-admin-wiki-content th,.vws-admin-wiki-content td{border:1px solid #dcdcde;padding:8px 10px;text-align:left}
			.vws-admin-wiki-content th{background:#f6f7f7}
			.vws-admin-wiki-content blockquote{border-left:4px solid #72aee6;margin:16px 0;padding:10px 14px;background:#f6f7f7}
			.vws-admin-wiki-content pre{background:#1d2327;color:#f6f7f7;padding:14px;border-radius:6px;overflow:auto}
			.vws-admin-wiki-related{border-top:1px solid #dcdcde;padding:20px 22px;background:#fbfbfc}
			.vws-admin-wiki-related h2{margin-top:0;font-size:16px}
			.vws-admin-wiki-child-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
			.vws-admin-wiki-child-grid a{display:block;padding:12px;border:1px solid #dcdcde;border-radius:6px;background:#fff;text-decoration:none}
			.vws-admin-wiki-child-grid a.vws-admin-wiki-child-internal{border-color:#a7aaad!important;background:#f6f7f7!important;box-shadow:inset 3px 0 0 #8c8f94,0 1px 2px rgba(0,0,0,.04)}
			.vws-admin-wiki-child-grid a.vws-admin-wiki-child-internal:hover{border-color:#787c82!important;background:#f0f0f1!important}
			.vws-admin-wiki-child-grid a.vws-admin-wiki-child-internal strong{color:#2c3338}
			.vws-admin-wiki-child-grid .vws-admin-wiki-private-label{display:inline-block!important;margin:.45rem 0 0!important;background:#fff!important;border:1px solid #a7aaad!important;color:#3c434a!important;font-weight:700!important}
			.vws-admin-wiki-child-grid small{display:block;margin-top:6px;color:#646970}
			@media (max-width:900px){.vws-admin-wiki-layout{grid-template-columns:1fr}.vws-admin-wiki-sidebar{display:block}.vws-admin-wiki-search{max-width:none}.vws-admin-wiki-list{margin-top:10px}.vws-admin-wiki-toolbar{display:block}.vws-admin-wiki-actions{justify-content:flex-start;margin-top:12px}}
		</style>
		<script>
		(function(){
			const endpoint = <?php echo wp_json_encode( esc_url_raw( $search_endpoint ) ); ?>;
			const adminBase = <?php echo wp_json_encode( esc_url_raw( $admin_base ) ); ?>;
			const noResults = <?php echo wp_json_encode( __( 'No wiki pages matched your search.', 'live-support-tickets' ) ); ?>;
			const copied = <?php echo wp_json_encode( __( 'Copied', 'live-support-tickets' ) ); ?>;
			const originalButtonText = new WeakMap();
			const escapeHtml = function(value){return String(value||'').replace(/[&<>"']/g,function(char){return({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[char];});};
			const adminUrl = function(id){return adminBase + '&wiki_id=' + encodeURIComponent(id);};
			const copyText = function(text, button){
				if (!text) { return; }
				const done = function(){
					if (!originalButtonText.has(button)) { originalButtonText.set(button, button.textContent); }
					button.textContent = copied;
					window.setTimeout(function(){ button.textContent = originalButtonText.get(button); }, 1200);
				};
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(done);
					return;
				}
				const area = document.createElement('textarea');
				area.value = text;
				document.body.appendChild(area);
				area.select();
				document.execCommand('copy');
				area.remove();
				done();
			};
			document.querySelectorAll('.vws-copy-button').forEach(function(button){
				button.addEventListener('click', function(){
					const target = document.getElementById(button.getAttribute('data-copy-target'));
					copyText(target ? target.value : '', button);
				});
			});
			document.querySelectorAll('.vws-copy-value').forEach(function(button){
				button.addEventListener('click', function(){ copyText(button.getAttribute('data-copy-value') || '', button); });
			});
			document.querySelectorAll('[data-vws-admin-wiki-search="1"]').forEach(function(panel){
				const input = panel.querySelector('input[type="search"]');
				const box = panel.querySelector('.vws-admin-wiki-search-results');
				let timer = 0;
				if (!input || !box) { return; }
				const render = function(items){
					if (!items.length) {
						box.innerHTML = '<div class="vws-admin-wiki-search-result"><strong>' + escapeHtml(noResults) + '</strong></div>';
						box.hidden = false;
						return;
					}
					box.innerHTML = items.map(function(item){
						const crumbs = Array.isArray(item.breadcrumbs) && item.breadcrumbs.length ? '<small>' + escapeHtml(item.breadcrumbs.join(' / ')) + '</small>' : '';
						const excerpt = item.excerpt ? '<small>' + escapeHtml(item.excerpt) + '</small>' : '';
						const badge = item.internal ? ' <small><?php echo esc_js( __( 'Internal', 'live-support-tickets' ) ); ?></small>' : '';
						return '<a class="vws-admin-wiki-search-result" href="' + escapeHtml(adminUrl(item.id)) + '"><strong>' + escapeHtml(item.title) + badge + '</strong>' + crumbs + excerpt + '</a>';
					}).join('');
					box.hidden = false;
				};
				input.addEventListener('input', function(){
					window.clearTimeout(timer);
					const term = input.value.trim();
					if (!term) {
						box.hidden = true;
						box.innerHTML = '';
						return;
					}
					timer = window.setTimeout(function(){
						box.hidden = false;
						box.innerHTML = '<div class="vws-admin-wiki-search-result"><strong><?php echo esc_js( __( 'Searching...', 'live-support-tickets' ) ); ?></strong></div>';
						fetch(endpoint + '?search=' + encodeURIComponent(term), {credentials:'same-origin'})
							.then(function(response){return response.json();})
							.then(function(data){render(Array.isArray(data.items) ? data.items : []);})
							.catch(function(){render([]);});
					}, 180);
				});
				document.addEventListener('click', function(event){
					if (!panel.contains(event.target)) {
						box.hidden = true;
					}
				});
			});
		}());
		</script>
		<?php
	}

	protected function wiki_render_markdown_inline( $text ) {
		$text = esc_html( (string) $text );
		$text = preg_replace_callback(
			'/!\[([^\]]*)\]\(((?:https?:\/\/|\/|\.\/|\.\.\/)[^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/',
			function( $matches ) {
				return $this->wiki_render_markdown_image_tag( $matches[1], $matches[2], $matches[3] ?? '' );
			},
			$text
		);
		$text = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $text );
		$text = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/__([^_]+)__/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/\*([^*]+)\*/', '<em>$1</em>', $text );
		$text = preg_replace( '/_([^_]+)_/', '<em>$1</em>', $text );
		$text = preg_replace_callback(
			'/\[([^\]]+)\]\(((?:https?:\/\/|mailto:|\/|\.\/|\.\.\/|#)[^)\s]+)(?:\s+&quot;([^&]*)&quot;)?\)/',
			function( $matches ) {
				$url   = $this->wiki_markdown_url_attr( $matches[2] );
				$title = isset( $matches[3] ) ? trim( html_entity_decode( $matches[3], ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) ) : '';
				if ( '' === $url ) {
					return esc_html( html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) );
				}

				return '<a href="' . $url . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '>' . esc_html( html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) ) . '</a>';
			},
			$text
		);
		$text = preg_replace_callback(
			'~(?<!["\'>])(https?://[^\s<]+)~',
			function( $matches ) {
				$url = html_entity_decode( rtrim( $matches[1], '.,;:)' ) );
				return '<a href="' . esc_url( $url ) . '">' . esc_html( $url ) . '</a>';
			},
			$text
		);
		return $text;
	}

	protected function wiki_render_markdown_table_cell( $cell ) {
		$cell = trim( (string) $cell );
		if ( preg_match( '~^https?://[^\s<]+$~i', $cell ) ) {
			$url = rtrim( $cell, '.,;:)' );
			$href = $this->wiki_markdown_url_attr( $url );
			if ( '' !== $href ) {
				return '<a class="vws-wiki-url" href="' . $href . '">' . esc_html( $url ) . '</a>';
			}
		}

		return $this->wiki_render_markdown_inline( $cell );
	}
}
