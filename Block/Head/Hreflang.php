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
use SMCstylus\SeoLite\Model\ListingQuery;

/**
 * Replaces the theme block custom.hreflang. No query string except ?p=N on page N of a listing (none on filtered listings); nothing when fewer than two store views have the page.
 */
class Hreflang extends AbstractBlock
{
    private const LISTINGS = ['category', 'blog_category', 'blog_tag', 'blog_topic'];

    /** @var Config */
    private Config $config;
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var HreflangModel */
    private HreflangModel $hreflang;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ListingQuery */
    private ListingQuery $listingQuery;

    /**
     * @param Context $context
     * @param Config $config
     * @param CurrentPage $currentPage
     * @param HreflangModel $hreflang
     * @param StoreManagerInterface $storeManager
     * @param ListingQuery $listingQuery
     * @param array $data
     */
    public function __construct(
        Context $context,
        Config $config,
        CurrentPage $currentPage,
        HreflangModel $hreflang,
        StoreManagerInterface $storeManager,
        ListingQuery $listingQuery,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->currentPage = $currentPage;
        $this->hreflang = $hreflang;
        $this->storeManager = $storeManager;
        $this->listingQuery = $listingQuery;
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
        $page = 0;
        // Filtered listings get no hreflang: decided before any URL query runs.
        if (in_array($ctx->type, self::LISTINGS, true) && $this->config->hreflangPaginated($storeId)) {
            $q = $this->listingQuery->classify($this->getRequest()->getQuery()->toArray());
            if ($q['filtered']) {
                return '';
            }
            $page = $q['page'];
        }
        $urls = $this->getRequest()->getFullActionName() === 'cms_index_index'
            ? $this->hreflang->home($storeId)
            : $this->hreflang->forEntity($ctx->type, $ctx->id, $storeId);
        if ($page > 0) {
            $urls = array_map(static fn (string $u): string => $u . '?p=' . $page, $urls);
        }
        $html = '';
        foreach ($this->hreflang->alternates($urls, $storeId) as $lang => $url) {
            $html .= '<link rel="alternate" hreflang="' . $this->escapeHtmlAttr($lang) . '" href="' . $this->escapeUrl($url) . '" />' . "\n";
        }
        return $html;
    }
}
