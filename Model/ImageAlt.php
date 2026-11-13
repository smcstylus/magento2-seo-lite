<?php
/**
 * SMCstylus_SeoLite – image alt text from the fallback template.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Catalog\Model\Product;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Resolver\Context;

/**
 * Alt text for product images that have no label, rendered from the image_alt templates. Plain text only: the theme
 * prints listing labels without escaping, so quotes and angle brackets never leave this class.
 */
class ImageAlt
{
    /** @var Config */
    private Config $config;
    /** @var Resolver */
    private Resolver $resolver;
    /** @var TemplateRenderer */
    private TemplateRenderer $renderer;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var array<string,string> */
    private array $listingCache = [];
    /** @var array<string,array<int,string>> gallery labels by store-product-count-template */
    private array $galleryCache = [];

    /**
     * @param Config $config
     * @param Resolver $resolver
     * @param TemplateRenderer $renderer
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(Config $config, Resolver $resolver, TemplateRenderer $renderer, StoreManagerInterface $storeManager)
    {
        $this->config = $config;
        $this->resolver = $resolver;
        $this->renderer = $renderer;
        $this->storeManager = $storeManager;
    }

    /**
     * Gallery labels for the empty-label items, keyed by position (1-based) of the image.
     *
     * @param Product $product
     * @param int $count number of images
     * @return array<int,string> empty when the feature is off for the current store view
     */
    public function galleryLabels(Product $product, int $count): array
    {
        $store = (int)$this->storeManager->getStore()->getId();
        if (!$this->config->imageAltOn(false, $store)) {
            return [];
        }
        $tpl = $this->config->imageAltTemplate('gallery_template', $store);
        // Gallery::getGalleryImages() runs several times per page: render once per product, store and count.
        $key = $store . '-' . $product->getId() . '-' . $count . '-' . $tpl;
        if (!isset($this->galleryCache[$key])) {
            $vars = $tpl === '' ? [] : $this->resolver->variables(new Context('product', (int)$product->getId(), $store, $product), $tpl);
            $labels = [];
            for ($n = 1; $tpl !== '' && $n <= $count; $n++) {
                $labels[$n] = $this->clean($this->renderer->render($tpl, $vars + ['n' => (string)$n]));
            }
            $this->galleryCache[$key] = $labels;
        }
        return $this->galleryCache[$key];
    }

    /**
     * Listing label; '' when the feature is off or renders nothing (the caller keeps the product name).
     *
     * @param Product $product
     * @return string
     */
    public function listingLabel(Product $product): string
    {
        $store = (int)$this->storeManager->getStore()->getId();
        if (!$this->config->imageAltOn(true, $store)) {
            return '';
        }
        // {category} would cost a query per product, {price} and {n} make no sense here.
        $tpl = str_replace(['{category}', '{price}', '{n}'], '', $this->config->imageAltTemplate('listing_template', $store));
        $key = $store . '-' . $product->getId() . '-' . $tpl;
        if (!isset($this->listingCache[$key])) {
            $this->listingCache[$key] = $tpl === '' ? '' : $this->clean($this->renderer->render(
                $tpl,
                $this->resolver->variables(new Context('product', (int)$product->getId(), $store, $product), $tpl)
            ));
        }
        return $this->listingCache[$key];
    }

    /**
     * @param string $text
     * @return string
     */
    private function clean(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)preg_replace('/\s+/u', ' ', str_replace(['"', '<', '>'], '', $text)));
    }
}
