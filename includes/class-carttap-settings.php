<?php
/**
 * CartTap settings page.
 *
 * Builds WooCommerce → CartTap AI. Provider choice and API keys are managed by
 * WordPress core under Settings → Connectors; this page guides the user there,
 * shows whether the WordPress AI Client has a text-generation provider ready,
 * and provides a server-side "Test Connection" AJAX action that runs a live
 * prompt through wp_ai_client_prompt(). CartTap stores no provider settings and
 * never handles an API key.
 *
 * @package CartTap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CartTap_Settings
 */
class CartTap_Settings {

	const CAPABILITY   = 'manage_woocommerce';
	const PAGE_SLUG    = 'carttap-ai-product-description';
	const AJAX_ACTION  = 'carttap_test_connection';
	const NONCE_ACTION = 'carttap_test_connection';
	const ASSET_HANDLE = 'carttap-settings';

	/**
	 * Option used by CartTap 1.0 development builds to store provider choice and
	 * API keys. No longer used; removed on the next admin request.
	 */
	const LEGACY_OPTION_NAME = 'carttap_settings';

	/**
	 * Hook suffix returned by add_submenu_page(); used to load assets only on our screen.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Guard against registering hooks twice.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Register hooks. Called by the bootstrap file.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'cleanup_legacy_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_test_connection' ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Public getters for other CartTap classes (server-side use only).
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Readiness of the WordPress AI Client (see CartTap_API::STATUS_*).
	 *
	 * @return string
	 */
	public static function get_status() {
		return class_exists( 'CartTap_API' ) ? CartTap_API::get_status() : 'unavailable';
	}

	/**
	 * Whether the WordPress AI Client has a text-generation provider ready.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return class_exists( 'CartTap_API' ) && CartTap_API::is_available();
	}

	/**
	 * URL of Settings → Connectors.
	 *
	 * @return string
	 */
	public static function get_connectors_url() {
		return admin_url( 'options-connectors.php' );
	}

	/**
	 * URL of the CartTap settings page.
	 *
	 * @return string
	 */
	public static function get_settings_url() {
		return admin_url( 'admin.php?page=' . self::PAGE_SLUG );
	}

	/**
	 * Deprecated since the move to the WordPress AI Client: use is_ready().
	 *
	 * @deprecated Provider and API key are managed by WordPress (Settings → Connectors).
	 * @return bool
	 */
	public static function has_api_key() {
		return self::is_ready();
	}

	/**
	 * Deprecated: WordPress now owns provider selection.
	 *
	 * @deprecated Provider is chosen by the WordPress AI Client.
	 * @return string Always an empty string.
	 */
	public static function get_provider() {
		return '';
	}

	/**
	 * Deprecated: WordPress now owns provider selection.
	 *
	 * @deprecated Provider is chosen by the WordPress AI Client.
	 * @return string Always an empty string.
	 */
	public static function get_api_provider() {
		return '';
	}

	/**
	 * Deprecated: CartTap no longer has access to API keys.
	 *
	 * @deprecated Keys are stored and used by WordPress core only.
	 * @return string Always an empty string.
	 */
	public static function get_api_key() {
		return '';
	}

