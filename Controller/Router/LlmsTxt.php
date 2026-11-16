<?php
/**
 * SMCstylus_SeoLite – router of /llms.txt.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Router;

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Controller\Llms\Index;
use SMCstylus\SeoLite\Model\Config;

/**
 * Matches exactly /llms.txt, only when the switch is on for the store view being browsed (each host answers with its
 * own store view's file). Off: falls through, the answer is the usual 404.
 */
class LlmsTxt implements RouterInterface
{
    public function __construct(
        private readonly ActionFactory $actionFactory,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param RequestInterface $request
     * @return ActionInterface|null
     */
    public function match(RequestInterface $request): ?ActionInterface
    {
        if (trim((string)$request->getPathInfo(), '/') !== 'llms.txt'
            || !$this->config->llmsOn((int)$this->storeManager->getStore()->getId())) {
            return null;
        }
        return $this->actionFactory->create(Index::class);
    }
}
