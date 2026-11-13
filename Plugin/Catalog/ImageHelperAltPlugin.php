<?php
/**
 * SMCstylus_SeoLite – listing alt fallback (image helper).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Plugin\Catalog;

use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use SMCstylus\SeoLite\Model\ImageAlt;

/**
 * The helper is shared and keeps its product protected, so init() tells us which product the next getLabel() is for.
 */
class ImageHelperAltPlugin
{
    /** @var ImageAlt */
    private ImageAlt $imageAlt;
    /** @var array<int,Product> product of the last init(), per helper instance */
    private array $products = [];

    /**
     * @param ImageAlt $imageAlt
     */
    public function __construct(ImageAlt $imageAlt)
    {
        $this->imageAlt = $imageAlt;
    }

    /**
     * @param Image $subject
     * @param Image $result
     * @param mixed $product
     * @return Image
     */
    public function afterInit(Image $subject, $result, $product)
    {
        $key = spl_object_id($subject);
        unset($this->products[$key]);
        if ($product instanceof Product) {
            $this->products[$key] = $product;
        }
        return $result;
    }

    /**
     * @param Image $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterGetLabel(Image $subject, $result)
    {
        $product = $this->products[spl_object_id($subject)] ?? null;
        if ($product === null || trim((string)$product->getData($subject->getType() . '_label')) !== '') {
            return $result;
        }
        $label = $this->imageAlt->listingLabel($product);
        return $label !== '' ? $label : $result;
    }
}
