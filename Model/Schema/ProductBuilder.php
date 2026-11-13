<?php
/**
 * SMCstylus_SeoLite – Product node (Google merchant listing).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Schema;

use Magento\Catalog\Model\Product;
use Magento\Framework\View\LayoutInterface;
use Magento\Review\Model\ReviewFactory;
use SMCstylus\MainCore\Model\Catalog\OptionText;
use SMCstylus\SeoLite\Model\Config;

/**
 * Attribute values are always option text in the store's language, never option IDs.
 */
class ProductBuilder
{
    private const MAX_IMAGES = 10;
    /** Reviews data block of SMCstylus_Reviews (optional module), the same one themes read. */
    private const REVIEWS_BLOCK = 'smcstylus.reviews.jsonld.data';

    /** @var Config */
    private Config $config;
    /** @var Graph */
    private Graph $graph;
    /** @var OfferBuilder */
    private OfferBuilder $offer;
    /** @var ReviewFactory */
    private ReviewFactory $reviewFactory;

    /**
     * @param Config $config
     * @param Graph $graph
     * @param OfferBuilder $offer
     * @param ReviewFactory $reviewFactory
     */
    public function __construct(Config $config, Graph $graph, OfferBuilder $offer, ReviewFactory $reviewFactory)
    {
        $this->config = $config;
        $this->graph = $graph;
        $this->offer = $offer;
        $this->reviewFactory = $reviewFactory;
    }

    /**
     * @param Product $product
     * @param string $url canonical product URL
     * @param LayoutInterface $layout page layout (for the reviews data block)
     * @return array<string,mixed>|null null when the product has neither an offer nor a rating (not a valid Google Product)
     */
    public function build(Product $product, string $url, LayoutInterface $layout): ?array
    {
        $sid = $this->graph->storeId();
        $sku = (string)$product->getSku();
        $description = self::text($product->getData('description')) ?: self::text($product->getData('short_description'));
        $node = [
            '@type' => 'Product',
            '@id' => $url . '#product',
            'name' => self::text($product->getName()),
            'description' => mb_substr($description, 0, 5000),
            'url' => $url,
            'image' => $this->images($product),
            'sku' => $sku,
            'mpn' => $sku,
            'gtin13' => self::isGtin13($sku) ? $sku : null,
            'brand' => ($brand = $this->brand($product, $sid)) !== '' ? ['@type' => 'Brand', 'name' => $brand] : null,
            'color' => $this->attributeText($product, 'color', $sid),
            'material' => $this->attributeText($product, 'material', $sid),
            'additionalProperty' => $this->properties($product, $sid),
            'offers' => $this->offer->build($product, $url),
        ];
        $node = Graph::clean($node + $this->reviews($product, $layout, $sid));
        return isset($node['offers']) || isset($node['aggregateRating']) || isset($node['review']) ? $node : null;
    }

