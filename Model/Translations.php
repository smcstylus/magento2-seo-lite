<?php
/**
 * SMCstylus_SeoLite – hreflang groups (CMS pages, Blog posts).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Framework\App\ResourceConnection;

class Translations
{
    /** @var ResourceConnection */
    private ResourceConnection $resource;

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * The group the entity belongs to, as storeId => entityId (includes the entity itself); [] when none.
     *
     * @param string $type
     * @param int $id
     * @return array<int,int>
     */
    public function group(string $type, int $id): array
    {
        $groupId = $this->groupId($type, $id);
        if ($groupId === 0) {
            return [];
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchPairs(
            $db->select()->from($this->resource->getTableName('smcstylus_seolite_translation'), ['store_id', 'entity_id'])
                ->where('group_id = ?', $groupId)->where('entity_type = ?', $type)->order('store_id')
        );
        return array_map('intval', array_combine(array_map('intval', array_keys($rows)), $rows));
    }

    /**
     * Replaces the entity's group with storeId => entityId (0/empty entries dropped). A group of fewer than two
     * pages links nothing and is not kept.
     *
     * @param string $type
     * @param int $id
     * @param array<int,int> $storeToEntity
     * @return void
     */
    public function setGroup(string $type, int $id, array $storeToEntity): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_seolite_translation');
        $groupId = $this->groupId($type, $id);
        $storeToEntity = array_filter(array_map('intval', $storeToEntity));
        $db->beginTransaction();
        try {
            if ($groupId === 0) {
                $groupId = 1 + (int)$db->fetchOne($db->select()->from($table, ['MAX(group_id)'])->forUpdate(true));
            }
            $db->delete($table, ['group_id = ?' => $groupId, 'entity_type = ?' => $type]);
            $touched = [];
            foreach ($storeToEntity as $storeId => $entityId) {
                // An entity sits in one group per store view: take it out of any other group first.
                $where = ['entity_type = ?' => $type, 'entity_id = ?' => $entityId, 'store_id = ?' => $storeId];
                $touched = array_merge($touched, $db->fetchCol($db->select()->from($table, ['group_id'])->where('entity_type = ?', $type)
                    ->where('entity_id = ?', $entityId)->where('store_id = ?', $storeId)));
                $db->delete($table, $where);
            }
            // A group left with a single member links nothing.
            foreach (array_unique($touched) as $g) {
                if ((int)$db->fetchOne($db->select()->from($table, ['COUNT(*)'])->where('group_id = ?', $g)) === 1) {
                    $db->delete($table, ['group_id = ?' => $g]);
                }
            }
            if (count($storeToEntity) >= 2) {
                $db->insertMultiple($table, array_map(
                    static fn ($storeId, $entityId) => [
                        'group_id' => $groupId, 'entity_type' => $type, 'entity_id' => $entityId, 'store_id' => (int)$storeId,
                    ],
                    array_keys($storeToEntity),
                    $storeToEntity
                ));
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * @param string $type
     * @param int $id
     * @return void
     */
    public function deleteEntity(string $type, int $id): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_seolite_translation');
        $groups = $db->fetchCol($db->select()->distinct()->from($table, ['group_id'])
            ->where('entity_type = ?', $type)->where('entity_id = ?', $id));
        $db->delete($table, ['entity_type = ?' => $type, 'entity_id = ?' => $id]);
        // A group left with a single member links nothing (and would hide the CMS identifier match).
        foreach ($groups as $g) {
            if ((int)$db->fetchOne($db->select()->from($table, ['COUNT(*)'])->where('group_id = ?', $g)) === 1) {
                $db->delete($table, ['group_id = ?' => $g]);
            }
        }
    }

    /**
     * @param string $type
     * @param int $id
     * @return int
     */
    private function groupId(string $type, int $id): int
    {
        $db = $this->resource->getConnection();
        return (int)$db->fetchOne(
            $db->select()->from($this->resource->getTableName('smcstylus_seolite_translation'), ['group_id'])
                ->where('entity_type = ?', $type)->where('entity_id = ?', $id)->order('store_id')->limit(1)
        );
    }
}
