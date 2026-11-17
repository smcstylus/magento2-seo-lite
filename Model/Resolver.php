<?php
/**
 * SMCstylus_SeoLite – final SEO values for an entity.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Store;
use SMCstylus\MainCore\Model\Catalog\OptionText;
use SMCstylus\SeoLite\Model\Resolver\Context;

/**
 * Fallback order for every field (design section 6): SMC value -> native value -> fallback template -> Magento default.
 * Independent of the page layout and of the current store: everything resolves for Context::$storeId.
 */
class Resolver
{
    /** Template config key and native field names per entity type. */
    private const MAP = [
        'product' => ['tpl' => 'product', 'name' => 'name', 'short' => 'short_description'],
        'category' => ['tpl' => 'category', 'name' => 'name', 'short' => 'description'],
        'cms_page' => ['tpl' => 'cms', 'name' => 'title', 'short' => 'content_heading'],
        'blog_post' => ['tpl' => 'blog_post', 'name' => 'name', 'short' => 'short_description'],
        'blog_category' => ['tpl' => 'blog_post', 'name' => 'name', 'short' => 'description'],
        'blog_tag' => ['tpl' => 'blog_post', 'name' => 'name', 'short' => 'description'],
        'blog_topic' => ['tpl' => 'blog_post', 'name' => 'name', 'short' => 'description'],
    ];
    private const DESCRIPTION_LENGTH = 160;
    private const TITLE_MAX = 60;

    /** @var Config */
    private Config $config;
    /** @var MetaStore */
    private MetaStore $metaStore;
    /** @var TemplateRenderer */
    private TemplateRenderer $renderer;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var PriceCurrencyInterface */
    private PriceCurrencyInterface $priceCurrency;
    /** @var CategoryRepositoryInterface */
    private CategoryRepositoryInterface $categoryRepository;

    /**
     * @param Config $config
     * @param MetaStore $metaStore
     * @param TemplateRenderer $renderer
     * @param StoreManagerInterface $storeManager
     * @param ScopeConfigInterface $scopeConfig
     * @param PriceCurrencyInterface $priceCurrency
     * @param CategoryRepositoryInterface $categoryRepository
     */
    public function __construct(
        Config $config,
        MetaStore $metaStore,
        TemplateRenderer $renderer,
        StoreManagerInterface $storeManager,
        ScopeConfigInterface $scopeConfig,
        PriceCurrencyInterface $priceCurrency,
        CategoryRepositoryInterface $categoryRepository
    ) {
        $this->config = $config;
        $this->metaStore = $metaStore;
        $this->renderer = $renderer;
        $this->storeManager = $storeManager;
        $this->scopeConfig = $scopeConfig;
        $this->priceCurrency = $priceCurrency;
        $this->categoryRepository = $categoryRepository;
    }

    /**
     * Native meta title -> title template -> entity name; the settings suffix is added when missing (if on).
     *
     * @param Context $ctx
     * @return string
     */
    public function title(Context $ctx): string
    {
        $title = $this->native($ctx, 'meta_title');
        if ($title === '') {
            $title = $this->fromTemplate($ctx, 'title');
        }
        if ($title === '') {
            $title = $this->field($ctx, self::MAP[$ctx->type]['name'] ?? 'name');
        }
        $suffix = $this->config->suffix($ctx->storeId);
        if ($title !== '' && $suffix !== '' && $this->config->addSuffixWhenMissing($ctx->storeId) && !str_ends_with($title, $suffix)) {
            $withSuffix = $title . ' ' . $this->config->separator($ctx->storeId) . ' ' . $suffix;
            if (mb_strlen($withSuffix) <= self::TITLE_MAX) {
                $title = $withSuffix;
            }
        }
        return $title;
    }

    /**
     * Native meta description -> description template -> ''.
     *
     * @param Context $ctx
     * @return string
     */
    public function description(Context $ctx): string
    {
        $desc = $this->native($ctx, 'meta_description');
        return $desc !== '' ? $desc : $this->fromTemplate($ctx, 'description');
    }

    /**
     * Combined "INDEX,FOLLOW" style value. Index and follow resolve separately: SMC value (Blog: its own
     * meta_robots, the single source there) -> settings default for the type -> Magento default_robots.
     *
     * @param Context $ctx
     * @return string
     */
    public function robots(Context $ctx): string
    {
        $index = $follow = '';
        if (str_starts_with($ctx->type, 'blog_')) {
            [$index, $follow] = $this->splitRobots($this->native($ctx, 'meta_robots'));
        } else {
            $meta = $this->metaStore->get($ctx->type, $ctx->id, $ctx->storeId);
            $index = $meta['robots_index'];
            $follow = $meta['robots_follow'];
        }
        $rule = match ($ctx->type) {
            'product' => (string)$this->config->robotsRule('default_product_index', $ctx->storeId),
            'category' => (string)$this->config->robotsRule('default_category_index', $ctx->storeId),
            default => '',
        };
        [$ruleIndex, $ruleFollow] = $this->splitRobots($rule);
        $magento = $this->splitRobots((string)$this->scopeConfig->getValue(
            'design/search_engine_robots/default_robots',
            ScopeInterface::SCOPE_STORE,
            $ctx->storeId
        ));
        return ($index ?: $ruleIndex ?: $magento[0] ?: 'INDEX') . ',' . ($follow ?: $ruleFollow ?: $magento[1] ?: 'FOLLOW');
    }

