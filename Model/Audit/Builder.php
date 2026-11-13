<?php
/**
 * SMCstylus_SeoLite – audit index builder.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Audit;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\FlagManager;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\Hreflang;
use SMCstylus\SeoLite\Model\Resolver;
use SMCstylus\SeoLite\Model\Resolver\Context;

/**
 * Full rebuild of smcstylus_seolite_audit. Per active store view and entity (enabled+visible products, active
 * categories and CMS pages, enabled Blog posts) it asks the Resolver for the title, description and robots the
 * storefront shows, then flags the problems. Products and categories are read with a handful of SQL queries per store
 * view (no models loaded).
 *
 * Definitions:
 *  - missing_title / missing_description: the NATIVE field (meta_title / meta_description; CMS and Blog their own
 *    columns) is empty for the store view, whatever the fallback templates would show;
 *  - title_too_long > 60, description_too_long > 160 characters of the resolved (effective) value;
 *  - duplicate_*: the same resolved value (trimmed, case-insensitive) on another entity of the same type in the same
 *    store view;
 *  - {category} (first assigned category of the store) and {brand} (manufacturer label) are resolved by SQL; {price}
 *    is not. When a template that supplies the value still holds {price}, that row is "approx": no length/duplicate
 *    check for that field and the grid shows an approx. marker;
 *  - noindex: the resolved robots start with NOINDEX;
 *  - missing_translation: the website has another active store view where the entity has no hreflang alternate (same
 *    rule as Hreflang::forEntity: product/category visible with an own URL rewrite there, CMS by manual group or same
 *    identifier, Blog by manual group). Skipped while hreflang is switched off for the store view;
 *  - content_too_short (products, categories; settings group audit): description words (Unicode letters/digits, after
 *    removing style/script blocks, tags and entities) below the minimum, 0 = only an empty text; products can also
 *    set a minimum for the short description;
 *  - short_description_too_short (products, own minimum, 0 = off): short description words below the minimum, its own
 *    word count in short_words;
 *  - duplicate_content: the same normalised description on another product/category of the store view, compared only
 *    for texts with at least the minimum number of words (categories: the larger of the category and product minimums,
 *    so short standard sentences stay out);
 *  - image_no_label (off by default): enabled gallery images with no label in the store view (store, else default).
 *    Not the same as no alt: the storefront falls back to the product name.
 * PROBLEMS lists the codes of the base checks; the three content codes are listed when their switch is on
 * (Config::auditCodes).
 */
class Builder
{
    public const TITLE_MAX = 60;
    /** Opening or closing block-level tag (and br/hr): a word boundary in the visible text. */
    private const BLOCK_TAG = '~<(?=/?(?:p|div|br|hr|li|ul|ol|dl|dt|dd|h[1-6]|table|thead|tbody|tfoot|tr|td|th|caption|'
        . 'section|article|aside|header|footer|nav|main|figure|figcaption|blockquote|pre|address|details|summary|form|'
        . 'fieldset|legend|option)\b)~i';
    public const DESCRIPTION_MAX = 160;
    public const PROBLEMS = [
        'missing_title', 'missing_description', 'title_too_long', 'description_too_long',
        'duplicate_title', 'duplicate_description', 'noindex', 'missing_translation',
    ];
    public const FLAG = 'smc_seolite_audit_last';
    public const TYPES = ['product', 'category', 'cms_page', 'blog_post'];
    public const LOCK = 'smc_seolite_audit';
    private const CHUNK = 500;


    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var Config */
    private Config $config;
    /** @var Resolver */
    private Resolver $resolver;
    /** @var Hreflang */
    private Hreflang $hreflang;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var FlagManager */
    private FlagManager $flags;
    /** @var LockManagerInterface */
    private LockManagerInterface $locks;
    /** @var array<string,array{0:int,1:string}> */
    private array $attrCache = [];

    /**
     * @param ResourceConnection $resource
     * @param StoreManagerInterface $storeManager
     * @param Config $config
     * @param Resolver $resolver
     * @param Hreflang $hreflang
     * @param ModuleManager $modules
     * @param FlagManager $flags
     * @param LockManagerInterface $locks
     */
    public function __construct(
        ResourceConnection $resource,
        StoreManagerInterface $storeManager,
        Config $config,
        Resolver $resolver,
        Hreflang $hreflang,
        ModuleManager $modules,
        FlagManager $flags,
        LockManagerInterface $locks
    ) {
        $this->resource = $resource;
        $this->storeManager = $storeManager;
        $this->config = $config;
        $this->resolver = $resolver;
        $this->hreflang = $hreflang;
        $this->modules = $modules;
        $this->flags = $flags;
        $this->locks = $locks;
    }

