<?php
/**
 * SMCstylus_SeoLite – audit entity wrapper for the resolver.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Audit;

use Magento\Framework\DataObject;

/**
 * Stand-in for a loaded entity: the resolver only reads its data. For products it also asks for the manufacturer label
 * ({brand}), the category ids ({category}) and the final price ({price}). The audit fills brand and first category by
 * SQL (data keys manufacturer_label, category_ids); the price stays empty and the Builder marks such rows approximate.
 */
class Row extends DataObject
{
    /**
     * @return $this
     */
    public function getResource()
    {
        return $this;
    }

    /**
     * @param string $code
     * @return bool
     */
    public function getAttribute($code)
    {
        return $code === 'manufacturer' && (string)$this->getData('manufacturer_label') !== '';
    }

    /**
     * @param string $code
     * @return string
     */
    public function getAttributeText($code)
    {
        return (string)$this->getData($code . '_label');
    }
}
