<?php
/**
 * SMCstylus_SeoLite – AI drafts table: queue, state changes of the review grid.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Ai;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\Module\Manager as ModuleManager;
use SMCstylus\MainCore\Model\Ai\Driver\AbstractDriver;

/**
 * The rows with status "queued" are the queue the cron worker (Cron\AiDrafts) drains. No HTTP call here.
 */
class DraftQueue
{
    public const TABLE = 'smcstylus_seolite_ai_draft';
    /** Field => entity types it exists on. */
    public const FIELDS = [
        'meta_title' => ['product', 'category', 'cms_page', 'blog_post'],
        'meta_description' => ['product', 'category', 'cms_page', 'blog_post'],
        'description' => ['product', 'category'],
        'short_description' => ['product'],
        'faq' => ['product', 'category'],
        'image_alt' => ['product'],
    ];
    /** Entity type => the ACL resource that lets an admin SAVE it (the host form's save controller). */
    public const WRITE_RESOURCES = [
        'product' => 'Magento_Catalog::products',
        'category' => 'Magento_Catalog::categories',
        'cms_page' => 'Magento_Cms::save',
        'blog_post' => 'SMCstylus_Blog::post',
    ];
    public const STATUSES = ['queued', 'ready', 'failed', 'applied', 'rejected'];
    /** Flag (table `flag`) holding the pause after a rate limit: {until: unix time, level: rate limits in a row}. */
    public const PAUSE_FLAG = 'smc_seolite_ai_drafts_pause';
    /** First pause after a rate limit and the longest one, in seconds. */
    public const PAUSE_FIRST = 900;
    public const PAUSE_MAX = 21600;
    /** Added to the provider's own reset time, so the first call after the pause does not arrive a second early. */
    public const PAUSE_MARGIN = 60;
    /** Audit problem code => draft field that fixes it. */
    public const PROBLEM_FIELDS = [
        'missing_title' => 'meta_title', 'title_too_long' => 'meta_title', 'duplicate_title' => 'meta_title',
        'missing_description' => 'meta_description', 'description_too_long' => 'meta_description',
        'duplicate_description' => 'meta_description', 'content_too_short' => 'description',
        'short_description_too_short' => 'short_description', 'image_no_label' => 'image_alt',
    ];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var DraftImages */
    private DraftImages $images;
    /** @var AuthorizationInterface */
    private AuthorizationInterface $authorization;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var FlagManager */
    private FlagManager $flags;

    /**
     * @param ResourceConnection $resource
     * @param DraftImages $images
     * @param AuthorizationInterface $authorization
     * @param ModuleManager $modules
     * @param FlagManager $flags
     */
    public function __construct(
        ResourceConnection $resource,
        DraftImages $images,
        AuthorizationInterface $authorization,
        ModuleManager $modules,
        FlagManager $flags
    ) {
        $this->resource = $resource;
        $this->images = $images;
        $this->authorization = $authorization;
        $this->modules = $modules;
        $this->flags = $flags;
    }

    /**
     * Unix time until which the whole queue waits (the AI provider answered "too many requests"), 0 = not paused.
     *
     * @return int
     */
    public function pausedUntil(): int
    {
        $pause = $this->flags->getFlagData(self::PAUSE_FLAG);
        return is_array($pause) && (int)($pause['until'] ?? 0) > time() ? (int)$pause['until'] : 0;
    }

    /**
     * Pauses the queue after a rate limit. When the provider said when its limit resets, the queue waits until then
     * plus PAUSE_MARGIN; otherwise PAUSE_FIRST seconds, doubled for each rate limit in a row (the first call after a
     * pause is limited again), at most PAUSE_MAX. A call that succeeds ends the series (resume()); so does a pause
     * that ended more than PAUSE_MAX ago (the next rate limit starts again at PAUSE_FIRST).
     *
     * @param int|null $retryAfter seconds until the provider's limit resets (AiException::$retryAfter), null = unknown
     * @return int the time until which the queue waits
     */
    public function pause(?int $retryAfter = null): int
    {
        $now = time();
        $pause = $this->flags->getFlagData(self::PAUSE_FLAG);
        $level = is_array($pause) && (int)($pause['until'] ?? 0) >= $now - self::PAUSE_MAX
            ? (int)($pause['level'] ?? 0) + 1 : 1;
        $until = $now + ($retryAfter !== null && $retryAfter >= 0
            ? min($retryAfter, AbstractDriver::RETRY_AFTER_MAX) + self::PAUSE_MARGIN
            : (int)min(self::PAUSE_MAX, self::PAUSE_FIRST * 2 ** min($level - 1, 20)));
        $this->flags->saveFlag(self::PAUSE_FLAG, ['until' => $until, 'level' => $level]);
        return $until;
    }

    /**
     * Ends a pause series (a call succeeded). Writes only when a pause was recorded.
     *
     * @return void
     */
    public function resume(): void
    {
        if ($this->flags->getFlagData(self::PAUSE_FLAG) !== null) {
            $this->flags->deleteFlag(self::PAUSE_FLAG);
        }
    }

    /**
     * Whether the current admin may save entities of this type (the save resource of its host form). Checked when
     * queueing and for every grid action on a draft.
     *
     * @param string $type
     * @return bool
     */
    public function canEdit(string $type): bool
    {
        if (str_starts_with($type, 'blog_') && !$this->modules->isEnabled('SMCstylus_Blog')) {
            return false;
        }
        return isset(self::WRITE_RESOURCES[$type]) && $this->authorization->isAllowed(self::WRITE_RESOURCES[$type]);
    }

