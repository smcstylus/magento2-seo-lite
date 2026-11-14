<?php
/**
 * SMCstylus_SeoLite – Rows of the product page trust block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Catalog\OptionText;
use SMCstylus\SeoLite\Model\Config\Source\TrustLinkType;

/**
 * The variables come from the same settings and with the same rules as the Product and Organization schema
 * (Model\Schema\PolicyBuilder, OrganizationBuilder): shipping values only while the schema has shipping (Shipping
 * enabled, a country, a rate or a free-shipping threshold), the return days only while Returns is enabled and allows
 * returns, a missing day bound takes the other one. {attribute:CODE} is the product's value as the storefront shows it
 * in the store view (option labels via Main Core OptionText).
 */
class TrustBlock
{
    /** {attribute:CODE} in a row text. */
    public const ATTRIBUTE_VAR = '/\{attribute:([a-z][a-z0-9_]*)\}/';
    public const VARIABLES = ['free_over', 'currency', 'transit_min', 'transit_max', 'handling_min', 'handling_max', 'return_days', 'phone'];

    /** @var Config */
    private Config $config;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var array<int,list<array{0:int,1:int}>> linkedSets() of this request, by product id */
    private array $links = [];

    /**
     * @param Config $config
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resource
     */
    public function __construct(
        Config $config,
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        ResourceConnection $resource
    ) {
        $this->config = $config;
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->resource = $resource;
    }

    /**
     * The rows shown for $product: those whose conditions match and whose variables all have a value, filled in.
     * No rows when the block or the module is off.
     *
     * @param Product $product
     * @param int $storeId
     * @return array{position:string,rows:list<array{icon:string,text:string}>}
     */
    public function forProduct(Product $product, int $storeId): array
    {
        $cfg = $this->config->trustBlock($storeId);
        $out = ['position' => $cfg['position'], 'rows' => []];
        if (!$cfg['enabled']) {
            return $out;
        }
        $vars = $trail = null;
        foreach ($cfg['rows'] as $row) {
            if (($row['attribute'] !== '' && !$this->attributeMatches($product, $row['attribute'], $row['attribute_value']))
                || ($row['categories'] !== [] && array_intersect($row['categories'], $trail ??= $this->categoryTrail($product, $storeId)) === [])
                || (($row['link_type'] !== '' || $row['link_set'] > 0) && !$this->hasLinked($product, $row['link_type'], $row['link_set']))) {
                continue;
            }
            $vars ??= $this->variables($storeId);
            preg_match_all(self::ATTRIBUTE_VAR, $row['text'], $m);
            foreach ($m[1] as $code) {
                $vars['attribute:' . $code] ??= $this->attributeText($product, $code, $storeId);
            }
            $text = self::fill($row['text'], $vars);
            if ($text !== null) {
                $out['rows'][] = ['icon' => $row['icon'], 'text' => $text];
            }
        }
        return $out;
    }

    /**
     * Variable values of a store view ('' = no value).
     *
     * @param int $storeId
     * @return array<string,string>
     */
    public function variables(int $storeId): array
    {
        $s = $this->config->shipping($storeId);
        $r = $this->config->returns($storeId);
        // As PolicyBuilder: no shipping in the schema without a country, or without both a rate and a threshold.
        $ship = $s['enabled'] && $s['countries'] !== [] && ($s['rate'] !== null || $s['free_over'] !== null);
        $days = static fn (?int $a, ?int $b): string => $ship ? (string)($a ?? $b ?? '') : '';
        $si = fn (string $k): string => trim((string)$this->scopeConfig->getValue('general/store_information/' . $k, ScopeInterface::SCOPE_STORE, $storeId));
        return [
            'free_over' => $ship && $s['free_over'] !== null ? $this->number($s['free_over'], $storeId) : '',
            'currency' => (string)$this->storeManager->getStore($storeId)->getCurrentCurrencyCode(),
            'transit_min' => $days($s['transit_min'], $s['transit_max']),
            'transit_max' => $days($s['transit_max'], $s['transit_min']),
            'handling_min' => $days($s['handling_min'], $s['handling_max']),
            'handling_max' => $days($s['handling_max'], $s['handling_min']),
            'return_days' => $r['enabled'] && $r['countries'] !== [] && (int)$r['days'] > 0 ? (string)$r['days'] : '',
            'phone' => $this->config->organization($storeId)['phone'] ?: $si('phone'),
        ];
    }

    /**
     * $text with its variables replaced; null when one of them has no value. {attribute:CODE} reads
     * $vars['attribute:CODE'] (missing = no value). Unknown {words} stay as written.
     *
     * @param string $text
     * @param array<string,string> $vars
     * @return string|null
     */
    public static function fill(string $text, array $vars): ?string
    {
        $missing = false;
        $out = preg_replace_callback('/\{(' . implode('|', self::VARIABLES) . '|attribute:[a-z][a-z0-9_]*)\}/', static function (array $m) use ($vars, &$missing): string {
            $v = $vars[$m[1]] ?? '';
            $missing = $missing || $v === '';
            return $v;
        }, $text);
        return $missing ? null : trim((string)$out);
    }

