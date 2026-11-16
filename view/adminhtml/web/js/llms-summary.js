/**
 * SMCstylus_SeoLite – "Write with AI" button of the llms.txt summary (settings page).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */
define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    return function (config, element) {
        var $el = $(element), $out = $el.find('[data-role=result]'), $run = $el.find('[data-role=run]');

        $run.on('click', function () {
            $run.prop('disabled', true);
            $out.text('…').css('color', '');
            $.ajax({
                url: config.url, type: 'POST', dataType: 'json',
                data: {form_key: window.FORM_KEY, store: config.store}
            }).done(function (r) {
                if (r.ok) {
                    // The field may inherit ("Use Default" checked): unlock it so the text is saved.
                    $(config.field).prop('disabled', false).val(r.text).trigger('change');
                    $(config.field + '_inherit').prop('checked', false);
                    $out.text($t('Done. Check the text, then Save Config.')).css('color', '#217346');
                } else {
                    $out.text(r.error).css('color', '#e22626');
                }
            }).fail(function () {
                $out.text($t('Request failed.')).css('color', '#e22626');
            }).always(function () {
                $run.prop('disabled', false);
            });
        });
    };
});
