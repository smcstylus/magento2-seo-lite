<?php
/**
 * SMCstylus_SeoLite – Where product pages show the FAQ's own questions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class FaqDisplayMode implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'tab', 'label' => __('Separate tab: the SeoLite FAQ tab shows only the item\'s own questions')],
            ['value' => 'prepend', 'label' => __('Same tab as the general FAQ block: own questions first, then the general ones')],
            ['value' => 'replace', 'label' => __('Same tab as the general FAQ block: own questions instead of the general ones; the general ones when there are none')],
        ];
    }
}
