<?php
/**
 * SMCstylus_SeoLite – AI drafts page.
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
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Result\PageFactory;
use SMCstylus\SeoLite\Model\Ai\DraftQueue;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::ai_drafts';

    /**
     * @param Context $context
     * @param PageFactory $pageFactory
     * @param DraftQueue $queue
     * @param TimezoneInterface $timezone
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly DraftQueue $queue,
        private readonly TimezoneInterface $timezone
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\View\Result\Page
     */
    public function execute()
    {
        $until = $this->queue->pausedUntil();
        if ($until) {
            $this->messageManager->addWarningMessage(__(
                'Paused by the AI provider (too many requests) until %1. The queued drafts are sent after that, with no attempt lost.',
                $this->timezone->formatDateTime(new \DateTime('@' . $until), \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT)
            ));
        }
        $page = $this->pageFactory->create();
        $page->setActiveMenu('SMCstylus_SeoLite::ai_drafts');
        $page->getConfig()->getTitle()->prepend(__('AI drafts'));
        return $page;
    }
}
