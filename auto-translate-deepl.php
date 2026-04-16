<?php
/**
 * Plugin Name: Auto Translate with DeepL
 * Description: Automatically translates posts to selected languages using DeepL API and Polylang.
 * Version: 1.0.0
 * Author: Taras Yurchyshyn
 * Author URI: https://www.linkedin.com/in/yurchyshyn/
 * Text Domain: auto-translate-deepl
 * Requires at least: 5.6
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ATD_VERSION', '1.0.0' );
define( 'ATD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ATD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ATD_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check if Polylang is active before activating this plugin.
 */
function atd_activation_check() {
    if ( ! function_exists( 'pll_languages_list' ) && ! is_plugin_active( 'polylang/polylang.php' ) ) {
        deactivate_plugins( ATD_PLUGIN_BASENAME );
        wp_die(
            esc_html__( 'Auto Translate with DeepL requires Polylang plugin to be installed and activated.', 'auto-translate-deepl' ),
            'Plugin Activation Error',
            array( 'back_link' => true )
        );
    }
}
register_activation_hook( __FILE__, 'atd_activation_check' );

/**
 * Show admin notice if Polylang is deactivated while this plugin is active.
 */
function atd_admin_notice_polylang_missing() {
    if ( function_exists( 'pll_languages_list' ) ) {
        return;
    }

    echo '<div class="notice notice-error"><p>';
    echo esc_html__( 'Auto Translate with DeepL requires Polylang plugin to be active. Please activate Polylang.', 'auto-translate-deepl' );
    echo '</p></div>';
}
add_action( 'admin_notices', 'atd_admin_notice_polylang_missing' );

/**
 * Bootstrap the plugin only when Polylang is available.
 */
function atd_init() {
    if ( ! function_exists( 'pll_languages_list' ) ) {
        return;
    }

    require_once ATD_PLUGIN_DIR . 'includes/class-atd-deepl-client.php';
    require_once ATD_PLUGIN_DIR . 'includes/class-atd-post-translator.php';
    require_once ATD_PLUGIN_DIR . 'includes/class-atd-translation-handler.php';
    require_once ATD_PLUGIN_DIR . 'includes/class-atd-admin-settings.php';

    new ATD_Admin_Settings();
    new ATD_Translation_Handler();
}
add_action( 'plugins_loaded', 'atd_init' );

/**
 * Process pending translation links on admin page load.
 * This runs in a clean context where Polylang is fully initialized
 * and no conflicting hooks interfere.
 */
function atd_process_pending_links(): void {
    if ( ! function_exists( 'pll_save_post_translations' ) ) {
        return;
    }

    $pending = get_option( 'atd_pending_links', array() );
    if ( empty( $pending ) ) {
        return;
    }

    // Clear the queue immediately to prevent double processing.
    delete_option( 'atd_pending_links' );

    foreach ( $pending as $link ) {
        $translations = pll_get_post_translations( $link['source_id'] );
        $translations[ $link['source_lang'] ] = $link['source_id'];
        $translations[ $link['target_lang'] ] = $link['target_id'];
        pll_save_post_translations( $translations );
    }
}
// Run on both admin pages and REST API requests.
add_action( 'admin_init', 'atd_process_pending_links', 1 );
add_action( 'rest_api_init', 'atd_process_pending_links', 1 );
