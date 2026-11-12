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
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\Resolver;

/**
 * The only canonical of the page: the entity override when set, else the page without its query string with the page
 * number kept when it is the only parameter (same rule as the theme block it replaces).
 */
class Canonical extends AbstractBlock
{
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var Resolver */
    private Resolver $resolver;

    /**
     * @param Context $context
     * @param CurrentPage $currentPage
     * @param Resolver $resolver
     * @param array $data
     */
    public function __construct(Context $context, CurrentPage $currentPage, Resolver $resolver, array $data = [])
    {
        parent::__construct($context, $data);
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
            $filters = array_diff_key($query, ['p' => true]);
            // An empty _query does not drop the current query with _current, so the URL is cut at the question mark.
            $url = explode('?', $this->getUrl('*/*/*', ['_current' => true, '_use_rewrite' => true]), 2)[0];
            $page = (int)($query['p'] ?? 0);
            if (!$filters && $page > 1) {
                $url .= '?p=' . $page;
            }
        }
        return '<link rel="canonical" href="' . $this->escapeUrl($url) . '" />' . "\n";
    }
}