    /**
     * Without $want: the attribute has a value (not empty, not 0 / No). With $want: its raw value, one of its
     * multiselect values or its option label equals $want (case-insensitive). An unknown attribute never matches.
     *
     * @param Product $product
     * @param string $code
     * @param string $want
     * @return bool
     */
    private function attributeMatches(Product $product, string $code, string $want): bool
    {
        $attribute = $product->getResource()->getAttribute($code);
        if (!$attribute) {
            return false;
        }
        $raw = $product->getData($code);
        $raw = is_array($raw) ? implode(',', array_filter($raw, 'is_scalar')) : (is_scalar($raw) ? trim((string)$raw) : '');
        if (self::isEmpty($raw)) {
            return false;
        }
        if ($want === '') {
            return true;
        }
        $values = $attribute->getFrontendInput() === 'multiselect' ? array_map('trim', explode(',', $raw)) : [$raw];
        if ($attribute->usesSource()) {
            $text = $product->getAttributeText($code);
            $values = array_merge($values, array_map('strval', is_array($text) ? $text : [$text]));
        }
        $want = mb_strtolower($want);
        foreach ($values as $v) {
            if (mb_strtolower(trim($v)) === $want) {
                return true;
            }
        }
        return false;
    }

    /**
     * The product's value of $code as the storefront shows it in $storeId ('' = none; 0 and 0.000000 count as none).
     *
     * @param Product $product
     * @param string $code
     * @param int $storeId
     * @return string
     */
    private function attributeText(Product $product, string $code, int $storeId): string
    {
        $attribute = $product->getResource()->getAttribute($code);
        $raw = $product->getData($code);
        if (!$attribute || self::isEmpty(is_scalar($raw) ? trim((string)$raw) : (is_array($raw) && $raw !== [] ? 'x' : ''))) {
            return '';
        }
        $text = $attribute->usesSource() ? OptionText::text($attribute, $product, $storeId) : (is_scalar($raw) ? (string)$raw : '');
        $text = trim(strip_tags($text));
        return self::isEmpty($text) ? '' : $text;
    }

    /**
     * @param string $v
     * @return bool true for '', 0, 0.000000
     */
    private static function isEmpty(string $v): bool
    {
        return $v === '' || (is_numeric($v) && (float)$v == 0.0);
    }

    /**
     * Whether the product has a linked product of $type (any type when '') from attribute set $setId (any when 0).
     *
     * @param Product $product
     * @param string $type key of TrustLinkType::IDS or ''
     * @param int $setId
     * @return bool
     */
    private function hasLinked(Product $product, string $type, int $setId): bool
    {
        $typeId = TrustLinkType::IDS[$type] ?? 0;
        foreach ($this->linkedSets((int)$product->getId()) as [$t, $set]) {
            if (($typeId === 0 || $t === $typeId) && ($setId === 0 || $set === $setId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Link types and attribute sets of the product's linked products, one query per product and request.
     * ponytail: the linked product's status is not checked (a disabled linked product still counts); join the status
     * attribute if that matters.
     *
     * @param int $productId
     * @return list<array{0:int,1:int}> [link_type_id, attribute_set_id]
     */
    private function linkedSets(int $productId): array
    {
        if (!isset($this->links[$productId])) {
            $db = $this->resource->getConnection();
            $rows = $db->fetchAll($db->select()->distinct()
                ->from(['l' => $this->resource->getTableName('catalog_product_link')], ['link_type_id'])
                ->join(['e' => $this->resource->getTableName('catalog_product_entity')], 'e.entity_id = l.linked_product_id', ['attribute_set_id'])
                ->where('l.product_id = ?', $productId));
            $this->links[$productId] = array_map(static fn (array $r): array => [(int)$r['link_type_id'], (int)$r['attribute_set_id']], $rows);
        }
        return $this->links[$productId];
    }

    /**
     * IDs of the product's active categories (in the store view) and of all their parents.
     *
     * @param Product $product
     * @param int $storeId
     * @return list<int>
     */
    private function categoryTrail(Product $product, int $storeId): array
    {
        $ids = [];
        $categories = $product->getCategoryCollection()->setStoreId($storeId)->addAttributeToFilter('is_active', 1);
        foreach ($categories->getColumnValues('path') as $path) {
            foreach (explode('/', (string)$path) as $id) {
                $ids[(int)$id] = (int)$id;
            }
        }
        return array_values($ids);
    }

    /**
     * An amount as the store view's locale writes it, without useless decimals.
     *
     * @param float $value
     * @param int $storeId
     * @return string
     */
    private function number(float $value, int $storeId): string
    {
        $locale = (string)$this->scopeConfig->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $storeId) ?: 'en_US';
        $f = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
        $f->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);
        return (string)$f->format($value);
    }
}