	/*
	 * ---------------------------------------------------------------------
	 * Menu, cleanup, assets.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Add WooCommerce → CartTap AI.
	 *
	 * @return void
	 */
	public static function register_menu() {
		$hook = add_submenu_page(
			'woocommerce',
			__( 'CartTap AI Settings', 'carttap-ai-product-description' ),
			__( 'CartTap AI', 'carttap-ai-product-description' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);

		self::$hook_suffix = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Remove the unused option that earlier builds used to store API keys, so no
	 * keys are left behind in the database.
	 *
	 * @return void
	 */
	public static function cleanup_legacy_settings() {
		if ( false !== get_option( self::LEGACY_OPTION_NAME, false ) ) {
			delete_option( self::LEGACY_OPTION_NAME );
		}
	}

	/**
	 * Enqueue CSS and JS on the CartTap settings screen only.
	 *
	 * Assets are registered as source-less handles with inline code, so this
	 * class is self-contained. Only the AJAX URL, a nonce and UI strings are
	 * localized.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( '' === self::$hook_suffix || self::$hook_suffix !== $hook_suffix ) {
			return;
		}

		wp_register_style( self::ASSET_HANDLE, false, array(), CARTTAP_VERSION );
		wp_enqueue_style( self::ASSET_HANDLE );
		wp_add_inline_style( self::ASSET_HANDLE, self::get_css() );

		wp_register_script( self::ASSET_HANDLE, false, array(), CARTTAP_VERSION, true );
		wp_enqueue_script( self::ASSET_HANDLE );
		wp_localize_script(
			self::ASSET_HANDLE,
			'carttapSettings',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'i18n'    => array(
					'testing'      => __( 'Testing connection…', 'carttap-ai-product-description' ),
					'genericError' => __( 'The connection test failed. Reload this page and try again.', 'carttap-ai-product-description' ),
					'networkError' => __( 'Could not reach your site. Check your connection and try again.', 'carttap-ai-product-description' ),
				),
			)
		);
		wp_add_inline_script( self::ASSET_HANDLE, self::get_js() );
	}

	/*
	 * ---------------------------------------------------------------------
	 * AJAX: Test Connection.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Run a live prompt through the WordPress AI Client.
	 *
	 * @return void
	 */
	public static function ajax_test_connection() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to do this.', 'carttap-ai-product-description' ) ),
				403
			);
		}

