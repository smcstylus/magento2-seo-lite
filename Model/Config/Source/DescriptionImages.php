<?php
/**
 * SMCstylus_SeoLite – Number of gallery images sent with a product description draft.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class DescriptionImages implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '0', 'label' => __('None (text only)')],
            ['value' => '1', 'label' => __('1 (main image)')],
            ['value' => '2', 'label' => __('2 (main image and the next one)')],
        ];
    }
}
