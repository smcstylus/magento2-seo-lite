<?php
/**
 * SMCstylus_SeoLite – IndexNow key file action.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\IndexNow;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Controller\Result\RawFactory;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\Config\Backend\IndexNowKey;

/**
 * Body of /{key}.txt: the key and nothing else, text/plain, cacheable for an hour (a changed key makes the old URL a
 * 404 once the copies expire; the stale copies are harmless). Tagged, so a settings change purges it at once.
 */
class Key implements HttpGetActionInterface
{
    public function __construct(private readonly RawFactory $rawFactory, private readonly Config $config)
    {
    }

    /**
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        return $this->rawFactory->create()
            ->setHeader('Content-Type', 'text/plain; charset=utf-8', true)
            ->setHeader('Cache-Control', 'public, max-age=3600, s-maxage=3600', true)
            ->setHeader('X-Magento-Tags', IndexNowKey::CACHE_TAG, true)
            ->setContents($this->config->indexNowKey());
    }
}