    /**
     * Replaces the whole table in one transaction. Skipped (['running' => true]) while another rebuild holds the lock.
     *
     * @return array{rows?:int,seconds?:float,running?:bool}
     */
    public function rebuild(): array
    {
        if (!$this->locks->lock(self::LOCK, 0)) {
            return ['running' => true];
        }
        try {
            return $this->doRebuild();
        } finally {
            $this->locks->unlock(self::LOCK);
        }
    }

    /**
     * @return array{rows:int,seconds:float}
     */
    private function doRebuild(): array
    {
        $start = microtime(true);
        $rows = $this->collect();
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_seolite_audit');
        $db->beginTransaction();
        try {
            $db->delete($table);
            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                $db->insertMultiple($table, $chunk);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        $result = ['rows' => count($rows), 'seconds' => round(microtime(true) - $start, 2)];
        $this->flags->saveFlag(self::FLAG, $result + ['at' => gmdate('Y-m-d H:i:s')]);
        return $result;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function collect(): array
    {
        $stores = [];
        $byWebsite = [];
        foreach ($this->storeManager->getStores() as $store) {
            if ($store->getIsActive()) {
                $stores[(int)$store->getId()] = $store;
                $byWebsite[(int)$store->getWebsiteId()][(int)$store->getId()] = (string)$store->getCode();
            }
        }
        $metaRobots = $this->metaRobotsIds();
        $rewrites = $this->rewriteKeys();
        $blog = $this->modules->isEnabled('SMCstylus_Blog')
            && $this->resource->getConnection()->isTableExists($this->resource->getTableName('smcstylus_blog_post'));
        $builtAt = date('Y-m-d H:i:s');
        $gsc = $this->searchConsole();
        $out = [];
        $visible = ['product' => [], 'category' => []];
        // Product/category visibility of every store view first: missing_translation looks at the other views.
        foreach ($stores as $sid => $store) {
            $root = (int)$store->getGroup()->getRootCategoryId();
            $visible['product'][$sid] = $this->products($sid, (int)$store->getWebsiteId(), $root);
            $visible['category'][$sid] = $this->categories($sid, $root);
        }
        foreach ($stores as $sid => $store) {
            $wid = (int)$store->getWebsiteId();
            $others = array_diff_key($byWebsite[$wid], [$sid => true]);
            $types = [
                'product' => $visible['product'][$sid],
                'category' => $visible['category'][$sid],
                'cms_page' => $this->cmsPages($sid),
            ];
            if ($blog) {
                $types['blog_post'] = $this->blogPosts($sid);
            }
            foreach ($types as $type => $entities) {
                array_push($out, ...$this->evaluate(
                    $type,
                    $sid,
                    $entities,
                    $metaRobots[$type] ?? [],
                    $others,
                    function (int $id) use ($type, $sid, $others, $visible, $rewrites): array {
                        return $this->missingIn($type, $id, $sid, $others, $visible, $rewrites);
                    },
                    $builtAt,
                    $gsc[$type][$sid] ?? []
                ));
            }
        }
        return $out;
    }

    /**
     * Search Console page totals per entity (several URLs of one entity: clicks summed, position weighted by
     * impressions). Only store views with Search Console on.
     *
     * @return array<string,array<int,array<int,array{0:int,1:float}>>> type => store => entity id => [clicks, position]
     */
    private function searchConsole(): array
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_seolite_gsc');
        if (!$db->isTableExists($table)) {
            return [];
        }
        $select = $db->select()->from($table, [
            'entity_type', 'store_id', 'entity_id',
            'clicks' => new Expression('SUM(clicks)'),
            'position' => new Expression('IF(SUM(impressions) > 0, SUM(position * impressions) / SUM(impressions), AVG(position))'),
        ])->where('query = ?', '')->where('entity_id > 0')->group(['entity_type', 'store_id', 'entity_id']);
        $out = [];
        foreach ($db->fetchAll($select) as $r) {
            if (!$this->config->searchConsoleOn((int)$r['store_id'])) {
                continue;
            }
            $out[$r['entity_type']][(int)$r['store_id']][(int)$r['entity_id']] = [(int)$r['clicks'], round((float)$r['position'], 2)];
        }
        return $out;
    }

    /**
     * @param string $type
     * @param int $sid
     * @param array<int,array<string,string>> $entities id => native fields
     * @param array<int,bool> $metaRobots ids with an own SMC robots value
     * @param array<int,string> $others other active store views of the website (id => code)
     * @param callable $missing fn(int $id): string[] store view codes without an alternate
     * @param string $builtAt
     * @param array<int,array{0:int,1:float}> $gsc entity id => Search Console clicks, position
     * @return array<int,array<string,mixed>>
     */
    private function evaluate(string $type, int $sid, array $entities, array $metaRobots, array $others, callable $missing, string $builtAt, array $gsc = []): array
    {
        $rows = [];
        $titleCount = $descCount = $contentCount = [];
        $isEav = $type === 'product' || $type === 'category';
        $minWords = $type === 'product' ? $this->config->audit('min_words_product', $sid) : $this->config->audit('min_words_category', $sid);
        $checkContent = $type === 'product' ? (bool)$this->config->audit('content_check', $sid) : $type === 'category' && $this->config->audit('category_check', $sid);
        $checkDup = $isEav && $this->config->audit('duplicate_content', $sid);
        $minShort = $type === 'product' && $checkContent ? $this->config->audit('min_words_short', $sid) : 0;
        $minDup = $type === 'category' ? max($minWords, $this->config->audit('min_words_product', $sid)) : $minWords;
        $checkImages = $type === 'product' && $this->config->audit('image_label_check', $sid);
        $defaultRobots = strtoupper($this->resolver->robots(new Context($type, 0, $sid, new Row())));
        $checkLang = $others && $this->config->hreflangEnabled($sid);
        foreach ($entities as $id => $data) {
            $row = new Row($data);
            $ctx = new Context($type, $id, $sid, $row);
            $title = trim($this->resolver->title($ctx));
            $desc = trim($this->resolver->description($ctx));
            $nativeTitle = $this->native($type, (string)($data['meta_title'] ?? ''), $sid);
            $nativeDesc = $this->native($type, (string)($data['meta_description'] ?? ''), $sid);
            // A {price} template cannot be measured: skip length and duplicate checks for that field.
            $approxT = $type === 'product' && $nativeTitle === '' && str_contains($this->config->template('product', 'title', $sid), '{price}');
            $approxD = $type === 'product' && $nativeDesc === '' && str_contains($this->config->template('product', 'description', $sid), '{price}');
            $robots = $type === 'blog_post' || isset($metaRobots[$id]) ? $this->resolver->robots($ctx) : $defaultRobots;
            $problems = [];
            $titleLen = mb_strlen($title);
            $descLen = mb_strlen($desc);
            if ($nativeTitle === '') {
                $problems[] = 'missing_title';
            }
            if (!$approxT && $titleLen > self::TITLE_MAX) {
                $problems[] = 'title_too_long';
            }
            if ($nativeDesc === '') {
                $problems[] = 'missing_description';
            }
            if (!$approxD && $descLen > self::DESCRIPTION_MAX) {
                $problems[] = 'description_too_long';
            }
            if (str_starts_with(strtoupper($robots), 'NOINDEX')) {
                $problems[] = 'noindex';
            }
            $missingIn = $checkLang ? $missing($id) : [];
            if ($missingIn) {
                $problems[] = 'missing_translation';
            }
            $key = $approxT ? '' : mb_strtolower($title);
            if ($key !== '') {
                $titleCount[$key] = ($titleCount[$key] ?? 0) + 1;
            }
            $dkey = $approxD ? '' : mb_strtolower($desc);
            if ($dkey !== '') {
                $descCount[$dkey] = ($descCount[$dkey] ?? 0) + 1;
            }
            $words = $shortWords = 0;
            $ckey = '';
            if ($isEav && ($checkContent || $checkDup)) {
                $text = $this->plainText((string)($data['content'] ?? ''));
                $words = $this->countWords($text);
                if ($checkContent && ($minWords > 0 ? $words < $minWords : $words === 0)) {
                    $problems[] = 'content_too_short';
                }
                if ($minShort > 0) {
                    $shortWords = $this->countWords($this->plainText((string)($data['short_description'] ?? '')));
                    if ($shortWords < $minShort) {
                        $problems[] = 'short_description_too_short';
                    }
                }
                if ($checkDup && $words > 0 && $words >= $minDup) {
                    $ckey = md5(mb_strtolower($text));
                    $contentCount[$ckey] = ($contentCount[$ckey] ?? 0) + 1;
                }
            }
            $imgTotal = $checkImages ? (int)($data['images_total'] ?? 0) : 0;
            $imgUnl = $checkImages ? (int)($data['images_unlabeled'] ?? 0) : 0;
            if ($imgUnl > 0) {
                $problems[] = 'image_no_label';
            }
            $rows[$id] = [
                'entity_type' => $type, 'entity_id' => $id, 'store_id' => $sid,
                'name' => mb_substr((string)($data['name'] ?? $data['title'] ?? ''), 0, 255),
                'title' => mb_substr($title, 0, 512), 'description' => mb_substr($desc, 0, 1024),
                'title_len' => min($titleLen, 65535), 'desc_len' => min($descLen, 65535),
                'problems' => $problems, 'dup_title' => 0, 'dup_desc' => 0, 'approx' => (int)($approxT || $approxD),
                'missing_in' => $missingIn ? implode(',', $missingIn) : null, 'built_at' => $builtAt,
                'content_words' => min($words, 65535), 'short_words' => min($shortWords, 65535), 'dup_content' => 0,
                'images_total' => min($imgTotal, 65535), 'images_unlabeled' => min($imgUnl, 65535),
                'clicks' => isset($gsc[$id]) ? $gsc[$id][0] : null, 'position' => isset($gsc[$id]) ? $gsc[$id][1] : null,
                '_key' => $key, '_dkey' => $dkey, '_ckey' => $ckey,
            ];
        }
        $out = [];
        foreach ($rows as $row) {
            $row['dup_title'] = $row['_key'] !== '' && ($titleCount[$row['_key']] ?? 0) > 1 ? $titleCount[$row['_key']] : 0;
            $row['dup_desc'] = $row['_dkey'] !== '' && ($descCount[$row['_dkey']] ?? 0) > 1 ? $descCount[$row['_dkey']] : 0;
            if ($row['dup_title']) {
                $row['problems'][] = 'duplicate_title';
            }
            if ($row['dup_desc']) {
                $row['problems'][] = 'duplicate_description';
            }
            $row['dup_content'] = $row['_ckey'] !== '' && ($contentCount[$row['_ckey']] ?? 0) > 1 ? $contentCount[$row['_ckey']] : 0;
            if ($row['dup_content']) {
                $row['problems'][] = 'duplicate_content';
            }
            unset($row['_key'], $row['_dkey'], $row['_ckey']);
            if ($row['problems']) {
                $row['problems'] = implode(',', $row['problems']);
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * Visible text of an HTML field: no style/script blocks, no tags, entities decoded, whitespace collapsed. Only
     * block-level tags and <br> separate words; inline tags inside a word (Wo<b>rd</b>) keep it whole.
     *
     * @param string $html
     * @return string
     */
    private function plainText(string $html): string
    {
        $text = preg_replace('~<(style|script)\b[^>]*>.*?</\1\s*>~is', ' ', $html) ?? $html;
        $text = preg_replace(self::BLOCK_TAG, ' <', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * @param string $text
     * @return int words (runs of Unicode letters and digits)
     */
    private function countWords(string $text): int
    {
        return (int)preg_match_all('/[\p{L}\p{N}]+/u', $text);
    }

    /**
     * The native value for the store view; Blog keeps a plain string or a JSON map store id => value (0 = default).
     *
     * @param string $type
     * @param string $raw
     * @param int $sid
     * @return string
     */
    private function native(string $type, string $raw, int $sid): string
    {
        if ($type === 'blog_post' && $raw !== '' && $raw[0] === '{') {
            $map = json_decode($raw, true);
            $raw = is_array($map) ? (string)($map[$sid] ?? $map[0] ?? '') : $raw;
        }
        return trim($raw);
    }

    /**
     * @param string $type
     * @param int $id
     * @param int $sid
     * @param array<int,string> $others
     * @param array $visible
     * @param array<string,bool> $rewrites
     * @return string[] codes of the other store views without an alternate
     */
    private function missingIn(string $type, int $id, int $sid, array $others, array $visible, array $rewrites): array
    {
        $missing = [];
        if ($type === 'product' || $type === 'category') {
            foreach ($others as $other => $code) {
                if (!isset($visible[$type][$other][$id], $rewrites[$type . '|' . $id . '|' . $other])) {
                    $missing[] = $code;
                }
            }
            return $missing;
        }
        $have = $this->hreflang->forEntity($type, $id, $sid);
        foreach ($others as $other => $code) {
            if (!isset($have[$other])) {
                $missing[] = $code;
            }
        }
        return $missing;
    }

    /**
     * Enabled and visible products of the store view's website: id => native fields.
     *
     * @param int $sid
     * @param int $websiteId
     * @param int $rootId
     * @return array<int,array<string,string>>
     */
    private function products(int $sid, int $websiteId, int $rootId): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()->from(['e' => $this->resource->getTableName('catalog_product_entity')], ['id' => 'entity_id'])
            ->join(['w' => $this->resource->getTableName('catalog_product_website')], 'w.product_id = e.entity_id AND w.website_id = ' . $websiteId, []);
        $status = $this->eav($select, 'catalog_product', 'status', $sid);
        $visibility = $this->eav($select, 'catalog_product', 'visibility', $sid);
        $select->where($status . ' = 1')->where($visibility . ' IN (2, 3, 4)');
        $columns = ['name' => 'name', 'meta_title' => 'meta_title', 'meta_description' => 'meta_description'];
        if ($this->config->audit('content_check', $sid) || $this->config->audit('duplicate_content', $sid)) {
            $columns['content'] = 'description';
        }
        $rows = $this->fetch($select, 'catalog_product', $sid, $columns, 'short_description', $this->config->audit('content_check', $sid) && $this->config->audit('min_words_short', $sid) > 0);
        if ($this->config->audit('image_label_check', $sid)) {
            $images = $this->imageLabels($sid);
            foreach ($rows as $id => &$row) {
                [$row['images_total'], $row['images_unlabeled']] = $images[$id] ?? [0, 0];
            }
            unset($row);
        }
        if ($this->templatesHave('{category}', $sid)) {
            $first = $db->fetchPairs(
                $db->select()->from(['cp' => $this->resource->getTableName('catalog_category_product')], ['product_id', new Expression('MIN(cp.category_id)')])
                    ->join(['c' => $this->resource->getTableName('catalog_category_entity')], 'c.entity_id = cp.category_id', [])
                    ->where('c.level >= 2')->where('c.path LIKE ?', '1/' . $rootId . '/%')->group('cp.product_id')
            );
            foreach ($rows as $id => &$row) {
                $row['category_ids'] = isset($first[$id]) ? [(int)$first[$id]] : [];
            }
            unset($row);
        }
        if ($this->templatesHave('{brand}', $sid)) {
            foreach ($this->brands($sid) as $id => $label) {
                if (isset($rows[$id])) {
                    $rows[$id]['manufacturer_label'] = $label;
                }
            }
        }
        return $rows;
    }

    /**
     * Enabled gallery images per product for the store view: id => [total, without a label]. The label is the store
     * view one, else the default one; an image disabled in the store view does not count.
     *
     * @param int $sid
     * @return array<int,array{0:int,1:int}>
     */
    private function imageLabels(int $sid): array
    {
        $db = $this->resource->getConnection();
        $select = $db->select()
            ->from(['l' => $this->resource->getTableName('catalog_product_entity_media_gallery_value_to_entity')], ['entity_id'])
            ->join(['g' => $this->resource->getTableName('catalog_product_entity_media_gallery')], "g.value_id = l.value_id AND g.media_type = 'image' AND g.disabled = 0", [])
            ->joinLeft(['d' => $this->resource->getTableName('catalog_product_entity_media_gallery_value')], 'd.value_id = l.value_id AND d.entity_id = l.entity_id AND d.store_id = 0', [])
            ->joinLeft(['s' => $this->resource->getTableName('catalog_product_entity_media_gallery_value')], 's.value_id = l.value_id AND s.entity_id = l.entity_id AND s.store_id = ' . $sid, [])
            ->where('COALESCE(s.disabled, d.disabled, 0) = 0')
            ->columns([
                'total' => new Expression('COUNT(*)'),
                'unlabeled' => new Expression("COALESCE(SUM(COALESCE(NULLIF(s.label, ''), NULLIF(d.label, ''), '') = ''), 0)"),
            ])
            ->group('l.entity_id');
        $out = [];
        foreach ($db->fetchAll($select) as $r) {
            $out[(int)$r['entity_id']] = [(int)$r['total'], (int)$r['unlabeled']];
        }
        return $out;
    }

    /**
     * Manufacturer option label per product for the store view (store value over default).
     *
     * @param int $sid
     * @return array<int,string>
     */
    private function brands(int $sid): array
    {
        $db = $this->resource->getConnection();
        try {
            [$attrId, $table] = $this->attribute('catalog_product', 'manufacturer');
        } catch (\RuntimeException $e) {
            return [];
        }
        $rows = $db->fetchAll(
            $db->select()->from(['v' => $table], ['entity_id', 'store_id'])
                ->join(['o' => $this->resource->getTableName('eav_attribute_option_value')], 'o.option_id = v.value AND o.store_id = 0', ['label' => 'value'])
                ->joinLeft(['os' => $this->resource->getTableName('eav_attribute_option_value')], 'os.option_id = v.value AND os.store_id = ' . $sid, ['store_label' => 'value'])
                ->where('v.attribute_id = ?', $attrId)->where('v.store_id IN (?)', [0, $sid])->order('v.store_id ASC')
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['entity_id']] = (string)($r['store_label'] ?? '') !== '' ? (string)$r['store_label'] : (string)$r['label'];
        }
        return $out;
    }

    /**
     * @param string $token
     * @param int $sid
     * @return bool whether a product template contains the token
     */
    private function templatesHave(string $token, int $sid): bool
    {
        return str_contains($this->config->template('product', 'title', $sid), $token)
            || str_contains($this->config->template('product', 'description', $sid), $token);
    }

    /**
     * Active categories under the store group's root category.
     *
     * @param int $sid
     * @param int $rootId
     * @return array<int,array<string,string>>
     */
    private function categories(int $sid, int $rootId): array
    {
        $select = $this->resource->getConnection()->select()
            ->from(['e' => $this->resource->getTableName('catalog_category_entity')], ['id' => 'entity_id'])
            ->where('e.level >= 2')->where('e.path LIKE ?', '1/' . $rootId . '/%');
        $select->where($this->eav($select, 'catalog_category', 'is_active', $sid) . ' = 1');
        $columns = ['name' => 'name', 'meta_title' => 'meta_title', 'meta_description' => 'meta_description'];
        if ($this->config->audit('category_check', $sid) || $this->config->audit('duplicate_content', $sid)) {
            $columns['content'] = 'description';
        }
        return $this->fetch($select, 'catalog_category', $sid, $columns, 'description');
    }

    /**
     * @param int $sid
     * @return array<int,array<string,string>>
     */
    private function cmsPages(int $sid): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll(
            $db->select()->from(['p' => $this->resource->getTableName('cms_page')], ['id' => 'page_id', 'title', 'meta_title', 'meta_description'])
                ->join(['s' => $this->resource->getTableName('cms_page_store')], 's.page_id = p.page_id', [])
                ->where('p.is_active = 1')->where('s.store_id IN (?)', [0, $sid])->group('p.page_id')
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['id']] = ['title' => (string)$r['title'], 'meta_title' => (string)$r['meta_title'], 'meta_description' => (string)$r['meta_description']];
        }
        return $out;
    }

    /**
     * @param int $sid
     * @return array<int,array<string,string>>
     */
    private function blogPosts(int $sid): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll(
            $db->select()->from($this->resource->getTableName('smcstylus_blog_post'), ['post_id', 'name', 'short_description', 'meta_title', 'meta_description', 'meta_robots'])
                ->where('enabled = 1')->where('trashed_at IS NULL')
                ->where('FIND_IN_SET(0, store_ids) OR FIND_IN_SET(?, store_ids)', $sid)
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['post_id']] = [
                'name' => (string)$r['name'], 'short_description' => (string)$r['short_description'],
                'meta_title' => (string)$r['meta_title'], 'meta_description' => (string)$r['meta_description'],
                'meta_robots' => (string)$r['meta_robots'],
            ];
        }
        return $out;
    }

