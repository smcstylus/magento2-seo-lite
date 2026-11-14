<?php
/**
 * SMCstylus_SeoLite – Detail of the images sent with AI drafts.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ImageDetail implements OptionSourceInterface
{
    /** Values are the `image_detail` option of MainCore's AiService. */
    public const VALUES = ['auto', 'low', 'high', 'original'];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'auto', 'label' => __('Auto (the model decides)')],
            ['value' => 'low', 'label' => __('Low (fewest tokens)')],
            ['value' => 'high', 'label' => __('High')],
            ['value' => 'original', 'label' => __('Original')],
        ];
    }
}
