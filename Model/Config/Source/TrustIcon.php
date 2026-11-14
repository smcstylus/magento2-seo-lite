<?php
/**
 * SMCstylus_SeoLite – Built-in icons of the trust block rows.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class TrustIcon implements OptionSourceInterface
{
    /** Inner markup of a 24 x 24 line icon (stroke = currentColor, set by the stylesheet). */
    public const SVG = [
        'truck' => '<path d="M2 5h12v11H2z"/><path d="M14 9h4l3 3v4h-7"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'return' => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
        'factory' => '<path d="M3 21V11l5 3v-3l5 3v-3l5 3V4h3v17z"/><path d="M7 18h2M12 18h2"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'phone' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
        'sample' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'tools' => '<path d="M14 4l6 6-3 3-6-6z"/><path d="M12.5 8.5 4 17a1.4 1.4 0 0 0 2 2l8.5-8.5"/>',
        'leaf' => '<path d="M5 19C5 10 10 5 20 4c0 10-5 15-14 15"/><path d="M5 19l8-8"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
    ];

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'truck', 'label' => __('Truck')],
            ['value' => 'return', 'label' => __('Return')],
            ['value' => 'factory', 'label' => __('Factory')],
            ['value' => 'lock', 'label' => __('Lock')],
            ['value' => 'phone', 'label' => __('Phone')],
            ['value' => 'sample', 'label' => __('Sample')],
            ['value' => 'tools', 'label' => __('Tools')],
            ['value' => 'leaf', 'label' => __('Leaf')],
            ['value' => 'check', 'label' => __('Check mark')],
        ];
    }
}
