<?php
/**
 * SMCstylus_SeoLite – Title, description and robots on the storefront.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Observer;

use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\Resolver;

/**
 * Runs once the layout blocks exist, i.e. after Magento and the Blog have set their own title, description and robots,
 * so the SeoLite values always win and nothing is printed twice (everything goes through pageConfig).
 */
class ApplyPageSeo implements ObserverInterface
{
    private const SEARCH_ACTIONS = ['catalogsearch_result_index', 'catalogsearch_advanced_result'];
    /** Listing pages where the pagination rule applies. */
    private const LISTING_ACTIONS = [
        'catalog_category_view', 'catalogsearch_result_index', 'catalogsearch_advanced_result',
        'smcstylus_blog_post_index', 'smcstylus_blog_category_view', 'smcstylus_blog_tag_view',
        'smcstylus_blog_topic_view',
    ];

    /** @var Config */
    private Config $config;
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var Resolver */
    private Resolver $resolver;
    /** @var PageConfig */
    private PageConfig $pageConfig;
    /** @var RequestInterface */
    private RequestInterface $request;
    /** @var LayerResolver */
    private LayerResolver $layerResolver;

    /**
     * @param Config $config
     * @param CurrentPage $currentPage
     * @param Resolver $resolver
     * @param PageConfig $pageConfig
     * @param RequestInterface $request
     * @param LayerResolver $layerResolver
     */
    public function __construct(
        Config $config,
        CurrentPage $currentPage,
        Resolver $resolver,
        PageConfig $pageConfig,
        RequestInterface $request,
        LayerResolver $layerResolver
    ) {
        $this->config = $config;
        $this->currentPage = $currentPage;
        $this->resolver = $resolver;
        $this->pageConfig = $pageConfig;
        $this->request = $request;
        $this->layerResolver = $layerResolver;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        if (!$this->config->isEnabled()) {
            return;
        }
        $ctx = $this->currentPage->context();
        $robots = $ctx !== null ? $this->resolver->robots($ctx) : null;
        if ($ctx !== null) {
            $this->applyTitleAndDescription($ctx);
        }
        $robots = $this->applyRules($robots);
        if ($robots !== null) {
            $this->pageConfig->setRobots($robots);
        }
    }

    /**
     * Fallbacks only where the native field is empty (the Blog composes its own title, so it is left alone).
     *
     * @param \SMCstylus\SeoLite\Model\Resolver\Context $ctx
     * @return void
     */
    private function applyTitleAndDescription($ctx): void
    {
        $blog = str_starts_with($ctx->type, 'blog_');
        $entity = $ctx->entity;
        if (!$blog) {
            $title = $this->resolver->title($ctx);
            if ($title !== '') {
                $this->pageConfig->getTitle()->set($title);
            }
        }
        $native = $blog ? $this->pageConfig->getDescription() : trim((string)$entity->getData('meta_description'));
        if ($native === '') {
            $description = $this->resolver->description($ctx);
            if ($description !== '') {
                $this->pageConfig->setDescription($description);
            }
        }
    }

    /**
     * Settings rules: search, pagination and filtered URLs. Only the index part changes, follow is kept.
     *
     * @param string|null $robots resolved value, or null on pages without an entity
     * @return string|null
     */
    private function applyRules(?string $robots): ?string
    {
        $noindex = false;
        $action = (string)$this->request->getFullActionName();
        $query = $this->request->getQuery()->toArray();
        if (in_array($action, self::SEARCH_ACTIONS, true) && $this->config->robotsRule('search_noindex')) {
            $noindex = true;
        }
        $after = (int)$this->config->robotsRule('pagination_noindex_after');
        if ($after > 0 && in_array($action, self::LISTING_ACTIONS, true) && (int)($query['p'] ?? 0) > $after) {
            $noindex = true;
        }
        $extra = array_diff_key($query, ['p' => true]);
        if ($extra && $action === 'catalog_category_view' && $this->config->robotsRule('filtered_noindex')
            && array_intersect_key($extra, array_flip($this->filterParams()))) {
            $noindex = true;
        }
        if (!$noindex) {
            return $robots;
        }
        $follow = str_contains(strtoupper($robots ?? $this->pageConfig->getRobots()), 'NOFOLLOW') ? 'NOFOLLOW' : 'FOLLOW';
        return 'NOINDEX,' . $follow;
    }

    /**
     * Layered navigation request params: filterable attribute codes of the current layer plus price and cat.
     * Tracking and unknown params (utm_*, gclid, fbclid...) are not filters.
     *
     * @return string[]
     */
    private function filterParams(): array
    {
        $codes = ['price', 'cat'];
        try {
            foreach ($this->layerResolver->get()->getFilterableAttributes() as $attribute) {
                $codes[] = $attribute->getAttributeCode();
            }
        } catch (\Throwable $e) {
            // No layer on this page: only the fixed codes count.
            unset($e);
        }
        return $codes;
    }
}
