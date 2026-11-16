<?php
/**
 * SMCstylus_SeoLite – JSON-LD: one @graph per page.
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
use SMCstylus\SeoLite\Block\Faq;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\Resolver;
use SMCstylus\SeoLite\Model\Schema\BlogPostingBuilder;
use SMCstylus\SeoLite\Model\Schema\BreadcrumbBuilder;
use SMCstylus\SeoLite\Model\Schema\Graph;
use SMCstylus\SeoLite\Model\Schema\OrganizationBuilder;
use SMCstylus\SeoLite\Model\Schema\ProductBuilder;
use SMCstylus\SeoLite\Model\Schema\WebSiteBuilder;

/**
 * One @graph per page. Organization and WebSite on the home page (full) and, with "Site-wide", on every other page
 * (compact Organization); Product on product pages; BlogPosting on Blog
 * posts; BreadcrumbList on every page that has a trail (not on the home page); FAQPage from the product's or category's
 * own questions while the FAQ block is on the page (never from the general CMS block; inside that block, display modes
 * "prepend"/"replace", the FAQPage is in the body instead).
 */
class JsonLd extends AbstractBlock
{
    /** @var Config */
    private Config $config;
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var Resolver */
    private Resolver $resolver;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var Graph */
    private Graph $graph;
    /** @var OrganizationBuilder */
    private OrganizationBuilder $organization;
    /** @var WebSiteBuilder */
    private WebSiteBuilder $website;
    /** @var ProductBuilder */
    private ProductBuilder $product;
    /** @var BlogPostingBuilder */
    private BlogPostingBuilder $blogPosting;
    /** @var BreadcrumbBuilder */
    private BreadcrumbBuilder $breadcrumb;

    /**
     * @param Context $context
     * @param Config $config
     * @param CurrentPage $currentPage
     * @param Resolver $resolver
     * @param StoreManagerInterface $storeManager
     * @param Graph $graph
     * @param OrganizationBuilder $organization
     * @param WebSiteBuilder $website
     * @param ProductBuilder $product
     * @param BlogPostingBuilder $blogPosting
     * @param BreadcrumbBuilder $breadcrumb
     * @param array $data
     */
    public function __construct(
        Context $context,
        Config $config,
        CurrentPage $currentPage,
        Resolver $resolver,
        StoreManagerInterface $storeManager,
        Graph $graph,
        OrganizationBuilder $organization,
        WebSiteBuilder $website,
        ProductBuilder $product,
        BlogPostingBuilder $blogPosting,
        BreadcrumbBuilder $breadcrumb,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->currentPage = $currentPage;
        $this->resolver = $resolver;
        $this->storeManager = $storeManager;
        $this->graph = $graph;
        $this->organization = $organization;
        $this->website = $website;
        $this->product = $product;
        $this->blogPosting = $blogPosting;
        $this->breadcrumb = $breadcrumb;
    }

    /**
     * @return string
     */
    protected function _toHtml(): string
    {
        $sid = (int)$this->storeManager->getStore()->getId();
        $home = $this->getRequest()->getFullActionName() === 'cms_index_index';
        if ($home || $this->config->schemaSiteWide($sid)) {
            if ($this->config->schemaOn('organization', $sid)) {
                // Full (address, contact, return and shipping policies) on the home page only.
                $this->graph->add($this->organization->build(!$home));
            }
            if ($this->config->schemaOn('website', $sid)) {
                $this->graph->add($this->website->build());
            }
        }
        $ctx = $this->currentPage->context();
        if ($ctx !== null && $ctx->type === 'product' && $this->config->schemaOn('product', $sid)) {
            // Same URL as the canonical tag (Block\Head\Canonical): the override, else the current rewrite.
            $url = $this->resolver->canonical($ctx)
                ?? explode('?', $this->getUrl('*/*/*', ['_current' => true, '_use_rewrite' => true]), 2)[0];
            // null = nothing Google accepts (no offer, no rating): no node, so the theme's Product is not stripped either.
            if (($node = $this->product->build($ctx->entity, $url, $this->getLayout())) !== null) {
                $this->graph->add($node);
            }
        }
        if ($ctx !== null && $ctx->type === 'blog_post' && $this->config->blogPosting($sid)) {
            $this->graph->add($this->blogPosting->build($ctx));
        }
        // The head renders before the body: the block's request-cached data, read while the block is still in the layout
        // (a tab manager that drops the tab removes it). Inside the general CMS block (display modes "prepend"/"replace")
        // it gives none: the FAQPage goes in the body where the questions are put (Plugin\Cms\FaqIntoGeneralBlock).
        $faq = $this->getLayout()->getBlock('smcstylus.seolite.faq');
        if ($faq instanceof Faq && $this->config->schemaOn('faq_page', $sid) && ($rows = $faq->faqPageQuestions()) !== []) {
            $this->graph->add(Faq::faqPageNode($rows));
        }
        if ($this->config->schemaOn('breadcrumb', $sid) && ($trail = $this->breadcrumb->build()) !== null) {
            $this->graph->add($trail);
        }
        // Anything that references the Organization needs it in the page: a compact node outside the home page.
        if ($this->graph->isReferenced('organization') && !$this->graph->has('organization')) {
            $this->graph->add($this->organization->build(true));
        }
        return $this->graph->render();
    }
}
