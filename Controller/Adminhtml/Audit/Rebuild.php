<?php
/**
 * SMCstylus_SeoLite – audit rebuild action.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Audit;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\Audit\Builder;

/**
 * POST only (the admin form key is checked by the framework), ACL SMCstylus_SeoLite::audit.
 */
class Rebuild extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::audit';

    /** @var Builder */
    private Builder $builder;
    /** @var JsonFactory */
    private JsonFactory $json;
    /** @var LoggerManager */
    private LoggerManager $loggers;

    /**
     * @param Context $context
     * @param Builder $builder
     * @param JsonFactory $json
     * @param LoggerManager $loggers
     */
    public function __construct(Context $context, Builder $builder, JsonFactory $json, LoggerManager $loggers)
    {
        parent::__construct($context);
        $this->builder = $builder;
        $this->json = $json;
        $this->loggers = $loggers;
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        try {
            $result = $this->builder->rebuild();
            if (!empty($result['running'])) {
                return $this->json->create()->setData(['ok' => false, 'error' => (string)__('A rebuild is already running.')]);
            }
            return $this->json->create()->setData(['ok' => true] + $result);
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_SeoLite')->error('Audit rebuild failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
            return $this->json->create()->setData(['ok' => false, 'error' => (string)__('The audit could not be rebuilt. See the SeoLite log.')]);
        }
    }
}