    /**
     * Canonical override, or null (the caller keeps today's behaviour).
     *
     * @param Context $ctx
     * @return string|null
     */
    public function canonical(Context $ctx): ?string
    {
        $canonical = $this->metaStore->get($ctx->type, $ctx->id, $ctx->storeId)['canonical'];
        if ($canonical !== '' && $canonical[0] === '/') {
            $canonical = $this->storeManager->getStore($ctx->storeId)->getBaseUrl(UrlInterface::URL_TYPE_LINK) . ltrim($canonical, '/');
        }
        return $canonical !== '' ? $canonical : null;
    }

    /**
     * Open Graph values. SMC og_* -> the resolved title/description -> image: og_image, entity image, default OG image.
     *
     * @param Context $ctx
     * @return array{title:string,description:string,image:string}
     */
    public function og(Context $ctx): array
    {
        $meta = $this->metaStore->get($ctx->type, $ctx->id, $ctx->storeId);
        return [
            'title' => $meta['og_title'] !== '' ? $meta['og_title'] : $this->title($ctx),
            'description' => $meta['og_description'] !== '' ? $meta['og_description'] : $this->description($ctx),
            'image' => $this->imageUrl($ctx, $meta['og_image']),
        ];
    }

    /**
     * @param Context $ctx
     * @param string $ogImage
     * @return string absolute URL or ''
     */
    private function imageUrl(Context $ctx, string $ogImage): string
    {
        $path = $ogImage !== '' ? $this->config->mediaPath($ogImage) : null;
        if ($path === null) {
            $file = $this->field($ctx, 'image');
            if ($file !== '' && $file !== 'no_selection') {
                $path = match ($ctx->type) {
                    'product' => 'catalog/product/' . ltrim($file, '/'),
                    'category' => 'catalog/category/' . ltrim($file, '/'),
                    'blog_post' => str_starts_with(ltrim($file, '/'), 'smcstylus/blog/') ? ltrim($file, '/') : 'smcstylus/blog/post/' . ltrim($file, '/'),
                    default => ltrim($file, '/'),
                };
            }
        }
        $path ??= $this->config->defaultOgImage($ctx->storeId);
        if ($path === null) {
            return '';
        }
        return $this->storeManager->getStore($ctx->storeId)->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . $path;
    }

    /**
     * @param Context $ctx
     * @param string $field title|description
     * @return string
     */
    private function fromTemplate(Context $ctx, string $field): string
    {
        $tpl = $this->config->template(self::MAP[$ctx->type]['tpl'] ?? $ctx->type, $field, $ctx->storeId);
        return $tpl === '' ? '' : $this->renderer->render($tpl, $this->variables($ctx, $tpl));
    }

    /**
     * {brand}: the product's `manufacturer` attribute when it has one, else the organization name from settings.
     * {attribute:CODE}: option text of a select/multiselect attribute, the raw value otherwise (products only).
     * {category}: the product's first assigned category in the store view (no primary category in 1.0.0).
     *
     * @param Context $ctx
     * @param string $tpl the template: only the variables it uses are computed
     * @return array<string,string>
     */
    public function variables(Context $ctx, string $tpl): array
    {
        $map = self::MAP[$ctx->type] ?? self::MAP['product'];
        $store = $this->storeManager->getStore($ctx->storeId);
        $uses = static fn (string $token): bool => str_contains($tpl, '{' . $token . '}');
        $vars = [
            'name' => $this->field($ctx, $map['name']),
            'category' => '',
            'price' => '',
            'store' => (string)$store->getName(),
            'brand' => $uses('brand') ? $this->config->organization($ctx->storeId)['name'] : '',
            'short_description' => '',
            'sep' => $this->config->separator($ctx->storeId),
        ];
        if ($uses('short_description')) {
            $short = trim((string)preg_replace('/\s+/u', ' ', strip_tags($this->field($ctx, $map['short']))));
            $vars['short_description'] = mb_substr($short, 0, self::DESCRIPTION_LENGTH);
        }
        $entity = $ctx->entity;
        if ($ctx->type === 'product' && $entity !== null) {
            $vars['price'] = $uses('price') ? $this->price($entity, $store) : '';
            $vars['category'] = $uses('category') ? $this->firstCategory($entity, $ctx->storeId) : '';
            // Option texts and __()-based labels (Yes/No, source models) in the store view's language, also in the
            // admin preview: one locale switch for all of them (none when the request is on that locale already).
            $vars = !$uses('brand') && !str_contains($tpl, '{attribute:') ? $vars
                : OptionText::withStoreLocale($ctx->storeId, function () use ($vars, $uses, $entity, $tpl, $ctx): array {
                    if ($uses('brand')) {
                        $manufacturer = $this->attributeText($entity, 'manufacturer', $ctx->storeId);
                        $vars['brand'] = $manufacturer !== '' ? $manufacturer : $vars['brand'];
                    }
                    if (preg_match_all('/\{attribute:(\w+)\}/', $tpl, $found)) {
                        foreach (array_unique($found[1]) as $code) {
                            $vars['attribute:' . $code] = $this->attributeText($entity, $code, $ctx->storeId);
                        }
                    }
                    return $vars;
                });
        }
        return $vars;
    }

