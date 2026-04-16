/**
 * Auto Translate DeepL - Admin Scripts
 *
 * @package AutoTranslateDeepL
 * @author  Taras Yurchyshyn
 */

(function ($) {
    'use strict';

    /**
     * Toggle API key visibility.
     */
    $('#atd-toggle-key').on('click', function () {
        var $input = $('#atd_api_key');
        var type = $input.attr('type') === 'password' ? 'text' : 'password';
        $input.attr('type', type);

        var $icon = $(this).find('.dashicons');
        $icon.toggleClass('dashicons-visibility dashicons-hidden');
    });

    /**
     * Verify API key via AJAX.
     */
    $('#atd-verify-key').on('click', function () {
        var $button = $(this);
        var $status = $('#atd-key-status');
        var apiKey = $('#atd_api_key').val().trim();

        if (!apiKey) {
            showStatus($status, atdAdmin.i18n.invalid, 'error');
            return;
        }

        $button.prop('disabled', true);
        showStatus($status, atdAdmin.i18n.verifying, 'loading');

        $.ajax({
            url: atdAdmin.ajaxUrl,
            method: 'POST',
            data: {
                action: 'atd_verify_api_key',
                nonce: atdAdmin.nonce,
                api_key: apiKey
            },
            success: function (response) {
                if (response.success) {
                    var message = atdAdmin.i18n.valid
                        .replace('%used%', response.data.character_count.toLocaleString())
                        .replace('%limit%', response.data.character_limit.toLocaleString());
                    showStatus($status, message, 'success');
                } else {
                    showStatus($status, response.data.message || atdAdmin.i18n.invalid, 'error');
                }
            },
            error: function () {
                showStatus($status, atdAdmin.i18n.error, 'error');
            },
            complete: function () {
                $button.prop('disabled', false);
            }
        });
    });

    /**
     * Display a status message with the appropriate styling.
     *
     * @param {jQuery} $el      Status element.
     * @param {string} message  Text to display.
     * @param {string} type     One of: success, error, loading.
     */
    function showStatus($el, message, type) {
        $el.removeClass('atd-status-success atd-status-error atd-status-loading')
            .addClass('atd-status-' + type)
            .text(message);
    }

})(jQuery);
