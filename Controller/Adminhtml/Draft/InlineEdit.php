<?php
/**
 * SMCstylus_SeoLite – AI drafts grid: inline edit of the draft text.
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
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\SeoLite\Model\Ai\DraftApplier;
use SMCstylus\SeoLite\Model\Ai\DraftQueue;

/**
 * POST (form key checked by the framework). Only the text of drafts still waiting for review (ready, failed) changes;
 * it is cleaned for its field like a generated one, so an approved edit is stored the same way.
 */
class InlineEdit extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::ai_drafts';

    /**
     * @param Context $context
     * @param JsonFactory $json
     * @param DraftQueue $queue
     */
    public function __construct(Context $context, private readonly JsonFactory $json, private readonly DraftQueue $queue)
    {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $items = $this->getRequest()->getParam('items', []);
        $messages = [];
        $rows = [];
        foreach ($this->queue->load(array_keys(is_array($items) ? $items : [])) as $row) {
            $rows[(int)$row['draft_id']] = $row;
        }
        foreach (is_array($items) ? $items : [] as $id => $item) {
            $row = $rows[(int)$id] ?? null;
            $text = is_array($item) && is_string($item['draft_value'] ?? null) ? $item['draft_value'] : null;
            if ($row === null || $text === null || !in_array($row['status'], ['ready', 'failed'], true)
                || !$this->queue->canEdit((string)$row['entity_type'])) {
                $messages[] = (string)__('Draft %1 cannot be edited now.', (int)$id);
                continue;
            }
            $value = DraftApplier::clean((string)$row['field'], $text);
            if ($value === '') {
                $messages[] = (string)__('Draft %1 is empty or not valid.', (int)$id);
                continue;
            }
            $this->queue->update([(int)$id], ['draft_value' => $value, 'status' => 'ready', 'error_code' => null], ['ready', 'failed']);
        }
        return $this->json->create()->setData(['messages' => $messages, 'error' => (bool)$messages]);
    }
}
