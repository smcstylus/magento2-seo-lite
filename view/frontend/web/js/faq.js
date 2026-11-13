/**
 * SMCstylus_SeoLite - FAQ accordion: one open answer per list, for every .faq-acc inside the SeoLite container
 * (its own lists and the general CMS block). Listens in the capture phase and stops the click there, so a CMS
 * block's own inline accordion script (bound to the first .faq-acc of the page) never toggles the same item again.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */
define([], function () {
    'use strict';

    function set(item, open) {
        var q = item.querySelector('.faq-acc-q'),
            a = item.querySelector('.faq-acc-a');

        item.classList.toggle('open', open);
        if (q) {
            q.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        if (a) {
            a.style.maxHeight = open ? a.scrollHeight + 'px' : '0';
        }
    }

    return function (config, element) {
        element.addEventListener('click', function (e) {
            var q = e.target.closest ? e.target.closest('.faq-acc-q') : null,
                item = q && element.contains(q) ? q.closest('.faq-acc-item') : null,
                list = item ? item.closest('.faq-acc') : null,
                opening;

            if (!list) {
                return;
            }
            e.stopPropagation();
            opening = !item.classList.contains('open');
            Array.prototype.forEach.call(list.querySelectorAll('.faq-acc-item.open'), function (other) {
                set(other, false);
            });
            if (opening) {
                set(item, true);
            }
        }, true);
    };
});
