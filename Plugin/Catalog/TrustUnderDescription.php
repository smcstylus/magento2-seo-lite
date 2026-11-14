<?php
/**
 * SMCstylus_SeoLite – Trust block at the end of the product description.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Plugin\Catalog;

use Magento\Catalog\Block\Product\View\Description;
use SMCstylus\SeoLite\Block\TrustBlock;

/** Only the standard description block: the same class also prints the short description (product.info.overview). */
class TrustUnderDescription
{
    /**
     * @param Description $subject
     * @param string $html
     * @return string
     */
    public function afterToHtml(Description $subject, $html)
    {
        if ($subject->getNameInLayout() !== 'product.info.description' || trim((string)$html) === '') {
            return $html;
        }
        $trust = $subject->getLayout()->getBlock('smcstylus.seolite.trust');
        return $trust instanceof TrustBlock ? $html . $trust->listHtml('description') : $html;
    }
}
