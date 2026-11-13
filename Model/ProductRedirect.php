<?php
/**
 * SMCstylus_SeoLite – Automatic 301 for disabled and deleted products.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\MainCore\Model\UrlKey\RedirectWriter;
use SMCstylus\SeoLite\Model\Schema\BreadcrumbBuilder;

/**
 * Disabled product: its rewrite stays and Magento forwards the view to the 404; the 404 hook asks for a target here and
 * answers 301 at runtime, so nothing is stored and enabling the product again just works.
 * Deleted product: Magento drops its rewrites before the delete (catalog_product_delete_before), so the paths are read
 * by a plugin before that and stored as custom 301 rows after it, only where no rewrite owns the path by then.
 * Target: the breadcrumb's category (deepest active one in the store root) or the home page.
 */
class ProductRedirect
{
    /** @var Config */
    private Config $config;
    /** @var BreadcrumbBuilder */
    private BreadcrumbBuilder $breadcrumb;
    /** @var ProductRepositoryInterface */
    private ProductRepositoryInterface $productRepository;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var RedirectWriter */
    private RedirectWriter $redirects;
    /** @var LoggerManager */
    private LoggerManager $loggers;
    /** @var array<int,array<int,array{0:string,1:list<string>}>> per product object: store id => [target, paths] */
    private array $pending = [];

    /**
     * @param Config $config
     * @param BreadcrumbBuilder $breadcrumb
     * @param ProductRepositoryInterface $productRepository
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resource
     * @param RedirectWriter $redirects
     * @param LoggerManager $loggers
     */
    public function __construct(
        Config $config,
        BreadcrumbBuilder $breadcrumb,
        ProductRepositoryInterface $productRepository,
        StoreManagerInterface $storeManager,
        ResourceConnection $resource,
        RedirectWriter $redirects,
        LoggerManager $loggers
    ) {
        $this->config = $config;
        $this->breadcrumb = $breadcrumb;
        $this->productRepository = $productRepository;
        $this->storeManager = $storeManager;
        $this->resource = $resource;
        $this->redirects = $redirects;
        $this->loggers = $loggers;
    }

    /**
     * Absolute URL to send a visitor of a disabled product of the current store to, or null (switch off, product
     * unknown, enabled, "Not Visible Individually", or not in this website: those keep the 404).
     *
     * @param int $productId
     * @return string|null
     */
    public function disabledProductUrl(int $productId): ?string
    {
        $store = $this->storeManager->getStore();
        $storeId = (int)$store->getId();
        if (!$this->config->productRedirectOn('enabled', $storeId)) {
            return null;
        }
        try {
            $product = $this->productRepository->getById($productId, false, $storeId);
        } catch (NoSuchEntityException $e) {
            return null;
        }
        if ((int)$product->getStatus() !== Status::STATUS_DISABLED
            // A product never shown on its own (e.g. a configurable's child) keeps the plain 404: no redirect tells
            // that its URL exists.
            || (int)$product->getVisibility() === Visibility::VISIBILITY_NOT_VISIBLE
            || !in_array((int)$store->getWebsiteId(), array_map('intval', (array)$product->getWebsiteIds()), true)
        ) {
            return null;
        }
        $category = $this->config->productRedirectToHome($storeId) ? null : $this->breadcrumb->productCategory($product);
        return $store->getBaseUrl() . $this->categoryPath($category, $storeId);
    }

    /**
     * Before the delete: the product's request paths and the target, per store view where the switch is on.
     *
     * @param Product $product
     * @return void
     */
    public function collect(Product $product): void
    {
        $key = spl_object_id($product);
        unset($this->pending[$key]);
        if (!$product->getId()) {
            return;
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()->from($this->resource->getTableName('url_rewrite'), ['request_path', 'store_id'])
            ->where('entity_type = ?', 'product')->where('entity_id = ?', (int)$product->getId()));
        $paths = [];
        foreach ($rows as $row) {
            $paths[(int)$row['store_id']][] = (string)$row['request_path'];
        }
        foreach ($paths as $storeId => $list) {
            if (!$this->config->productRedirectOn('on_delete', $storeId)) {
                continue;
            }
            $category = $this->config->productRedirectToHome($storeId)
                ? null : $this->breadcrumb->deepestCategory($product, $this->storeManager->getStore($storeId));
            $this->pending[$key][$storeId] = [$this->categoryPath($category, $storeId), array_values(array_unique($list))];
        }
    }

    /**
     * After the delete: one custom 301 per collected path that is free now. A path another rewrite took meanwhile
     * (an admin's own redirect, a new product) is never touched.
     *
     * @param Product $product
     * @return int redirects written
     */
    public function write(Product $product): int
    {
        $key = spl_object_id($product);
        $todo = $this->pending[$key] ?? [];
        unset($this->pending[$key]);
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('url_rewrite');
        $done = 0;
        foreach ($todo as $storeId => [$target, $paths]) {
            foreach ($paths as $path) {
                $taken = $db->fetchOne($db->select()->from($table, ['url_rewrite_id'])
                    ->where('request_path = ?', $path)->where('store_id = ?', $storeId));
                if ($taken || $path === $target) {
                    continue;
                }
                try {
                    $this->redirects->add($path, $target, $storeId, NotFoundLog::DESCRIPTION);
                    $done++;
                } catch (LocalizedException $e) {
                    $this->loggers->getForModule('SMCstylus_SeoLite')->warning('Deleted product redirect skipped', ['exception' => get_class($e), 'code' => $e->getCode()]);
                }
            }
        }
        return $done;
    }

    /**
     * Request path of the category's own URL in the store; '' (home) for no category or one without a URL.
     *
     * @param Category|null $category
     * @param int $storeId
     * @return string
     */
    private function categoryPath(?Category $category, int $storeId): string
    {
        if ($category === null) {
            return '';
        }
        $db = $this->resource->getConnection();
        return (string)$db->fetchOne($db->select()->from($this->resource->getTableName('url_rewrite'), ['request_path'])
            ->where('entity_type = ?', 'category')->where('entity_id = ?', (int)$category->getId())
            ->where('store_id = ?', $storeId)->where('redirect_type = 0')->limit(1));
    }
}
