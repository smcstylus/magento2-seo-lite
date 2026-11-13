<?php
/**
 * SMCstylus_SeoLite – Search Console grid data provider.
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
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Config;

/**
 * One row per page (the page totals, query = ''), only of store views whose Search Console switch is on (rows of a
 * store view switched off stay in the table until the next pull, but are not shown). The page cell is HTML built from escaped strings: the URL as a link
 * and a <details> with the page's top queries; "opportunity" is a virtual filter (position 5 to 20, CTR below the
 * setting).
 */
class GscDataProvider extends DataProvider
{
    private const ACL = 'SMCstylus_SeoLite::search_console';
    /** @var bool page-total and store filters already added */
    private bool $scoped = false;

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param ReportingInterface $reporting
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param RequestInterface $request
     * @param FilterBuilder $filterBuilder
     * @param AuthorizationInterface $authorization
     * @param BackendUrl $backendUrl
     * @param Escaper $escaper
     * @param ResourceConnection $resource
     * @param Config $config
     * @param StoreManagerInterface $storeManager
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
        private readonly AuthorizationInterface $authorization,
        private readonly BackendUrl $backendUrl,
        private readonly Escaper $escaper,
        private readonly ResourceConnection $resource,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $reporting, $searchCriteriaBuilder, $request, $filterBuilder, $meta, $data);
    }

    /**
     * @inheritdoc
     */
    public function addFilter(Filter $filter)
    {
        if ($filter->getField() !== 'opportunity') {
            parent::addFilter($filter);
            return;
        }
        if ((string)$filter->getValue() !== '1') {
            return;
        }
        foreach ([['position', 5, 'gteq'], ['position', 20, 'lteq'], ['ctr', $this->config->opportunityCtr(), 'lt']] as [$field, $value, $type]) {
            parent::addFilter($this->filterBuilder->setField($field)->setValue($value)->setConditionType($type)->create());
        }
    }

    /**
     * Page totals only, for the grid and for the mass action's "select all" alike.
     *
     * @inheritdoc
     */
    public function getSearchResult()
    {
        // Added once: a second call on the same provider must not stack the same filters again.
        if (!$this->scoped) {
            $this->scoped = true;
            parent::addFilter($this->filterBuilder->setField('query')->setValue('')->setConditionType('eq')->create());
            $on = [0]; // no store view on: matches nothing (store 0 is never pulled)
            foreach ($this->storeManager->getStores() as $store) {
                if ($this->config->searchConsoleOn((int)$store->getId())) {
                    $on[] = (int)$store->getId();
                }
            }
            parent::addFilter($this->filterBuilder->setField('store_id')->setValue($on)->setConditionType('in')->create());
        }
        return parent::getSearchResult();
    }

    /**
     * mui/index/render feeds the grid too, so the ACL is checked here as well.
     *
     * @inheritdoc
     */
    public function getData()
    {
        if (!$this->authorization->isAllowed(self::ACL)) {
            return ['totalRecords' => 0, 'items' => []];
        }
        $data = parent::getData();
        $queries = $this->queries($data['items']);
        $ctrMax = $this->config->opportunityCtr();
        $e = $this->escaper;
        foreach ($data['items'] as &$item) {
            $url = (string)$item['page_url'];
            $pos = (float)$item['position'];
            $html = '<div class="smc-gsc-url"><a href="' . $e->escapeUrl($url) . '" target="_blank" rel="noopener noreferrer">'
                . $e->escapeHtml($url) . '</a>';
            if ($pos >= 5 && $pos <= 20 && (float)$item['ctr'] < $ctrMax) {
                $html .= ' <span class="pill a">' . $e->escapeHtml((string)__('Opportunity')) . '</span>';
            }
            $html .= '</div>';
            $top = $queries[$item['store_id'] . '|' . $item['url_hash']] ?? [];
            if ($top) {
                $html .= '<details class="smc-gsc-queries"><summary>' . $e->escapeHtml((string)__('Top queries (%1)', count($top))) . '</summary><ol>';
                foreach ($top as $q) {
                    $html .= '<li>' . $e->escapeHtml($q['query']) . ' <span class="sub">'
                        . $e->escapeHtml((string)__('%1 clicks, %2 impressions, position %3', (int)$q['clicks'], (int)$q['impressions'], round((float)$q['position'], 1)))
                        . '</span></li>';
                }
                $html .= '</ol></details>';
            }
            $item['page_url'] = $html;
            $item['ctr'] = number_format((float)$item['ctr'] * 100, 2) . ' %';
            $item['position'] = number_format($pos, 1);
            $item['actions'] = (int)$item['entity_id'] > 0
                ? '<a href="' . $e->escapeUrl($this->editUrl((string)$item['entity_type'], (int)$item['entity_id'], (int)$item['store_id']))
                    . '" target="_blank" rel="noopener">' . $e->escapeHtml((string)__('Edit')) . '</a>'
                : '';
        }
        unset($item);
        return $data;
    }

    /**
     * @param array $items page rows
     * @return array<string,list<array<string,string>>> "store|url_hash" => top queries by clicks
     */
    private function queries(array $items): array
    {
        $keys = [];
        foreach ($items as $item) {
            $keys[(int)$item['store_id']][] = (string)$item['url_hash'];
        }
        $db = $this->resource->getConnection();
        $out = [];
        foreach ($keys as $sid => $hashes) {
            $rows = $db->fetchAll($db->select()
                ->from($this->resource->getTableName('smcstylus_seolite_gsc'), ['url_hash', 'query', 'clicks', 'impressions', 'position'])
                ->where('store_id = ?', $sid)->where('url_hash IN (?)', $hashes)->where('query <> ?', '')
                ->order(['clicks DESC', 'impressions DESC']));
            foreach ($rows as $r) {
                $out[$sid . '|' . $r['url_hash']][] = $r;
            }
        }
        return $out;
    }

    /**
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return string
     */
    private function editUrl(string $type, int $id, int $storeId): string
    {
        return match ($type) {
            'product' => $this->backendUrl->getUrl('catalog/product/edit', ['id' => $id, 'store' => $storeId]),
            'category' => $this->backendUrl->getUrl('catalog/category/edit', ['id' => $id, 'store' => $storeId]),
            default => $this->backendUrl->getUrl('cms/page/edit', ['page_id' => $id]),
        };
    }
}
