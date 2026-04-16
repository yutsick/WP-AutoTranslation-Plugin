<?php
/**
 * Translation handler.
 *
 * Listens to WordPress hooks and triggers automatic translation
 * when a post is published for the first time.
 *
 * Uses `wp_after_insert_post` (WP 5.6+) which fires exactly once
 * after post data, meta, and terms are fully saved — avoiding
 * duplicate translations from Gutenberg's multiple save requests.
 *
 * @package AutoTranslateDeepL
 * @author  Taras Yurchyshyn
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ATD_Translation_Handler {

    /**
     * Constructor. Register hooks.
     */
    public function __construct() {
        add_action( 'wp_after_insert_post', array( $this, 'on_post_saved' ), 100, 4 );
        add_action( 'add_meta_boxes', array( $this, 'add_translation_meta_box' ) );
    }

    /**
     * Handle post save. Translate on first publish only.
     *
     * @param int          $post_id     Post ID.
     * @param WP_Post      $post        Post object.
     * @param bool         $update      Whether this is an update.
     * @param WP_Post|null $post_before Post before the update (null on new).
     */
    public function on_post_saved( int $post_id, WP_Post $post, bool $update, ?WP_Post $post_before ): void {
        // Only act on publish.
        if ( $post->post_status !== 'publish' ) {
            return;
        }

        // Only on first publish: skip if the post was already published before.
        if ( $post_before && $post_before->post_status === 'publish' ) {
            return;
        }

        // Skip auto-translated posts to avoid infinite loops.
        if ( get_post_meta( $post_id, '_atd_auto_translated', true ) ) {
            return;
        }

        // Only translate allowed post types.
        $allowed_types = apply_filters( 'atd_translatable_post_types', array( 'post' ) );
        if ( ! in_array( $post->post_type, $allowed_types, true ) ) {
            return;
        }

        // Check if auto-translate is configured.
        $settings = get_option( 'atd_settings', array() );
        if ( empty( $settings['api_key'] ) || empty( $settings['enabled_languages'] ) ) {
            return;
        }

        // Transient lock as a safety net against edge-case race conditions.
        $lock_key = 'atd_lock_' . $post_id;
        if ( get_transient( $lock_key ) ) {
            return;
        }
        set_transient( $lock_key, true, 300 );

        $this->translate_to_enabled_languages( $post_id, $settings );

        delete_transient( $lock_key );
    }

    /**
     * Translate a post to all enabled target languages.
     *
     * @param int   $post_id  Source post ID.
     * @param array $settings Plugin settings.
     */
    private function translate_to_enabled_languages( int $post_id, array $settings ): void {
        $deepl      = new ATD_DeepL_Client( $settings['api_key'] );
        $translator = new ATD_Post_Translator( $deepl );
        $languages  = $settings['enabled_languages'] ?? array();
        $source     = pll_get_post_language( $post_id, 'slug' );

        foreach ( $languages as $lang ) {
            if ( $lang === $source ) {
                continue;
            }

            $existing = pll_get_post( $post_id, $lang );
            if ( $existing && $existing !== $post_id ) {
                continue;
            }

            $result = $translator->translate_post( $post_id, $lang );

            if ( is_wp_error( $result ) ) {
                error_log( sprintf(
                    '[Auto Translate DeepL] Failed to translate post #%d to "%s": %s',
                    $post_id,
                    $lang,
                    $result->get_error_message()
                ) );
            }
        }
    }

    /**
     * Add meta box showing translation status on the post edit screen.
     */
    public function add_translation_meta_box(): void {
        $allowed_types = apply_filters( 'atd_translatable_post_types', array( 'post' ) );

        foreach ( $allowed_types as $post_type ) {
            add_meta_box(
                'atd_translation_status',
                __( 'Auto Translation', 'auto-translate-deepl' ),
                array( $this, 'render_meta_box' ),
                $post_type,
                'side',
                'default'
            );
        }
    }

    /**
     * Render the translation status meta box.
     *
     * @param WP_Post $post Current post.
     */
    public function render_meta_box( WP_Post $post ): void {
        $is_translated = get_post_meta( $post->ID, '_atd_auto_translated', true );
        $source_id     = get_post_meta( $post->ID, '_atd_source_post_id', true );
        $translated_at = get_post_meta( $post->ID, '_atd_translated_at', true );

        if ( $is_translated && $source_id ) {
            printf(
                '<p>%s <a href="%s"><strong>%s</strong></a></p>',
                esc_html__( 'Translated from:', 'auto-translate-deepl' ),
                esc_url( get_edit_post_link( $source_id ) ),
                esc_html( get_the_title( $source_id ) )
            );

            if ( $translated_at ) {
                printf(
                    '<p class="description">%s %s</p>',
                    esc_html__( 'Translated at:', 'auto-translate-deepl' ),
                    esc_html( $translated_at )
                );
            }

            return;
        }

        $settings  = get_option( 'atd_settings', array() );
        $languages = $settings['enabled_languages'] ?? array();

        if ( empty( $languages ) ) {
            echo '<p class="description">' . esc_html__( 'No target languages configured.', 'auto-translate-deepl' ) . '</p>';
            return;
        }

        echo '<p>' . esc_html__( 'Translations:', 'auto-translate-deepl' ) . '</p><ul>';

        foreach ( $languages as $lang ) {
            $translated_id = pll_get_post( $post->ID, $lang );
            $lang_name     = strtoupper( $lang );

            if ( $translated_id && $translated_id !== $post->ID ) {
                printf(
                    '<li><strong>%s</strong>: <a href="%s">%s</a> &#10003;</li>',
                    esc_html( $lang_name ),
                    esc_url( get_edit_post_link( $translated_id ) ),
                    esc_html( get_the_title( $translated_id ) )
                );
            } else {
                printf(
                    '<li><strong>%s</strong>: <em>%s</em></li>',
                    esc_html( $lang_name ),
                    esc_html__( 'Will be created on publish', 'auto-translate-deepl' )
                );
            }
        }

        echo '</ul>';
    }
}
