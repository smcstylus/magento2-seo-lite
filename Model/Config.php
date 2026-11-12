<?php
/**
 * SMCstylus_SeoLite – Module settings.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use SMCstylus\SeoLite\Model\Config\Source;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Image\MediaPathGuard;

class Config
{
    private const ROOT = 'smc_seolite/';
    private const UPLOAD_DIR = 'smc_seolite';
    private const PANELS = ['product', 'category', 'cms', 'blog_post', 'blog_category', 'blog_tag', 'blog_topic'];
    private const SCHEMA = ['organization', 'website', 'product', 'breadcrumb', 'blog_posting'];
    private const ORGANIZATION = ['name', 'legal_name', 'phone', 'email', 'street', 'city', 'postcode', 'country', 'vat_id'];
    private const VERIFICATION = ['google', 'bing', 'yandex', 'pinterest'];
    private const AGENT_KEYS = ['name', 'instructions', 'tone', 'max_title', 'max_description'];

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var Json */
    private Json $json;
    /** @var MediaPathGuard */
    private MediaPathGuard $guard;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param Json $json
     * @param MediaPathGuard $guard
     */
    public function __construct(ScopeConfigInterface $scopeConfig, StoreManagerInterface $storeManager, Json $json, MediaPathGuard $guard)
    {
        $this->guard = $guard;
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->json = $json;
    }

    /**
     * @param int|null $store
     * @return bool
     */
    public function isEnabled(?int $store = null): bool
    {
        return $this->flag('general/enabled', $store);
    }

    /**
     * Panel switches are global.
     *
     * @param string $type product|category|cms|blog_post|blog_category|blog_tag|blog_topic
     * @return bool
     */
    public function isPanelOn(string $type): bool
    {
        return in_array($type, self::PANELS, true)
            && $this->scopeConfig->isSetFlag(self::ROOT . 'panel/' . $type);
    }

    /**
     * @return string
     */
    public function separator(?int $store = null): string
    {
        return $this->value('general/separator', $store) ?: '|';
    }

    /**
     * @return string
     */
    public function suffix(?int $store = null): string
    {
        return $this->value('general/suffix', $store);
    }

    /**
     * @return bool
     */
    public function addSuffixWhenMissing(?int $store = null): bool
    {
        return $this->flag('general/add_suffix_when_missing', $store);
    }

    /**
     * @param string $type product|category|cms|blog_post
     * @param string $field title|description
     * @param int|null $store
     * @return string
     */
    public function template(string $type, string $field, ?int $store = null): string
    {
        return $this->value('templates/' . $type . '_' . $field, $store);
    }

    /**
     * @param string $key search_noindex|pagination_noindex_after|filtered_noindex|default_product_index|default_category_index
     * @return bool|int|string
     */
    public function robotsRule(string $key, ?int $store = null)
    {
        $v = $this->value('robots/' . $key, $store);
        return match ($key) {
            'search_noindex', 'filtered_noindex' => $v === '1',
            'pagination_noindex_after' => (int)$v,
            default => $v, // '' = not set: the Magento default_robots applies
        };
    }

    /**
     * @param int|null $store
     * @return bool
     */
    public function hreflangEnabled(?int $store = null): bool
    {
        return $this->flag('hreflang/enabled', $store);
    }

    /**
     * Store view of x-default for a website: the setting, else the website's default store view.
     *
     * @param int $websiteId
     * @return int
     */
    public function xDefaultStoreId(int $websiteId): int
    {
        $set = (int)$this->scopeConfig->getValue(self::ROOT . 'hreflang/x_default_store', ScopeInterface::SCOPE_WEBSITE, $websiteId);
        return $set > 0 ? $set : (int)$this->storeManager->getWebsite($websiteId)->getDefaultStore()->getId();
    }

    /**
     * Override from the settings (e.g. fr-BE), else the language of the store view locale (ro_RO -> ro).
     *
     * @param int $storeId
     * @return string
     */
    public function languageCode(int $storeId): string
    {
        $override = trim($this->value('hreflang/language_code', $storeId));
        if ($override !== '') {
            return $override;
        }
        $locale = (string)$this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $storeId);
        return strtolower((string)strtok($locale, '_'));
    }

    /**
     * @return bool
     */
    public function matchCmsByIdentifier(?int $store = null): bool
    {
        return $this->flag('hreflang/match_cms_by_identifier', $store);
    }

    /**
     * Path relative to the media folder (smc_seolite/default/x.png), or null.
     *
     * @return string|null
     */
    public function defaultOgImage(?int $store = null): ?string
    {
        return $this->mediaPath($this->value('social/default_og_image', $store));
    }

    /**
     * @return string
     */
    public function facebookAppId(?int $store = null): string
    {
        return $this->value('social/facebook_app_id', $store);
    }

    /**
     * @return string
     */
    public function twitterSite(?int $store = null): string
    {
        return $this->value('social/twitter_site', $store);
    }

    /**
     * @return list<string>
     */
    public function socialProfiles(?int $store = null): array
    {
        $lines = preg_split('/\R/', $this->value('organization/social_profiles', $store)) ?: [];
        return array_values(array_filter(array_map('trim', $lines), static fn (string $l): bool => $l !== ''));
    }

    /**
     * Only the values set in SeoLite (empty = not set); the fallback to Store Information is resolved by the builder.
     *
     * @return array{name:string,legal_name:string,phone:string,email:string,street:string,city:string,postcode:string,country:string,vat_id:string,logo:string (media-relative path or empty)}
     */
    public function organization(?int $store = null): array
    {
        $out = [];
        foreach (self::ORGANIZATION as $k) {
            $out[$k] = trim($this->value('organization/' . $k, $store));
        }
        $out['country'] = strtoupper($out['country']);
        $out['logo'] = (string)$this->mediaPath($this->value('organization/logo', $store));
        return $out;
    }

    /**
     * @param string $type organization|website|product|breadcrumb|blog_posting
     * @return bool
     */
    public function schemaOn(string $type, ?int $store = null): bool
    {
        return in_array($type, self::SCHEMA, true) && $this->flag('schema/' . $type, $store);
    }

    /**
     * @return bool
     */
    public function blogPosting(?int $store = null): bool
    {
        return $this->schemaOn('blog_posting', $store);
    }

    /**
     * @return string
     */
    public function brandFallback(?int $store = null): string
    {
        return trim($this->value('product/brand_fallback', $store));
    }

    /**
     * Product attribute holding the brand (code), '' = none.
     *
     * @return string
     */
    public function brandAttribute(?int $store = null): string
    {
        return trim($this->value('product/brand_attribute', $store));
    }

    /**
     * Unit pricing: the attribute whose value is the quantity in one sold unit (e.g. m² per box) and its UN/CEFACT code.
     *
     * @return array{enabled:bool,attribute:string,unit:string}
     */
    public function unitPrice(?int $store = null): array
    {
        $unit = strtoupper(trim($this->value('unit_price/unit_code', $store)));
        $attribute = trim($this->value('unit_price/attribute', $store));
        return [
            'enabled' => $this->flag('unit_price/enabled', $store) && $attribute !== '' && preg_match('/^[A-Z0-9]{2,3}$/', $unit) === 1,
            'attribute' => $attribute,
            'unit' => $unit,
        ];
    }

    /**
     * @return bool
     */
    public function alwaysSeoLiteBrand(?int $store = null): bool
    {
        return $this->flag('product/always_seolite_brand', $store);
    }

    /**
     * @return string new|used|refurbished
     */
    public function itemCondition(?int $store = null): string
    {
        $v = $this->value('product/item_condition', $store);
        return in_array($v, Source\ItemCondition::VALUES, true) ? $v : 'new';
    }

    /**
     * Amounts are plain numbers in the store view currency (null = not set); countries are ISO codes
     * (empty setting = the store view country).
     *
     * @return array{enabled:bool,countries:list<string>,rate:?float,free_over:?float,handling_min:?int,handling_max:?int,transit_min:?int,transit_max:?int,url:string}
     */
    public function shipping(?int $store = null): array
    {
        return [
            'enabled' => $this->flag('shipping/enabled', $store),
            'countries' => $this->countries('shipping/countries', $store),
            'rate' => $this->number('shipping/rate', $store),
            'free_over' => $this->number('shipping/free_over', $store),
            'handling_min' => $this->days('shipping/handling_min', $store),
            'handling_max' => $this->days('shipping/handling_max', $store),
            'transit_min' => $this->days('shipping/transit_min', $store),
            'transit_max' => $this->days('shipping/transit_max', $store),
            'url' => trim($this->value('shipping/url', $store)),
        ];
    }

    /**
     * @return array{enabled:bool,days:?int,fees:string customer|free|fixed,fee_amount:?float,method:string mail|store,countries:list<string>,url:string}
     */
    public function returns(?int $store = null): array
    {
        $fees = $this->value('returns/fees', $store);
        $method = $this->value('returns/method', $store);
        return [
            'enabled' => $this->flag('returns/enabled', $store),
            'days' => $this->days('returns/days', $store),
            'fees' => in_array($fees, Source\ReturnFees::VALUES, true) ? $fees : 'customer',
            'fee_amount' => $this->number('returns/fee_amount', $store),
            'method' => in_array($method, Source\ReturnMethod::VALUES, true) ? $method : 'mail',
            'countries' => $this->countries('returns/countries', $store, 'shipping/countries'),
            'url' => trim($this->value('returns/url', $store)),
        ];
    }

    /**
     * Verification tags: empty while the Enabled switch is off, even when values are filled in.
     *
     * @return array<string,string> google, bing, yandex, pinterest
     */
    public function verification(?int $store = null): array
    {
        $store ??= (int)$this->storeManager->getStore()->getId();
        $on = $this->flag('verification/enabled', $store);
        $out = [];
        foreach (self::VERIFICATION as $k) {
            $out[$k] = $on ? trim($this->value('verification/' . $k, $store)) : '';
        }
        return $out;
    }

    /**
     * @return string
     */
    public function aiProvider(): string
    {
        return $this->value('ai/provider');
    }

    /**
     * @return string off|low|default
     */
    public function aiReasoning(): string
    {
        $v = $this->value('ai/reasoning');
        return in_array($v, Source\Reasoning::VALUES, true) ? $v : 'off';
    }

    /**
     * @return string
     */
    public function aiModel(): string
    {
        return $this->value('ai/model');
    }

    /**
     * @return list<array{name:string,instructions:string,tone:string,max_title:string,max_description:string}>
     */
    public function aiAgents(): array
    {
        $raw = $this->value('ai/agents');
        try {
            $rows = $raw === '' ? [] : $this->json->unserialize($raw);
        } catch (\InvalidArgumentException) {
            return [];
        }
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row) || trim((string)($row['name'] ?? '')) === '') {
                continue;
            }
            $agent = [];
            foreach (self::AGENT_KEYS as $k) {
                $agent[$k] = trim((string)($row[$k] ?? ''));
            }
            $out[] = $agent;
        }
        return $out;
    }

    /**
     * The Image backend stores the file relative to its upload_dir (smc_seolite) plus the scope
     * (default/x.png, websites/1/x.png); return it relative to the media folder.
     *
     * @param string $stored
     * @return string|null
     */
    public function mediaPath(string $stored): ?string
    {
        $stored = ltrim($stored, '/');
        if ($stored === '') {
            return null;
        }
        $path = str_starts_with($stored, self::UPLOAD_DIR . '/') ? $stored : self::UPLOAD_DIR . '/' . $stored;
        return $this->guard->isValidRelative($path) ? $path : null;
    }

    /**
     * @param string $path
     * @param int|null $store
     * @return string
     */
    private function value(string $path, ?int $store = null): string
    {
        return (string)$this->scopeConfig->getValue(self::ROOT . $path, ScopeInterface::SCOPE_STORE, $store);
    }

    /**
     * @param string $path
     * @param int|null $store
     * @return bool
     */
    private function flag(string $path, ?int $store = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::ROOT . $path, ScopeInterface::SCOPE_STORE, $store);
    }

    /**
     * @param string $path
     * @param int|null $store
     * @return float|null null when empty or not numeric
     */
    private function number(string $path, ?int $store): ?float
    {
        $v = str_replace(',', '.', trim($this->value($path, $store)));
        return is_numeric($v) && (float)$v >= 0 ? (float)$v : null;
    }

    /**
     * @param string $path
     * @param int|null $store
     * @return int|null null when empty or not numeric
     */
    private function days(string $path, ?int $store): ?int
    {
        $v = trim($this->value($path, $store));
        return is_numeric($v) ? max(0, (int)$v) : null;
    }

    /**
     * Selected ISO country codes; none selected = the $fallback setting of the same store, else the store view country.
     *
     * @param string $path
     * @param int|null $store
     * @param string|null $fallback
     * @return list<string>
     */
    private function countries(string $path, ?int $store, ?string $fallback = null): array
    {
        $codes = array_filter(array_map('trim', explode(',', $this->value($path, $store))));
        if ($codes === [] && $fallback !== null) {
            return $this->countries($fallback, $store);
        }
        if ($codes === []) {
            $codes = array_filter([trim((string)$this->scopeConfig->getValue('general/country/default', ScopeInterface::SCOPE_STORE, $store))]);
        }
        return array_values(array_unique($codes));
    }
}
