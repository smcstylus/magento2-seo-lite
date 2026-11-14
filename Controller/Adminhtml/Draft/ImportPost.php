<?php
/**
 * SMCstylus_SeoLite – AI drafts: reads a pasted or uploaded chat assistant answer into ready drafts.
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
use SMCstylus\SeoLite\Model\Ai\ManualDrafts;

/**
 * POST only (form key checked by the backend action). Nothing is applied: the drafts wait for review in the grid.
 */
class ImportPost extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::ai_drafts';
    public const MAX_BYTES = 5000000;
    /** Skipped items listed in the message; the rest are counted. */
    private const LISTED = 20;

    /**
     * @param Context $context
     * @param ManualDrafts $manual
     */
    public function __construct(Context $context, private readonly ManualDrafts $manual)
    {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Redirect
     */
    public function execute()
    {
        $raw = (string)$this->getRequest()->getPost('answer', '');
        $file = $this->getRequest()->getFiles('answer_file');
        $hasFile = is_array($file) && !empty($file['tmp_name']) && (int)($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_NO_FILE;
        $back = $this->resultRedirectFactory->create()->setPath('*/*/import');
        if (trim($raw) !== '' && $hasFile) {
            $this->messageManager->addErrorMessage(__('Paste the answer or choose a file, not both.'));
            return $back;
        }
        if ($hasFile) {
            if ((int)($file['error'] ?? 0) !== UPLOAD_ERR_OK || (int)$file['size'] > self::MAX_BYTES || !$this->isUpload((string)$file['tmp_name'])) {
                $this->messageManager->addErrorMessage(__('The file could not be read or is larger than 5 MB.'));
                return $back;
            }
            $raw = (string)file_get_contents((string)$file['tmp_name']);
        }
        if (trim($raw) === '' || strlen($raw) > self::MAX_BYTES) {
            $this->messageManager->addErrorMessage(__('Paste the answer or choose its file (at most 5 MB).'));
            return $back;
        }
        $user = (int)($this->_auth->getUser() ? $this->_auth->getUser()->getId() : 0);
        $result = $this->manual->import($raw, $user, (bool)$this->getRequest()->getPost('overwrite'));
        if ($result['imported']) {
            $this->messageManager->addSuccessMessage(__('%1 description draft(s) imported, ready for review.', $result['imported']));
        }
        if ($result['skipped']) {
            $listed = array_slice($result['skipped'], 0, self::LISTED);
            $more = count($result['skipped']) - count($listed);
            $this->messageManager->addWarningMessage(__('%1 item(s) skipped: %2', count($result['skipped']), implode('; ', $listed) . ($more ? " (+$more)" : '')));
        }
        return $this->resultRedirectFactory->create()->setPath($result['imported'] ? '*/*/index' : '*/*/import');
    }

    /**
     * @param string $path
     * @return bool whether $path is a file PHP received with this request
     */
    protected function isUpload(string $path): bool
    {
        return is_uploaded_file($path);
    }
}
