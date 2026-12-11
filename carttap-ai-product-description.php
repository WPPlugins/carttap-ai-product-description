<?php
/**
 * Plugin Name:       CartTap – AI Product Description Generator for WooCommerce
 * Description:       Generate AI-powered WooCommerce product descriptions, short descriptions and SEO bullet points using your own API key.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            Rudraksh Chauhan
 * Text Domain:       carttap-ai-product-description
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package CartTap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Constants.
 */
define( 'CARTTAP_VERSION', '1.0.0' );
define( 'CARTTAP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CARTTAP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CARTTAP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'CARTTAP_MIN_PHP_VERSION', '7.4' );
define( 'CARTTAP_MIN_WP_VERSION', '7.0' );

/**
 * Queue an error notice for users who can manage plugins.
 *
 * @param string $message Plain-text (already translated) message. Escaped on output.
 * @return void
 */
function carttap_add_admin_notice( $message ) {
	add_action(
		'admin_notices',
		function () use ( $message ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( $message )
			);
		}
	);
}

/**
 * Declare compatibility with High-Performance Order Storage (HPOS).
 * CartTap does not read or modify orders.
 *
 * Deliberately NOT declaring compatibility with the Product Block Editor.
 *
 * @return void
 */
function carttap_declare_hpos_compatibility() {
	if ( class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			__FILE__,
			true
		);
	}
}
add_action( 'before_woocommerce_init', 'carttap_declare_hpos_compatibility' );

/**
 * Add a bold "Settings" link next to "Deactivate" on the Installed Plugins screen.
 *
 * The settings page only exists when WooCommerce is active and the user can
 * manage WooCommerce, so the link is omitted otherwise.
 *
 * @param string[] $links Existing plugin action links.
 * @return string[]
 */
function carttap_plugin_action_links( $links ) {
	if ( ! class_exists( 'WooCommerce' ) || ! current_user_can( 'manage_woocommerce' ) ) {
		return $links;
	}

	$settings_link = sprintf(
		'<a href="%1$s"><strong>%2$s</strong></a>',
		esc_url( admin_url( 'admin.php?page=carttap-ai-product-description' ) ),
		esc_html__( 'Settings', 'carttap-ai-product-description' )
	);

	array_unshift( $links, $settings_link );

	return $links;
}
add_filter( 'plugin_action_links_' . CARTTAP_PLUGIN_BASENAME, 'carttap_plugin_action_links' );

/**
 * Activation: basic environment checks only.
 * WooCommerce is intentionally not enforced here; a runtime notice covers it.
 *
 * @param bool $network_wide Whether activated network-wide on multisite.
 * @return void
 */
function carttap_activate( $network_wide = false ) {
	$errors = array();

	if ( version_compare( PHP_VERSION, CARTTAP_MIN_PHP_VERSION, '<' ) ) {
		$errors[] = sprintf(
			/* translators: 1: required PHP version, 2: current PHP version. */
			__( 'CartTap requires PHP %1$s or higher. Your server is running PHP %2$s.', 'carttap-ai-product-description' ),
			CARTTAP_MIN_PHP_VERSION,
			PHP_VERSION
		);
	}

	if ( version_compare( get_bloginfo( 'version' ), CARTTAP_MIN_WP_VERSION, '<' ) ) {
		$errors[] = sprintf(
			/* translators: 1: required WordPress version, 2: current WordPress version. */
			__( 'CartTap requires WordPress %1$s or higher. This site is running WordPress %2$s.', 'carttap-ai-product-description' ),
			CARTTAP_MIN_WP_VERSION,
			get_bloginfo( 'version' )
		);
	}

	if ( empty( $errors ) ) {
		return;
	}

	deactivate_plugins( CARTTAP_PLUGIN_BASENAME, false, (bool) $network_wide );

	wp_die(
		esc_html( implode( ' ', $errors ) ),
		esc_html__( 'Plugin activation error', 'carttap-ai-product-description' ),
		array( 'back_link' => true )
	);
}
register_activation_hook( __FILE__, 'carttap_activate' );

/**
 * Initialize the plugin once all plugins are loaded.
 * Bails out with an admin notice (never a fatal) if the environment is unsuitable.
 *
 * @return void
 */
function carttap_init() {
	if ( version_compare( PHP_VERSION, CARTTAP_MIN_PHP_VERSION, '<' ) ) {
		carttap_add_admin_notice(
			sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'CartTap is inactive: it requires PHP %1$s or higher. Your server is running PHP %2$s.', 'carttap-ai-product-description' ),
				CARTTAP_MIN_PHP_VERSION,
				PHP_VERSION
			)
		);
		return;
	}

	if ( version_compare( get_bloginfo( 'version' ), CARTTAP_MIN_WP_VERSION, '<' ) ) {
		carttap_add_admin_notice(
			sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version. */
				__( 'CartTap is inactive: it requires WordPress %1$s or higher. This site is running WordPress %2$s.', 'carttap-ai-product-description' ),
				CARTTAP_MIN_WP_VERSION,
				get_bloginfo( 'version' )
			)
		);
		return;
	}

	if ( ! class_exists( 'WooCommerce' ) ) {
		carttap_add_admin_notice(
			__( 'CartTap is inactive: it requires WooCommerce to be installed and active.', 'carttap-ai-product-description' )
		);
		return;
	}

	$files = array(
		'includes/class-carttap-settings.php',
		'includes/class-carttap-metabox.php',
		'includes/class-carttap-api.php',
	);

	// Verify every file first so we never load a partial set.
	foreach ( $files as $file ) {
		if ( ! is_readable( CARTTAP_PLUGIN_DIR . $file ) ) {
			carttap_add_admin_notice(
				sprintf(
					/* translators: %s: missing file path. */
					__( 'CartTap is inactive: required file "%s" is missing or unreadable.', 'carttap-ai-product-description' ),
					$file
				)
			);
			return;
		}
	}

	foreach ( $files as $file ) {
		require_once CARTTAP_PLUGIN_DIR . $file;
	}

	if (
		! class_exists( 'CartTap_Settings' ) ||
		! class_exists( 'CartTap_Metabox' ) ||
		! method_exists( 'CartTap_Settings', 'init' ) ||
		! method_exists( 'CartTap_Metabox', 'init' )
	) {
		carttap_add_admin_notice(
			__( 'CartTap is inactive: required classes could not be loaded.', 'carttap-ai-product-description' )
		);
		return;
	}

	CartTap_Settings::init();
	CartTap_Metabox::init();
}
add_action( 'plugins_loaded', 'carttap_init' );