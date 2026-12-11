<?php
/**
 * CartTap AI Writer – product edit screen meta box.
 *
 * Supports the Classic product editor (post.php / post-new.php) only.
 * The newer WooCommerce Product Block Editor does NOT render PHP meta boxes;
 * it needs a dedicated integration (block / slot-fill registration). That
 * work is intentionally left out. Hook points for it:
 *   - self::is_supported_screen()  (filterable via `carttap_metabox_supported_screen`)
 *   - self::get_js_config()        (reusable editor/i18n configuration)
 *   - self::generate_content()     (AJAX endpoint is editor-agnostic)
 *
 * DOM contract for assets/admin.js (all IDs inside #carttap-ai-writer-app):
 *   #carttap-product-title      read-only title display (aria-live)
 *   #carttap-highlights         textarea            (#carttap-highlights-count = counter)
 *   #carttap-tone               select
 *   #carttap-generate           primary button      (#carttap-spinner, #carttap-status, #carttap-error)
 *   #carttap-results            preview wrapper (hidden until generated)
 *   #carttap-result-full        full description preview (HTML)
 *   #carttap-result-short       short description preview (HTML)
 *   #carttap-result-bullets     <ul> of three SEO bullets
 *   #carttap-insert-full | #carttap-insert-short | #carttap-insert-bullets
 *                               buttons, each with data-carttap-insert="full|short|bullets"
 * Fields intentionally have no `name` attribute so they never post with the product form.
 *
 * AJAX: action `carttap_generate_content`, POST fields: nonce, product_id,
 * title, highlights, tone.
 * Success: { success: true,  data: { full_description, short_description, seo_bullets[3] } }
 * Failure: { success: false, data: [ { code, message } ] }  (WP_Error via wp_send_json_error)
 *
 * @package CartTap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CartTap_Metabox {

	const META_BOX_ID       = 'carttap-ai-writer';
	const AJAX_ACTION       = 'carttap_generate_content';
	const NONCE_ACTION      = 'carttap_generate_content';
	const SCRIPT_HANDLE     = 'carttap-admin';
	const STYLE_HANDLE      = 'carttap-admin';
	const HIGHLIGHTS_MAX    = 1500;
	const TITLE_MAX         = 200;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'register_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'generate_content' ) );
		add_filter( 'postbox_classes_product_' . self::META_BOX_ID, array( __CLASS__, 'postbox_classes' ) );
	}

	/* ---------------------------------------------------------------------
	 * Screen support
	 * ------------------------------------------------------------------ */

	/**
	 * Whether the given screen is a Classic-editor product edit screen.
	 *
	 * @param WP_Screen|null $screen Screen object.
	 * @return bool
	 */
	private static function is_supported_screen( $screen ) {
		$supported = false;

		if ( $screen instanceof WP_Screen
			&& 'post' === $screen->base
			&& 'product' === $screen->post_type
			&& ! ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() )
		) {
			$supported = true;
		}

		/**
		 * Filters whether the CartTap AI Writer supports the current screen.
		 * A future Product Block Editor integration can hook in here.
		 *
		 * @param bool           $supported Whether the screen is supported.
		 * @param WP_Screen|null $screen    Current screen.
		 */
		return (bool) apply_filters( 'carttap_metabox_supported_screen', $supported, $screen );
	}

	/* ---------------------------------------------------------------------
	 * Meta box
	 * ------------------------------------------------------------------ */

	/**
	 * Register the meta box (Classic editor).
	 */
	public static function register_meta_box() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! self::is_supported_screen( $screen ) ) {
			return;
		}

		add_meta_box(
			self::META_BOX_ID,
			__( 'CartTap AI Writer', 'carttap-ai-product-description' ),
			array( __CLASS__, 'render_meta_box' ),
			'product',
			'normal',
			'high'
		);
	}

	/**
	 * Add a class to the postbox for styling.
	 *
	 * @param string[] $classes Existing classes.
	 * @return string[]
	 */
	public static function postbox_classes( $classes ) {
		$classes[] = 'carttap-postbox';
		return $classes;
	}

	/**
	 * Render the meta box.
	 *
	 * @param WP_Post $post Current product post.
	 */
	public static function render_meta_box( $post ) {
		$ready        = CartTap_Settings::is_ready();
		$status       = CartTap_API::get_status();
		$setup        = self::get_setup_link();
		$title        = isset( $post->post_title ) ? $post->post_title : '';
		$tones        = self::get_allowed_tones();
		$default_tone = isset( $tones['professional'] ) ? 'professional' : (string) key( $tones );
		?>
		<div id="carttap-ai-writer-app" class="carttap-panel" data-product-id="<?php echo esc_attr( (int) $post->ID ); ?>" data-carttap-theme="light">

			<div class="carttap-panel__header">
				<p class="carttap-subtitle description">
					<?php esc_html_e( 'Turn your product details into compelling product copy.', 'carttap-ai-product-description' ); ?>
				</p>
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

				<?php if ( ! $ready ) : ?>
				<div class="notice notice-warning inline carttap-notice-missing-key">
					<p>
						<?php
						if ( CartTap_API::STATUS_DISABLED === $status ) {
							esc_html_e( 'AI features are disabled on this site, so CartTap cannot generate content.', 'carttap-ai-product-description' );
						} elseif ( CartTap_API::STATUS_UNAVAILABLE === $status ) {
							esc_html_e( 'The WordPress AI Client was not found. CartTap requires WordPress 7.0 or newer.', 'carttap-ai-product-description' );
						} else {
							esc_html_e( 'No AI provider is connected yet. Connect Google Gemini, OpenAI or Anthropic so CartTap can generate content.', 'carttap-ai-product-description' );
							?>
							<a href="<?php echo esc_url( $setup['url'] ); ?>"><?php echo esc_html( $setup['label'] ); ?></a>
							<?php
						}
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="carttap-field carttap-field-title">
				<label for="carttap-product-title" class="carttap-label">
					<?php esc_html_e( 'Product title', 'carttap-ai-product-description' ); ?>
				</label>
				<input type="text"
					id="carttap-product-title"
					class="widefat carttap-product-title"
					value="<?php echo esc_attr( $title ); ?>"
					maxlength="<?php echo esc_attr( self::TITLE_MAX ); ?>"
					autocomplete="off"
					placeholder="<?php echo esc_attr__( 'Add a product title to get started.', 'carttap-ai-product-description' ); ?>">
			</div>

			<div class="carttap-field">
				<label for="carttap-highlights" class="carttap-label">
					<?php esc_html_e( 'Keywords & Product Highlights', 'carttap-ai-product-description' ); ?>
					<span class="carttap-optional">(<?php esc_html_e( 'optional', 'carttap-ai-product-description' ); ?>)</span>
				</label>
				<textarea id="carttap-highlights"
					class="widefat"
					rows="5"
					maxlength="<?php echo esc_attr( self::HIGHLIGHTS_MAX ); ?>"
					aria-describedby="carttap-highlights-count"
					placeholder="<?php echo esc_attr__( 'Enter target keywords, product benefits or important product details...', 'carttap-ai-product-description' ); ?>"></textarea>
				<p id="carttap-highlights-count" class="description carttap-counter">
					<?php
					/* translators: %d: maximum number of characters. */
					printf( esc_html__( 'Up to %d characters.', 'carttap-ai-product-description' ), (int) self::HIGHLIGHTS_MAX );
					?>
				</p>
			</div>

			<div class="carttap-field">
				<label for="carttap-tone" class="carttap-label">
					<?php esc_html_e( 'Writing Tone', 'carttap-ai-product-description' ); ?>
				</label>
				<select id="carttap-tone">
					<?php foreach ( $tones as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, $default_tone ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="carttap-actions">
				<button type="button"
					id="carttap-generate"
					class="button button-primary button-large"
					<?php disabled( ! $ready ); ?>>
					<?php esc_html_e( 'Generate with AI', 'carttap-ai-product-description' ); ?>
				</button>
				<span id="carttap-spinner" class="spinner" aria-hidden="true"></span>
			</div>

			<div id="carttap-status" class="screen-reader-text" role="status" aria-live="polite"></div>
			<div id="carttap-error" class="notice notice-error inline" role="alert" hidden></div>

			<div id="carttap-results" class="carttap-results" hidden>
				<h3 class="carttap-results-heading"><?php esc_html_e( 'Generated content', 'carttap-ai-product-description' ); ?></h3>

				<section class="carttap-result" aria-labelledby="carttap-result-full-heading">
					<h4 id="carttap-result-full-heading"><?php esc_html_e( 'Full Product Description', 'carttap-ai-product-description' ); ?></h4>
					<div id="carttap-result-full" class="carttap-result-body" tabindex="0"></div>
					<button type="button" id="carttap-insert-full" class="button" data-carttap-insert="full" disabled>
						<?php esc_html_e( 'Insert Full Description', 'carttap-ai-product-description' ); ?>
					</button>
				</section>

				<section class="carttap-result" aria-labelledby="carttap-result-short-heading">
					<h4 id="carttap-result-short-heading"><?php esc_html_e( 'Short Description', 'carttap-ai-product-description' ); ?></h4>
					<div id="carttap-result-short" class="carttap-result-body" tabindex="0"></div>
					<button type="button" id="carttap-insert-short" class="button" data-carttap-insert="short" disabled>
						<?php esc_html_e( 'Insert Short Description', 'carttap-ai-product-description' ); ?>
					</button>
				</section>

				<section class="carttap-result" aria-labelledby="carttap-result-bullets-heading">
					<h4 id="carttap-result-bullets-heading"><?php esc_html_e( 'SEO Bullet Points', 'carttap-ai-product-description' ); ?></h4>
					<ul id="carttap-result-bullets" class="carttap-result-body carttap-bullets" tabindex="0"></ul>
					<button type="button" id="carttap-insert-bullets" class="button" data-carttap-insert="bullets" disabled>
						<?php esc_html_e( 'Insert SEO Bullets', 'carttap-ai-product-description' ); ?>
					</button>
				</section>

				<p class="description carttap-insert-note">
					<?php esc_html_e( 'Inserted content is only placed in the editor. Click Update or Publish to save it.', 'carttap-ai-product-description' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Assets
	 * ------------------------------------------------------------------ */

	/**
	 * Enqueue admin assets on supported product edit screens only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! self::is_supported_screen( $screen ) ) {
			return;
		}

		$post = get_post();

		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		wp_enqueue_style(
			self::STYLE_HANDLE,
			CARTTAP_PLUGIN_URL . 'assets/admin.css',
			array(),
			CARTTAP_VERSION
		);

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			CARTTAP_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery', 'wp-a11y' ),
			CARTTAP_VERSION,
			true
		);

		wp_localize_script( self::SCRIPT_HANDLE, 'carttapAdmin', self::get_js_config( $post ) );
	}

	/**
	 * Data exposed to JavaScript. Never include keys or server configuration.
	 *
	 * @param WP_Post $post Current product post.
	 * @return array
	 */
	private static function get_js_config( $post ) {
		return array(
			'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
			'action'        => self::AJAX_ACTION,
			'nonce'         => wp_create_nonce( self::NONCE_ACTION ),
			'productId'     => (int) $post->ID,
			'productTitle'  => (string) $post->post_title,
			'hasApiKey'     => CartTap_Settings::is_ready(),
			'aiReady'       => CartTap_Settings::is_ready(),
			'settingsUrl'   => self::get_settings_url(),
			'connectorsUrl' => CartTap_Settings::get_connectors_url(),
			'maxHighlights' => self::HIGHLIGHTS_MAX,
			'editor'        => array(
				'type'          => 'classic',
				'titleSelector' => '#title',
				'full'          => array( 'editorId' => 'content' ),
				'short'         => array( 'editorId' => 'excerpt' ),
				// SEO bullets are appended to the full description as a <ul>.
				'bullets'       => array(
					'target' => 'full',
					'mode'   => 'append',
					'markup' => 'ul',
				),
			),
			'i18n'          => array(
				'generating'          => __( 'Generating content…', 'carttap-ai-product-description' ),
				'generated'           => __( 'Content generated. Review it below before inserting.', 'carttap-ai-product-description' ),
				'genericError'        => __( 'Something went wrong while generating content. Please try again.', 'carttap-ai-product-description' ),
				'networkError'        => __( 'The request failed. Check your connection and try again.', 'carttap-ai-product-description' ),
				'missingTitle'        => __( 'Please add a product title before generating content.', 'carttap-ai-product-description' ),
				'confirmReplaceFull'  => __( 'The full description already has content. Replace it with the generated description?', 'carttap-ai-product-description' ),
				'confirmReplaceShort' => __( 'The short description already has content. Replace it with the generated short description?', 'carttap-ai-product-description' ),
				'confirmAppendBullets' => __( 'The full description already has content. Append the SEO bullets to the end of it?', 'carttap-ai-product-description' ),
				'insertedFull'        => __( 'Full description inserted. Remember to save the product.', 'carttap-ai-product-description' ),
				'insertedShort'       => __( 'Short description inserted. Remember to save the product.', 'carttap-ai-product-description' ),
				'insertedBullets'     => __( 'SEO bullets inserted. Remember to save the product.', 'carttap-ai-product-description' ),
				'editorUnavailable'   => __( 'The editor field could not be found on this screen.', 'carttap-ai-product-description' ),
			),
		);
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * Handle the `carttap_generate_content` AJAX request.
	 */
	public static function generate_content() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			self::send_error( 'carttap_invalid_method', __( 'Invalid request method.', 'carttap-ai-product-description' ), 405 );
		}

		// 1. Nonce.
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			self::send_error( 'carttap_invalid_nonce', __( 'Your session has expired. Please reload the page and try again.', 'carttap-ai-product-description' ), 403 );
		}

		// 2. Capability.
		if ( ! current_user_can( 'edit_products' ) ) {
			self::send_error( 'carttap_forbidden', __( 'You are not allowed to generate product content.', 'carttap-ai-product-description' ), 403 );
		}

		// 3. Product ID and post type.
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;

		if ( ! $product_id ) {
			self::send_error( 'carttap_invalid_product', __( 'Invalid product.', 'carttap-ai-product-description' ), 400 );
		}

		$product_post = get_post( $product_id );

		if ( ! $product_post || 'product' !== $product_post->post_type ) {
			self::send_error( 'carttap_invalid_product', __( 'Invalid product.', 'carttap-ai-product-description' ), 400 );
		}

		// 4. Object-level capability.
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			self::send_error( 'carttap_forbidden', __( 'You are not allowed to edit this product.', 'carttap-ai-product-description' ), 403 );
		}

		// 5. Input validation.
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';

		if ( '' === $title ) {
			$title = sanitize_text_field( $product_post->post_title );
		}

		if ( '' === $title ) {
			self::send_error( 'carttap_missing_title', __( 'Please add a product title before generating content.', 'carttap-ai-product-description' ), 400 );
		}

		if ( mb_strlen( $title, 'UTF-8' ) > self::TITLE_MAX ) {
			self::send_error(
				'carttap_title_too_long',
				/* translators: %d: maximum characters. */
				sprintf( __( 'The product title must be %d characters or fewer.', 'carttap-ai-product-description' ), self::TITLE_MAX ),
				400
			);
		}

		$highlights = isset( $_POST['highlights'] ) ? sanitize_textarea_field( wp_unslash( $_POST['highlights'] ) ) : '';

		if ( mb_strlen( $highlights, 'UTF-8' ) > self::HIGHLIGHTS_MAX ) {
			self::send_error(
				'carttap_highlights_too_long',
				/* translators: %d: maximum characters. */
				sprintf( __( 'Keywords & highlights must be %d characters or fewer.', 'carttap-ai-product-description' ), self::HIGHLIGHTS_MAX ),
				400
			);
		}

		$tone  = isset( $_POST['tone'] ) ? sanitize_key( wp_unslash( $_POST['tone'] ) ) : '';
		$tones = self::get_allowed_tones();

		if ( '' === $tone || ! array_key_exists( $tone, $tones ) ) {
			self::send_error( 'carttap_invalid_tone', __( 'Please choose a valid writing tone.', 'carttap-ai-product-description' ), 400 );
		}

				// 6. Generate through the WordPress AI Client (provider and key are managed by WordPress).
		$result = CartTap_API::generate(
			array(
				'title'      => $title,
				'highlights' => $highlights,
				'tone'       => $tone,
			)
		);

		if ( is_wp_error( $result ) ) {
			$code    = (string) $result->get_error_code();
			$message = wp_strip_all_tags( (string) $result->get_error_message() );
			$setup   = array( 'carttap_ai_not_ready', 'carttap_ai_disabled', 'carttap_ai_client_missing' );

			self::send_error(
				'' !== $code ? $code : 'carttap_api_error',
				'' !== $message ? $message : __( 'The AI provider returned an error.', 'carttap-ai-product-description' ),
				in_array( $code, $setup, true ) ? 400 : 502
			);
		}

		// 8. Validate and sanitize the response shape.
		$normalized = self::normalize_result( $result );

		if ( is_wp_error( $normalized ) ) {
			self::send_error( $normalized->get_error_code(), $normalized->get_error_message(), 502 );
		}

		wp_send_json_success( $normalized );
	}

	/**
	 * Validate and sanitize the CartTap_API result.
	 *
	 * @param mixed $result API result.
	 * @return array|WP_Error
	 */
	private static function normalize_result( $result ) {
		$invalid = new WP_Error(
			'carttap_invalid_response',
			__( 'The AI provider returned an unexpected response. Please try again.', 'carttap-ai-product-description' )
		);

		if ( ! is_array( $result )
			|| ! isset( $result['full_description'], $result['short_description'], $result['seo_bullets'] )
			|| ! is_string( $result['full_description'] )
			|| ! is_string( $result['short_description'] )
			|| ! is_array( $result['seo_bullets'] )
		) {
			return $invalid;
		}

		$full  = trim( wp_kses_post( $result['full_description'] ) );
		$short = trim( wp_kses_post( $result['short_description'] ) );

		$bullets = array();
		foreach ( $result['seo_bullets'] as $bullet ) {
			if ( ! is_scalar( $bullet ) ) {
				continue;
			}
			$bullet = trim( sanitize_text_field( (string) $bullet ) );
			if ( '' !== $bullet ) {
				$bullets[] = $bullet;
			}
		}
		$bullets = array_slice( $bullets, 0, 3 );

		if ( '' === $full || '' === $short || 3 !== count( $bullets ) ) {
			return $invalid;
		}

		return array(
			'full_description'  => $full,
			'short_description' => $short,
			'seo_bullets'       => $bullets,
		);
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Tone allowlist (slug => label), sourced from CartTap_API.
	 *
	 * @return array<string,string>
	 */
	private static function get_allowed_tones() {
		$tones = CartTap_API::get_tones();

		if ( ! is_array( $tones ) || empty( $tones ) ) {
			$tones = array(
				'professional' => __( 'Professional', 'carttap-ai-product-description' ),
				'persuasive'   => __( 'Persuasive', 'carttap-ai-product-description' ),
				'friendly'     => __( 'Friendly', 'carttap-ai-product-description' ),
				'luxury'       => __( 'Luxury', 'carttap-ai-product-description' ),
			);
		}

		return $tones;
	}

	/**
	 * URL of the WooCommerce → CartTap AI settings page.
	 * Adjust via the `carttap_settings_url` filter if the page slug differs.
	 *
	 * @return string
	 */
	private static function get_settings_url() {
		$url = CartTap_Settings::get_settings_url();

		/**
		 * Filters the CartTap settings page URL.
		 *
		 * @param string $url Settings URL.
		 */
		return (string) apply_filters( 'carttap_settings_url', $url );
	}

	/**
	 * Where to send a user who still has to connect an AI provider.
	 * Administrators go to Settings → Connectors; others go to the CartTap page.
	 *
	 * @return array{url:string,label:string}
	 */
	private static function get_setup_link() {
		if ( current_user_can( 'manage_options' ) ) {
			return array(
				'url'   => CartTap_Settings::get_connectors_url(),
				'label' => __( 'Open Settings → Connectors', 'carttap-ai-product-description' ),
			);
		}

		return array(
			'url'   => self::get_settings_url(),
			'label' => __( 'WooCommerce → CartTap AI', 'carttap-ai-product-description' ),
		);
	}

	/**
	 * Send a JSON error through wp_send_json_error() using a WP_Error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param int    $status  HTTP status.
	 */
	private static function send_error( $code, $message, $status = 400 ) {
		wp_send_json_error( new WP_Error( $code, $message ), $status );
	}
}