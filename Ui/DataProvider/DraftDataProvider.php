<?php
/**
 * SMCstylus_SeoLite – AI drafts grid data provider.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Ui\DataProvider;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\ReportingInterface;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Rows of the AI drafts grid. The draft text stays raw (the grid cell and the inline editor escape it); only the
 * "item" cell is HTML, built here from escaped strings: the entity name, an Open link and, for image alt drafts,
 * the image.
 */
class DraftDataProvider extends DataProvider
{
    private const ACL = 'SMCstylus_SeoLite::ai_drafts';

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
        private readonly StoreManagerInterface $storeManager,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $reporting, $searchCriteriaBuilder, $request, $filterBuilder, $meta, $data);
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
        $files = $this->files(array_column(array_filter($data['items'], static fn ($i) => $i['field'] === 'image_alt'), 'target_id'));
        $media = rtrim($this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/') . '/catalog/product';
        $e = $this->escaper;
        foreach ($data['items'] as &$item) {
            $html = '<div>' . $e->escapeHtml((string)$item['name']) . ' <span class="smc-draft-id">#' . (int)$item['entity_id'] . '</span></div>';
            $file = $files[(int)$item['target_id']] ?? '';
            if ($item['field'] === 'image_alt' && $file !== '') {
                $html .= '<img src="' . $e->escapeUrl($media . '/' . ltrim($file, '/')) . '" alt="" loading="lazy" class="smc-draft-img">';
            }
            $html .= '<div><a href="' . $e->escapeUrl($this->openUrl((string)$item['entity_type'], (int)$item['entity_id'], (int)$item['store_id']))
                . '" target="_blank" rel="noopener">' . $e->escapeHtml((string)__('Open')) . '</a></div>';
            $item['item'] = $html;
        }
        unset($item);
        return $data;
    }

    /**
     * @param array $valueIds
     * @return array<int,string> gallery value_id => file
     */
    private function files(array $valueIds): array
    {
        $valueIds = array_filter(array_map('intval', $valueIds));
        if (!$valueIds) {
            return [];
        }
        $db = $this->resource->getConnection();
        return array_map('strval', $db->fetchPairs($db->select()
            ->from($this->resource->getTableName('catalog_product_entity_media_gallery'), ['value_id', 'value'])
            ->where('value_id IN (?)', $valueIds)));
    }

    /**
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
