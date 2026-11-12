/**
 * SMCstylus_SeoLite - summary line above the audit grid: problem chips (click = filter), last rebuild, Rebuild button.
 * The totals come with every grid response (they cover the whole table, not the filtered set).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */
define(['jquery', 'uiElement', 'uiRegistry', 'mage/translate'], function ($, Element, registry, $t) {
    'use strict';

    var CHIPS = [
        ['missing_title', 'Missing title', 'r'], ['missing_description', 'Missing description', 'r'],
        ['title_too_long', 'Title too long (>60)', 'a'], ['description_too_long', 'Description too long (>160)', 'a'],
        ['duplicate_title', 'Duplicate title', 'a'], ['duplicate_description', 'Duplicate description', 'a'],
        ['noindex', 'Noindex', 'n'], ['missing_translation', 'Missing in a language', 'r']
    ];

    return Element.extend({
        defaults: {
            template: 'SMCstylus_SeoLite/audit-summary',
            rebuildUrl: '',
            filtersName: '',
            chips: [],
            last: null,
            busy: false,
            buttonLabel: '',
            error: '',
            imports: {gridData: '${ $.provider }:data'},
            listens: {gridData: 'onData'}
        },

        initObservable: function () {
            this._super();
            this.observe(['chips', 'last', 'busy', 'error', 'buttonLabel']);
            this.buttonLabel($t('Rebuild'));
            return this;
        },

        onData: function (data) {
            var totals = data && data.totals;

            if (!totals) {
                return;
            }
            this.chips(CHIPS.map(function (c) {
                return {code: c[0], label: $t(c[1]), cls: c[2], count: Number(totals.problems[c[0]] || 0).toLocaleString()};
            }));
            this.last(totals.last ? $t('Last rebuild: %1 UTC (%2 rows, %3 s)')
                .replace('%1', totals.last.at).replace('%2', totals.last.rows).replace('%3', totals.last.seconds) : $t('Never rebuilt'));
        },

        /** A chip sets the Problem filter of the grid. */
        pick: function (chip) {
            var filters = registry.get(this.filtersName);

            if (filters) {
                filters.set('filters', {problems: chip.code});
                filters.apply();
            }
        },

        rebuild: function () {
            var self = this, source = registry.get(this.provider);

            if (this.busy()) {
                return;
            }
            this.busy(true);
            this.buttonLabel($t('Rebuilding...'));
            this.error('');
            $.ajax({
                url: this.rebuildUrl, type: 'POST', dataType: 'json', data: {form_key: window.FORM_KEY}
            }).done(function (res) {
                if (!res || !res.ok) {
                    self.error(res && res.error ? res.error : $t('The audit could not be rebuilt.'));
                }
            }).fail(function () {
                self.error($t('The audit could not be rebuilt.'));
            }).always(function () {
                self.busy(false);
                self.buttonLabel($t('Rebuild'));
                if (source) {
                    source.reload({refresh: true});
                }
            });
        }
    });
});
