<?php
/**
 * SMCstylus_SeoLite – BreadcrumbList node built from real data.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Schema;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\CurrentPage;

/**
 * Home -> ... -> current page, with public URLs only (rewrites, Blog URL helper); never read from the layout block,
 * so it does not depend on the theme. A crumb whose URL has no rewrite is left out; fewer than two crumbs = no node.
 */
class BreadcrumbBuilder
{
    /** Internal routes never used as an `item` (a category without a rewrite falls back to one). */
    private const INTERNAL = '#/(catalog/category/view|catalog/product/view|cms/page/view|smcstylus_blog)/#';
    private const BLOG_LIST = ['smcstylus_blog_category_view', 'smcstylus_blog_tag_view', 'smcstylus_blog_topic_view'];

    /** @var RequestInterface */
    private RequestInterface $request;
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var CategoryCollectionFactory */
    private CategoryCollectionFactory $categoryCollectionFactory;
    /** @var ModuleManager */
    private ModuleManager $moduleManager;
    /** @var ObjectManagerInterface */
    private ObjectManagerInterface $objectManager;
    /** @var array<int,Category|null> productCategory() per product id (the FAQ block and the breadcrumb ask both) */
    private array $productCategories = [];

    /**
     * @param RequestInterface $request
     * @param CurrentPage $currentPage
     * @param StoreManagerInterface $storeManager
     * @param CategoryCollectionFactory $categoryCollectionFactory
     * @param ModuleManager $moduleManager
     * @param ObjectManagerInterface $objectManager
     */
    public function __construct(
        RequestInterface $request,
        CurrentPage $currentPage,
        StoreManagerInterface $storeManager,
        CategoryCollectionFactory $categoryCollectionFactory,
        ModuleManager $moduleManager,
        ObjectManagerInterface $objectManager
    ) {
        $this->request = $request;
        $this->currentPage = $currentPage;
        $this->storeManager = $storeManager;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->moduleManager = $moduleManager;
        $this->objectManager = $objectManager;
    }

    /**
     * @return array<string,mixed>|null null when the page has no breadcrumb (home, cart, account...)
     */
    public function build(): ?array
    {
        $crumbs = $this->crumbs((string)$this->request->getFullActionName());
        if ($crumbs === null) {
            return null;
        }
        array_unshift($crumbs, [(string)__('Home'), $this->storeManager->getStore()->getBaseUrl()]);
        return self::node($crumbs);
    }

