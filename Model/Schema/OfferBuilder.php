<?php
/**
 * SMCstylus_SeoLite – Offer of a Product node.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Schema;

use Magento\Catalog\Model\Product;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Config;

/**
 * The price is Magento's final price as the product page price box shows it: converted to the store currency, with
 * or without tax per "Display Product Prices In Catalog" ("both" shows it with tax, so it is used with tax).
 */
class OfferBuilder
{
    private const CONDITIONS = ['new' => 'NewCondition', 'used' => 'UsedCondition', 'refurbished' => 'RefurbishedCondition'];

    /** @var Config */
    private Config $config;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var Graph */
    private Graph $graph;
    /** @var PolicyBuilder */
    private PolicyBuilder $policy;

    /**
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param Graph $graph
     * @param PolicyBuilder $policy
     */
    public function __construct(Config $config, StoreManagerInterface $storeManager, Graph $graph, PolicyBuilder $policy)
    {
        $this->config = $config;
        $this->storeManager = $storeManager;
        $this->graph = $graph;
        $this->policy = $policy;
    }

    /**
     * @param Product $product
     * @param string $url canonical product URL
     * @return array<string,mixed>|null null when the product has no price above 0 (no valid offer)
     */
    public function build(Product $product, string $url): ?array
    {
        $store = $this->storeManager->getStore();
        $sid = (int)$store->getId();
        $priceInfo = $product->getPriceInfo();
        // The same amounts the price box renders (data-price-amount), rounded like the displayed price.
        $final = round((float)$priceInfo->getPrice('final_price')->getAmount()->getValue(), 2);
        $regular = round((float)$priceInfo->getPrice('regular_price')->getAmount()->getValue(), 2);
        if ($final <= 0) {
            return null;
        }
        $currency = (string)$store->getCurrentCurrencyCode();
        $discounted = $regular > $final;
        $specs = [];
        $unit = $this->config->unitPrice($sid);
        $quantity = $unit['enabled'] ? str_replace(',', '.', trim((string)$product->getData($unit['attribute']))) : '';
        if (is_numeric($quantity) && (float)$quantity > 0) {
            // Google merchant listing unit pricing: the price of the sold unit, its quantity and the base (1 unit).
            $specs[] = [
                '@type' => 'UnitPriceSpecification',
                'price' => $final,
                'priceCurrency' => $currency,
                'referenceQuantity' => [
                    '@type' => 'QuantitativeValue',
                    'value' => (float)$quantity,
                    'unitCode' => $unit['unit'],
                    'valueReference' => ['@type' => 'QuantitativeValue', 'value' => 1, 'unitCode' => $unit['unit']],
                ],
            ];
        }
        // Non-simple types (configurable, bundle, grouped) have a price range, so a single strikethrough would mislead.
        if ($discounted && $product->getTypeId() === 'simple') {
            $specs[] = [
                '@type' => 'UnitPriceSpecification',
                'priceType' => 'https://schema.org/StrikethroughPrice',
                'price' => $regular,
                'priceCurrency' => $currency,
            ];
        }
        // priceValidUntil only when the applied price is the special price (a catalog rule has no end date here).
        $special = (float)$priceInfo->getPrice('special_price')->getValue();
        $viaSpecial = $special > 0 && abs($special - (float)$priceInfo->getPrice('final_price')->getValue()) < 0.005;
        $until = $discounted && $viaSpecial && $product->getSpecialToDate() ? strtotime((string)$product->getSpecialToDate()) : false;
        return [
            '@type' => 'Offer',
            'url' => $url,
            'price' => $final,
            'priceCurrency' => $currency,
            'priceValidUntil' => $until && $until >= strtotime('today') ? date('Y-m-d', $until) : null,
            'priceSpecification' => count($specs) === 1 ? $specs[0] : $specs,
            'availability' => 'https://schema.org/' . ($product->isAvailable() ? 'InStock' : 'OutOfStock'),
            'itemCondition' => 'https://schema.org/' . self::CONDITIONS[$this->config->itemCondition($sid)],
            'seller' => $this->config->schemaOn('organization', $sid) ? $this->graph->ref('organization') : null,
            'shippingDetails' => $this->policy->offerShipping($store, $final),
            'hasMerchantReturnPolicy' => $this->policy->returnPolicy($store),
        ];
    }
}