    /**
     * Runs the select with the native SEO columns of an EAV entity joined for the store view.
     *
     * @param Select $select
     * @param string $entityType
     * @param int $sid
     * @param array<string,string> $columns result key => attribute code
     * @param string $short attribute loaded as short_description only when a template uses it (or $forceShort)
     * @param bool $forceShort
     * @return array<int,array<string,string>>
     */
    private function fetch(Select $select, string $entityType, int $sid, array $columns, string $short, bool $forceShort = false): array
    {
        $joined = [];
        if ($forceShort || $this->usesShort($sid)) {
            $columns['short_description'] = $short;
        }
        foreach ($columns as $key => $code) {
            // The category short description and the content are the same attribute: join it once.
            $joined[$code] ??= $this->eav($select, $entityType, $code, $sid);
            $select->columns([$key => new Expression($joined[$code])]);
        }
        $out = [];
        foreach ($this->resource->getConnection()->fetchAll($select) as $r) {
            $id = (int)array_shift($r);
            $out[$id] = array_map('strval', $r);
        }
        return $out;
    }

    /**
     * @param int $sid
     * @return bool
     */
    private function usesShort(int $sid): bool
    {
        foreach (['product', 'category'] as $type) {
            foreach (['title', 'description'] as $field) {
                if (str_contains($this->config->template($type, $field, $sid), '{short_description}')) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Joins the attribute's default and store view values and returns the expression that picks the store view one.
     *
     * @param Select $select
     * @param string $entityType catalog_product|catalog_category
     * @param string $code
     * @param int $sid
     * @return string
     */
    private function eav(Select $select, string $entityType, string $code, int $sid): string
    {
        [$attrId, $table] = $this->attribute($entityType, $code);
        $d = 'd_' . $code;
        $s = 's_' . $code;
        $select->joinLeft([$d => $table], "$d.entity_id = e.entity_id AND $d.attribute_id = $attrId AND $d.store_id = 0", [])
            ->joinLeft([$s => $table], "$s.entity_id = e.entity_id AND $s.attribute_id = $attrId AND $s.store_id = " . $sid, []);
        return "COALESCE($s.value, $d.value)";
    }

    /**
     * @param string $entityType
     * @param string $code
     * @return array{0:int,1:string} attribute id, value table
     */
    private function attribute(string $entityType, string $code): array
    {
        $key = $entityType . '.' . $code;
        if (!isset($this->attrCache[$key])) {
            $db = $this->resource->getConnection();
            $row = $db->fetchRow(
                $db->select()->from(['a' => $this->resource->getTableName('eav_attribute')], ['attribute_id', 'backend_type'])
                    ->join(['t' => $this->resource->getTableName('eav_entity_type')], 't.entity_type_id = a.entity_type_id', [])
                    ->where('t.entity_type_code = ?', $entityType)->where('a.attribute_code = ?', $code)
            );
            if (!$row) {
                throw new \RuntimeException('Unknown attribute ' . $key);
            }
            $this->attrCache[$key] = [(int)$row['attribute_id'], $this->resource->getTableName($entityType . '_entity_' . $row['backend_type'])];
        }
        return $this->attrCache[$key];
    }

    /**
     * Entities with an own SMC robots value in any store view: only these need a resolver call for the noindex check,
     * everything else has the default of its type and store view.
     *
     * @return array<string,array<int,bool>>
     */
    private function metaRobotsIds(): array
    {
        $db = $this->resource->getConnection();
        $out = [];
        $rows = $db->fetchAll(
            $db->select()->from($this->resource->getTableName('smcstylus_seolite_meta'), ['entity_type', 'entity_id'])
                ->where("robots_index <> '' OR robots_follow <> ''")
        );
        foreach ($rows as $r) {
            $out[$r['entity_type']][(int)$r['entity_id']] = true;
        }
        return $out;
    }

    /**
     * Own URL rewrites of products and categories, as "type|id|store" keys (what Hreflang::forEntity looks for).
     *
     * @return array<string,bool>
     */
    private function rewriteKeys(): array
    {
        $db = $this->resource->getConnection();
        $out = [];
        $rows = $db->fetchAll(
            $db->select()->from($this->resource->getTableName('url_rewrite'), ['entity_type', 'entity_id', 'store_id'])
                ->where('entity_type IN (?)', ['product', 'category'])->where('redirect_type = 0')->where('metadata IS NULL')
        );
        foreach ($rows as $r) {
            $out[$r['entity_type'] . '|' . $r['entity_id'] . '|' . $r['store_id']] = true;
        }
        return $out;
    }
}
