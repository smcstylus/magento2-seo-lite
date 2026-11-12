<?php
/**
 * SMCstylus_SeoLite – AI providers from Main Core.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use SMCstylus\MainCore\Model\Ai\AiService;

class AiProvider implements OptionSourceInterface
{
    /** @var AiService */
    private AiService $ai;

    /**
     * @param AiService $ai
     */
    public function __construct(AiService $ai)
    {
        $this->ai = $ai;
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => __('Main Core default')]];
        foreach ($this->ai->listProviders() as $p) {
            $options[] = ['value' => $p['code'], 'label' => $p['label'] . ($p['connected'] ? '' : ' (' . __('not connected') . ')')];
        }
        return $options;
    }
}