		if ( ! class_exists( 'CartTap_API' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'The CartTap API component is not available.', 'carttap-ai-product-description' ) ),
				500
			);
		}

		$result = CartTap_API::test_connection();

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'Connection successful. The WordPress AI Client generated a response.', 'carttap-ai-product-description' ),
			)
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Page rendering.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die(
				esc_html__( 'You do not have permission to access this page.', 'carttap-ai-product-description' ),
				'',
				array( 'response' => 403 )
			);
		}

		$status        = self::get_status();
		$state         = self::get_status_display( $status );
		$providers     = self::get_provider_details();
		$can_configure = current_user_can( 'manage_options' );
		?>
		<div class="wrap carttap-wrap" data-carttap-theme="light">
			<div class="carttap-header">
				<h1 class="carttap-title"><?php esc_html_e( 'CartTap AI Settings', 'carttap-ai-product-description' ); ?></h1>
				<button
					type="button"
					class="carttap-theme-toggle"
					aria-label="<?php echo esc_attr__( 'Switch to dark mode', 'carttap-ai-product-description' ); ?>"
					title="<?php echo esc_attr__( 'Switch to dark mode', 'carttap-ai-product-description' ); ?>"
					data-label-dark="<?php echo esc_attr__( 'Switch to dark mode', 'carttap-ai-product-description' ); ?>"
					data-label-light="<?php echo esc_attr__( 'Switch to light mode', 'carttap-ai-product-description' ); ?>"
				>
					<span class="carttap-theme-toggle__icon carttap-theme-toggle__icon--moon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg></span>
					<span class="carttap-theme-toggle__icon carttap-theme-toggle__icon--sun" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg></span>
				</button>
			</div>
			<hr class="wp-header-end">

			<p class="carttap-lead">
				<?php esc_html_e( 'Generate WooCommerce product descriptions, short descriptions and SEO bullet points with the AI provider connected to your WordPress site.', 'carttap-ai-product-description' ); ?>
			</p>

			<div class="carttap-layout">
				<div class="carttap-main">

					<div class="carttap-card">
						<h2 class="carttap-card__title"><?php esc_html_e( 'AI connection', 'carttap-ai-product-description' ); ?></h2>
						<p class="carttap-card__desc"><?php esc_html_e( 'CartTap uses the WordPress AI Client. Providers and API keys are managed by WordPress, not by CartTap.', 'carttap-ai-product-description' ); ?></p>

						<div class="carttap-status-row">
							<span class="carttap-pill carttap-pill--<?php echo esc_attr( $state['class'] ); ?>"><?php echo esc_html( $state['pill'] ); ?></span>
							<p class="carttap-status carttap-status--<?php echo esc_attr( $state['class'] ); ?>">
								<span class="carttap-dot" aria-hidden="true"></span>
								<span><?php echo esc_html( $state['text'] ); ?></span>
							</p>
						</div>

						<div class="carttap-actions">
							<button type="button" class="button button-primary carttap-btn" id="carttap-test-connection" aria-describedby="carttap-test-note">
								<?php esc_html_e( 'Test Connection', 'carttap-ai-product-description' ); ?>
							</button>
							<span class="carttap-test-result" id="carttap-test-result" role="status" aria-live="polite"></span>
						</div>
						<p class="carttap-note" id="carttap-test-note">
							<?php esc_html_e( 'Test Connection sends a very small live request through the WordPress AI Client to your connected provider.', 'carttap-ai-product-description' ); ?>
						</p>
					</div>

					<div class="carttap-card">
						<h2 class="carttap-card__title"><?php esc_html_e( 'Connect an AI provider', 'carttap-ai-product-description' ); ?></h2>
						<p class="carttap-card__desc" id="carttap-connect-desc">
							<?php esc_html_e( 'Add an API key for Google Gemini, OpenAI or Anthropic under Settings → Connectors. WordPress stores the key and routes every AI request.', 'carttap-ai-product-description' ); ?>
						</p>

						<ul class="carttap-provider-list" aria-describedby="carttap-connect-desc">
							<?php foreach ( $providers as $provider ) : ?>
								<li class="carttap-provider-row">
									<span class="carttap-provider__badge" aria-hidden="true"><?php echo esc_html( $provider['badge'] ); ?></span>
									<span class="carttap-provider__text">
										<span class="carttap-provider__name"><?php echo esc_html( $provider['label'] ); ?></span>
										<span class="carttap-help">
											<a href="<?php echo esc_url( $provider['key_url'] ); ?>" target="_blank" rel="noopener noreferrer">
												<?php
												printf(
													/* translators: %s: provider name. */
													esc_html__( 'Get a %s API key', 'carttap-ai-product-description' ),
													esc_html( $provider['label'] )
												);
												?>
												<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'carttap-ai-product-description' ); ?></span>
											</a>
										</span>
										<span class="carttap-url-hint">
											<?php esc_html_e( 'Link blocked? Copy this address into a normal browser tab:', 'carttap-ai-product-description' ); ?>
											<code class="carttap-url"><?php echo esc_html( $provider['key_host'] ); ?></code>
										</span>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>

						<div class="carttap-actions">
							<?php if ( $can_configure ) : ?>
								<a class="button button-primary carttap-btn" href="<?php echo esc_url( self::get_connectors_url() ); ?>">
									<?php esc_html_e( 'Open Settings → Connectors', 'carttap-ai-product-description' ); ?>
								</a>
							<?php else : ?>
								<p class="carttap-note carttap-note--inline">
									<?php esc_html_e( 'Ask a site administrator to connect a provider under Settings → Connectors.', 'carttap-ai-product-description' ); ?>
								</p>
							<?php endif; ?>
						</div>
					</div>

					<div class="carttap-card carttap-card--privacy">
						<h2 class="carttap-card__title"><?php esc_html_e( 'Privacy and costs', 'carttap-ai-product-description' ); ?></h2>
						<ul class="carttap-list">
							<li><?php esc_html_e( 'API keys are stored and used by WordPress core. CartTap never sees, stores or sends them.', 'carttap-ai-product-description' ); ?></li>
							<li><?php esc_html_e( 'Product information is sent to your connected AI provider through the WordPress AI Client only when you request generation or run Test Connection.', 'carttap-ai-product-description' ); ?></li>
							<li><?php esc_html_e( 'CartTap does not operate its own AI server.', 'carttap-ai-product-description' ); ?></li>
							<li><?php esc_html_e( 'API usage may incur charges from your provider.', 'carttap-ai-product-description' ); ?></li>
						</ul>
					</div>
				</div>

				<aside class="carttap-aside" aria-labelledby="carttap-guide-title">
					<div class="carttap-card carttap-guide">
						<h2 class="carttap-card__title" id="carttap-guide-title"><?php esc_html_e( 'Quick Start Guide', 'carttap-ai-product-description' ); ?></h2>
						<p class="carttap-card__desc"><?php esc_html_e( 'Generate your first product description in three steps.', 'carttap-ai-product-description' ); ?></p>

						<ol class="carttap-steps">
							<li>
								<span class="carttap-steps__title"><?php esc_html_e( 'Connect your provider', 'carttap-ai-product-description' ); ?></span>
								<?php esc_html_e( 'Open Settings → Connectors and add an API key for Google Gemini, OpenAI or Anthropic.', 'carttap-ai-product-description' ); ?>
							</li>
							<li>
								<span class="carttap-steps__title"><?php esc_html_e( 'Open a product', 'carttap-ai-product-description' ); ?></span>
								<?php esc_html_e( 'Open Products → Add New (or edit any existing WooCommerce product).', 'carttap-ai-product-description' ); ?>
							</li>
							<li>
								<span class="carttap-steps__title"><?php esc_html_e( 'Generate content', 'carttap-ai-product-description' ); ?></span>
								<?php esc_html_e( 'Scroll down to the "CartTap AI Writer" box, add product highlights, pick a tone, and click "Generate with AI".', 'carttap-ai-product-description' ); ?>
							</li>
						</ol>

						<?php if ( current_user_can( 'edit_products' ) ) : ?>
							<a class="button button-primary carttap-btn carttap-guide__cta" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=product' ) ); ?>">
								<?php esc_html_e( 'Open Add New Product →', 'carttap-ai-product-description' ); ?>
							</a>
						<?php endif; ?>
					</div>
				</aside>
			</div>
		</div>
		<?php
	}

	/*
	 * ---------------------------------------------------------------------
	 * Internals.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Pill label, status sentence and style for a readiness state.
	 *
	 * @param string $status One of the CartTap_API::STATUS_* values.
	 * @return array{class:string,pill:string,text:string}
	 */
	private static function get_status_display( $status ) {
		if ( 'ready' === $status ) {
			return array(
				'class' => 'ok',
				'pill'  => __( 'Ready', 'carttap-ai-product-description' ),
				'text'  => __( 'The WordPress AI Client has a text-generation provider ready.', 'carttap-ai-product-description' ),
			);
		}

		if ( 'disabled' === $status ) {
			return array(
				'class' => 'none',
				'pill'  => __( 'AI disabled', 'carttap-ai-product-description' ),
				'text'  => __( 'AI features are disabled on this site, so CartTap cannot generate content.', 'carttap-ai-product-description' ),
			);
		}

		if ( 'unavailable' === $status ) {
			return array(
				'class' => 'none',
				'pill'  => __( 'Unavailable', 'carttap-ai-product-description' ),
				'text'  => __( 'The WordPress AI Client was not found. CartTap requires WordPress 7.0 or newer.', 'carttap-ai-product-description' ),
			);
		}

		return array(
			'class' => 'none',
			'pill'  => __( 'Not connected', 'carttap-ai-product-description' ),
			'text'  => __( 'No AI provider is ready for text generation yet. Connect one under Settings → Connectors.', 'carttap-ai-product-description' ),
		);
	}

	/**
	 * Provider display details (informational: WordPress decides which connected
	 * provider answers a request).
	 *
	 * @return array<int,array<string,string>>
	 */
	private static function get_provider_details() {
		return array(
			array(
				'label'    => __( 'Google Gemini', 'carttap-ai-product-description' ),
				'badge'    => 'G',
				'key_url'  => 'https://aistudio.google.com/apikey',
				'key_host' => 'aistudio.google.com/apikey',
			),
			array(
				'label'    => __( 'OpenAI', 'carttap-ai-product-description' ),
				'badge'    => 'O',
				'key_url'  => 'https://platform.openai.com/api-keys',
				'key_host' => 'platform.openai.com/api-keys',
			),
			array(
				'label'    => __( 'Anthropic', 'carttap-ai-product-description' ),
				'badge'    => 'A',
				'key_url'  => 'https://platform.claude.com/settings/keys',
				'key_host' => 'platform.claude.com/settings/keys',
			),
		);
	}

	/**
	 * Admin CSS, scoped to .carttap-wrap. Native font stack is inherited from
	 * WordPress; no external fonts, frameworks or icon libraries.
	 *
	 * @return string
	 */
	private static function get_css() {
		return <<<'CSS'
.carttap-wrap{--ct-navy:#101a3a;--ct-text:#475467;--ct-muted:#667085;--ct-border:#e4e7ec;--ct-line:#d5d9f7;--ct-accent:#5b5bd6;--ct-accent-dark:#4646b8;--ct-accent-soft:#f4f3ff;--ct-ok:#067647;--ct-ok-soft:#ecfdf3;--ct-error:#b42318;box-sizing:border-box;max-width:100%;margin:24px 20px 40px 2px;padding:32px;background:#fff;border:1px solid var(--ct-border);border-radius:20px;color:var(--ct-text);font-size:14px;line-height:1.6}
.carttap-wrap *,.carttap-wrap *::before,.carttap-wrap *::after{box-sizing:border-box}
.carttap-wrap [hidden]{display:none!important}
.carttap-title{margin:0 0 6px;padding:0;color:var(--ct-navy);font-size:28px;font-weight:700;line-height:1.25;letter-spacing:-.01em}
.carttap-lead{margin:0 0 28px;max-width:62ch;color:var(--ct-muted);font-size:15px}
.carttap-card{margin:0 0 20px;padding:24px;background:#fff;border:1px solid var(--ct-border);border-radius:14px}
.carttap-card__title{display:block;float:none;width:auto;margin:0 0 4px;padding:0;color:var(--ct-navy);font-size:17px;font-weight:600;line-height:1.4}
.carttap-card__desc{margin:0 0 18px;color:var(--ct-muted)}
.carttap-status-row{display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin:0 0 20px}
.carttap-status{display:flex;align-items:flex-start;gap:8px;margin:0}
.carttap-dot{flex:0 0 auto;width:8px;height:8px;margin-top:8px;background:#98a2b3;border-radius:50%}
.carttap-status--ok .carttap-dot{background:var(--ct-ok)}
.carttap-pill{flex:0 0 auto;padding:2px 10px;font-size:12px;font-weight:600;white-space:nowrap;border-radius:999px}
.carttap-pill--ok{color:var(--ct-ok);background:var(--ct-ok-soft)}
.carttap-pill--none{color:#475467;background:#f2f4f7}
.carttap-provider-list{display:grid;gap:12px;margin:0 0 20px;padding:0;list-style:none}
.carttap-provider-row{display:flex;align-items:flex-start;gap:14px;margin:0;padding:16px;background:#fff;border:1px solid var(--ct-border);border-radius:14px}
.carttap-provider__badge{display:flex;flex:0 0 auto;align-items:center;justify-content:center;width:40px;height:40px;color:#fff;font-size:17px;font-weight:700;background:linear-gradient(135deg,#6366f1,#8b5cf6);border-radius:12px}
.carttap-provider__text{display:flex;flex:1 1 auto;flex-direction:column;min-width:0}
.carttap-provider__name{color:var(--ct-navy);font-size:15px;font-weight:600}
.carttap-help{display:block;margin:2px 0 0}
.carttap-help a{color:var(--ct-accent-dark);font-weight:500}
.carttap-url-hint{display:block;margin:4px 0 0;color:var(--ct-muted);font-size:13px}
.carttap-url{display:inline-block;margin:2px 0 0;padding:1px 8px;color:var(--ct-navy);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;font-size:12px;background:#f2f4f7;border:1px solid var(--ct-border);border-radius:6px;overflow-wrap:anywhere;-webkit-user-select:all;user-select:all}
.carttap-actions{display:flex;flex-wrap:wrap;align-items:center;gap:12px;margin:0 0 8px}
.wp-core-ui .carttap-wrap .carttap-btn{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:0 22px;font-size:14px;font-weight:600;line-height:1.2;text-decoration:none;border-radius:999px;box-shadow:none;transition:background-color .15s,border-color .15s}
.wp-core-ui .carttap-wrap .carttap-btn.button-primary{color:#fff;background:var(--ct-accent);border-color:var(--ct-accent)}
.wp-core-ui .carttap-wrap .carttap-btn.button-primary:hover,.wp-core-ui .carttap-wrap .carttap-btn.button-primary:focus{color:#fff;background:var(--ct-accent-dark);border-color:var(--ct-accent-dark)}
.wp-core-ui .carttap-wrap .carttap-btn:focus{box-shadow:0 0 0 3px rgba(91,91,214,.25);outline:2px solid transparent}
.wp-core-ui .carttap-wrap .carttap-btn[disabled]{opacity:.6}
.carttap-test-result{font-weight:500}
.carttap-test-result--ok{color:var(--ct-ok)}
.carttap-test-result--ok::before{content:"\2713\00a0"}
.carttap-test-result--error{color:var(--ct-error)}
.carttap-test-result--error::before{content:"\2715\00a0"}
.carttap-test-result--info{color:var(--ct-muted)}
.carttap-note{max-width:62ch;margin:0 0 8px;color:var(--ct-muted);font-size:13px}
.carttap-note--inline{margin:0}
.carttap-card--privacy{margin-bottom:0;background:#fafafe}
.carttap-list{margin:12px 0 0;padding-left:20px;list-style:disc}
.carttap-list li{margin:0 0 6px}
.carttap-layout{display:grid;grid-template-columns:minmax(0,1.65fr) minmax(320px,1fr);gap:28px;align-items:start}
.carttap-main,.carttap-aside{min-width:0}
.carttap-guide{position:sticky;top:48px;margin:0;background:var(--ct-accent-soft);border-color:var(--ct-line)}
.carttap-steps{margin:0 0 22px;padding:0;list-style:none;counter-reset:ct-step}
.carttap-steps li{position:relative;margin:0 0 20px;padding:0 0 0 42px;color:var(--ct-text);counter-increment:ct-step}
.carttap-steps li:last-child{margin-bottom:0}
.carttap-steps li::before{position:absolute;top:0;left:0;display:flex;align-items:center;justify-content:center;width:28px;height:28px;color:#fff;font-size:13px;font-weight:700;line-height:1;content:counter(ct-step);background:var(--ct-accent-dark);border-radius:50%}
.carttap-steps li:not(:last-child)::after{position:absolute;top:34px;bottom:-14px;left:13px;width:2px;content:"";background:var(--ct-line)}
.carttap-steps__title{display:block;margin:0 0 2px;color:var(--ct-navy);font-size:14px;font-weight:600}
.wp-core-ui .carttap-wrap .carttap-guide__cta{display:flex;width:100%;text-align:center}
@media (max-width:1100px){.carttap-layout{grid-template-columns:minmax(0,1fr)}.carttap-guide{position:static}.carttap-aside{margin-top:4px}}
@media (max-width:782px){.carttap-wrap{margin:16px 10px 32px 0;padding:20px}.carttap-card{padding:18px}}
@media (prefers-reduced-motion:reduce){.carttap-wrap *,.carttap-wrap *::before,.carttap-wrap *::after{transition:none!important}}

.carttap-header{display:flex;align-items:center;justify-content:space-between;gap:16px;margin:0 0 6px}
.carttap-header .carttap-title{margin:0}
.carttap-theme-toggle{display:inline-flex;flex:0 0 auto;align-items:center;justify-content:center;width:40px;height:40px;margin:0;padding:0;color:#667085;background:#fff;border:1px solid #d0d5dd;border-radius:999px;cursor:pointer;transition:color .15s,background-color .15s,border-color .15s}
.carttap-theme-toggle:hover{color:#4646b8;background:#f4f3ff;border-color:#5b5bd6}
.carttap-theme-toggle:focus-visible{outline:2px solid #5b5bd6;outline-offset:2px}
.carttap-theme-toggle__icon{display:inline-flex}
.carttap-theme-toggle__icon svg{display:block;width:20px;height:20px}
.carttap-theme-toggle__icon--sun{display:none}
.carttap-wrap[data-carttap-theme="dark"]{--ct-navy:#f8fafc;--ct-text:#cbd5e1;--ct-muted:#94a3b8;--ct-border:#334155;--ct-line:#3b3f8f;--ct-accent:#6366f1;--ct-accent-dark:#4f46e5;--ct-accent-soft:#1e1b4b;--ct-ok:#4ade80;--ct-ok-soft:rgba(74,222,128,.14);--ct-error:#f87171;color-scheme:dark;background:#0f172a}
.carttap-wrap[data-carttap-theme="dark"] .carttap-theme-toggle{color:#e2e8f0;background:#1e293b;border-color:#475569}
.carttap-wrap[data-carttap-theme="dark"] .carttap-theme-toggle:hover{color:#fff;background:#334155;border-color:#6366f1}
.carttap-wrap[data-carttap-theme="dark"] .carttap-theme-toggle:focus-visible{outline-color:#818cf8}
.carttap-wrap[data-carttap-theme="dark"] .carttap-theme-toggle__icon--moon{display:none}
.carttap-wrap[data-carttap-theme="dark"] .carttap-theme-toggle__icon--sun{display:inline-flex;color:#fbbf24}
.carttap-wrap[data-carttap-theme="dark"] .carttap-card{background:#1e293b}
.carttap-wrap[data-carttap-theme="dark"] .carttap-guide{background:#1e1b4b;border-color:#3b3f8f}
.carttap-wrap[data-carttap-theme="dark"] .carttap-steps li::before{color:#fff;background:#4f46e5}
.carttap-wrap[data-carttap-theme="dark"] .carttap-steps li:not(:last-child)::after{background:#3b3f8f}
.carttap-wrap[data-carttap-theme="dark"] .carttap-url{color:#e2e8f0;background:#0f172a;border-color:#475569}
.carttap-wrap[data-carttap-theme="dark"] .carttap-card--privacy{background:#1e293b}
.carttap-wrap[data-carttap-theme="dark"] .carttap-provider-row{background:#0f172a}
.carttap-wrap[data-carttap-theme="dark"] .carttap-pill--none{color:#cbd5e1;background:#334155}
.carttap-wrap[data-carttap-theme="dark"] .carttap-dot{background:#64748b}
.carttap-wrap[data-carttap-theme="dark"] .carttap-status--ok .carttap-dot{background:#4ade80}
.carttap-wrap[data-carttap-theme="dark"] .carttap-help a{color:#a5b4fc}
.carttap-wrap[data-carttap-theme="dark"] .carttap-help a:hover,.carttap-wrap[data-carttap-theme="dark"] .carttap-help a:focus{color:#c7d2fe}
.wp-core-ui .carttap-wrap[data-carttap-theme="dark"] .carttap-btn.button-primary{color:#fff;background:#4f46e5;border-color:#4f46e5}
.wp-core-ui .carttap-wrap[data-carttap-theme="dark"] .carttap-btn.button-primary:hover,.wp-core-ui .carttap-wrap[data-carttap-theme="dark"] .carttap-btn.button-primary:focus{color:#fff;background:#4338ca;border-color:#4338ca}
.wp-core-ui .carttap-wrap[data-carttap-theme="dark"] .carttap-btn:focus{box-shadow:0 0 0 3px rgba(129,140,248,.45)}
.wp-core-ui .carttap-wrap[data-carttap-theme="dark"] .carttap-btn[disabled]{color:#64748b!important;background:#1e293b!important;border-color:#334155!important}
.carttap-wrap[data-carttap-theme="dark"] .notice{color:#f8fafc;background:#1e293b;border-top-color:#334155;border-right-color:#334155;border-bottom-color:#334155;box-shadow:none}
.carttap-wrap[data-carttap-theme="dark"] .notice a{color:#a5b4fc}
.carttap-wrap[data-carttap-theme="dark"] .notice-dismiss:before{color:#cbd5e1}

CSS;
	}

	/**
	 * Admin JS (vanilla). Reads only the localized config; never handles a key.
	 *
	 * @return string
	 */
	private static function get_js() {
		return <<<'JS'
(function () {
	'use strict';

	var config = window.carttapSettings;
	var testButton = document.getElementById('carttap-test-connection');
	var result = document.getElementById('carttap-test-result');

	if (!config || !testButton || !result) {
		return;
	}

	function setResult(type, message) {
		result.className = 'carttap-test-result' + (type ? ' carttap-test-result--' + type : '');
		result.textContent = message || '';
	}

	testButton.addEventListener('click', function () {
		var body;

		testButton.disabled = true;
		testButton.setAttribute('aria-busy', 'true');
		setResult('info', config.i18n.testing);

		body = new URLSearchParams();
		body.append('action', config.action);
		body.append('nonce', config.nonce);

		fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (response) {
				return response.json();
			})
			.then(function (payload) {
				if (payload && payload.data && typeof payload.data.message === 'string') {
					setResult(payload.success ? 'ok' : 'error', payload.data.message);
				} else {
					setResult('error', config.i18n.genericError);
				}
			})
			.catch(function () {
				setResult('error', config.i18n.networkError);
			})
			.then(function () {
				testButton.disabled = false;
				testButton.removeAttribute('aria-busy');
			});
	});
}());

(function () {
	'use strict';

	var KEY = 'carttap_theme';
	var root = document.querySelector('.carttap-wrap');
	var toggle = root ? root.querySelector('.carttap-theme-toggle') : null;

	if (!root || !toggle) {
		return;
	}

	function readTheme() {
		try {
			return window.localStorage.getItem(KEY) === 'dark' ? 'dark' : 'light';
		} catch (e) {
			return 'light';
		}
	}

	function saveTheme(theme) {
		try {
			window.localStorage.setItem(KEY, theme);
		} catch (e) {}
	}

	function applyTheme(theme) {
		var label = toggle.getAttribute(theme === 'dark' ? 'data-label-light' : 'data-label-dark');
		root.setAttribute('data-carttap-theme', theme);
		if (label) {
			toggle.setAttribute('aria-label', label);
			toggle.setAttribute('title', label);
		}
	}

	applyTheme(readTheme());

	toggle.addEventListener('click', function () {
		var next = root.getAttribute('data-carttap-theme') === 'dark' ? 'light' : 'dark';
		applyTheme(next);
		saveTheme(next);
	});

	window.addEventListener('storage', function (event) {
		if (event.key === KEY) {
			applyTheme(readTheme());
		}
	});
}());

JS;
	}
}