<?php
/**
 * SMCstylus_SeoLite – audit grid data provider.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Ui\DataProvider;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\Api\Filter;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\ReportingInterface;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Escaper;
use Magento\Framework\FlagManager;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use SMCstylus\SeoLite\Model\Audit\Builder;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Ui\Audit\Options;

/**
 * Rows of the audit grid. The "problems" column holds a comma set, so its select filter matches with FIND_IN_SET.
 * Every cell that is rendered as HTML (problems, value, Open link) is built here from fixed labels, numbers and
 * escaped strings; the entity text itself only ever reaches the page through escapeHtml.
 */
class AuditDataProvider extends DataProvider
{
    private const ACL = 'SMCstylus_SeoLite::audit';
    private const SEVERITY = [
        'missing_title' => 'r', 'missing_description' => 'r', 'missing_translation' => 'r',
        'title_too_long' => 'a', 'description_too_long' => 'a', 'duplicate_title' => 'a', 'duplicate_description' => 'a',
        'noindex' => 'n', 'content_too_short' => 'a', 'short_description_too_short' => 'a', 'duplicate_content' => 'a', 'image_no_label' => 'n',
    ];

    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var BackendUrl */
    private BackendUrl $backendUrl;
    /** @var Escaper */
    private Escaper $escaper;
    /** @var FlagManager */
    private FlagManager $flags;
    /** @var AuthorizationInterface */
    private AuthorizationInterface $authorization;
    /** @var Config */
    private Config $config;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param ReportingInterface $reporting
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param RequestInterface $request
     * @param FilterBuilder $filterBuilder
     * @param ResourceConnection $resource
     * @param BackendUrl $backendUrl
     * @param Escaper $escaper
     * @param FlagManager $flags
     * @param AuthorizationInterface $authorization
     * @param Config $config
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        string $name,
        string $primaryFieldName,
        string $requestFieldName,
        ReportingInterface $reporting,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        RequestInterface $request,
        FilterBuilder $filterBuilder,
        ResourceConnection $resource,
        BackendUrl $backendUrl,
        Escaper $escaper,
        FlagManager $flags,
        AuthorizationInterface $authorization,
        Config $config,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $reporting, $searchCriteriaBuilder, $request, $filterBuilder, $meta, $data);
        $this->resource = $resource;
        $this->backendUrl = $backendUrl;
        $this->escaper = $escaper;
        $this->flags = $flags;
        $this->authorization = $authorization;
        $this->config = $config;
    }

    /**
     * @inheritdoc
     */
    public function addFilter(Filter $filter)
    {
        if ($filter->getField() === 'problems') {
            $filter->setConditionType('finset');
        }
        parent::addFilter($filter);
    }

    /**
     * mui/index/render feeds the grid too, so the ACL is checked here as well.
     *
     * @inheritdoc
     */
    public function getData()
    {
        if (!$this->authorization->isAllowed(self::ACL)) {
            return ['totalRecords' => 0, 'items' => [], 'totals' => $this->totals()];
        }
        $data = parent::getData();
        foreach ($data['items'] as &$item) {
            $item = $this->format($item);
        }
        unset($item);
        $data['totals'] = $this->totals();
        return $data;
    }

    /**
     * Counts over the whole table (not the filtered set), plus the last rebuild.
     *
     * @return array<string,mixed>
     */
    private function totals(): array
    {
        $db = $this->resource->getConnection();
        $codes = array_merge(Builder::PROBLEMS, $this->config->auditCodes());
        $cols = ['total' => 'COUNT(*)'];
        foreach ($codes as $code) {
            $cols[$code] = 'COALESCE(SUM(' . $db->quoteInto('FIND_IN_SET(?, problems) > 0', $code) . '), 0)';
        }
        $row = $db->fetchRow($db->select()->from($this->resource->getTableName('smcstylus_seolite_audit'), $cols)) ?: [];
        $last = $this->flags->getFlagData(Builder::FLAG);
        $out = ['problems' => [], 'chips' => [], 'last' => is_array($last) ? $last : null];
        // The chips are the active checks: label, severity and count, so the page has no list of its own.
        foreach ($codes as $code) {
            $out['problems'][$code] = (int)($row[$code] ?? 0);
            $out['chips'][] = [
                'code' => $code, 'label' => (string)__(Options::PROBLEM_LABELS[$code] ?? $code),
                'cls' => self::SEVERITY[$code] ?? 'n', 'count' => $out['problems'][$code],
            ];
        }
        return $out;
    }

    /**
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    private function format(array $item): array
    {
        $e = $this->escaper;
        $pills = '';
        foreach (explode(',', (string)$item['problems']) as $code) {
            $pills .= '<span class="pill ' . (self::SEVERITY[$code] ?? 'n') . '">' . $e->escapeHtml($this->pillLabel($code, $item)) . '</span>';
        }
        $item['problems'] = '<div class="smc-audit-pills">' . $pills . '</div>';
        $value = (string)$item['title'] !== ''
            ? '<div class="smc-audit-val">' . $e->escapeHtml($item['title']) . '</div>'
            : '<div class="smc-audit-val empty-v">' . $e->escapeHtml((string)__('(empty)')) . '</div>';
        if ((string)$item['description'] !== '') {
            $value .= '<div class="smc-audit-val sub">' . $e->escapeHtml($item['description']) . '</div>';
        }
        if ((int)($item['approx'] ?? 0) === 1) {
            $value .= '<span class="smc-audit-approx">' . $e->escapeHtml((string)__('approx. (a template uses {price}, length and duplicates not checked)')) . '</span>';
        }
        $item['value'] = $value;
        $url = $this->openUrl((string)$item['entity_type'], (int)$item['entity_id'], (int)$item['store_id']);
        $item['actions'] = '<a href="' . $e->escapeUrl($url) . '" target="_blank" rel="noopener">' . $e->escapeHtml((string)__('Open')) . '</a>';
        return $item;
    }

    /**
     * @param string $code
     * @param array<string,mixed> $item
     * @return string
     */
    private function pillLabel(string $code, array $item): string
    {
        return match ($code) {
            'missing_title' => (string)__('Missing title'),
            'missing_description' => (string)__('Missing description'),
            'title_too_long' => (string)__('Title %1 / %2', (int)$item['title_len'], Builder::TITLE_MAX),
            'description_too_long' => (string)__('Desc. %1 / %2', (int)$item['desc_len'], Builder::DESCRIPTION_MAX),
            'duplicate_title' => (string)__('Duplicate title (%1)', (int)$item['dup_title']),
            'duplicate_description' => (string)__('Duplicate description (%1)', (int)$item['dup_desc']),
            'noindex' => (string)__('Noindex'),
            'missing_translation' => (string)__('Missing in %1', strtoupper((string)$item['missing_in'])),
            'content_too_short' => (int)$item['content_words'] === 1 ? (string)__('Content %1 word', 1)
                : (string)__('Content %1 words', (int)$item['content_words']),
            'short_description_too_short' => (int)$item['short_words'] === 1 ? (string)__('Short description %1 word', 1)
                : (string)__('Short description %1 words', (int)$item['short_words']),
            'duplicate_content' => (string)__('Duplicate content (%1)', (int)$item['dup_content']),
            'image_no_label' => (string)__('Images without label %1/%2', (int)$item['images_unlabeled'], (int)$item['images_total']),
            default => $code,
        };
    }

    /**
     * Edit page of the entity in the store view's scope (CMS pages and Blog posts are not store scoped).
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return string
     */
    private function openUrl(string $type, int $id, int $storeId): string
    {
        return match ($type) {
            'product' => $this->backendUrl->getUrl('catalog/product/edit', ['id' => $id, 'store' => $storeId]),
            'category' => $this->backendUrl->getUrl('catalog/category/edit', ['id' => $id, 'store' => $storeId]),
            'cms_page' => $this->backendUrl->getUrl('cms/page/edit', ['page_id' => $id]),
            default => $this->backendUrl->getUrl('smcstylus_blog/post/edit', ['id' => $id]),
        };
    }
}