    /**
     * EAN-13: 13 digits with a valid check digit (same rule as the product feed).
     *
     * @param string $code
     * @return bool
     */
    public static function isGtin13(string $code): bool
    {
        if (preg_match('/^\d{13}$/', $code) !== 1) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int)$code[$i] * ($i % 2 ? 3 : 1);
        }
        return (10 - $sum % 10) % 10 === (int)$code[12];
    }

    /**
     * Plain text: tags and entities removed (some descriptions store their tags as entities), whitespace collapsed.
     *
     * @param mixed $value
     * @return string
     */
    public static function text($value): string
    {
        $v = is_array($value) ? implode(', ', $value) : (is_scalar($value) || $value instanceof \Stringable ? (string)$value : '');
        $v = strip_tags(html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * @param Product $product
     * @param int $sid
     * @return string
     */
    private function brand(Product $product, int $sid): string
    {
        $code = $this->config->alwaysSeoLiteBrand($sid) ? '' : $this->config->brandAttribute($sid);
        return ($code !== '' ? $this->attributeText($product, $code, $sid) : '') ?: $this->config->brandFallback($sid);
    }

    /**
     * Option text for select/multiselect attributes, the value for text ones; '' when missing or only an option ID.
     *
     * @param Product $product
     * @param string $code
     * @param int $sid store view of the option texts
     * @return string
     */
    private function attributeText(Product $product, string $code, int $sid): string
    {
        $attribute = $product->getResource()->getAttribute($code);
        if (!$attribute) {
            return '';
        }
        if (!$attribute->usesSource()) {
            return self::text($product->getData($code));
        }
        $text = self::text(OptionText::inStore($attribute, $sid, static fn () => $attribute->getSource()->getOptionText($product->getData($code))));
        // A purely numeric text is an option ID the store has no label for (or a bare number): dropped, never published.
        return ctype_digit(str_replace([',', ' '], '', $text)) ? '' : $text;
    }

    /**
     * Attributes shown on the product page ("Visible on Catalog Pages on Storefront"), label and text in the store's
     * language. Prices are left out (the offer has them).
     *
     * @param Product $product
     * @param int $sid
     * @return list<array<string,string>>
     */
    private function properties(Product $product, int $sid): array
    {
        $out = [];
        foreach ($product->getAttributes() as $attribute) {
            $code = (string)$attribute->getAttributeCode();
            $raw = $product->getData($code);
            if (!$attribute->getIsVisibleOnFront() || $attribute->getFrontendInput() === 'price' || $raw === null || $raw === '' || $raw === false) {
                continue;
            }
            $value = $attribute->usesSource() ? $this->attributeText($product, $code, $sid) : self::text($attribute->getFrontend()->getValue($product));
            $name = self::text($attribute->getStoreLabel($sid));
            if ($value !== '' && $name !== '') {
                $out[] = ['@type' => 'PropertyValue', 'name' => $name, 'value' => $value];
            }
        }
        return $out;
    }

    /**
     * Gallery images (enabled ones, gallery order), absolute URLs.
     *
     * @param Product $product
     * @return list<string>
     */
    private function images(Product $product): array
    {
        $urls = [];
        foreach ($product->getMediaGalleryImages() ?: [] as $image) {
            if (!$image->getDisabled() && $image->getUrl()) {
                $urls[] = (string)$image->getUrl();
            }
        }
        return array_slice(array_values(array_unique($urls)), 0, self::MAX_IMAGES);
    }

    /**
     * aggregateRating and review from SMCstylus Reviews (its data block, as the theme reads it; its view model when
     * the module's own JSON-LD output is chosen, since that script is removed), else Magento's review summary.
     *
     * @param Product $product
     * @param LayoutInterface $layout
     * @param int $sid
     * @return array<string,mixed>
     */
    private function reviews(Product $product, LayoutInterface $layout, int $sid): array
    {
        $block = $layout->getBlock(self::REVIEWS_BLOCK);
        $data = $block && method_exists($block, 'getStructuredData') ? (array)$block->getStructuredData() : [];
        $viewModel = $block ? $block->getData('view_model') : null;
        if (!$data && $viewModel && method_exists($viewModel, 'jsonLdOwn') && $viewModel->jsonLdOwn()) {
            $data = (array)$viewModel->structuredData((int)$product->getId(), false);
        }
        if ($block) {
            // SMCstylus Reviews owns the data (its rich-results switch included): never fall back to Magento's summary.
            return array_intersect_key($data, ['aggregateRating' => 1, 'review' => 1]);
        }
        $this->reviewFactory->create()->getEntitySummary($product, $sid);
        $summary = $product->getRatingSummary();
        $count = $summary ? (int)$summary->getReviewsCount() : 0;
        $percent = $summary ? (float)$summary->getRatingSummary() : 0.0;
        if ($count < 1 || $percent <= 0) {
            return [];
        }
        return ['aggregateRating' => [
            '@type' => 'AggregateRating',
            'ratingValue' => round($percent / 20, 1),
            'bestRating' => 5,
            'worstRating' => 1,
            'reviewCount' => $count,
        ]];
    }
}
