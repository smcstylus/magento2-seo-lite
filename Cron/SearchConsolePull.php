<?php
/**
 * SMCstylus_SeoLite – nightly Search Console pull.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Cron;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\SearchConsole\Client;

/**
 * Per distinct property of the active store views with Search Console on: two calls over the last 28 days ending 3
 * days ago (Google's dates are Pacific time): [page] for the real page totals (query rows leave out anonymised
 * queries) and [page, query] for the top 10 queries of each page. Each page goes to the store view whose base URL has
 * its host (several store views on one host: the first whose URL rewrites know the path) and is linked to its
 * product, category or CMS page through url_rewrite. The property's rows are replaced in one transaction; a failed
 * call keeps the old rows. One run at a time (named DB lock).
 */
class SearchConsolePull
{
    public const TABLE = 'smcstylus_seolite_gsc';
    public const LOCK = 'smc_seolite_gsc_pull';
    public const TOP_QUERIES = 10;
    private const REWRITE_TYPES = ['product' => 'product', 'category' => 'category', 'cms-page' => 'cms_page'];

    public function __construct(
        private readonly Config $config,
        private readonly Client $client,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $storeManager,
        private readonly LockManagerInterface $locks,
        private readonly LoggerManager $loggers
    ) {
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        $this->run();
    }

    /**
     * @return array{properties:int,pages:int,queries:int,failed:int,running?:bool}
     */
    public function run(): array
    {
        $stat = ['properties' => 0, 'pages' => 0, 'queries' => 0, 'failed' => 0];
        if (!$this->locks->lock(self::LOCK, 0)) {
            return $stat + ['running' => true];
        }
        try {
            $logger = $this->loggers->getForModule('SMCstylus_SeoLite');
            foreach ($this->properties() as $property => $stores) {
                $stat['properties']++;
                try {
                    [$pages, $queries] = $this->pull($property, $stores);
                    $stat['pages'] += $pages;
                    $stat['queries'] += $queries;
                } catch (LocalizedException $e) {
                    $stat['failed']++;
                    $logger->warning('Search Console pull failed', ['exception' => get_class($e), 'code' => $e->getCode(), 'stores' => array_keys($stores)]);
                } catch (\Throwable $e) {
                    $stat['failed']++;
                    $logger->error('Search Console pull failed: ' . get_class($e), ['stores' => array_keys($stores)]);
                }
            }
            if ($stat['properties']) {
                $logger->info('Search Console pulled', $stat);
            }
            return $stat;
        } finally {
            $this->locks->unlock(self::LOCK);
        }
    }

    /**
     * @return array<string,array<int,array{host:string,path:string}>> property => store id => base URL host and path
     */
    public function properties(): array
    {
        $out = [];
        $stores = $this->storeManager->getStores();
        ksort($stores);
        foreach ($stores as $store) {
            $sid = (int)$store->getId();
            if (!$store->getIsActive() || !$this->config->searchConsoleOn($sid)) {
                continue;
            }
            $base = (string)$store->getBaseUrl(UrlInterface::URL_TYPE_WEB, true);
            $out[$this->config->searchConsoleProperty($sid)][$sid] = [
                'host' => strtolower((string)parse_url($base, PHP_URL_HOST)),
                'path' => trim((string)parse_url($base, PHP_URL_PATH), '/'),
            ];
        }
        return $out;
    }

