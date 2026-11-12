/**
 * SMCstylus_SeoLite - audit grid mass actions: "Generate missing with AI (drafts)" is listed but does nothing yet.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */
define(['Magento_Ui/js/grid/tree-massactions'], function (Massactions) {
    'use strict';

    return Massactions.extend({
        defaults: {
            template: 'SMCstylus_SeoLite/audit-massactions'
        },

        /** @inheritdoc */
        applyAction: function (actionIndex) {
            if (actionIndex === 'ai_drafts_later') {
                return this;
            }

            return this._super(actionIndex);
        }
    });
});
