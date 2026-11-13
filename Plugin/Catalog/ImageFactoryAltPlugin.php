<?php
/**
 * SMCstylus_SeoLite – listing alt fallback (image block factory).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Plugin\Catalog;

use Magento\Catalog\Block\Product\Image;
use Magento\Catalog\Block\Product\ImageFactory;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\ConfigInterface as ViewConfig;
use SMCstylus\SeoLite\Model\ImageAlt;

class ImageFactoryAltPlugin
{
    /** @var ImageAlt */
    private ImageAlt $imageAlt;
    /** @var ViewConfig */
    private ViewConfig $viewConfig;

    /**
     * @param ImageAlt $imageAlt
     * @param ViewConfig $viewConfig the view.xml image ids (as the core factory reads them)
     */
    public function __construct(ImageAlt $imageAlt, ViewConfig $viewConfig)
    {
        $this->imageAlt = $imageAlt;
        $this->viewConfig = $viewConfig;
    }

    /**
     * @param ImageFactory $subject
     * @param Image $result
     * @param Product $product
     * @param string $imageId
     * @return Image
     */
    public function afterCreate(ImageFactory $subject, $result, Product $product, string $imageId)
    {
        // Only when the image type has no label of its own (the core factory then shows the product name); a real
        // label is never replaced, even one equal to the name.
        $type = (string)($this->viewConfig->getViewConfig()
            ->getMediaAttributes('Magento_Catalog', ImageHelper::MEDIA_TYPE_CONFIG_NODE, $imageId)['type'] ?? '');
        // Same lookup as the core factory (an unknown image id gives type '' there too).
        if (trim((string)$product->getData($type . '_label')) !== '') {
            return $result;
        }
        $label = $this->imageAlt->listingLabel($product);
        if ($label !== '') {
            $result->setLabel($label);
        }
        return $result;
    }
}
