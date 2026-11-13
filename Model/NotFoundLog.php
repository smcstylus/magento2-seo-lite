<?php
/**
 * SMCstylus_SeoLite – 404 log: storefront upsert, admin actions, cleanup.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\UrlKey\RedirectWriter;

/**
 * One row per (store view, path). The storefront only ever runs record(): one indexed update, or for a new path a row
 * count and an upsert, so bots probing random URLs cost little and cannot grow the table past the row cap.
 */
class NotFoundLog
{
    /** Marks the URL rewrites created from the 404 log (MainCore's RedirectWriter keeps each owner's rows apart). */
    public const DESCRIPTION = 'SMCstylus SEO 404 redirect';
    public const STATES = ['new', 'redirected', 'ignored'];
    private const TABLE = 'smcstylus_seolite_not_found';
    private const MAX = 255;

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var Config */
    private Config $config;
    /** @var RedirectWriter */
    private RedirectWriter $redirects;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /**
     * @param ResourceConnection $resource
     * @param Config $config
     * @param RedirectWriter $redirects
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(ResourceConnection $resource, Config $config, RedirectWriter $redirects, StoreManagerInterface $storeManager)
    {
        $this->resource = $resource;
        $this->config = $config;
        $this->redirects = $redirects;
        $this->storeManager = $storeManager;
    }

    /**
     * Counts one 404 hit. Paths are stored like url_rewrite.request_path: no leading slash, no query string.
     *
     * @param int $storeId
     * @param string $path path info, query string already removed
     * @param string $referer
     * @param string|null $entityType entity whose view forwarded to the 404 (e.g. a disabled product)
     * @param int|null $entityId
     * @return bool false when the path was skipped or the cap stopped a new row
     */
    public function record(int $storeId, string $path, string $referer = '', ?string $entityType = null, ?int $entityId = null): bool
    {
        // Validated before cutting: mb_substr() would turn broken bytes into '?' and store a path nobody requested.
        if (!mb_check_encoding($path, 'UTF-8')) {
            return false;
        }
        $path = mb_substr(ltrim($path, '/'), 0, self::MAX);
        if ($path === '' || !$this->storable($path) || $this->ignored($path)) {
            return false;
        }
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $hash = sha1($path);
        $referer = $this->cleanReferer($referer);
        // A known path only counts: no row count. Only a new path is checked against the cap (new ones are dropped there).
        if ($db->update($table, $this->hitColumns($referer, $entityType, $entityId), ['store_id = ?' => $storeId, 'path_hash = ?' => $hash]) > 0) {
            return true;
        }
        // ponytail: COUNT(*) per NEW 404 path, a few ms at 20000 rows; keep a counter if the cap is ever raised a lot.
        if ((int)$db->fetchOne($db->select()->from($table, 'COUNT(*)')) >= $this->config->notFoundLimit('max_rows')) {
            return false;
        }
        // A path that 404s again after its redirect was removed is new again; an ignored one stays ignored.
        $db->query(
            "INSERT INTO $table (store_id, path_hash, request_path, last_referer, entity_type, entity_id) VALUES (?, ?, ?, ?, ?, ?)"
            . ' ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = NOW(),'
            . ' last_referer = COALESCE(VALUES(last_referer), last_referer),'
            . ' entity_type = COALESCE(VALUES(entity_type), entity_type), entity_id = COALESCE(VALUES(entity_id), entity_id),'
            . " state = IF(state = 'redirected', 'new', state)",
            [$storeId, $hash, $path, $referer, $entityType, $entityId]
        );
        return true;
    }

    /**
     * Permanent redirect of each row's path, in its store view, to $target (a path, "/" for the home page, or an
     * http(s) URL). Paths that a page or someone else's URL rewrite still uses are reported, never overwritten.
     *
     * @param int[] $ids
     * @param string $target
     * @return array{done:int,errors:list<string>}
     * @throws LocalizedException when the target is not valid
     */
    public function redirect(array $ids, string $target): array
    {
        $target = $this->cleanTarget($target);
        $db = $this->resource->getConnection();
        $rewrites = $this->resource->getTableName('url_rewrite');
        $done = 0;
        $errors = [];
        foreach ($this->rows($ids) as $row) {
            $path = (string)$row['request_path'];
            $storeId = (int)$row['store_id'];
            // RedirectWriter refuses entity URLs itself but replaces any custom rewrite: check those first.
            $owner = $db->fetchRow($db->select()->from($rewrites, ['entity_type', 'description'])
                ->where('request_path = ?', $path)->where('store_id = ?', $storeId));
            if ($owner && $owner['entity_type'] === 'custom' && $owner['description'] !== self::DESCRIPTION) {
                $errors[] = (string)__('"%1" (%2) already has a URL rewrite of its own; change it in Marketing > URL Rewrites.', $path, $this->storeCode($storeId));
                continue;
            }
            try {
                $this->redirects->add($path, $target, $storeId, self::DESCRIPTION);
            } catch (LocalizedException $e) {
                $errors[] = $e->getMessage() . ' (' . $this->storeCode($storeId) . ')';
                continue;
            }
            $db->update($this->resource->getTableName(self::TABLE), ['state' => 'redirected'], ['id = ?' => (int)$row['id']]);
            $done++;
        }
        return ['done' => $done, 'errors' => $errors];
    }

