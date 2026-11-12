<?php
/**
 * SMCstylus_SeoLite – Default robots for products and categories.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class RobotsDefault implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '', 'label' => __('Magento default')],
            ['value' => 'INDEX,FOLLOW', 'label' => __('Index, Follow')],
            ['value' => 'NOINDEX,FOLLOW', 'label' => __('Noindex, Follow')],
        ];
    }
}
