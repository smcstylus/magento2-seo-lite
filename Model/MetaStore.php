<?php
/**
 * SMCstylus_SeoLite – SEO fields per entity and store view.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Framework\App\ResourceConnection;

class MetaStore
{
    public const FIELDS = ['keyphrase', 'robots_index', 'robots_follow', 'canonical', 'og_title', 'og_description', 'og_image'];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var array<string,array|null> rows read in this request, dropped on every write */
    private array $rows = [];

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * Store view values over the default (store 0) values; a missing or empty store value falls back.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return array<string,string>
     */
    public function get(string $type, int $id, int $storeId): array
    {
        $out = array_fill_keys(self::FIELDS, '');
        foreach (array_unique([0, $storeId]) as $store) {
            foreach ($this->getRaw($type, $id, $store) ?? [] as $field => $value) {
                if ($value !== '') {
                    $out[$field] = $value;
                }
            }
        }
        return $out;
    }

    /**
     * Only that store view's row, fields as strings ('' = nothing set); null when there is no row.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return array<string,string>|null
     */
    public function getRaw(string $type, int $id, int $storeId): ?array
    {
        $row = $this->row($type, $id, $storeId);
        if ($row === null) {
            return null;
        }
        $out = [];
        foreach (self::FIELDS as $field) {
            $out[$field] = (string)$row[$field];
        }
        return $out;
    }

    /**
     * Fields in $values replace the row's, fields in $useDefault are cleared (store views only, never an empty
     * override of store 0); the row goes away when nothing is left. Other fields keep their value.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @param array<string,string> $values
     * @param string[] $useDefault
     * @return void
     */
    public function save(string $type, int $id, int $storeId, array $values, array $useDefault = []): void
    {
        $data = $this->getRaw($type, $id, $storeId) ?? array_fill_keys(self::FIELDS, '');
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $values)) {
                $data[$field] = trim((string)$values[$field]);
            }
            if ($storeId > 0 && in_array($field, $useDefault, true)) {
                $data[$field] = '';
            }
        }
        $this->rows = [];
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_seolite_meta');
        $key = ['entity_type' => $type, 'entity_id' => $id, 'store_id' => $storeId];
        if (!array_filter($data, 'strlen')) {
            $db->delete($table, ['entity_type = ?' => $type, 'entity_id = ?' => $id, 'store_id = ?' => $storeId]);
            return;
        }
        $db->insertOnDuplicate($table, $key + $this->nullable($data), array_keys($data));
    }

    /**
     * @param string $type
     * @param int $id
     * @return void
     */
    public function deleteEntity(string $type, int $id): void
    {
        $this->rows = [];
        $this->resource->getConnection()->delete(
            $this->resource->getTableName('smcstylus_seolite_meta'),
            ['entity_type = ?' => $type, 'entity_id = ?' => $id]
        );
    }

    /**
     * @param array<string,string> $data
     * @return array<string,string|null>
     */
    private function nullable(array $data): array
    {
        foreach ($data as $field => $value) {
            // robots columns are NOT NULL (empty = inherit), the others are nullable.
            if ($value === '' && !str_starts_with($field, 'robots_')) {
                $data[$field] = null;
            }
        }
        return $data;
    }

    /**
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return array|null
     */
    private function row(string $type, int $id, int $storeId): ?array
    {
        $key = "$type/$id/$storeId";
        if (array_key_exists($key, $this->rows)) {
            return $this->rows[$key];
        }
        $db = $this->resource->getConnection();
        $row = $db->fetchRow(
            $db->select()->from($this->resource->getTableName('smcstylus_seolite_meta'))
                ->where('entity_type = ?', $type)->where('entity_id = ?', $id)->where('store_id = ?', $storeId)
        );
        return $this->rows[$key] = $row ?: null;
    }
}
