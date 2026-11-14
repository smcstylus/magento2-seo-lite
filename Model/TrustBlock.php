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

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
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
    public const ATTRIBUTE_VAR = '/\{attribute:([a-zA-Z][a-zA-Z0-9_]*)\}/';
    public const VARIABLES = ['free_over', 'currency', 'transit_min', 'transit_max', 'handling_min', 'handling_max', 'return_days', 'phone'];

    /** @var Config */
    private Config $config;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var MetadataPool */
    private MetadataPool $metadataPool;
    /** @var array<string,list<array{0:int,1:int}>> linkedSets() of this request, by "product id/store id" */
    private array $links = [];

    /**
     * @param Config $config
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resource
     * @param MetadataPool $metadataPool
     */
    public function __construct(
        Config $config,
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        ResourceConnection $resource,
        MetadataPool $metadataPool
    ) {
        $this->metadataPool = $metadataPool;
        $this->config = $config;
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->resource = $resource;
    }

    /**
     * The rows shown for $product: those whose conditions match and whose variables all have a value, filled in.
     * A row with a note gets a marker (*, **, ... in the order of the shown rows that have one). No rows when the
     * block or the module is off.
     *
     * @param Product $product
     * @param int $storeId
     * @return array{position:string,rows:list<array{icon:string,text:string,marker:string,note:string}>}
     */
    public function forProduct(Product $product, int $storeId): array
    {
        $cfg = $this->config->trustBlock($storeId);
        $out = ['position' => $cfg['position'], 'rows' => []];
        if (!$cfg['enabled']) {
            return $out;
        }
        $vars = $trail = null;
        $notes = 0;
        foreach ($cfg['rows'] as $row) {
            if (($row['attribute'] !== '' && !$this->attributeMatches($product, $row['attribute'], $row['attribute_value']))
                || ($row['categories'] !== [] && array_intersect($row['categories'], $trail ??= $this->categoryTrail($product, $storeId)) === [])
                || (($row['link_type'] !== '' || $row['link_set'] > 0) && !$this->hasLinked($product, $storeId, $row['link_type'], $row['link_set']))) {
                continue;
            }
            $vars ??= $this->variables($storeId);
            preg_match_all(self::ATTRIBUTE_VAR, $row['text'] . ' ' . $row['note'], $m);
            foreach ($m[1] as $code) {
                $vars['attribute:' . $code] ??= $this->attributeText($product, $code, $storeId);
            }
            $text = self::fill($row['text'], $vars);
            if ($text === null) {
                continue;
            }
            // A note whose variables have no value is left out; the row still shows.
            $note = $row['note'] === '' ? '' : (string)self::fill($row['note'], $vars);
            $out['rows'][] = ['icon' => $row['icon'], 'text' => $text, 'marker' => $note === '' ? '' : str_repeat('*', ++$notes), 'note' => $note];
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
        $out = preg_replace_callback('/\{(' . implode('|', self::VARIABLES) . '|attribute:[a-zA-Z][a-zA-Z0-9_]*)\}/', static function (array $m) use ($vars, &$missing): string {
            $v = $vars[$m[1]] ?? '';
            $missing = $missing || $v === '';
            return $v;
        }, $text);
        return $missing ? null : trim((string)$out);
    }

    /**
     * Without $want: the attribute has a value (not empty, not 0 / No). With "a,b": its raw value, one of its
     * multiselect values or one of its option labels equals a or b (case-insensitive). With "!a,b": none of them equals
     * a or b (an empty value passes). The whole text "a,b" counts as one more value both ways, so a label containing a
     * comma matches without escaping; "\," is a literal comma inside one value. An unknown attribute never matches.
     *
     * @param Product $product
     * @param string $code
     * @param string $want
     * @return bool
     */
    private function attributeMatches(Product $product, string $code, string $want): bool
    {
        $attribute = self::attribute($product, $code);
        if (!$attribute) {
            return false;
        }
        $code = (string)$attribute->getAttributeCode();
        $raw = $product->getData($code);
        $raw = is_array($raw) ? implode(',', array_filter($raw, 'is_scalar')) : (is_scalar($raw) ? trim((string)$raw) : '');
        $not = str_starts_with($want, '!');
        if (self::isEmpty($raw)) {
            return $not;
        }
        if ($want === '') {
            return true;
        }
        $values = $attribute->getFrontendInput() === 'multiselect' ? array_map('trim', explode(',', $raw)) : [$raw];
        if ($attribute->usesSource()) {
            $text = $product->getAttributeText($code);
            $values = array_merge($values, array_map('strval', is_array($text) ? $text : [$text]));
        }
        $wanted = array_map('mb_strtolower', self::wanted($not ? substr($want, 1) : $want));
        foreach ($values as $v) {
            if (in_array(mb_strtolower(trim($v)), $wanted, true)) {
                return !$not;
            }
        }
        return $not;
    }

    /**
     * The values of an "equals" list (without its "!"): split on commas, "\," kept as a literal comma, trimmed; then
     * the whole text, so a single label containing a comma still matches.
     *
     * @param string $list
     * @return list<string>
     */
    public static function wanted(string $list): array
    {
        $unescape = static fn (string $v): string => trim(str_replace('\\,', ',', $v));
        $wanted = array_map($unescape, preg_split('/(?<!\\\\),/', $list));
        $wanted[] = $unescape($list);
        return array_values(array_unique(array_filter($wanted, 'strlen')));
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
        $attribute = self::attribute($product, $code);
        $raw = $attribute ? $product->getData((string)$attribute->getAttributeCode()) : null;
        if (!$attribute || self::isEmpty(is_scalar($raw) ? trim((string)$raw) : (is_array($raw) && $raw !== [] ? 'x' : ''))) {
            return '';
        }
        $text = $attribute->usesSource() ? OptionText::text($attribute, $product, $storeId) : (is_scalar($raw) ? (string)$raw : '');
        // The template escapes once: entities of the stored text (&amp;, &nbsp;) become their characters first.
        $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return self::isEmpty($text) ? '' : $text;
    }

    /**
     * The attribute $code in lower case (the admin only creates lower-case codes; the lookup itself ignores case but
     * would keep the code as typed, which is not the product's data key). Unknown codes may come back as an empty
     * attribute object (no id): those count as missing.
     *
     * @param Product $product
     * @param string $code
     * @return \Magento\Eav\Model\Entity\Attribute\AbstractAttribute|null
     */
    private static function attribute(Product $product, string $code)
    {
        $attribute = $product->getResource()->getAttribute(strtolower($code));
        return $attribute && $attribute->getId() ? $attribute : null;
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
     * @param int $storeId
     * @param string $type key of TrustLinkType::IDS or ''
     * @param int $setId
     * @return bool
     */
    private function hasLinked(Product $product, int $storeId, string $type, int $setId): bool
    {
        $typeId = TrustLinkType::IDS[$type] ?? 0;
        foreach ($this->linkedSets($product, $storeId) as [$t, $set]) {
            if (($typeId === 0 || $t === $typeId) && ($setId === 0 || $set === $setId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Link types and attribute sets of the product's linked products that a visitor of $storeId can buy: enabled in
     * the store view (store value, else default), in the store's website and in stock. One query per product, store
     * view and request.
     *
     * @param Product $product
     * @param int $storeId
     * @return list<array{0:int,1:int}> [link_type_id, attribute_set_id]
     */
    private function linkedSets(Product $product, int $storeId): array
    {
        $key = $product->getId() . '/' . $storeId;
        if (!isset($this->links[$key])) {
            $db = $this->resource->getConnection();
            $t = fn (string $name): string => $this->resource->getTableName($name);
            // Links and EAV values use the row id on editions with content staging, the entity id otherwise.
            $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
            $status = (int)$product->getResource()->getAttribute('status')->getId();
            $websiteId = (int)$this->storeManager->getStore($storeId)->getWebsiteId();
            $select = $db->select()->distinct()
                ->from(['l' => $t('catalog_product_link')], ['link_type_id'])
                ->join(['e' => $t('catalog_product_entity')], 'e.entity_id = l.linked_product_id', ['attribute_set_id'])
                ->join(['w' => $t('catalog_product_website')], $db->quoteInto('w.product_id = e.entity_id AND w.website_id = ?', $websiteId), [])
                ->join(['ss' => $t('cataloginventory_stock_status')], $db->quoteInto('ss.product_id = e.entity_id AND ss.stock_status = 1 AND ss.website_id IN (0, ?)', $websiteId), [])
                ->joinLeft(['s0' => $t('catalog_product_entity_int')], $db->quoteInto("s0.$linkField = e.$linkField AND s0.store_id = 0 AND s0.attribute_id = ?", $status), [])
                ->joinLeft(['sv' => $t('catalog_product_entity_int')], $db->quoteInto("sv.$linkField = e.$linkField AND sv.attribute_id = $status AND sv.store_id = ?", $storeId), [])
                ->where('l.product_id = ?', (int)$product->getData($linkField))
                ->where('COALESCE(sv.value, s0.value) = 1');
            $this->links[$key] = array_map(static fn (array $r): array => [(int)$r['link_type_id'], (int)$r['attribute_set_id']], $db->fetchAll($select));
        }
        return $this->links[$key];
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
