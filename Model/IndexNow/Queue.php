<?php
/**
 * SMCstylus_SeoLite – IndexNow queue (INSERT IGNORE only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\IndexNow;

use Magento\Framework\App\ResourceConnection;

class Queue
{
    public const TABLE = 'smcstylus_seolite_indexnow_queue';

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * @param int $storeId
     * @param string[] $urls absolute URLs
     * @return void
     */
    public function add(int $storeId, array $urls): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        foreach (array_unique($urls) as $url) {
            if ($url !== '' && strlen($url) <= 1024) {
                // INSERT IGNORE: the unique (store_id, url_hash) keeps one row per store view and URL however often
                // it is saved; another store view on the same URL keeps its own row (its switch decides for it).
                $db->query(
                    'INSERT IGNORE INTO ' . $table . ' (store_id, url, url_hash) VALUES (?, ?, ?)',
                    [$storeId, $url, sha1($url)]
                );
            }
        }
    }
}
