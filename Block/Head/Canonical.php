<?php
/**
 * SMCstylus_SeoLite – The canonical link.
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
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\ListingQuery;
use SMCstylus\SeoLite\Model\Resolver;

/**
 * The only canonical of the page: the entity override when set, else the page without its query string, with ?p=N
 * kept on page N unless a filter is present (ListingQuery rule; with the setting off, unless any parameter is present).
 */
class Canonical extends AbstractBlock
{
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var Resolver */
    private Resolver $resolver;
    /** @var Config */
    private Config $config;
    /** @var ListingQuery */
    private ListingQuery $listingQuery;

    /**
     * @param Context $context
     * @param CurrentPage $currentPage
     * @param Resolver $resolver
     * @param Config $config
     * @param ListingQuery $listingQuery
     * @param array $data
     */
    public function __construct(
        Context $context,
        CurrentPage $currentPage,
        Resolver $resolver,
        Config $config,
        ListingQuery $listingQuery,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->listingQuery = $listingQuery;
        $this->currentPage = $currentPage;
        $this->resolver = $resolver;
    }

    /**
     * @return string
     */
    protected function _toHtml(): string
    {
        $ctx = $this->currentPage->context();
        $url = $ctx !== null ? $this->resolver->canonical($ctx) : null;
        if ($url === null) {
            $query = $this->getRequest()->getQuery()->toArray();
            // An empty _query does not drop the current query with _current, so the URL is cut at the question mark.
            $url = explode('?', $this->getUrl('*/*/*', ['_current' => true, '_use_rewrite' => true]), 2)[0];
            $q = $this->listingQuery->classify($query);
            $drop = $this->config->keepPageWithParams() ? $q['filtered'] : count(array_diff_key($query, ['p' => true])) > 0;
            if ($q['page'] > 0 && !$drop) {
                $url .= '?p=' . $q['page'];
            }
        }
        return '<link rel="canonical" href="' . $this->escapeUrl($url) . '" />' . "\n";
    }
}
