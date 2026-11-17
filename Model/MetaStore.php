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
    /** Entity meta fields a store view can override here when the entity itself has one value (CMS pages). */
    public const STORE_META = ['meta_title', 'meta_description', 'meta_keywords'];
    public const FIELDS = ['keyphrase', 'robots_index', 'robots_follow', 'canonical', 'og_title', 'og_description', 'og_image', 'faq',
        'meta_title', 'meta_description', 'meta_keywords'];
    /** FAQ limits: rows kept, characters of a question, characters of an answer. */
    public const FAQ_MAX_ROWS = 50;
    public const FAQ_MAX_QUESTION = 255;
    public const FAQ_MAX_ANSWER = 5000;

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
     * The entity's own FAQ for a store view (the store view list over the default one; a store view saved with no
     * rows has none). Plain text, line breaks kept: escape it on output.
     *
     * @param string $type product|category
     * @param int $id
     * @param int $storeId
     * @return list<array{question:string,answer:string}>
     */
    public function faq(string $type, int $id, int $storeId): array
    {
        return self::decodeFaq($this->get($type, $id, $storeId)['faq']);
    }

    /**
     * Stored JSON to rows; anything malformed is skipped.
     *
     * @param string $json
     * @return list<array{question:string,answer:string}>
     */
    public static function decodeFaq(string $json): array
    {
        $out = [];
        foreach ((array)json_decode($json, true) as $row) {
            if (is_array($row) && is_string($row['question'] ?? null) && is_string($row['answer'] ?? null)
                && $row['question'] !== '' && $row['answer'] !== '') {
                $out[] = ['question' => $row['question'], 'answer' => $row['answer']];
            }
        }
        return $out;
    }

    /**
     * Posted panel rows to what is stored: plain text (tags removed, line breaks kept), rows marked deleted or
     * missing the question or the answer dropped, ordered by position (then as posted), capped.
     *
     * @param array $rows
     * @return list<array{question:string,answer:string}>
     */
    public static function cleanFaq(array $rows): array
    {
        $out = [];
        foreach (array_values($rows) as $i => $row) {
            if (!is_array($row) || in_array((string)($row['delete'] ?? ''), ['1', 'true'], true)) {
                continue;
            }
            $question = self::plain($row['question'] ?? '', self::FAQ_MAX_QUESTION);
            $answer = self::plain($row['answer'] ?? '', self::FAQ_MAX_ANSWER);
            if ($question !== '' && $answer !== '') {
                $out[] = [(int)($row['position'] ?? 0), $i, ['question' => $question, 'answer' => $answer]];
            }
        }
        usort($out, static fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        return array_slice(array_column($out, 2), 0, self::FAQ_MAX_ROWS);
    }

    /**
     * @param mixed $value
     * @param int $max
     * @return string
     */
    private static function plain($value, int $max): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = strip_tags(str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], (string)$value));
        // Control characters out (line breaks stay), no trailing spaces on a line, at most one empty line.
        $text = (string)preg_replace(['/[^\P{Cc}\n]/u', '/[ ]+\n/', '/\n{3,}/'], ['', "\n", "\n\n"], $text);
        return trim(mb_substr(trim($text), 0, $max));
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
