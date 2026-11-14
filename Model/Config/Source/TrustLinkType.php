<?php
/**
 * SMCstylus_SeoLite – Product link types usable as a trust block row condition.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Catalog\Model\Product\Link;
use Magento\Framework\Data\OptionSourceInterface;

class TrustLinkType implements OptionSourceInterface
{
    /** Row value => catalog_product_link link_type_id. */
    public const IDS = ['related' => Link::LINK_TYPE_RELATED, 'up_sell' => Link::LINK_TYPE_UPSELL, 'cross_sell' => Link::LINK_TYPE_CROSSSELL];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '', 'label' => __('-- None --')],
            ['value' => 'related', 'label' => __('Related')],
            ['value' => 'up_sell', 'label' => __('Up-sell')],
            ['value' => 'cross_sell', 'label' => __('Cross-sell')],
        ];
    }
}
