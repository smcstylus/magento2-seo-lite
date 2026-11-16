<?php
/**
 * SMCstylus_SeoLite – Admin endpoint behind the panel's AI card: returns suggestions, saves nothing.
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
use SMCstylus\MainCore\Model\Ai\AiException;
use SMCstylus\SeoLite\Model\Ai\Suggestions;

class Generate extends AbstractAi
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
        $type = (string)$r->getParam('type');
        if (!$this->hostAllowed($type)) {
            return $this->refused();
        }
        $result = $this->json->create();
        try {
            return $result->setData(['ok' => true] + $this->suggestions->generate([
                'type' => $type,
                'id' => max(0, (int)$r->getParam('id')),
                'store' => max(0, (int)$r->getParam('store')),
                'action' => (string)$r->getParam('ai_action'),
                'provider' => (string)$r->getParam('provider'),
                'model' => (string)$r->getParam('model'),
                'reasoning' => (string)$r->getParam('reasoning'),
                'agent' => max(0, (int)$r->getParam('agent')),
                'name' => (string)$r->getParam('name'),
                'current' => (array)$r->getParam('current', []),
                'template' => (bool)$r->getParam('template'),
            ]));
        } catch (AiException $e) {
            return $result->setData(['ok' => false, 'error' => $e->getMessage(), 'code' => $e->errorCode]);
        } catch (LocalizedException $e) {
            return $result->setData(['ok' => false, 'error' => $e->getMessage(), 'code' => 'bad_request']);
        } catch (\Throwable $e) {
            // The class only: never the message, which could carry prompt or answer text.
            $this->logger->getForModule('SMCstylus_SeoLite')->error('SMCstylus_SeoLite AI: ' . get_class($e));
            return $result->setData(['ok' => false, 'error' => (string)__('The suggestions could not be generated.'), 'code' => 'error']);
        }
    }
}
