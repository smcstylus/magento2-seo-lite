<?php
/**
 * SMCstylus_SeoLite – Search Console "Test connection" button.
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

class GscTestButton extends Field
{
    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $init = json_encode(['SMCstylus_SeoLite/js/gsc-test' => ['url' => $this->getUrl('smcseolite/gsc/test')]]);
        return '<div data-mage-init="' . $this->escapeHtmlAttr($init) . '">'
            . '<button type="button" class="action-default" data-role="run"><span>' . $this->escapeHtml(__('Test connection')) . '</span></button>'
            . ' <span data-role="result" role="status"></span></div>';
    }
}
