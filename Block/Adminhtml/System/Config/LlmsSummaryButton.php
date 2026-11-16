<?php
/**
 * SMCstylus_SeoLite – "Write with AI" button of the llms.txt summary.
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

/**
 * Writes the summary of the store view in scope (default and website scopes: the default store view) into the
 * Summary field above.
 */
class LlmsSummaryButton extends Field
{
    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $init = json_encode(['SMCstylus_SeoLite/js/llms-summary' => [
            'url' => $this->getUrl('smcseolite/llms/summary'),
            'store' => (int)$this->getRequest()->getParam('store'),
            'field' => '#smc_seolite_tools_llms_summary',
        ]]);
        return '<div data-mage-init="' . $this->escapeHtmlAttr($init) . '">'
            . '<button type="button" class="action-default" data-role="run"><span>' . $this->escapeHtml(__('Write with AI')) . '</span></button>'
            . ' <span data-role="result" role="status"></span></div>';
    }
}
