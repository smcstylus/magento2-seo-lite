<?php
/**
 * SMCstylus_SeoLite – Source model: brand attribute.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

/**
 * Attributes that can hold a brand name.
 */
class BrandAttribute extends ProductAttributes
{
    protected const INPUTS = ['select', 'multiselect', 'text'];
}
