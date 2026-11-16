<?php
/**
 * SMCstylus_SeoLite – Source model: product attributes always given to the AI as facts.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

/**
 * Attributes with a short readable value (text, number, option).
 */
class FactAttributes extends ProductAttributes
{
    protected const INPUTS = ['text', 'select', 'multiselect', 'boolean', 'price', 'weight'];
}
