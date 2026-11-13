<?php
/**
 * SMCstylus_SeoLite – IndexNow cron.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Cron;

use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\IndexNow\Sender;

class IndexNowSend
{
    public function __construct(private readonly Sender $sender, private readonly LoggerManager $loggers)
    {
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        try {
            $this->sender->run();
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_SeoLite')->error('IndexNow send failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
        }
    }
}