    /**
     * @param string $property
     * @param array<int,array{host:string,path:string}> $stores
     * @return array{0:int,1:int} pages, query rows written
     */
    private function pull(string $property, array $stores): array
    {
        $end = new \DateTimeImmutable('-3 days', new \DateTimeZone('America/Los_Angeles'));
        $body = ['startDate' => $end->modify('-27 days')->format('Y-m-d'), 'endDate' => $end->format('Y-m-d'), 'type' => 'web'];
        $pages = $this->client->query($property, $body + ['dimensions' => ['page']]);
        $queries = $this->client->query($property, $body + ['dimensions' => ['page', 'query']]);

        $now = gmdate('Y-m-d H:i:s');
        $rows = [];
        $map = $this->map(array_map(static fn ($r) => (string)$r['keys'][0], $pages), $stores);
        foreach ($pages as $r) {
            $url = (string)$r['keys'][0];
            if ($url === '' || isset($rows[$url])) {
                continue;
            }
            $rows[$url] = [$this->row($url, '', $r, $map[$url], $now)];
        }
        usort($queries, static fn ($a, $b) => [$b['clicks'], $b['impressions']] <=> [$a['clicks'], $a['impressions']]);
        $count = 0;
        $seen = [];
        foreach ($queries as $r) {
            $url = (string)($r['keys'][0] ?? '');
            // Magento tables are utf8mb3 by default: 4-byte characters (emoji) would fail the whole insert.
            $query = trim((string)preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', (string)($r['keys'][1] ?? '')));
            $fold = mb_strtolower($query);
            if ($query === '' || !isset($rows[$url]) || count($rows[$url]) > self::TOP_QUERIES || isset($seen[$url][$fold])) {
                continue;
            }
            $seen[$url][$fold] = true;
            $rows[$url][] = $this->row($url, $query, $r, $map[$url], $now);
            $count++;
        }

        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $db->beginTransaction();
        try {
            $db->delete($table, ['store_id IN (?)' => array_keys($stores)]);
            foreach (array_chunk(array_merge(...array_values($rows ?: [[]])), 500) as $chunk) {
                // Case variants were folded above; accent variants stay apart (unique key on query_hash, not on the
                // accent-folding column).
                $db->insertOnDuplicate($table, $chunk, ['fetched_at']);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return [count($rows), $count];
    }

    /**
     * @param string $url
     * @param string $query
     * @param array $r API row
     * @param array{0:int,1:string,2:int} $target store id, entity type, entity id
     * @param string $now
     * @return array<string,mixed>
     */
    private function row(string $url, string $query, array $r, array $target, string $now): array
    {
        return [
            'store_id' => $target[0], 'url_hash' => sha1($url), 'page_url' => mb_substr((string)preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $url), 0, 1024),
            'query' => mb_substr($query, 0, 255), 'query_hash' => sha1(mb_substr($query, 0, 255)), 'entity_type' => $target[1], 'entity_id' => $target[2],
            'clicks' => (int)round($r['clicks']), 'impressions' => (int)round($r['impressions']),
            'ctr' => round(max(0.0, min(1.0, (float)$r['ctr'])), 4), 'position' => round(max(0.0, min(99999.0, (float)$r['position'])), 2),
            'fetched_at' => $now,
        ];
    }

    /**
     * Page URL => [store id, entity type, entity id]. Store views are tried in id order; the first store on the URL's
     * host whose url_rewrite (redirect_type 0) has the path wins, else the first store on that host (or of the
     * property), unlinked.
     *
     * @param string[] $urls
     * @param array<int,array{host:string,path:string}> $stores
     * @return array<string,array{0:int,1:string,2:int}>
     */
    public function map(array $urls, array $stores): array
    {
        $candidates = $wanted = [];
        foreach ($urls as $url) {
            $host = strtolower((string)parse_url($url, PHP_URL_HOST));
            $rawPath = (string)parse_url($url, PHP_URL_PATH);
            $path = trim($rawPath, '/');
            $sids = array_keys(array_filter($stores, static fn ($s) => $s['host'] === $host));
            $candidates[$url] = [];
            foreach ($sids as $sid) {
                $base = $stores[$sid]['path'];
                if ($base !== '' && $path !== $base && !str_starts_with($path, $base . '/')) {
                    continue;
                }
                $rel = $base === '' ? $path : ltrim(substr($path, strlen($base)), '/');
                $variants = array_values(array_unique(array_filter([$rel, rawurldecode($rel)], 'strlen')));
                if ($rel !== '' && str_ends_with($rawPath, '/')) {
                    // url_rewrite may store the path with its trailing slash (e.g. a "/" URL suffix).
                    foreach ($variants as $v) {
                        $variants[] = $v . '/';
                    }
                }
                $candidates[$url][$sid] = $variants;
                foreach ($variants as $v) {
                    $wanted[$sid][$v] = true;
                }
            }
        }
        $found = [];
        $db = $this->resource->getConnection();
        foreach ($wanted as $sid => $paths) {
            foreach (array_chunk(array_keys($paths), 500) as $chunk) {
                $select = $db->select()
                    ->from($this->resource->getTableName('url_rewrite'), ['request_path', 'entity_type', 'entity_id'])
                    ->where('store_id = ?', $sid)->where('redirect_type = 0')
                    ->where('entity_type IN (?)', array_keys(self::REWRITE_TYPES))
                    ->where('request_path IN (?)', $chunk);
                foreach ($db->fetchAll($select) as $rw) {
                    $found[$sid][(string)$rw['request_path']] = [self::REWRITE_TYPES[$rw['entity_type']], (int)$rw['entity_id']];
                }
            }
        }
        $first = (int)array_key_first($stores);
        $out = [];
        foreach ($candidates as $url => $bySid) {
            $out[$url] = [$bySid ? (int)array_key_first($bySid) : $first, '', 0];
            foreach ($bySid as $sid => $variants) {
                foreach ($variants as $v) {
                    if (isset($found[$sid][$v])) {
                        $out[$url] = [(int)$sid, $found[$sid][$v][0], $found[$sid][$v][1]];
                        continue 3;
                    }
                }
            }
        }
        return $out;
    }
}
