<?php
/**
 * Admin settings page.
 *
 * Registers the plugin settings page under WP Settings menu,
 * handles API key storage and language selection.
 *
 * @package AutoTranslateDeepL
 * @author  Taras Yurchyshyn
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ATD_Admin_Settings {

    /**
     * Option name in wp_options table.
     */
    const OPTION_NAME = 'atd_settings';

    /**
     * Settings page slug.
     */
    const PAGE_SLUG = 'auto-translate-deepl';

    /**
     * Constructor. Register hooks.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_filter( 'plugin_action_links_' . ATD_PLUGIN_BASENAME, array( $this, 'add_settings_link' ) );
        add_action( 'wp_ajax_atd_verify_api_key', array( $this, 'ajax_verify_api_key' ) );
    }

    /**
     * Add settings page to the WordPress admin menu.
     */
    public function add_settings_page(): void {
        add_options_page(
            __( 'Auto Translate DeepL', 'auto-translate-deepl' ),
            __( 'Auto Translate', 'auto-translate-deepl' ),
            'manage_options',
            self::PAGE_SLUG,
            array( $this, 'render_settings_page' )
        );
    }

    /**
     * Register plugin settings.
     */
    public function register_settings(): void {
        register_setting( self::PAGE_SLUG, self::OPTION_NAME, array(
            'type'              => 'array',
            'sanitize_callback' => array( $this, 'sanitize_settings' ),
        ) );

        // API Key section.
        add_settings_section(
            'atd_api_section',
            __( 'DeepL API Configuration', 'auto-translate-deepl' ),
            array( $this, 'render_api_section' ),
            self::PAGE_SLUG
        );

        add_settings_field(
            'api_key',
            __( 'API Key', 'auto-translate-deepl' ),
            array( $this, 'render_api_key_field' ),
            self::PAGE_SLUG,
            'atd_api_section'
        );

        // Languages section.
        add_settings_section(
            'atd_languages_section',
            __( 'Target Languages', 'auto-translate-deepl' ),
            array( $this, 'render_languages_section' ),
            self::PAGE_SLUG
        );

        add_settings_field(
            'enabled_languages',
            __( 'Translate to', 'auto-translate-deepl' ),
            array( $this, 'render_languages_field' ),
            self::PAGE_SLUG,
            'atd_languages_section'
        );
    }

    /**
     * Enqueue admin assets on the settings page.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_assets( string $hook ): void {
        if ( $hook !== 'settings_page_' . self::PAGE_SLUG ) {
            return;
        }

        wp_enqueue_style(
            'atd-admin',
            ATD_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            ATD_VERSION
        );

        wp_enqueue_script(
            'atd-admin',
            ATD_PLUGIN_URL . 'assets/js/admin.js',
            array( 'jquery' ),
            ATD_VERSION,
            true
        );

        wp_localize_script( 'atd-admin', 'atdAdmin', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'atd_verify_key' ),
            'i18n'    => array(
                'verifying'   => __( 'Verifying...', 'auto-translate-deepl' ),
                'valid'       => __( 'Valid! Characters used: %used% / %limit%', 'auto-translate-deepl' ),
                'invalid'     => __( 'Invalid API key.', 'auto-translate-deepl' ),
                'error'       => __( 'Connection error. Please try again.', 'auto-translate-deepl' ),
                'verify'      => __( 'Verify Key', 'auto-translate-deepl' ),
            ),
        ) );
    }

    /**
     * Add "Settings" link on the Plugins page.
     *
     * @param array $links Existing plugin action links.
     *
     * @return array Modified links.
     */
    public function add_settings_link( array $links ): array {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            admin_url( 'options-general.php?page=' . self::PAGE_SLUG ),
            __( 'Settings', 'auto-translate-deepl' )
        );

        array_unshift( $links, $settings_link );

        return $links;
    }

    /**
     * Render the settings page.
     */
    public function render_settings_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        ?>
        <div class="wrap atd-settings">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

            <form action="options.php" method="post">
                <?php
                settings_fields( self::PAGE_SLUG );
                do_settings_sections( self::PAGE_SLUG );
                submit_button( __( 'Save Settings', 'auto-translate-deepl' ) );
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render API section description.
     */
    public function render_api_section(): void {
        echo '<p>' . esc_html__( 'Enter your DeepL API key. You can get a free key at', 'auto-translate-deepl' );
        echo ' <a href="https://www.deepl.com/pro#developer" target="_blank" rel="noopener">deepl.com</a>.</p>';
    }

    /**
     * Render API key field.
     */
    public function render_api_key_field(): void {
        $settings = get_option( self::OPTION_NAME, array() );
        $api_key  = $settings['api_key'] ?? '';

        ?>
        <div class="atd-api-key-wrapper">
            <input
                type="password"
                id="atd_api_key"
                name="<?php echo esc_attr( self::OPTION_NAME ); ?>[api_key]"
                value="<?php echo esc_attr( $api_key ); ?>"
                class="regular-text"
                autocomplete="off"
            />
            <button type="button" id="atd-toggle-key" class="button button-secondary" title="<?php esc_attr_e( 'Show/Hide', 'auto-translate-deepl' ); ?>">
                <span class="dashicons dashicons-visibility"></span>
            </button>
            <button type="button" id="atd-verify-key" class="button button-secondary">
                <?php esc_html_e( 'Verify Key', 'auto-translate-deepl' ); ?>
            </button>
            <span id="atd-key-status" class="atd-status-message"></span>
        </div>
        <?php
    }

    /**
     * Render languages section description.
     */
    public function render_languages_section(): void {
        echo '<p>' . esc_html__( 'Select target languages for automatic translation. Languages must be configured in Polylang first.', 'auto-translate-deepl' ) . '</p>';
    }

    /**
     * Render language checkboxes.
     */
    public function render_languages_field(): void {
        $settings          = get_option( self::OPTION_NAME, array() );
        $enabled_languages = $settings['enabled_languages'] ?? array();
        $polylang_langs    = $this->get_polylang_languages();
        $source_lang       = pll_default_language( 'slug' );

        echo '<fieldset class="atd-languages-grid">';

        foreach ( ATD_DeepL_Client::SUPPORTED_LANGUAGES as $code => $lang_data ) {
            $slug       = strtolower( $code );
            $is_active  = $lang_data['active'];
            $in_polylang = isset( $polylang_langs[ $slug ] );
            $is_source  = ( $slug === $source_lang );
            $is_checked = in_array( $slug, $enabled_languages, true );
            $is_enabled = $is_active && $in_polylang && ! $is_source;

            $label   = $lang_data['label'];
            $tooltip = '';

            if ( $is_source ) {
                $tooltip = __( 'This is your source language', 'auto-translate-deepl' );
            } elseif ( ! $is_active ) {
                $tooltip = __( 'Coming soon', 'auto-translate-deepl' );
            } elseif ( ! $in_polylang ) {
                $tooltip = __( 'Add this language in Polylang first', 'auto-translate-deepl' );
            }

            $classes = array( 'atd-lang-item' );
            if ( ! $is_enabled ) {
                $classes[] = 'atd-lang-disabled';
            }

            ?>
            <label class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" <?php echo $tooltip ? 'title="' . esc_attr( $tooltip ) . '"' : ''; ?>>
                <input
                    type="checkbox"
                    name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enabled_languages][]"
                    value="<?php echo esc_attr( $slug ); ?>"
                    <?php checked( $is_checked && $is_enabled ); ?>
                    <?php disabled( ! $is_enabled ); ?>
                />
                <span class="atd-lang-label"><?php echo $label; ?></span>
                <?php if ( ! $is_active ) : ?>
                    <span class="atd-badge atd-badge-soon"><?php esc_html_e( 'Soon', 'auto-translate-deepl' ); ?></span>
                <?php elseif ( $is_source ) : ?>
                    <span class="atd-badge atd-badge-source"><?php esc_html_e( 'Source', 'auto-translate-deepl' ); ?></span>
                <?php elseif ( ! $in_polylang ) : ?>
                    <span class="atd-badge atd-badge-warning"><?php esc_html_e( 'Not in Polylang', 'auto-translate-deepl' ); ?></span>
                <?php endif; ?>
            </label>
            <?php
        }

        echo '</fieldset>';
    }

    /**
     * Sanitize settings before saving.
     *
     * @param array $input Raw input from the form.
     *
     * @return array Sanitized settings.
     */
    public function sanitize_settings( $input ): array {
        $sanitized = array();

        $sanitized['api_key'] = sanitize_text_field( $input['api_key'] ?? '' );

        $enabled = $input['enabled_languages'] ?? array();
        $sanitized['enabled_languages'] = array_map( 'sanitize_text_field', (array) $enabled );

        // Only allow active languages.
        $active_codes = array();
        foreach ( ATD_DeepL_Client::SUPPORTED_LANGUAGES as $code => $data ) {
            if ( $data['active'] ) {
                $active_codes[] = strtolower( $code );
            }
        }
        $sanitized['enabled_languages'] = array_intersect( $sanitized['enabled_languages'], $active_codes );
        $sanitized['enabled_languages'] = array_values( $sanitized['enabled_languages'] );

        return $sanitized;
    }

    /**
     * AJAX handler: verify the DeepL API key.
     */
    public function ajax_verify_api_key(): void {
        check_ajax_referer( 'atd_verify_key', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized.' ) );
        }

        $api_key = sanitize_text_field( $_POST['api_key'] ?? '' );

        if ( empty( $api_key ) ) {
            wp_send_json_error( array( 'message' => 'API key is empty.' ) );
        }

        $client = new ATD_DeepL_Client( $api_key );
        $usage  = $client->get_usage();

        if ( is_wp_error( $usage ) ) {
            wp_send_json_error( array( 'message' => $usage->get_error_message() ) );
        }

        wp_send_json_success( array(
            'character_count' => $usage['character_count'] ?? 0,
            'character_limit' => $usage['character_limit'] ?? 0,
        ) );
    }

    /**
     * Get list of languages configured in Polylang.
     *
     * @return array<string, string> Slug => name pairs.
     */
    private function get_polylang_languages(): array {
        $languages = array();
        $slugs     = pll_languages_list( array( 'fields' => 'slug' ) );
        $names     = pll_languages_list( array( 'fields' => 'name' ) );

        foreach ( $slugs as $index => $slug ) {
            $languages[ $slug ] = $names[ $index ] ?? $slug;
        }

        return $languages;
    }
}