    /**
     * ListItems from [name, url|null] pairs: empty names and non-last crumbs without a public URL are dropped,
     * positions 1..n, the last item without `item`.
     *
     * @param list<array{0:string,1:?string}> $crumbs
     * @return array<string,mixed>|null
     */
    public static function node(array $crumbs): ?array
    {
        $last = array_key_last($crumbs);
        $kept = [];
        foreach ($crumbs as $i => [$name, $url]) {
            $name = ProductBuilder::text($name);
            $public = $url !== null && $url !== '' && !preg_match(self::INTERNAL, $url);
            if ($name !== '' && ($i === $last || $public)) {
                $kept[] = [$name, $i === $last ? null : $url];
            }
        }
        if (count($kept) < 2) {
            return null;
        }
        $items = [];
        foreach ($kept as $i => [$name, $url]) {
            $items[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name] + ($url !== null ? ['item' => $url] : []);
        }
        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * Crumbs after Home, or null for pages without a breadcrumb.
     *
     * @param string $action
     * @return list<array{0:string,1:?string}>|null
     */
    private function crumbs(string $action): ?array
    {
        if ($action === 'catalogsearch_result_index') {
            $q = trim((string)$this->request->getParam('q'));
            return $q !== '' ? [[(string)__("Search results for: '%1'", $q), null]] : null;
        }
        if (str_starts_with($action, 'smcstylus_blog_')) {
            return $this->blog($action);
        }
        $ctx = $this->currentPage->context();
        if ($ctx === null) {
            return null;
        }
        if ($action === 'cms_page_view' && $ctx->type === 'cms_page') {
            return [[(string)$ctx->entity->getTitle(), null]];
        }
        if ($ctx->type === 'category') {
            return $this->categoryTrail($ctx->entity, false);
        }
        if ($ctx->type === 'product') {
            $category = $this->productCategory($ctx->entity);
            $trail = $category !== null ? $this->categoryTrail($category, true) : [];
            $trail[] = [(string)$ctx->entity->getName(), null];
            return $trail;
        }
        return null;
    }

    /**
     * Active categories of the store root down to $category (Magento's own breadcrumb rule).
     *
     * @param Category $category
     * @param bool $linkLast whether $category itself gets its URL (on product pages it does)
     * @return list<array{0:string,1:?string}>
     */
    private function categoryTrail(Category $category, bool $linkLast): array
    {
        $parents = $category->getParentCategories();
        $trail = [];
        // getPathInStore(): current first, store root excluded.
        foreach (array_reverse(explode(',', (string)$category->getPathInStore())) as $id) {
            if (!isset($parents[$id])) {
                continue;
            }
            $isCurrent = (int)$id === (int)$category->getId();
            $trail[] = [(string)$parents[$id]->getName(), $isCurrent && !$linkLast ? null : (string)$parents[$id]->getUrl()];
        }
        return $trail;
    }

    /**
     * The category from the URL path when the request has one, else the deepest active category of the product in
     * the store root (ties: lowest position). Public so the breadcrumb and the FAQ block pick the same category.
     *
     * @param Product $product
     * @return Category|null
     */
    public function productCategory(Product $product): ?Category
    {
        $key = (int)$product->getId();
        if (!array_key_exists($key, $this->productCategories)) {
            $this->productCategories[$key] = $this->deepestCategory($product, $this->storeManager->getStore(), (int)$this->request->getParam('category'));
        }
        return $this->productCategories[$key];
    }

    /**
     * The deepest active category of the product in the store's root (ties: lowest position); $preferred wins when it
     * is one of them. Public so other features (e.g. the product redirects) pick the same category in any store.
     *
     * @param Product $product
     * @param StoreInterface $store
     * @param int $preferred category id from the URL path, 0 = none
     * @return Category|null
     */
    public function deepestCategory(Product $product, StoreInterface $store, int $preferred = 0): ?Category
    {
        $ids = array_map('intval', (array)$product->getCategoryIds());
        if ($ids === []) {
            return null;
        }
        $category = $this->categoryCollectionFactory->create()
            ->setStoreId((int)$store->getId())
            ->addAttributeToSelect('name')
            ->addIdFilter($preferred && in_array($preferred, $ids, true) ? [$preferred] : $ids)
            ->addPathFilter('^1/' . (int)$store->getRootCategoryId() . '/')
            ->addAttributeToFilter('is_active', 1)
            ->setOrder('level', 'DESC')
            ->setOrder('position', 'ASC')
            ->setPageSize(1)
            ->getFirstItem();
        return $category->getId() ? $category : null;
    }

    /**
     * Home -> Blog -> [category from ?cat on posts] -> page; URLs from the Blog's own helper. Month archive: the month
     * label as the Blog formats it.
     *
     * @param string $action
     * @return list<array{0:string,1:?string}>|null
     */
    private function blog(string $action): ?array
    {
        if (!$this->moduleManager->isEnabled('SMCstylus_Blog')) {
            return null;
        }
        $helper = $this->objectManager->get(\SMCstylus\Blog\Helper\Data::class);
        $blogName = (string)$helper->getBlogName();
        if ($action === 'smcstylus_blog_post_index') {
            return [[$blogName, null]];
        }
        $blog = [$blogName, (string)$helper->getBlogUrl()];
        if ($action === 'smcstylus_blog_month_view') {
            $month = (string)$this->request->getParam('month_key');
            return preg_match('/^\d{4}-\d{2}$/', $month) ? [$blog, [(string)$helper->getDateFormat($month . '-10', true), null]] : null;
        }
        if ($action === 'smcstylus_blog_author_view') {
            $author = $helper->getObjectByParam((int)$this->request->getParam('id'), null, 'author');
            return $author->getId() ? [$blog, [(string)$author->getName(), null]] : null;
        }
        $ctx = $this->currentPage->context();
        if ($ctx === null) {
            return null;
        }
        if (in_array($action, self::BLOG_LIST, true)) {
            return [$blog, [(string)$ctx->entity->getName(), null]];
        }
        if ($ctx->type !== 'blog_post') {
            return null;
        }
        $trail = [$blog];
        $catId = (int)$this->request->getParam('cat');
        if ($catId) {
            $category = $helper->getObjectByParam($catId, null, 'category');
            if ($category->getId() && (int)$category->getEnabled() === 1 && $helper->checkStore($category)) {
                $trail[] = [(string)$category->getName(), (string)$helper->getBlogUrl($category, 'category')];
            }
        }
        $trail[] = [(string)$ctx->entity->getName(), null];
        return $trail;
    }
}
