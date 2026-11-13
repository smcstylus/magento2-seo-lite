<?php
/**
 * SMCstylus_SeoLite – IndexNow sender.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\IndexNow;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Lock\LockManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\Config;

/**
 * Sends the queue: one POST per host and batch of at most 10000 URLs, a fresh Curl each time (never a shared client).
 * 200/202 delete the rows; 429, 5xx and network errors keep them with the attempt time (a retry waits RETRY_AFTER);
 * 400/422 (bad request, URLs not valid for the host or key) delete them (permanent); other 4xx (e.g. 403 key not yet
 * reachable) keep them, until PURGE_AFTER. Rows of hosts that cannot be pinged (*.localhost,
 * not https) or of store views with IndexNow off are deleted. Only the status and counts are logged, never the key.
 * One run at a time (named DB lock): an overlapping run returns at once.
 */
class Sender
{
    public const ENDPOINT = 'https://api.indexnow.org/indexnow';
    public const BATCH = 10000;
    private const RETRY_AFTER = 1800;
    private const PURGE_AFTER = 7 * 86400;
    private const ROWS_PER_RUN = 50000;
    public const LOCK = 'smc_seolite_indexnow_send';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Config $config,
        private readonly CurlFactory $curlFactory,
        private readonly LoggerManager $loggers,
        private readonly LockManagerInterface $locks
    ) {
    }

    /**
     * @return array{sent:int,dropped:int,kept:int} URL counts of this run
     */
    public function run(): array
    {
        if (!$this->locks->lock(self::LOCK, 0)) {
            return ['sent' => 0, 'dropped' => 0, 'kept' => 0];
        }
        try {
            return $this->process();
        } finally {
            $this->locks->unlock(self::LOCK);
        }
    }

    /**
     * @return array{sent:int,dropped:int,kept:int}
     */
    private function process(): array
    {
        $logger = $this->loggers->getForModule('SMCstylus_SeoLite');
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(Queue::TABLE);
        $stat = ['sent' => 0, 'dropped' => 0, 'kept' => 0];
        $db->delete($table, ['created_at < ?' => gmdate('Y-m-d H:i:s', time() - self::PURGE_AFTER)]);
        $rows = $db->fetchAll(
            $db->select()->from($table, ['id', 'store_id', 'url'])
                ->where('attempted_at IS NULL OR attempted_at < ?', gmdate('Y-m-d H:i:s', time() - self::RETRY_AFTER))
                ->order('id')->limit(self::ROWS_PER_RUN)
        );
        $key = $this->config->indexNowKey();
        $byHost = [];
        $drop = [];
        $on = [];
        foreach ($rows as $row) {
            $sid = (int)$row['store_id'];
            $on[$sid] ??= $this->config->indexNowOn($sid);
            $host = (string)parse_url((string)$row['url'], PHP_URL_HOST);
            $https = strtolower((string)parse_url((string)$row['url'], PHP_URL_SCHEME)) === 'https';
            if ($key === '' || !$https || $host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')
                || !$on[$sid]
            ) {
                $drop[] = (int)$row['id'];
                continue;
            }
            $byHost[$host][(int)$row['id']] = (string)$row['url'];
        }
        $this->delete($drop);
        $stat['dropped'] = count($drop);
        foreach ($byHost as $host => $urls) {
            foreach (array_chunk($urls, self::BATCH, true) as $batch) {
                // Store views sharing a URL each have a row: the URL is sent once.
                $status = $this->post((string)$host, $key, array_values(array_unique($batch)));
                if ($status === 200 || $status === 202) {
                    $this->delete(array_keys($batch));
                    $stat['sent'] += count($batch);
                } elseif ($status === 400 || $status === 422) {
                    // Permanent (bad request / URLs not of this host or key): retrying would fail the same way.
                    $this->delete(array_keys($batch));
                    $stat['dropped'] += count($batch);
                    $logger->warning('IndexNow request rejected, URLs dropped', ['status' => $status, 'urls' => count($batch)]);
                } else {
                    $db->update($table, ['attempted_at' => gmdate('Y-m-d H:i:s')], ['id IN (?)' => array_keys($batch)]);
                    $stat['kept'] += count($batch);
                    $logger->warning('IndexNow request failed', ['status' => $status, 'urls' => count($batch)]);
                    if ($status === 429) {
                        break 2; // rate limited: stop for this run
                    }
                }
            }
        }
        if ($stat['sent'] || $stat['dropped'] || $stat['kept']) {
            $logger->info('IndexNow queue processed', $stat);
        }
        return $stat;
    }

    /**
     * @param string $host
     * @param string $key
     * @param string[] $urls
     * @return int HTTP status, 0 when the request failed
     */
    private function post(string $host, string $key, array $urls): int
    {
        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(30);
            $curl->setOption(CURLOPT_CONNECTTIMEOUT, 8);
            $curl->setHeaders(['Content-Type' => 'application/json; charset=utf-8']);
            $curl->post(self::ENDPOINT, (string)json_encode([
                'host' => $host,
                'key' => $key,
                'keyLocation' => 'https://' . $host . '/' . $key . '.txt',
                'urlList' => $urls,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return (int)$curl->getStatus();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @param int[] $ids
     * @return void
     */
    private function delete(array $ids): void
    {
        foreach (array_chunk($ids, 1000) as $chunk) {
            $this->resource->getConnection()->delete($this->resource->getTableName(Queue::TABLE), ['id IN (?)' => $chunk]);
        }
    }
}
