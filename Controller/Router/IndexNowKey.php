<?php
/**
 * SMCstylus_SeoLite – frontend router of the IndexNow key file.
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
use SMCstylus\SeoLite\Controller\IndexNow\Key;
use SMCstylus\SeoLite\Model\Config;

/**
 * Matches exactly /{key}.txt, and only when IndexNow is on for the store view being browsed. Any other .txt path
 * (and every path when the switch is off) falls through to the next router, so the answer is the usual 404.
 */
class IndexNowKey implements RouterInterface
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
        $path = trim((string)$request->getPathInfo(), '/');
        // Cheap shape test first: most requests end here without touching the config.
        if (!preg_match('/^([A-Za-z0-9-]{8,128})\.txt$/', $path, $m)) {
            return null;
        }
        $key = $this->config->indexNowKey();
        if ($key === '' || !hash_equals($key, $m[1]) || !$this->config->indexNowOn((int)$this->storeManager->getStore()->getId())) {
            return null;
        }
        return $this->actionFactory->create(Key::class);
    }
}
