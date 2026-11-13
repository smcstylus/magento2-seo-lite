<?php
/**
 * SMCstylus_SeoLite – daily 404 log cleanup.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Cron;

use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\NotFoundLog;

class NotFoundCleanup
{
    /** @var NotFoundLog */
    private NotFoundLog $log;
    /** @var LoggerManager */
    private LoggerManager $loggers;

    /**
     * @param NotFoundLog $log
     * @param LoggerManager $loggers
     */
    public function __construct(NotFoundLog $log, LoggerManager $loggers)
    {
        $this->log = $log;
        $this->loggers = $loggers;
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        $logger = $this->loggers->getForModule('SMCstylus_SeoLite');
        try {
            $deleted = $this->log->cleanup();
            if ($deleted > 0) {
                $logger->info('404 log cleaned', ['deleted' => $deleted]);
            }
        } catch (\Throwable $e) {
            $logger->error('404 log cleanup failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
        }
    }
}