    /**
     * @param object $product
     * @param string $code
     * @param int $storeId store view of the option texts
     * @return string
     */
    private function attributeText(object $product, string $code, int $storeId): string
    {
        $attribute = $product->getResource()->getAttribute($code);
        if (!is_object($attribute)) {
            // The audit's stand-in entity answers true and holds the store's label itself.
            return $attribute ? trim((string)$product->getAttributeText($code)) : '';
        }
        if ($attribute->usesSource()) {
            // As the storefront shows it in that store view: option labels (multiselect joined with ", "), Yes/No.
            return $product instanceof DataObject ? trim(strip_tags(OptionText::text($attribute, $product, $storeId))) : '';
        }
        $v = $product->getData($code);
        $text = static fn ($x): string => is_scalar($x) || $x instanceof \Stringable ? trim((string)$x) : '';
        return is_array($v) ? implode(', ', array_filter(array_map($text, $v), 'strlen')) : $text($v);
    }

    /**
     * @param object $product
     * @param Store $store
     * @return string
     */
    private function price(object $product, Store $store): string
    {
        $final = (float)$product->getFinalPrice();
        return $final > 0
            ? strip_tags($this->priceCurrency->convertAndFormat($final, false, PriceCurrencyInterface::DEFAULT_PRECISION, $store))
            : '';
    }

    /**
     * @param object $product
     * @param int $storeId
     * @return string
     */
    private function firstCategory(object $product, int $storeId): string
    {
        $ids = $product->getCategoryIds();
        if (!$ids) {
            return '';
        }
        try {
            return (string)$this->categoryRepository->get((int)reset($ids), $storeId)->getName();
        } catch (NoSuchEntityException $e) {
            return '';
        }
    }

    /**
     * Meta keywords of the page (a CMS page's store view value over its own).
     *
     * @param Context $ctx
     * @return string
     */
    public function keywords(Context $ctx): string
    {
        return $this->native($ctx, 'meta_keywords');
    }

    /**
     * A native SEO value; Blog stores a plain string or a JSON map storeId => value (0 = default); a CMS page may have
     * a store view value in the SeoLite table.
     *
     * @param Context $ctx
     * @param string $field
     * @return string
     */
    private function native(Context $ctx, string $field): string
    {
        if ($ctx->type === 'cms_page' && $ctx->storeId > 0 && in_array($field, MetaStore::STORE_META, true)) {
            $own = trim($this->metaStore->get($ctx->type, $ctx->id, $ctx->storeId)[$field]);
            if ($own !== '') {
                return $own;
            }
        }
        $raw = $this->field($ctx, $field);
        if (str_starts_with($ctx->type, 'blog_') && $raw !== '' && $raw[0] === '{') {
            $map = json_decode($raw, true);
            if (is_array($map)) {
                $raw = (string)($map[$ctx->storeId] ?? $map[0] ?? '');
            }
        }
        return trim($raw);
    }

    /**
     * @param Context $ctx
     * @param string $field
     * @return string
     */
    private function field(Context $ctx, string $field): string
    {
        $v = $ctx->entity !== null && method_exists($ctx->entity, 'getData') ? $ctx->entity->getData($field) : null;
        return is_scalar($v) ? (string)$v : '';
    }

    /**
     * @param string $value "INDEX,FOLLOW" style, any case, any part may be missing
     * @return array{0:string,1:string} [index, follow], '' when absent
     */
    private function splitRobots(string $value): array
    {
        $index = $follow = '';
        foreach (explode(',', strtoupper($value)) as $part) {
            $part = trim($part);
            if (in_array($part, ['INDEX', 'NOINDEX'], true)) {
                $index = $part;
            } elseif (in_array($part, ['FOLLOW', 'NOFOLLOW'], true)) {
                $follow = $part;
            }
        }
        return [$index, $follow];
    }
}
