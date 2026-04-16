<?php
/**
 * Post translator.
 *
 * Creates translated post copies and links them via Polylang API.
 *
 * @package AutoTranslateDeepL
 * @author  Taras Yurchyshyn
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ATD_Post_Translator {

    /**
     * DeepL client instance.
     *
     * @var ATD_DeepL_Client
     */
    private $deepl;

    /**
     * Constructor.
     *
     * @param ATD_DeepL_Client $deepl DeepL API client.
     */
    public function __construct( ATD_DeepL_Client $deepl ) {
        $this->deepl = $deepl;
    }

    /**
     * Translate a post to the target language and link via Polylang.
     *
     * @param int    $post_id     Source post ID.
     * @param string $target_lang Polylang language slug (e.g. 'de').
     *
     * @return int|WP_Error Translated post ID or WP_Error on failure.
     */
    public function translate_post( int $post_id, string $target_lang ) {
        $post = get_post( $post_id );

        if ( ! $post || $post->post_status !== 'publish' ) {
            return new WP_Error( 'invalid_post', 'Post not found or not published.' );
        }

        // Check if translation already exists.
        $existing = pll_get_post( $post_id, $target_lang );
        if ( $existing && $existing !== $post_id ) {
            return new WP_Error(
                'translation_exists',
                sprintf( 'Translation already exists (post #%d).', $existing )
            );
        }

        // Map Polylang slug to DeepL language code.
        $deepl_lang = $this->map_polylang_to_deepl( $target_lang );
        if ( ! $deepl_lang ) {
            return new WP_Error(
                'unsupported_lang',
                sprintf( 'Language "%s" is not supported by DeepL.', $target_lang )
            );
        }

        // Get source language for DeepL.
        $source_slug  = pll_get_post_language( $post_id, 'slug' );
        $deepl_source = $this->map_polylang_to_deepl( $source_slug );

        // Parse Gutenberg blocks and translate their inner HTML.
        $blocks = parse_blocks( $post->post_content );

        // Collect translatable strings: title + innerHTML of each block.
        $texts_to_translate = array( $post->post_title );
        $this->collect_block_texts( $blocks, $texts_to_translate );

        $translated = $this->deepl->translate_batch(
            $texts_to_translate,
            $deepl_lang,
            $deepl_source ?: ''
        );

        if ( is_wp_error( $translated ) ) {
            return $translated;
        }

        $translated_title = $translated[0];

        // Put translated texts back into blocks.
        $index = 1;
        $this->apply_block_translations( $blocks, $translated, $index );
        $translated_content = serialize_blocks( $blocks );

        // Translate excerpt if present.
        $translated_excerpt = '';
        if ( ! empty( $post->post_excerpt ) ) {
            $excerpt_result = $this->deepl->translate( $post->post_excerpt, $deepl_lang, $deepl_source ?: '' );
            $translated_excerpt = is_wp_error( $excerpt_result ) ? '' : $excerpt_result;
        }

        // Temporarily unhook our handler to prevent infinite loop when inserting.
        remove_all_actions( 'wp_after_insert_post' );

        // Create translated post.
        $new_post_id = wp_insert_post( array(
            'post_title'   => $translated_title,
            'post_content' => $translated_content,
            'post_excerpt' => $translated_excerpt,
            'post_status'  => 'publish',
            'post_type'    => $post->post_type,
            'post_author'  => $post->post_author,
        ), true );

        if ( is_wp_error( $new_post_id ) ) {
            return $new_post_id;
        }

        // Set the language for the new post.
        pll_set_post_language( $new_post_id, $target_lang );

        // Queue linking for the next admin page load.
        // Polylang's hooks overwrite pll_save_post_translations() in the same
        // request as wp_insert_post, so we defer to a clean admin_init context.
        $pending = get_option( 'atd_pending_links', array() );
        $pending[] = array(
            'source_id'   => $post_id,
            'target_id'   => $new_post_id,
            'source_lang' => $source_slug,
            'target_lang' => $target_lang,
        );
        update_option( 'atd_pending_links', $pending, false );

        // Copy featured image if exists.
        $thumbnail_id = get_post_thumbnail_id( $post_id );
        if ( $thumbnail_id ) {
            set_post_thumbnail( $new_post_id, $thumbnail_id );
        }

        // Sync taxonomies.
        $this->sync_taxonomies( $post_id, $new_post_id, $target_lang );

        // Store meta flag to identify auto-translated posts.
        update_post_meta( $new_post_id, '_atd_auto_translated', true );
        update_post_meta( $new_post_id, '_atd_source_post_id', $post_id );
        update_post_meta( $new_post_id, '_atd_translated_at', current_time( 'mysql' ) );

        return $new_post_id;
    }

    /**
     * Sync taxonomies from source post to translated post.
     *
     * @param int    $source_id   Source post ID.
     * @param int    $target_id   Translated post ID.
     * @param string $target_lang Target language slug.
     */
    private function sync_taxonomies( int $source_id, int $target_id, string $target_lang ): void {
        $taxonomies = get_object_taxonomies( get_post_type( $source_id ) );

        foreach ( $taxonomies as $taxonomy ) {
            if ( ! pll_is_translated_taxonomy( $taxonomy ) ) {
                continue;
            }

            $terms = wp_get_object_terms( $source_id, $taxonomy, array( 'fields' => 'ids' ) );

            if ( empty( $terms ) || is_wp_error( $terms ) ) {
                continue;
            }

            $translated_terms = array();

            foreach ( $terms as $term_id ) {
                $translated_term = pll_get_term( $term_id, $target_lang );
                $translated_terms[] = $translated_term ? $translated_term : $term_id;
            }

            wp_set_object_terms( $target_id, $translated_terms, $taxonomy );
        }
    }

    /**
     * Recursively collect translatable innerHTML from Gutenberg blocks.
     *
     * @param array $blocks  Parsed blocks array.
     * @param array &$texts  Collected texts (passed by reference).
     */
    private function collect_block_texts( array $blocks, array &$texts ): void {
        foreach ( $blocks as $block ) {
            if ( ! empty( $block['innerHTML'] ) && trim( $block['innerHTML'] ) !== '' ) {
                $texts[] = $block['innerHTML'];
            }

            if ( ! empty( $block['innerBlocks'] ) ) {
                $this->collect_block_texts( $block['innerBlocks'], $texts );
            }
        }
    }

    /**
     * Recursively apply translated texts back into Gutenberg blocks.
     *
     * @param array &$blocks     Parsed blocks array (modified in place).
     * @param array $translated  Array of translated strings.
     * @param int   &$index      Current index in the translated array.
     */
    private function apply_block_translations( array &$blocks, array $translated, int &$index ): void {
        foreach ( $blocks as &$block ) {
            if ( ! empty( $block['innerHTML'] ) && trim( $block['innerHTML'] ) !== '' ) {
                if ( isset( $translated[ $index ] ) ) {
                    $block['innerHTML'] = $translated[ $index ];

                    foreach ( $block['innerContent'] as $key => $content ) {
                        if ( $content !== null && trim( $content ) !== '' ) {
                            $block['innerContent'][ $key ] = $translated[ $index ];
                        }
                    }
                }
                $index++;
            }

            if ( ! empty( $block['innerBlocks'] ) ) {
                $this->apply_block_translations( $block['innerBlocks'], $translated, $index );
            }
        }
    }

    /**
     * Map Polylang language slug to DeepL language code.
     *
     * @param string $slug Polylang slug (e.g. 'de', 'uk', 'en').
     *
     * @return string|null DeepL language code or null if not supported.
     */
    private function map_polylang_to_deepl( string $slug ): ?string {
        $map = array(
            'de' => 'DE',
            'en' => 'EN',
            'fr' => 'FR',
            'es' => 'ES',
            'it' => 'IT',
            'pl' => 'PL',
            'pt' => 'PT',
            'nl' => 'NL',
            'ja' => 'JA',
            'zh' => 'ZH',
            'uk' => 'UK',
            'ru' => 'RU',
            'cs' => 'CS',
            'da' => 'DA',
            'el' => 'EL',
            'et' => 'ET',
            'fi' => 'FI',
            'hu' => 'HU',
            'lt' => 'LT',
            'lv' => 'LV',
            'ro' => 'RO',
            'sk' => 'SK',
            'sl' => 'SL',
            'sv' => 'SV',
            'bg' => 'BG',
        );

        return $map[ $slug ] ?? null;
    }
}