    /**
     * The ids among $ids whose entity type the current admin may save.
     *
     * @param int[] $ids
     * @return int[]
     */
    public function editable(array $ids): array
    {
        $out = [];
        foreach ($this->load($ids) as $row) {
            if ($this->canEdit((string)$row['entity_type'])) {
                $out[] = (int)$row['draft_id'];
            }
        }
        return $out;
    }

    /**
     * Queues drafts of one entity in one store view. image_alt becomes one draft per enabled gallery image without
     * own label. A draft already queued or ready is left as it is; a failed, rejected or applied one is queued again.
     * Fields that do not exist on the type are skipped.
     *
     * @param string $type product|category|cms_page|blog_post
     * @param int $id
     * @param int $storeId store view (0 = default store view's language, written at store 0)
     * @param string[] $fields keys of FIELDS
     * @param int $adminUserId 0 = unknown
     * @param string $name entity name for the grid (the worker refreshes it)
     * @return int drafts newly queued
     */
    public function add(string $type, int $id, int $storeId, array $fields, int $adminUserId = 0, string $name = ''): int
    {
        $rows = [];
        foreach (array_unique($fields) as $field) {
            if ($id <= 0 || !in_array($type, self::FIELDS[$field] ?? [], true)) {
                continue;
            }
            $targets = $field === 'image_alt' ? $this->images->unlabeled($id, $storeId) : [0];
            foreach ($targets as $target) {
                $rows[] = [
                    'entity_type' => $type, 'entity_id' => $id, 'store_id' => $storeId, 'field' => $field,
                    'target_id' => $target, 'name' => mb_substr($name, 0, 255), 'status' => 'queued',
                    'admin_user_id' => $adminUserId ?: null,
                ];
            }
        }
        if (!$rows) {
            return 0;
        }
        $db = $this->resource->getConnection();
        $keep = "`status` IN ('queued', 'ready')";
        // Assignment order matters: status is evaluated last, the others still see the old status.
        $update = [
            'attempts' => new \Zend_Db_Expr("IF($keep, `attempts`, 0)"),
            'error_code' => new \Zend_Db_Expr("IF($keep, `error_code`, NULL)"),
            'draft_value' => new \Zend_Db_Expr("IF($keep, `draft_value`, NULL)"),
            'admin_user_id' => new \Zend_Db_Expr("IF($keep, `admin_user_id`, VALUES(`admin_user_id`))"),
            'status' => new \Zend_Db_Expr("IF($keep, `status`, 'queued')"),
        ];
        $count = 0;
        foreach ($rows as $row) {
            // Affected rows: 1 inserted, 2 queued again, 0 left as it was.
            $count += (int)$db->insertOnDuplicate($this->table(), $row, $update) > 0 ? 1 : 0;
        }
        return $count;
    }

    /**
     * Status of the draft of one entity, store view and field (target 0), '' when there is none.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @param string $field
     * @return string
     */
    public function status(string $type, int $id, int $storeId, string $field): string
    {
        $db = $this->resource->getConnection();
        return (string)$db->fetchOne($db->select()->from($this->table(), ['status'])->where('entity_type = ?', $type)
            ->where('entity_id = ?', $id)->where('store_id = ?', $storeId)->where('field = ?', $field)->where('target_id = 0'));
    }

    /**
     * Stores a draft written outside the worker (manual import) as ready for review, replacing the row of the same
     * entity, store view and field whatever its status (the caller decides about applied and rejected rows).
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @param string $field
     * @param string $value already cleaned (DraftApplier::clean())
     * @param string $provider
     * @param int $adminUserId
     * @param string $name
     * @return void
     */
    public function saveReady(string $type, int $id, int $storeId, string $field, string $value, string $provider, int $adminUserId, string $name): void
    {
        $row = [
            'entity_type' => $type, 'entity_id' => $id, 'store_id' => $storeId, 'field' => $field, 'target_id' => 0,
            'name' => mb_substr($name, 0, 255), 'draft_value' => $value, 'status' => 'ready', 'attempts' => 0,
            'error_code' => null, 'provider' => $provider, 'model' => null, 'agent' => null, 'admin_user_id' => $adminUserId ?: null,
        ];
        $this->resource->getConnection()->insertOnDuplicate($this->table(), $row, array_keys(array_diff_key($row, array_flip(['entity_type', 'entity_id', 'store_id', 'field', 'target_id']))));
    }

    /**
     * Back to the queue (attempts reset). Applied drafts stay applied.
     *
     * @param int[] $ids
     * @return int
     */
    public function retry(array $ids): int
    {
        return $this->update($ids, ['status' => 'queued', 'attempts' => 0, 'error_code' => null], ['failed', 'rejected', 'ready']);
    }

    /**
     * @param int[] $ids
     * @return int
     */
    public function reject(array $ids): int
    {
        return $this->update($ids, ['status' => 'rejected'], ['ready', 'failed', 'queued']);
    }

    /**
     * @param int[] $ids
     * @return int
     */
    public function delete(array $ids): int
    {
        return $ids ? $this->resource->getConnection()->delete($this->table(), ['draft_id IN (?)' => array_map('intval', $ids)]) : 0;
    }

    /**
     * @param int[] $ids
     * @return list<array<string,mixed>>
     */
    public function load(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->table())->where('draft_id IN (?)', array_map('intval', $ids)));
    }

    /**
     * @param int[] $ids
     * @param array<string,mixed> $data
     * @param string[] $from statuses that may change
     * @return int
     */
    public function update(array $ids, array $data, array $from): int
    {
        if (!$ids) {
            return 0;
        }
        return $this->resource->getConnection()->update(
            $this->table(),
            $data,
            ['draft_id IN (?)' => array_map('intval', $ids), 'status IN (?)' => $from]
        );
    }

    /**
     * @return string
     */
    public function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
