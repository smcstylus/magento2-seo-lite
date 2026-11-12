<?php
/**
 * SMCstylus_SeoLite – Source model: return method.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ReturnMethod implements OptionSourceInterface
{
    public const VALUES = ['mail', 'store'];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'mail', 'label' => __('By mail/courier')],
            ['value' => 'store', 'label' => __('In store')],
        ];
    }
}
