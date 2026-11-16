<?php
/**
 * SMCstylus_SeoLite – AI summary for the llms.txt settings.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Llms;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\MainCore\Model\Ai\AiException;
use SMCstylus\SeoLite\Model\Ai\Suggestions;
use SMCstylus\SeoLite\Model\LlmsTxt;

/**
 * Returns {ok, text}; nothing is saved (the settings page puts the text in the field, Save Config stores it).
 */
class Summary extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::settings_tools';

    public function __construct(
        Context $context,
        private readonly JsonFactory $json,
        private readonly Suggestions $suggestions,
        private readonly LlmsTxt $llmsTxt,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerManager $logger
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->json->create();
        $store = (int)$this->getRequest()->getParam('store');
        $sid = $store > 0 ? $store : (int)$this->storeManager->getDefaultStoreView()->getId();
        try {
            return $result->setData(['ok' => true, 'text' => $this->suggestions->llmsSummary($sid, $this->llmsTxt->build($sid))]);
        } catch (AiException $e) {
            return $result->setData(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // The class only: never the message, which could carry prompt or answer text.
            $this->logger->getForModule('SMCstylus_SeoLite')->error('SMCstylus_SeoLite llms summary: ' . get_class($e));
            return $result->setData(['ok' => false, 'error' => (string)__('The suggestions could not be generated.')]);
        }
    }
}
