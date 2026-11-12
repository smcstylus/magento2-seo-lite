<?php
/**
 * SMCstylus_SeoLite – Shipping and return policy nodes shared by Organization and Product.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Schema;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use SMCstylus\SeoLite\Model\Config;

/**
 * Built from the Shipping and Returns settings of the store view; null when switched off or incomplete.
 */
class PolicyBuilder
{
    /** @var Config */
    private Config $config;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param Config $config
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(Config $config, ScopeConfigInterface $scopeConfig)
    {
        $this->config = $config;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * Organization level: ShippingService with a paid and a free-over condition (Google shipping policy, 2025-11).
     *
     * @param StoreInterface $store
     * @return array<string,mixed>|null
     */
    public function shippingService(StoreInterface $store): ?array
    {
        $s = $this->config->shipping((int)$store->getId());
        if (!$s['enabled'] || $s['countries'] === [] || ($s['rate'] === null && $s['free_over'] === null)) {
            return null;
        }
        $cur = (string)$store->getCurrentCurrencyCode();
        $regions = $this->regions($s['countries']);
        $transit = $this->servicePeriod($s['transit_min'], $s['transit_max']);
        $conditions = [];
        if ($s['rate'] !== null) {
            $conditions[] = [
                '@type' => 'ShippingConditions',
                'shippingDestination' => $regions,
                'shippingRate' => $this->money($s['rate'], $cur),
                // Below the free-shipping threshold only, so the two conditions never overlap.
                'orderValue' => $s['free_over'] !== null && $s['free_over'] > 0.01
                    ? ['@type' => 'MonetaryAmount', 'minValue' => 0, 'maxValue' => round($s['free_over'] - 0.01, 2), 'currency' => $cur] : null,
                'transitTime' => $transit,
            ];
        }
        if ($s['free_over'] !== null) {
            $conditions[] = [
                '@type' => 'ShippingConditions',
                'shippingDestination' => $regions,
                'shippingRate' => $this->money(0.0, $cur),
                'orderValue' => ['@type' => 'MonetaryAmount', 'minValue' => $s['free_over'], 'currency' => $cur],
                'transitTime' => $transit,
            ];
        }
        return [
            '@type' => 'ShippingService',
            'name' => (string)__('Standard shipping'),
            'url' => $s['url'],
            'handlingTime' => $this->servicePeriod($s['handling_min'], $s['handling_max']),
            'shippingConditions' => $conditions,
        ];
    }

    /**
     * Product level: OfferShippingDetails for one unit at $price (free when $price reaches the free-shipping threshold).
     *
     * @param StoreInterface $store
     * @param float $price offer price in the store currency
     * @return array<string,mixed>|null
     */
    public function offerShipping(StoreInterface $store, float $price): ?array
    {
        $s = $this->config->shipping((int)$store->getId());
        if (!$s['enabled'] || $s['countries'] === []) {
            return null;
        }
        $rate = $s['free_over'] !== null && $price >= $s['free_over'] ? 0.0 : $s['rate'];
        if ($rate === null) {
            return null;
        }
        $handling = $this->quantity($s['handling_min'], $s['handling_max']);
        $transit = $this->quantity($s['transit_min'], $s['transit_max']);
        return [
            '@type' => 'OfferShippingDetails',
            'shippingRate' => $this->money($rate, (string)$store->getCurrentCurrencyCode()),
            'shippingDestination' => $this->regions($s['countries']),
            // Google wants both parts or none.
            'deliveryTime' => $handling && $transit ? [
                '@type' => 'ShippingDeliveryTime',
                'handlingTime' => $handling,
                'transitTime' => $transit,
            ] : null,
        ];
    }

    /**
     * MerchantReturnPolicy, the same at organization and product level.
     *
     * @param StoreInterface $store
     * @return array<string,mixed>|null
     */
    public function returnPolicy(StoreInterface $store): ?array
    {
        $r = $this->config->returns((int)$store->getId());
        if (!$r['enabled'] || $r['days'] === null || $r['countries'] === []) {
            return null;
        }
        $policy = [
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => count($r['countries']) === 1 ? $r['countries'][0] : $r['countries'],
            'returnPolicyCountry' => $this->config->organization((int)$store->getId())['country']
                ?: trim((string)$this->scopeConfig->getValue('general/store_information/country_id', ScopeInterface::SCOPE_STORE, (int)$store->getId())),
            'merchantReturnLink' => $r['url'],
        ];
        if ($r['days'] === 0) {
            return $policy + ['returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted'];
        }
        $policy += [
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => $r['days'],
            'returnMethod' => $r['method'] === 'store' ? 'https://schema.org/ReturnInStore' : 'https://schema.org/ReturnByMail',
        ];
        if ($r['fees'] === 'free') {
            $policy['returnFees'] = 'https://schema.org/FreeReturn';
        } elseif ($r['fees'] === 'fixed' && $r['fee_amount'] !== null) {
            $policy['returnFees'] = 'https://schema.org/ReturnShippingFees';
            $policy['returnShippingFeesAmount'] = $this->money($r['fee_amount'], (string)$store->getCurrentCurrencyCode());
        } else {
            $policy['returnFees'] = 'https://schema.org/ReturnFeesCustomerResponsibility';
        }
        return $policy;
    }

    /**
     * @param float $value
     * @param string $currency
     * @return array<string,mixed>
     */
    private function money(float $value, string $currency): array
    {
        return ['@type' => 'MonetaryAmount', 'value' => $value, 'currency' => $currency];
    }

    /**
     * @param list<string> $countries
     * @return list<array<string,string>>
     */
    private function regions(array $countries): array
    {
        return array_map(static fn (string $c): array => ['@type' => 'DefinedRegion', 'addressCountry' => $c], $countries);
    }

    /**
     * Product level days (Google merchant listing: QuantitativeValue with unitCode DAY).
     *
     * @param int|null $min
     * @param int|null $max
     * @return array<string,mixed>|null
     */
    private function quantity(?int $min, ?int $max): ?array
    {
        if ($min === null && $max === null) {
            return null;
        }
        return ['@type' => 'QuantitativeValue', 'minValue' => $min ?? $max, 'maxValue' => $max ?? $min, 'unitCode' => 'DAY'];
    }

    /**
     * Organization level days (Google shipping policy: ServicePeriod).
     *
     * @param int|null $min
     * @param int|null $max
     * @return array<string,mixed>|null
     */
    private function servicePeriod(?int $min, ?int $max): ?array
    {
        $duration = $this->quantity($min, $max);
        if ($duration === null) {
            return null;
        }
        // No businessDays: the merchant never entered a working schedule, so none is invented.
        return ['@type' => 'ServicePeriod', 'duration' => $duration];
    }
}
