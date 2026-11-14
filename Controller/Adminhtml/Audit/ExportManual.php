<?php
/**
 * SMCstylus_SeoLite – Audit grid action: download a description request for a chat assistant (manual AI path).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Audit;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Magento\Ui\Component\MassAction\Filter;
use SMCstylus\SeoLite\Model\Ai\DraftQueue;
use SMCstylus\SeoLite\Model\Ai\ManualDrafts;

/**
 * POST only. The selected product and category rows of ONE store view become a Markdown file (ManualDrafts::export()).
 * Rows the admin may not edit are left out, as for the automatic drafts.
 */
class ExportManual extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::ai_drafts';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param SearchResult $collection the audit grid collection (etc/di.xml)
     * @param ManualDrafts $manual
     * @param DraftQueue $queue
     * @param ResourceConnection $resource
     * @param FileFactory $fileFactory
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly SearchResult $collection,
        private readonly ManualDrafts $manual,
        private readonly DraftQueue $queue,
        private readonly ResourceConnection $resource,
        private readonly FileFactory $fileFactory
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\App\ResponseInterface|\Magento\Framework\Controller\Result\Redirect
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/index');
        try {
            $ids = array_map('intval', $this->filter->getCollection($this->collection)->getAllIds());
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect;
        }
        $db = $this->resource->getConnection();
        $rows = $ids ? $db->fetchAll($db->select()
            ->from($this->resource->getTableName('smcstylus_seolite_audit'), ['entity_type', 'entity_id', 'store_id'])
            ->where('audit_id IN (?)', $ids)->where('entity_type IN (?)', ManualDrafts::TYPES)) : [];
        $rows = array_values(array_filter($rows, fn ($r) => $this->queue->canEdit((string)$r['entity_type'])));
        $stores = array_unique(array_map(static fn ($r) => (int)$r['store_id'], $rows));
        if (count($stores) !== 1 || reset($stores) === 0) {
            $this->messageManager->addErrorMessage(__('Select products or categories of one store view (filter the grid by store view first).'));
            return $redirect;
        }
        if (count($rows) > ManualDrafts::MAX_ITEMS) {
            $this->messageManager->addErrorMessage(__('Select at most %1 items per export; export the rest in another batch.', ManualDrafts::MAX_ITEMS));
            return $redirect;
        }
        $store = (int)reset($stores);
        $export = $this->manual->export(array_map(static fn ($r) => [(string)$r['entity_type'], (int)$r['entity_id']], $rows), $store);
        if (!$export['count']) {
            $this->messageManager->addErrorMessage(__('Nothing to export.'));
            return $redirect;
        }
        return $this->fileFactory->create(
            'descriptions-store' . $store . '-' . date('Ymd-His') . '.md',
            // Written to var/ for the download, then removed.
            ['type' => 'string', 'value' => $export['text'], 'rm' => true],
            DirectoryList::VAR_DIR,
            'text/markdown; charset=UTF-8'
        );
    }
}
