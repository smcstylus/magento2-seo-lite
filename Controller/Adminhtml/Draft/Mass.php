<?php
/**
 * SMCstylus_SeoLite – AI drafts grid actions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Draft;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Magento\Ui\Component\MassAction\Filter;
use SMCstylus\SeoLite\Model\Ai\DraftApplier;
use SMCstylus\SeoLite\Model\Ai\DraftQueue;

/**
 * POST only. Param "do": approve (writes ready drafts to their entities), reject, retry, delete. Every action skips
 * drafts of entity types the admin may not save; nothing else ever writes a draft to an entity.
 */
class Mass extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::ai_drafts';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param SearchResult $collection the AI drafts grid collection (etc/di.xml)
     * @param DraftQueue $queue
     * @param DraftApplier $applier
     */
    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly SearchResult $collection,
        private readonly DraftQueue $queue,
        private readonly DraftApplier $applier
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    public function execute()
    {
        try {
            $ids = array_map('intval', $this->filter->getCollection($this->collection)->getAllIds());
            switch ((string)$this->getRequest()->getParam('do')) {
                case 'approve':
                    $this->approve($ids);
                    break;
                case 'reject':
                    $this->messageManager->addSuccessMessage(__('%1 draft(s) rejected.', $this->queue->reject($this->editable($ids))));
                    break;
                case 'retry':
                    $this->messageManager->addSuccessMessage(__('%1 draft(s) queued again.', $this->queue->retry($this->editable($ids))));
                    break;
                case 'delete':
                    $this->messageManager->addSuccessMessage(__('%1 draft(s) deleted.', $this->queue->delete($this->editable($ids))));
                    break;
                default:
                    $this->messageManager->addErrorMessage(__('Unknown action.'));
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }

    /**
     * Drafts of entity types the admin may not save are left out of every action (with a notice).
     *
     * @param int[] $ids
     * @return int[]
     */
    private function editable(array $ids): array
    {
        $allowed = $this->queue->editable($ids);
        if (count($allowed) < count($ids)) {
            $this->messageManager->addNoticeMessage(__('%1 draft(s) skipped: you may not edit these items.', count($ids) - count($allowed)));
        }
        return $allowed;
    }

    /**
     * @param int[] $ids
     * @return void
     */
    private function approve(array $ids): void
    {
        $done = 0;
        $skipped = 0;
        $errors = [];
        foreach ($this->queue->load($ids) as $row) {
            if ($row['status'] !== 'ready' || !$this->queue->canEdit((string)$row['entity_type'])) {
                $skipped++;
                continue;
            }
            try {
                $this->applier->apply($row);
                $done += $this->queue->update([(int)$row['draft_id']], ['status' => 'applied'], ['ready']);
            } catch (\Exception $e) {
                $errors[] = $e instanceof LocalizedException ? $e->getMessage() : (string)__('Draft %1 could not be saved.', (int)$row['draft_id']);
            }
        }
        $this->messageManager->addSuccessMessage(__('%1 draft(s) approved and saved.', $done));
        if ($skipped) {
            $this->messageManager->addNoticeMessage(__('%1 draft(s) skipped: not ready, or you may not edit these items.', $skipped));
        }
        foreach (array_slice($errors, 0, 10) as $error) {
            $this->messageManager->addErrorMessage($error);
        }
    }
}
