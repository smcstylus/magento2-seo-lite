<?php
/**
 * SMCstylus_SeoLite – Source model: return fees.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ReturnFees implements OptionSourceInterface
{
    public const VALUES = ['customer', 'free', 'fixed'];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'customer', 'label' => __('Customer pays return shipping')],
            ['value' => 'free', 'label' => __('Free returns')],
            ['value' => 'fixed', 'label' => __('Fixed fee')],
        ];
    }
}
