<?php
/**
 * SMCstylus_SeoLite – nightly audit rebuild.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Cron;

use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\Audit\Builder;

class AuditRebuild
{
    /** @var Builder */
    private Builder $builder;
    /** @var LoggerManager */
    private LoggerManager $loggers;

    /**
     * @param Builder $builder
     * @param LoggerManager $loggers
     */
    public function __construct(Builder $builder, LoggerManager $loggers)
    {
        $this->builder = $builder;
        $this->loggers = $loggers;
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        $logger = $this->loggers->getForModule('SMCstylus_SeoLite');
        try {
            $result = $this->builder->rebuild();
            $logger->info(empty($result['running']) ? 'Audit rebuilt' : 'Audit rebuild skipped, already running', $result);
        } catch (\Throwable $e) {
            $logger->error('Audit rebuild failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
        }
    }
}