    /**
     * @param int[] $ids
     * @param string $state new|redirected|ignored
     * @return int rows changed
     */
    public function setState(array $ids, string $state): int
    {
        if ($ids === [] || !in_array($state, self::STATES, true)) {
            return 0;
        }
        return $this->resource->getConnection()->update($this->resource->getTableName(self::TABLE), ['state' => $state], ['id IN (?)' => $ids]);
    }

    /**
     * Deletes log rows only; redirects created from them stay.
     *
     * @param int[] $ids
     * @return int
     */
    public function delete(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        return $this->resource->getConnection()->delete($this->resource->getTableName(self::TABLE), ['id IN (?)' => $ids]);
    }

    /**
     * Daily: new paths with few hits and no recent hit go; redirected and ignored ones are kept.
     *
     * @return int rows deleted
     */
    public function cleanup(): int
    {
        $days = $this->config->notFoundLimit('retention_days');
        if ($days === 0) {
            return 0;
        }
        $db = $this->resource->getConnection();
        return $db->delete($this->resource->getTableName(self::TABLE), [
            'state = ?' => 'new',
            'hits < ?' => $this->config->notFoundLimit('min_hits_keep'),
            'last_seen < DATE_SUB(NOW(), INTERVAL ? DAY)' => $days,
        ]);
    }

    /**
     * @param string $path
     * @return bool
     */
    private function ignored(string $path): bool
    {
        foreach ($this->config->notFoundIgnorePatterns() as $pattern) {
            // An invalid expression returns false and simply matches nothing.
            if (@preg_match('~' . str_replace('~', '\~', $pattern) . '~iu', $path) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Scheme, host and path only: a query string can carry personal data.
     *
     * @param string $referer
     * @return string|null
     */
    private function cleanReferer(string $referer): ?string
    {
        $parts = parse_url(trim($referer));
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $clean = ($parts['scheme'] ?? 'http') . '://' . $parts['host'] . ($parts['path'] ?? '');
        return $this->storable($clean) ? mb_substr($clean, 0, self::MAX) : null;
    }

    /**
     * Valid UTF-8 without 4-byte characters (the table may be utf8mb3, like url_rewrite).
     *
     * @param string $text
     * @return bool
     */
    private function storable(string $text): bool
    {
        return (bool)preg_match('/^[\x{0}-\x{FFFF}]*$/u', $text);
    }

    /**
     * @param string $target
     * @return string url_rewrite.target_path
     * @throws LocalizedException
     */
    private function cleanTarget(string $target): string
    {
        $target = trim($target);
        $isUrl = (bool)preg_match('#^https?://[^\s/]+#i', $target);
        if ($target === '' || mb_strlen($target) > self::MAX || preg_match('/[\s\x00-\x1f]/', $target)
            || (!$isUrl && str_contains($target, ':'))
        ) {
            throw new LocalizedException(__('Enter the target as a path of this store view (e.g. "category/page.html", "/" for the home page) or a full http(s) URL.'));
        }
        return $isUrl ? $target : ltrim($target, '/');
    }

    /**
     * @param string|null $referer
     * @param string|null $entityType
     * @param int|null $entityId
     * @return array<string,mixed>
     */
    private function hitColumns(?string $referer, ?string $entityType, ?int $entityId): array
    {
        $cols = [
            'hits' => new Expression('hits + 1'), 'last_seen' => new Expression('NOW()'),
            'state' => new Expression("IF(state = 'redirected', 'new', state)"),
        ];
        if ($referer !== null) {
            $cols['last_referer'] = $referer;
        }
        if ($entityType !== null) {
            $cols['entity_type'] = $entityType;
            $cols['entity_id'] = $entityId;
        }
        return $cols;
    }

    /**
     * @param int[] $ids
     * @return list<array<string,mixed>>
     */
    private function rows(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->resource->getTableName(self::TABLE), ['id', 'store_id', 'request_path'])
            ->where('id IN (?)', $ids));
    }

    /**
     * @param int $storeId
     * @return string
     */
    private function storeCode(int $storeId): string
    {
        try {
            return (string)$this->storeManager->getStore($storeId)->getCode();
        } catch (\Throwable $e) {
            return (string)$storeId;
        }
    }
}
