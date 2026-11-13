<?php
/**
 * SMCstylus_SeoLite – read-only IndexNow key field.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class ReadOnlyField extends Field
{
    /**
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        // Plain text, no input: nothing is posted, so a save never overwrites the key (IndexNowKey keeps it).
        $value = (string)$element->getValue();
        return '<span id="' . $this->escapeHtmlAttr($element->getHtmlId()) . '">'
            . ($value === '' ? $this->escapeHtml(__('Not generated yet.')) : $this->escapeHtml($value)) . '</span>';
    }
}
