<?php
/**
 * SMCstylus_SeoLite – Icon select of a trust block row.
 *
 * @author    Mihai-Călin SIMION <smcstylus@gmail.com> | https://www.smcstylus.com
 * @copyright Copyright (c) 2026 Mihai-Călin SIMION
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
