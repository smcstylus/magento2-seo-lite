/**
 * SMCstylus_SeoLite - 404 log grid mass actions: an action with a "prompt" asks for a value (the redirect target)
 * and posts it as "target" together with the selection.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */
define(['underscore', 'Magento_Ui/js/grid/massactions', 'Magento_Ui/js/modal/prompt'], function (_, Massactions, prompt) {
    'use strict';

    return Massactions.extend({
        /** @inheritdoc */
        applyAction: function (actionIndex) {
            var action = this.getAction(actionIndex),
                data = this.getSelections(),
                self = this;

            if (!action || !action.prompt || !data.total) {
                return this._super(actionIndex);
            }
            prompt({
                title: action.label,
                content: action.prompt,
                actions: {
                    /** @param {String} value */
                    confirm: function (value) {
                        data.params = _.extend({}, data.params || {}, {target: value});
                        self.defaultCallback(action, data);
                    }
                }
            });

            return this;
        }
    });
});
