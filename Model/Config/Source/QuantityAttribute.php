<?php
/**
 * SMCstylus_SeoLite – Source model: quantity per unit sold attribute.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

/**
 * Attributes that can hold a number (the value must be numeric on the product to be used).
 */
class QuantityAttribute extends ProductAttributes
{
    protected const INPUTS = ['text', 'price', 'weight'];
}
