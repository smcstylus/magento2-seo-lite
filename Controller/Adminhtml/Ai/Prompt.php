<?php
/**
 * SMCstylus_SeoLite – Admin endpoint behind "Generate AI prompt" of the product panel: builds the prompt text for a
 * chat assistant (no AI call), or cleans the assistant's pasted answer for the form fields; saves nothing.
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
use SMCstylus\SeoLite\Model\Ai\DynamicValues;
use SMCstylus\SeoLite\Model\Ai\ManualDrafts;

class Prompt extends AbstractAi
{
    /** Longest pasted answer read. */
    private const ANSWER_MAX = 200000;

    /** @var ManualDrafts */
    private ManualDrafts $manual;
    /** @var LoggerManager */
    private LoggerManager $logger;
    /** @var DynamicValues */
    private DynamicValues $dynamicValues;

    /**
     * @param Context $context
     * @param JsonFactory $json
     * @param Manager $modules
     * @param ManualDrafts $manual
     * @param LoggerManager $logger
     * @param DynamicValues $dynamicValues
     */
    public function __construct(Context $context, JsonFactory $json, Manager $modules, ManualDrafts $manual, LoggerManager $logger, DynamicValues $dynamicValues)
    {
        parent::__construct($context, $json, $modules);
        $this->manual = $manual;
        $this->logger = $logger;
        $this->dynamicValues = $dynamicValues;
    }

    /**
     * With "answer": the cleaned values of the pasted answer; else the prompt of the chosen fields.
     *
     * @inheritdoc
     */
    public function execute()
    {
        if (!$this->hostAllowed('product')) {
            return $this->refused();
        }
        $r = $this->getRequest();
        $result = $this->json->create();
        $answer = (string)$r->getParam('answer');
        try {
            if ($answer !== '') {
                $values = ManualDrafts::answer(mb_substr($answer, 0, self::ANSWER_MAX));
                $converted = $this->dynamicValues->convert($values, max(0, (int)$r->getParam('id')), max(0, (int)$r->getParam('store')));
                return $result->setData($values
                    ? ['ok' => true, 'values' => $converted['values'], 'warnings' => $converted['warnings']]
                    : ['ok' => false, 'error' => (string)__('No JSON object with the asked keys was found in the answer.'), 'code' => 'bad_request']);
            }
            return $result->setData(['ok' => true, 'text' => $this->manual->productPrompt(
                max(0, (int)$r->getParam('id')),
                max(0, (int)$r->getParam('store')),
                array_map('strval', (array)$r->getParam('fields', [])),
                (string)($r->getParam('template_mode') ?: ($r->getParam('template') ? 'template' : 'none')),
                max(0, (int)$r->getParam('agent')),
                $this->currentTexts()
            )]);
        } catch (LocalizedException $e) {
            return $result->setData(['ok' => false, 'error' => $e->getMessage(), 'code' => 'bad_request']);
        } catch (\Throwable $e) {
            $this->logger->getForModule('SMCstylus_SeoLite')->error('SMCstylus_SeoLite AI prompt: ' . get_class($e));
            return $result->setData(['ok' => false, 'error' => (string)__('The prompt could not be built.'), 'code' => 'error']);
        }
    }
}
