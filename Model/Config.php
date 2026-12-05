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
    /** 404 log cap used when the setting is empty or below 1 (same as etc/config.xml). */
    private const NOT_FOUND_MAX_ROWS = 20000;
    private const PANELS = ['product', 'category', 'cms', 'blog_post', 'blog_category', 'blog_tag', 'blog_topic'];
    private const SCHEMA = ['organization', 'website', 'product', 'breadcrumb', 'blog_posting', 'faq_page'];
    private const ORGANIZATION = ['name', 'legal_name', 'phone', 'email', 'street', 'city', 'postcode', 'country', 'vat_id'];
    private const VERIFICATION = ['google', 'bing', 'yandex', 'pinterest'];
    private const AGENT_KEYS = ['name', 'instructions', 'tone', 'max_title', 'max_description'];
    /** Per-button AI templates of the panel (smc_seolite/ai_templates/*). */
    public const AI_TEMPLATES = ['meta_title', 'meta_description', 'keyphrase', 'social', 'content_name', 'content_description', 'content_short_description'];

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
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        Json $json,
        MediaPathGuard $guard
    ) {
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
            'search_noindex', 'filtered_noindex', 'noindex_404' => $v === '1',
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
     * Setting of the audit group (switches are 0/1, thresholds are word counts).
     *
     * @param string $key content_check|min_words_product|min_words_short|category_check|min_words_category|duplicate_content|image_label_check
     * @param int|null $store
     * @return int
     */
    public function audit(string $key, ?int $store = null): int
    {
        return max(0, (int)$this->value('audit/' . $key, $store));
    }

    /**
     * Content check codes switched on in at least one active store view, in grid order.
     *
     * @return list<string>
     */
    public function auditCodes(): array
    {
        $codes = [];
        foreach ($this->storeManager->getStores() as $store) {
            if (!$store->getIsActive()) {
                continue;
            }
            $sid = (int)$store->getId();
            if ($this->audit('content_check', $sid) || $this->audit('category_check', $sid)) {
                $codes['content_too_short'] = true;
            }
            if ($this->audit('content_check', $sid) && $this->audit('min_words_short', $sid) > 0) {
                $codes['short_description_too_short'] = true;
            }
            if ($this->audit('duplicate_content', $sid)) {
                $codes['duplicate_content'] = true;
            }
            if ($this->audit('image_label_check', $sid)) {
                $codes['image_no_label'] = true;
            }
        }
        return array_keys($codes);
    }

    /**
     * Image alt fallback: needs the module switch and the group switch ($listing: also the listing switch).
     *
     * @param bool $listing
     * @param int|null $store
     * @return bool
     */
    public function imageAltOn(bool $listing = false, ?int $store = null): bool
    {
        return $this->isEnabled($store) && $this->flag('image_alt/enabled', $store)
            && (!$listing || $this->flag('image_alt/listing_enabled', $store));
    }

    /**
     * @param string $key gallery_template|listing_template
     * @param int|null $store
     * @return string
     */
    public function imageAltTemplate(string $key, ?int $store = null): string
    {
        return $this->value('image_alt/' . $key, $store);
    }

    /**
     * FAQ switches: the group switch, and with $where also that one (product|category|category_on_product). The
     * storefront also needs the module switch (isEnabled); the panel only these.
     *
     * @param string $where
     * @param int|null $store
     * @return bool
     */
    public function faqOn(string $where = '', ?int $store = null): bool
    {
        return $this->flag('faq/enabled', $store)
            && ($where === '' || (in_array($where, ['product', 'category', 'category_on_product'], true) && $this->flag('faq/' . $where, $store)));
    }

    /**
     * Identifier of the CMS block shown after the entity's own questions ('' = none).
     *
     * @param int|null $store
     * @return string
     */
    public function faqGenericBlock(?int $store = null): string
    {
        return trim($this->value('faq/generic_block', $store));
    }

    /**
     * Where the product page shows the own questions: tab (SeoLite's tab), prepend or replace (inside the general block).
     *
     * @param int|null $store
     * @return string
     */
    public function faqDisplayMode(?int $store = null): string
    {
        $mode = $this->value('faq/display_mode', $store);
        return in_array($mode, ['prepend', 'replace'], true) ? $mode : 'tab';
    }

    /**
     * Trust block of product pages: off unless both the module and the group switch are on. Rows without text or
     * switched off are dropped; the rest come sorted by their sort order (then as entered).
     *
     * @param int|null $store
     * @return array{enabled:bool,position:string addtocart|description|both,rows:list<array{icon:string,text:string,note:string,attribute:string,attribute_value:string,categories:list<int>,link_type:string,link_set:int}>}
     */
    public function trustBlock(?int $store = null): array
    {
        $position = $this->value('trust_block/position', $store);
        try {
            $raw = $this->json->unserialize($this->value('trust_block/rows', $store) ?: '[]');
        } catch (\InvalidArgumentException) {
            $raw = [];
        }
        $rows = [];
        foreach (is_array($raw) ? array_values($raw) : [] as $i => $row) {
            // Hand-edited or foreign values: anything that is not a scalar counts as empty.
            $get = static fn (string $k): string => is_array($row) && is_scalar($row[$k] ?? null) ? trim((string)$row[$k]) : '';
            // Switched-off rows stay saved but never show; rows saved before the switch existed count as on.
            if ($get('text') === '' || $get('enabled') === '0') {
                continue;
            }
            $icon = $get('icon');
            $linkType = $get('link_type');
            $rows[] = [
                'icon' => isset(Source\TrustIcon::SVG[$icon]) ? $icon : 'check',
                'text' => $get('text'),
                'note' => $get('note'),
                'attribute' => $get('attribute'),
                'attribute_value' => $get('attribute_value'),
                'categories' => array_values(array_unique(array_map('intval', preg_grep('/^\d+$/', array_map('trim', explode(',', $get('categories')))) ?: []))),
                'link_type' => isset(Source\TrustLinkType::IDS[$linkType]) ? $linkType : '',
                'link_set' => ctype_digit($get('link_set')) ? (int)$get('link_set') : 0,
                'sort' => [is_numeric($get('sort_order')) ? (float)$get('sort_order') : 0.0, $i],
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        return [
            'enabled' => $this->isEnabled($store) && $this->flag('trust_block/enabled', $store),
            'position' => in_array($position, Source\TrustPosition::VALUES, true) ? $position : 'addtocart',
            'rows' => array_map(static function (array $r): array {
                unset($r['sort']);
                return $r;
            }, $rows),
        ];
    }

    /**
     * IndexNow switch of a store view (its own switch, independent of the module's General switch).
     *
     * @param int|null $store
     * @return bool
     */
    public function indexNowOn(?int $store = null): bool
    {
        return $this->flag('indexnow/enabled', $store);
    }

    /**
     * /llms.txt switch of a store view (its own switch, independent of the module's General switch).
     *
     * @param int|null $store
     * @return bool
     */
    public function llmsOn(?int $store = null): bool
    {
        return $this->flag('llms/enabled', $store);
    }

    /**
     * /llms.txt settings of a store view.
     *
     * @param int|null $store
     * @return array{summary:string,details:string,categories:bool,cms_pages:list<int>,blog:bool,contact:bool,sitemap:bool}
     */
    public function llms(?int $store = null): array
    {
        return [
            'summary' => trim($this->value('llms/summary', $store)),
            'details' => trim($this->value('llms/details', $store)),
            'categories' => $this->flag('llms/categories', $store),
            'cms_pages' => array_values(array_filter(array_map('intval', explode(',', $this->value('llms/cms_pages', $store))))),
            'blog' => $this->flag('llms/blog', $store),
            'contact' => $this->flag('llms/contact', $store),
            'sitemap' => $this->flag('llms/sitemap', $store),
        ];
    }

    /**
     * Organization and WebSite on every page (compact outside the home page) instead of the home page only.
     *
     * @param int|null $store
     * @return bool
     */
    public function schemaSiteWide(?int $store = null): bool
    {
        return $this->flag('schema/site_wide', $store);
    }

    /**
     * The IndexNow key (one for the installation, default scope); '' when none is valid. Never log it.
     *
     * @return string
     */
    public function indexNowKey(): string
    {
        $key = (string)$this->scopeConfig->getValue(self::ROOT . 'indexnow/key');
        return preg_match('/^[A-Za-z0-9-]{8,128}$/', $key) ? $key : '';
    }

    /**
     * Search Console switch of a store view (independent of the General switch: nothing is shown on the storefront).
     *
     * @param int|null $store
     * @return bool
     */
    public function searchConsoleOn(?int $store = null): bool
    {
        return $this->flag('search_console/enabled', $store);
    }

    /**
     * The Search Console property of a store view: the setting (URL prefix with a trailing slash, or sc-domain:host),
     * else the secure base URL of the store view.
     *
     * @param int $store
     * @return string
     */
    public function searchConsoleProperty(int $store): string
    {
        $v = trim($this->value('search_console/property', $store));
        if ($v === '') {
            $v = (string)$this->storeManager->getStore($store)->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB, true);
        }
        return str_starts_with(strtolower($v), 'sc-domain:') ? 'sc-domain:' . strtolower(trim(substr($v, 10))) : rtrim($v, '/') . '/';
    }

    /**
     * @return float CTR limit of the "Opportunities" filter, as a fraction (2 % = 0.02)
     */
    public function opportunityCtr(): float
    {
        $v = $this->number('search_console/opportunity_ctr', 0);
        return min($v ?? 2.0, 100.0) / 100;
    }

    /**
     * 404 log on the storefront: needs the module switch and the group switch.
     *
     * @param int|null $store
     * @return bool
     */
    public function notFoundOn(?int $store = null): bool
    {
        return $this->isEnabled($store) && $this->flag('not_found/enabled', $store);
    }

    /**
     * Global 404 log limits.
     *
     * @param string $key max_rows|retention_days|min_hits_keep
     * @return int
     */
    public function notFoundLimit(string $key): int
    {
        $value = (int)$this->scopeConfig->getValue(self::ROOT . 'not_found/' . $key);
        // An empty or 0 cap would silently stop the log: below 1 the default cap applies.
        if ($key === 'max_rows' && $value < 1) {
            return self::NOT_FOUND_MAX_ROWS;
        }
        return max(0, $value);
    }

    /**
     * Regular expressions (without delimiters, case-insensitive) of paths the 404 log skips, one per line.
     *
     * @return list<string>
     */
    public function notFoundIgnorePatterns(): array
    {
        $lines = preg_split('/\R/', (string)$this->scopeConfig->getValue(self::ROOT . 'not_found/ignore_patterns')) ?: [];
        return array_values(array_filter(array_map('trim', $lines), static fn (string $l): bool => $l !== ''));
    }

    /**
     * Automatic 301 for products: needs the module switch and the field's own switch.
     *
     * @param string $field enabled (disabled products, at runtime)|on_delete (deleted products, stored redirects)
     * @param int|null $store
     * @return bool
     */
    public function productRedirectOn(string $field, ?int $store = null): bool
    {
        return $this->isEnabled($store) && $this->flag('product_redirect/' . $field, $store);
    }

    /**
     * @param int|null $store
     * @return bool true = redirect to the home page, false = to the product's deepest category (home when it has none)
     */
    public function productRedirectToHome(?int $store = null): bool
    {
        return $this->value('product_redirect/target', $store) === 'home';
    }

    /**
     * Keep ?p=N in the canonical when other parameters are present (the ones that are not filters).
     *
     * @param int|null $store
     * @return bool
     */
    public function keepPageWithParams(?int $store = null): bool
    {
        return $this->flag('canonical/keep_page_with_params', $store);
    }

    /**
     * Parameter names that never count (tracking), one per line; a trailing * is a prefix wildcard.
     *
     * @param int|null $store
     * @return list<string>
     */
    public function ignoredParams(?int $store = null): array
    {
        $lines = preg_split('/\R/', $this->value('canonical/ignored_params', $store)) ?: [];
        return array_values(array_filter(array_map('trim', $lines), static fn (string $l): bool => $l !== ''));
    }

    /**
     * hreflang on page N of a listing points to page N of the alternates; none on filtered pages.
     *
     * @param int|null $store
     * @return bool
     */
    public function hreflangPaginated(?int $store = null): bool
    {
        return $this->flag('hreflang/paginated', $store);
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
     * Store view instructions an AI description draft follows for structure and tone ('' = the built-in prompt).
     *
     * @param string $type product|category
     * @param int|null $store
     * @return string
     */
    public function aiDescriptionTemplate(string $type, ?int $store = null): string
    {
        return $type === 'category' ? trim($this->value('ai/description_category', $store)) : $this->aiTemplate('content_description', $store);
    }

    /**
     * The store view's AI template of one panel button ('' = the built-in prompt). content_description falls back to
     * the 1.7 path ai/description_product while the new one is not set at any scope (1.8.0 copies it over).
     *
     * @param string $key one of AI_TEMPLATES
     * @param int|null $store
     * @return string
     */
    public function aiTemplate(string $key, ?int $store = null): string
    {
        if (!in_array($key, self::AI_TEMPLATES, true)) {
            return '';
        }
        $v = $this->scopeConfig->getValue(self::ROOT . 'ai_templates/' . $key, ScopeInterface::SCOPE_STORE, $store);
        if ($v === null && $key === 'content_description') {
            // ponytail: drop this fallback (and the old path) in the next minor version.
            $v = $this->value('ai/description_product', $store);
        }
        return trim((string)$v);
    }

    /**
     * Product attributes always given to the AI as facts, also when they are not visible on the storefront.
     *
     * @param int|null $store
     * @return list<string> attribute codes
     */
    public function aiFactAttributes(?int $store = null): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->value('ai_templates/fact_attributes', $store)))));
    }

    /**
     * Whether an attribute value counts as no value for AI texts: "Values that count as no value", one line per
     * attribute, "code: value, value" (option ids or option labels, case-insensitive).
     *
     * @param string $code attribute code
     * @param string $raw stored value (an option id for a select)
     * @param string $text the value as text (option label)
     * @param int|null $store
     * @return bool
     */
    public function aiCountsAsNoValue(string $code, string $raw, string $text, ?int $store = null): bool
    {
        foreach (preg_split('/\R/', $this->value('ai_templates/no_value', $store)) as $line) {
            [$c, $list] = array_pad(explode(':', $line, 2), 2, '');
            if (strtolower(trim($c)) !== strtolower($code)) {
                continue;
            }
            foreach (array_filter(array_map('trim', explode(',', $list)), static fn (string $v): bool => $v !== '') as $v) {
                if ($v === trim($raw) || mb_strtolower($v) === mb_strtolower(trim($text))) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Gallery images sent with a product description draft (0 to 2).
     *
     * @param int|null $store
     * @return int
     */
    public function aiDescriptionImages(?int $store = null): int
    {
        return max(0, min(2, (int)$this->value('ai/description_images', $store)));
    }

    /**
     * Detail of the images sent with drafts (MainCore AiService option image_detail; only some providers use it).
     *
     * @param int|null $store
     * @return string auto|low|high|original
     */
    public function aiImageDetail(?int $store = null): string
    {
        $v = $this->value('ai/image_detail', $store);
        return in_array($v, Source\ImageDetail::VALUES, true) ? $v : 'low';
    }

    /**
     * How draft images are sent: embedded (data URI) or link (public URL on aiExportBaseUrl()).
     *
     * @param int|null $store
     * @return string embedded|link
     */
    public function aiImageMode(?int $store = null): string
    {
        return $this->value('ai/image_mode', $store) === 'link' ? 'link' : 'embedded';
    }

    /**
     * Base URL of the links in the manual export (images, product page), with a trailing slash; '' = the store view's
     * own secure base URL. A path in it is kept: image links get the media path after it (DraftImages::publicUrl()).
     *
     * @param int|null $store
     * @return string
     */
    public function aiExportBaseUrl(?int $store = null): string
    {
        $url = trim($this->value('ai/export_base_url', $store));
        return preg_match('#^https?://[^\s/]+#i', $url) ? rtrim($url, '/') . '/' : '';
    }

    /**
     * AI drafts switch (default scope: the worker and the queue are global).
     *
     * @return bool
     */
    public function aiBulkOn(): bool
    {
        return $this->flag('ai_bulk/enabled', 0);
    }

    /**
     * @param string $key batch_size|pause_ms|max_attempts
     * @return int at least 1 (pause_ms at least 0)
     */
    public function aiBulk(string $key): int
    {
        $defaults = ['batch_size' => 20, 'pause_ms' => 1000, 'max_attempts' => 3];
        $v = trim($this->value('ai_bulk/' . $key, 0));
        $v = ctype_digit($v) ? (int)$v : ($defaults[$key] ?? 1);
        return $key === 'pause_ms' ? min($v, 60000) : max(1, min($v, $key === 'batch_size' ? 500 : 20));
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
