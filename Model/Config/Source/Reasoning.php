<?php
/**
 * SMCstylus_SeoLite – AI thinking (reasoning) choices.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Reasoning implements OptionSourceInterface
{
    /** Values are the `reasoning` option of MainCore's AiService. */
    public const VALUES = ['off', 'low', 'default'];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'off', 'label' => __('Off')],
            ['value' => 'low', 'label' => __('Low')],
            ['value' => 'default', 'label' => __('Model default')],
        ];
    }
}
