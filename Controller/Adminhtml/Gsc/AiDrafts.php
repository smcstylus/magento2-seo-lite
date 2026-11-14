<?php
/**
 * SMCstylus_SeoLite – Search Console grid action: queue AI drafts of the SEO title and meta description.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Gsc;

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
 * POST only, needs the Search Console and AI drafts resources. Each selected page linked to an entity queues one
 * meta_title + meta_description draft for its entity and store view (the drafts' prompt carries the page's real
 * search queries). Pages without an entity and entity types the admin may not save are skipped. No AI call here.
 */
class AiDrafts extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::search_console';

    /**
     * @param Context $context
     * @param Filter $filter
     * @param SearchResult $collection the Search Console grid collection (etc/di.xml)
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
     * @inheritdoc
     */
    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('SMCstylus_SeoLite::ai_drafts');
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
        $db = $this->resource->getConnection();
        $rows = $ids ? $db->fetchAll($db->select()->distinct()
            ->from($this->resource->getTableName('smcstylus_seolite_gsc'), ['entity_type', 'entity_id', 'store_id'])
            ->where('id IN (?)', $ids)->where('query = ?', '')) : [];
        $user = (int)($this->_auth->getUser() ? $this->_auth->getUser()->getId() : 0);
        $queued = $skipped = $unlinked = 0;
        foreach ($rows as $row) {
            if ((int)$row['entity_id'] <= 0) {
                $unlinked++;
                continue;
            }
            if (!$this->queue->canEdit((string)$row['entity_type'])) {
                $skipped++;
                continue;
            }
            $queued += $this->queue->add(
                (string)$row['entity_type'],
                (int)$row['entity_id'],
                (int)$row['store_id'],
                ['meta_title', 'meta_description'],
                $user
            );
        }
        $this->messageManager->addSuccessMessage(__('%1 AI draft(s) queued. They appear in SEO > AI drafts when generated.', $queued));
        if ($skipped) {
            $this->messageManager->addNoticeMessage(__('%1 row(s) skipped: you may not edit these items.', $skipped));
        }
        if ($unlinked) {
            $this->messageManager->addNoticeMessage(__('%1 page(s) skipped: not linked to a product, category or CMS page.', $unlinked));
        }
        return $redirect;
    }
}
