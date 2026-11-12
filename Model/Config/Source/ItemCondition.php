<?php
/**
 * SMCstylus_SeoLite – Source model: item condition.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ItemCondition implements OptionSourceInterface
{
    public const VALUES = ['new', 'used', 'refurbished'];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'new', 'label' => __('New')],
            ['value' => 'used', 'label' => __('Used')],
            ['value' => 'refurbished', 'label' => __('Refurbished')],
        ];
    }
}
