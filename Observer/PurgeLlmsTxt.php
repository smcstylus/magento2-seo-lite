<?php
/**
 * SMCstylus_SeoLite – purges the cached /llms.txt when its settings section is saved.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Observer;

use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Indexer\CacheContext;
use SMCstylus\SeoLite\Model\LlmsTxt;

/**
 * admin_system_config_changed_section_smc_seolite_tools: the full page cache / Varnish copies of every /llms.txt go.
 */
class PurgeLlmsTxt implements ObserverInterface
{
    public function __construct(private readonly ManagerInterface $eventManager)
    {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $context = new CacheContext();
        $context->registerTags([LlmsTxt::CACHE_TAG]);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $context]);
    }
}
