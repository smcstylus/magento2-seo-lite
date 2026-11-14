<?php
/**
 * SMCstylus_SeoLite – Where product pages show the trust block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class TrustPosition implements OptionSourceInterface
{
    public const VALUES = ['addtocart', 'description', 'both'];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'addtocart', 'label' => __('Next to Add to Cart')],
            ['value' => 'description', 'label' => __('Under the description')],
            ['value' => 'both', 'label' => __('Both')],
        ];
    }
}
