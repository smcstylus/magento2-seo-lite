<?php
/**
 * SMCstylus_SeoLite – Title separator choices.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Separator implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '|', 'label' => __('| (pipe)')],
            ['value' => '-', 'label' => __('- (hyphen)')],
            ['value' => '–', 'label' => __('– (en dash)')],
            ['value' => '·', 'label' => __('· (middle dot)')],
        ];
    }
}
