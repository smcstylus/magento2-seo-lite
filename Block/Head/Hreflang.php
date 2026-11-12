<?php
/**
 * SMCstylus_SeoLite – hreflang links.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Head;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\Hreflang as HreflangModel;

/**
 * Replaces the theme block custom.hreflang. No query string; nothing when fewer than two store views have the page.
 */
class Hreflang extends AbstractBlock
{
    /** @var Config */
    private Config $config;
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var HreflangModel */
    private HreflangModel $hreflang;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /**
     * @param Context $context
     * @param Config $config
     * @param CurrentPage $currentPage
     * @param HreflangModel $hreflang
     * @param StoreManagerInterface $storeManager
     * @param array $data
     */
    public function __construct(
        Context $context,
        Config $config,
        CurrentPage $currentPage,
        HreflangModel $hreflang,
        StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->currentPage = $currentPage;
        $this->hreflang = $hreflang;
        $this->storeManager = $storeManager;
    }

    /**
     * @return string
     */
    protected function _toHtml(): string
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        $ctx = $this->currentPage->context();
        if ($ctx === null || !$this->config->hreflangEnabled($storeId)) {
            return '';
        }
        $urls = $this->getRequest()->getFullActionName() === 'cms_index_index'
            ? $this->hreflang->home($storeId)
            : $this->hreflang->forEntity($ctx->type, $ctx->id, $storeId);
        $html = '';
        foreach ($this->hreflang->alternates($urls, $storeId) as $lang => $url) {
            $html .= '<link rel="alternate" hreflang="' . $this->escapeHtmlAttr($lang) . '" href="' . $this->escapeUrl($url) . '" />' . "\n";
        }
        return $html;
    }
}
