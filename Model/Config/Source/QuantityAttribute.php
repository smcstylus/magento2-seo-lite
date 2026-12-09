<?php
/**
 * SMCstylus_SeoLite – Source model: quantity per unit sold attribute.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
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
