<?php
/**
 * SMCstylus_SeoLite – Icon select of a trust block row.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\System\Config;

use SMCstylus\SeoLite\Model\Config\Source\TrustIcon;

class IconSelect extends RowSelect
{
    /**
     * @inheritdoc
     */
    protected function _toHtml()
    {
        if (!$this->getOptions()) {
            $this->setOptions((new TrustIcon())->toOptionArray());
        }
        return parent::_toHtml();
    }
}
