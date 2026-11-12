<?php
/**
 * SMCstylus_SeoLite – Tone select of an agent row.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\System\Config;

use Magento\Framework\View\Element\Html\Select;

class ToneSelect extends Select
{
    /**
     * @param string $value
     * @return $this
     */
    public function setInputName($value)
    {
        return $this->setName($value);
    }

    /**
     * @param string $value
     * @return $this
     */
    public function setInputId($value)
    {
        return $this->setId($value);
    }

    /**
     * @inheritdoc
     */
    protected function _toHtml()
    {
        if (!$this->getOptions()) {
            $this->setOptions([
                ['value' => 'neutral', 'label' => __('Neutral')],
                ['value' => 'persuasive', 'label' => __('Persuasive')],
                ['value' => 'technical', 'label' => __('Technical')],
            ]);
        }
        return parent::_toHtml();
    }
}
