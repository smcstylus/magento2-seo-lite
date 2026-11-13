<?php
/**
 * SMCstylus_SeoLite – 404 log grid actions.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Notfound;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Magento\Ui\Component\MassAction\Filter;
use SMCstylus\SeoLite\Model\NotFoundLog;

/**
 * POST only (the admin form key is checked by the framework). Param "do": redirect (with "target"; also needs
 * Magento_UrlRewrite::urlrewrite), ignore, delete.
 * The selection comes from the grid (selected ids, or all matching the filters).
 */
class Mass extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::not_found';

    /** @var Filter */
    private Filter $filter;
    /** @var SearchResult */
    private SearchResult $collection;
    /** @var NotFoundLog */
    private NotFoundLog $log;

    /**
     * @param Context $context
     * @param Filter $filter
     * @param SearchResult $collection the 404 log grid collection (etc/di.xml)
     * @param NotFoundLog $log
     */
    public function __construct(Context $context, Filter $filter, SearchResult $collection, NotFoundLog $log)
    {
        parent::__construct($context);
        $this->filter = $filter;
        $this->collection = $collection;
        $this->log = $log;
    }

    /**
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    public function execute()
    {
        try {
            $ids = array_map('intval', $this->filter->getCollection($this->collection)->getAllIds());
            switch ((string)$this->getRequest()->getParam('do')) {
                case 'redirect':
                    // A redirect is a URL rewrite: it also needs the URL rewrite rights.
                    if (!$this->_authorization->isAllowed('Magento_UrlRewrite::urlrewrite')) {
                        $this->messageManager->addErrorMessage(__('Creating redirects needs the URL Rewrites permission.'));
                        break;
                    }
                    $result = $this->log->redirect($ids, (string)$this->getRequest()->getParam('target'));
                    if ($result['done'] > 0) {
                        $this->messageManager->addSuccessMessage(__('%1 redirect(s) created.', $result['done']));
                    }
                    foreach ($result['errors'] as $error) {
                        $this->messageManager->addErrorMessage($error);
                    }
                    break;
                case 'ignore':
                    $this->messageManager->addSuccessMessage(__('%1 path(s) ignored.', $this->log->setState($ids, 'ignored')));
                    break;
                case 'delete':
                    $this->messageManager->addSuccessMessage(__('%1 path(s) deleted.', $this->log->delete($ids)));
                    break;
                default:
                    $this->messageManager->addErrorMessage(__('Unknown action.'));
            }
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
