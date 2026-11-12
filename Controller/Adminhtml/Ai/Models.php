<?php
/**
 * SMCstylus_SeoLite – Admin endpoint behind the panel's AI card: the models of one provider.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Ai;

use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\Ai\Suggestions;

class Models extends AbstractAi
{
    /** @var Suggestions */
    private Suggestions $suggestions;
    /** @var LoggerManager */
    private LoggerManager $logger;

    /**
     * @param Context $context
     * @param JsonFactory $json
     * @param Manager $modules
     * @param Suggestions $suggestions
     * @param LoggerManager $logger
     */
    public function __construct(Context $context, JsonFactory $json, Manager $modules, Suggestions $suggestions, LoggerManager $logger)
    {
        parent::__construct($context, $json, $modules);
        $this->suggestions = $suggestions;
        $this->logger = $logger;
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $r = $this->getRequest();
        if (!$this->hostAllowed((string)$r->getParam('type'))) {
            return $this->refused();
        }
        try {
            return $this->json->create()->setData(['ok' => true, 'models' => $this->suggestions->models((string)$r->getParam('provider'))]);
        } catch (LocalizedException $e) {
            return $this->json->create()->setData(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // The class only: never the message.
            $this->logger->getForModule('SMCstylus_SeoLite')->error('SMCstylus_SeoLite AI models: ' . get_class($e));
            return $this->json->create()->setData(['ok' => false, 'error' => (string)__('The model list could not be loaded.')]);
        }
    }
}
