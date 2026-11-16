<?php
/**
 * SMCstylus_SeoLite – body of /llms.txt.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Llms;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\LlmsTxt;

/**
 * Built on request, text/markdown, cached for a day by the full page cache / Varnish (a renamed category shows the next
 * day). Tagged with LlmsTxt::CACHE_TAG: saving the settings purges it at once.
 */
class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly RawFactory $rawFactory,
        private readonly LlmsTxt $llmsTxt,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @return ResultInterface
     */
    public function execute(): ResultInterface
    {
        return $this->rawFactory->create()
            ->setHeader('Content-Type', 'text/markdown; charset=utf-8', true)
            ->setHeader('Cache-Control', 'public, max-age=86400, s-maxage=86400', true)
            ->setHeader('X-Magento-Tags', LlmsTxt::CACHE_TAG, true)
            ->setContents($this->llmsTxt->build((int)$this->storeManager->getStore()->getId()));
    }
}
