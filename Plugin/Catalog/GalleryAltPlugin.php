<?php
/**
 * SMCstylus_SeoLite – gallery alt fallback.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Plugin\Catalog;

use Magento\Catalog\Block\Product\View\Gallery;
use Magento\Framework\Data\Collection;
use SMCstylus\SeoLite\Model\ImageAlt;

/**
 * Every gallery path (Fotorama, theme gallery, slider) reads `caption` from the labels set here; only empty labels
 * are filled, nothing is saved.
 */
class GalleryAltPlugin
{
    /** @var ImageAlt */
    private ImageAlt $imageAlt;

    /**
     * @param ImageAlt $imageAlt
     */
    public function __construct(ImageAlt $imageAlt)
    {
        $this->imageAlt = $imageAlt;
    }

    /**
     * @param Gallery $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterGetGalleryImages(Gallery $subject, $result)
    {
        if (!$result instanceof Collection || !$result->getSize()) {
            return $result;
        }
        $labels = $this->imageAlt->galleryLabels($subject->getProduct(), $result->count());
        $n = 0;
        foreach ($result as $image) {
            $n++;
            if (($labels[$n] ?? '') !== '' && trim((string)$image->getLabel()) === '') {
                $image->setLabel($labels[$n]);
            }
        }
        return $result;
    }
}
