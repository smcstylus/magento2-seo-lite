<?php
/**
 * SMCstylus_SeoLite – Layout handle when enabled.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use SMCstylus\SeoLite\Model\Config;

/**
 * Adds the handle smc_seolite_enabled only when the store view has SeoLite on, so a disabled store keeps the theme's
 * layout untouched (the handle removes the theme canonical block and adds the SeoLite head blocks).
 */
class AddEnabledHandle implements ObserverInterface
{
    /** @var Config */
    private Config $config;

    /**
     * @param Config $config
     */
    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        if ($this->config->isEnabled()) {
            $observer->getEvent()->getData('layout')->getUpdate()->addHandle('smc_seolite_enabled');
        }
    }
}
