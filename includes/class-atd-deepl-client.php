<?php
/**
 * DeepL API client.
 *
 * Handles all communication with the DeepL translation API.
 *
 * @package AutoTranslateDeepL
 * @author  Taras Yurchyshyn
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ATD_DeepL_Client {

    /**
     * DeepL API base URL for free plan.
     */
    const API_URL_FREE = 'https://api-free.deepl.com/v2/';

    /**
     * DeepL API base URL for pro plan.
     */
    const API_URL_PRO = 'https://api.deepl.com/v2/';

    /**
     * Supported languages with labels.
     * Only German is currently active; others are reserved for future releases.
     *
     * @var array<string, array{label: string, active: bool}>
     */
    const SUPPORTED_LANGUAGES = array(
        'DE' => array( 'label' => 'German (Deutsch)',    'active' => true ),
        'EN' => array( 'label' => 'English',             'active' => false ),
        'FR' => array( 'label' => 'French (Fran&ccedil;ais)',  'active' => false ),
        'ES' => array( 'label' => 'Spanish (Espa&ntilde;ol)',  'active' => false ),
        'IT' => array( 'label' => 'Italian (Italiano)',  'active' => false ),
        'PL' => array( 'label' => 'Polish (Polski)',     'active' => false ),
        'PT' => array( 'label' => 'Portuguese',          'active' => false ),
        'NL' => array( 'label' => 'Dutch (Nederlands)',  'active' => false ),
        'JA' => array( 'label' => 'Japanese',            'active' => false ),
        'ZH' => array( 'label' => 'Chinese',             'active' => false ),
    );

    /**
     * API authentication key.
     *
     * @var string
     */
    private $api_key;

    /**
     * Constructor.
     *
     * @param string $api_key DeepL API key.
     */
    public function __construct( string $api_key ) {
        $this->api_key = $api_key;
    }

    /**
     * Translate text to the target language.
     *
     * @param string $text        Text to translate (can contain HTML).
     * @param string $target_lang Target language code (e.g. 'DE').
     * @param string $source_lang Source language code (e.g. 'UK'). Optional.
     *
     * @return string|WP_Error Translated text or WP_Error on failure.
     */
    public function translate( string $text, string $target_lang, string $source_lang = '' ) {
        if ( empty( trim( $text ) ) ) {
            return '';
        }

        $body = array(
            'text'        => array( $text ),
            'target_lang' => strtoupper( $target_lang ),
            'tag_handling' => 'html',
        );

        if ( ! empty( $source_lang ) ) {
            $body['source_lang'] = strtoupper( $source_lang );
        }

        $response = $this->api_request( 'POST', 'translate', $body );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        if ( empty( $response['translations'][0]['text'] ) ) {
            return new WP_Error( 'deepl_empty_response', 'DeepL returned an empty translation.' );
        }

        return $response['translations'][0]['text'];
    }

    /**
     * Translate multiple texts in a single API call.
     *
     * @param array  $texts       Array of texts to translate.
     * @param string $target_lang Target language code.
     * @param string $source_lang Source language code. Optional.
     *
     * @return array|WP_Error Array of translated texts or WP_Error on failure.
     */
    public function translate_batch( array $texts, string $target_lang, string $source_lang = '' ) {
        $non_empty = array_filter( $texts, function ( $t ) {
            return ! empty( trim( $t ) );
        } );

        if ( empty( $non_empty ) ) {
            return array_fill( 0, count( $texts ), '' );
        }

        $body = array(
            'text'         => array_values( $non_empty ),
            'target_lang'  => strtoupper( $target_lang ),
            'tag_handling' => 'html',
        );

        if ( ! empty( $source_lang ) ) {
            $body['source_lang'] = strtoupper( $source_lang );
        }

        $response = $this->api_request( 'POST', 'translate', $body, 60 );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        if ( empty( $response['translations'] ) ) {
            return new WP_Error( 'deepl_empty_response', 'DeepL returned no translations.' );
        }

        // Map translated texts back, preserving empty entries.
        $result       = array();
        $translated   = $response['translations'];
        $trans_index  = 0;

        foreach ( $texts as $text ) {
            if ( empty( trim( $text ) ) ) {
                $result[] = '';
            } else {
                $result[] = $translated[ $trans_index ]['text'] ?? '';
                $trans_index++;
            }
        }

        return $result;
    }

    /**
     * Check if the API key is valid by fetching usage stats.
     *
     * @return array|WP_Error Usage data array or WP_Error.
     */
    public function get_usage() {
        $response = $this->api_request( 'GET', 'usage', array(), 10 );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'deepl_auth_error', 'Invalid DeepL API key or connection error.' );
        }

        return $response;
    }

    /**
     * Make an API request to DeepL with proper SSL handling.
     *
     * @param string $method  HTTP method (GET or POST).
     * @param string $endpoint API endpoint (e.g. 'translate', 'usage').
     * @param array  $body    Request body (for POST requests).
     * @param int    $timeout Request timeout in seconds.
     *
     * @return array|WP_Error Decoded response body or WP_Error.
     */
    private function api_request( string $method, string $endpoint, array $body = array(), int $timeout = 30 ) {
        $url = $this->get_api_url() . $endpoint;

        $args = array(
            'timeout'   => $timeout,
            'sslverify' => $this->get_ssl_verify(),
            'headers'   => array(
                'Authorization' => 'DeepL-Auth-Key ' . $this->api_key,
            ),
        );

        if ( $method === 'POST' && ! empty( $body ) ) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode( $body );
        }

        $response = ( $method === 'GET' )
            ? wp_remote_get( $url, $args )
            : wp_remote_post( $url, $args );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $code !== 200 ) {
            $message = isset( $data['message'] ) ? $data['message'] : 'Unknown DeepL API error';
            return new WP_Error(
                'deepl_api_error',
                sprintf( 'DeepL API error (%d): %s', $code, $message )
            );
        }

        return $data;
    }

    /**
     * Determine whether to verify SSL certificates.
     * Disabled for known local development environments.
     *
     * @return bool
     */
    private function get_ssl_verify(): bool {
        // Local dev environments typically have SSL certificate issues.
        $local_indicators = array( '.loc', '.local', '.test', 'localhost', '127.0.0.1' );
        $site_url = get_site_url();

        foreach ( $local_indicators as $indicator ) {
            if ( strpos( $site_url, $indicator ) !== false ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the correct API URL based on the key type.
     * Free API keys end with ":fx".
     *
     * @return string API base URL.
     */
    private function get_api_url(): string {
        if ( substr( $this->api_key, -3 ) === ':fx' ) {
            return self::API_URL_FREE;
        }

        return self::API_URL_PRO;
    }
}
