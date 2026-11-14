<?php
/**
 * SMCstylus_SeoLite – Audit grid action: queue AI drafts for the selected rows.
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
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Magento\Ui\Component\MassAction\Filter;
use SMCstylus\SeoLite\Model\Ai\DraftQueue;
use SMCstylus\SeoLite\Model\Config;

/**
 * POST only. Each selected audit row becomes queued drafts: its problems mapped to fields (DraftQueue::PROBLEM_FIELDS),
 * or the FAQ with fields=faq. Rows of entity types the admin may not edit are skipped. No AI call here.
 */
class AiDrafts extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::ai_drafts';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param SearchResult $collection the audit grid collection (etc/di.xml)
     * @param DraftQueue $queue
     * @param Config $config
     * @param ResourceConnection $resource
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly SearchResult $collection,
        private readonly DraftQueue $queue,
        private readonly Config $config,
        private readonly ResourceConnection $resource
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    public function execute()
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('*/*/index');
        if (!$this->config->aiBulkOn()) {
            $this->messageManager->addErrorMessage(__('AI drafts are switched off (Settings > SEO — AI & templates > AI drafts).'));
            return $redirect;
        }
        try {
            $ids = array_map('intval', $this->filter->getCollection($this->collection)->getAllIds());
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            return $redirect;
        }
        $faq = $this->getRequest()->getParam('fields') === 'faq';
        $db = $this->resource->getConnection();
        $rows = $ids ? $db->fetchAll($db->select()
            ->from($this->resource->getTableName('smcstylus_seolite_audit'), ['entity_type', 'entity_id', 'store_id', 'name', 'problems'])
            ->where('audit_id IN (?)', $ids)) : [];
        $user = (int)($this->_auth->getUser() ? $this->_auth->getUser()->getId() : 0);
        $queued = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            if (!$this->queue->canEdit((string)$row['entity_type'])) {
                $skipped++;
                continue;
            }
            $fields = $faq ? ['faq'] : array_values(array_intersect_key(
                DraftQueue::PROBLEM_FIELDS,
                array_flip(explode(',', (string)$row['problems']))
            ));
            $queued += $this->queue->add((string)$row['entity_type'], (int)$row['entity_id'], (int)$row['store_id'], $fields, $user, (string)$row['name']);
        }
        $this->messageManager->addSuccessMessage(__('%1 AI draft(s) queued. They appear in SEO > AI drafts when generated.', $queued));
        if ($skipped) {
            $this->messageManager->addNoticeMessage(__('%1 row(s) skipped: you may not edit these items.', $skipped));
        }
        return $redirect;
    }
}
