<?php
/**
 * SMCstylus_SeoLite – hreflang alternates of an entity.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * hreflang alternates: the same page in every active store view of the website. Products and
 * categories by their own URL rewrite per store view (hidden/disabled = omitted), CMS pages by a manual group first,
 * then (setting) by the same identifier, Blog entities only by a manual group. The home page is handled by the block.
 */
class Hreflang
{
    private const BLOG_TYPES = ['blog_post' => 'post', 'blog_category' => 'category', 'blog_tag' => 'tag', 'blog_topic' => 'topic'];

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var Config */
    private Config $config;
    /** @var Translations */
    private Translations $translations;
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var ProductResource */
    private ProductResource $productResource;
    /** @var CategoryResource */
    private CategoryResource $categoryResource;
    /** @var ModuleManager */
    private ModuleManager $moduleManager;
    /** @var ObjectManagerInterface */
    private ObjectManagerInterface $objectManager;

    /**
     * @param StoreManagerInterface $storeManager
     * @param Config $config
     * @param Translations $translations
     * @param ResourceConnection $resource
     * @param ProductResource $productResource
     * @param CategoryResource $categoryResource
     * @param ModuleManager $moduleManager
     * @param ObjectManagerInterface $objectManager
     */
    public function __construct(
        StoreManagerInterface $storeManager,
        Config $config,
        Translations $translations,
        ResourceConnection $resource,
        ProductResource $productResource,
        CategoryResource $categoryResource,
        ModuleManager $moduleManager,
        ObjectManagerInterface $objectManager
    ) {
        $this->storeManager = $storeManager;
        $this->config = $config;
        $this->translations = $translations;
        $this->resource = $resource;
        $this->productResource = $productResource;
        $this->categoryResource = $categoryResource;
        $this->moduleManager = $moduleManager;
        $this->objectManager = $objectManager;
    }

    /**
     * URL of the entity in every active store view of the website of $storeId that has it (storeId => URL).
     * Types: product, category, cms_page, blog_post, blog_category, blog_tag, blog_topic.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return array<int,string>
     */
    public function forEntity(string $type, int $id, int $storeId): array
    {
        $stores = $this->stores($storeId);
        $urls = [];
        if ($type === 'product' || $type === 'category') {
            foreach ($stores as $sid => $store) {
                $path = $this->isVisible($type, $id, $sid) ? $this->rewritePath($type, $id, $sid) : null;
                if ($path !== null) {
                    $urls[$sid] = $this->base($store) . ltrim($path, '/');
                }
            }
        } elseif ($type === 'cms_page') {
            $urls = $this->cms($id, $storeId, $stores);
        } elseif (isset(self::BLOG_TYPES[$type]) && $this->moduleManager->isEnabled('SMCstylus_Blog')) {
            $urls = $this->blog($type, $id, $stores);
        }
        return $urls;
    }

    /**
     * The home page: the base URL of every active store view.
     *
     * @param int $storeId
     * @return array<int,string>
     */
    public function home(int $storeId): array
    {
        $urls = [];
        foreach ($this->stores($storeId) as $sid => $store) {
            $urls[$sid] = $this->base($store);
        }
        return $urls;
    }

    /**
     * The <link rel="alternate"> list: language code => URL, plus x-default (the website's x-default store view) when
     * it has the page. [] when fewer than two store views have it.
     *
     * @param array<int,string> $urls from forEntity()/home()
     * @param int $storeId
     * @return array<string,string>
     */
    public function alternates(array $urls, int $storeId): array
    {
        if (count($urls) < 2) {
            return [];
        }
        $out = [];
        foreach ($urls as $sid => $url) {
            $out[$this->config->languageCode((int)$sid) ?: (string)$this->storeManager->getStore($sid)->getCode()] = $url;
        }
        $default = $this->config->xDefaultStoreId((int)$this->storeManager->getStore($storeId)->getWebsiteId());
        if (isset($urls[$default])) {
            $out['x-default'] = $urls[$default];
        }
        return $out;
    }

    /**
     * Active store views of the website of $storeId, by id.
     *
     * @param int $storeId
     * @return array<int,StoreInterface>
     */
    private function stores(int $storeId): array
    {
        $out = [];
        foreach ($this->storeManager->getStore($storeId)->getWebsite()->getStores() as $store) {
            if ($store->getIsActive()) {
                $out[(int)$store->getId()] = $store;
            }
        }
        return $out;
    }

    /**
     * @param StoreInterface $store
     * @return string
     */
    private function base(StoreInterface $store): string
    {
        return $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, true);
    }

    /**
     * One attribute per call: with several, the raw value comes back as a scalar whenever only one has a row.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return bool
     */
    private function isVisible(string $type, int $id, int $storeId): bool
    {
        if ($type === 'product') {
            return (int)$this->productResource->getAttributeRawValue($id, 'status', $storeId) === 1
                && (int)$this->productResource->getAttributeRawValue($id, 'visibility', $storeId) !== 1;
        }
        return (int)$this->categoryResource->getAttributeRawValue($id, 'is_active', $storeId) === 1;
    }

    /**
     * Request path of the entity's own URL rewrite (no category path) in one store view.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return string|null
     */
    private function rewritePath(string $type, int $id, int $storeId): ?string
    {
        $db = $this->resource->getConnection();
        $path = $db->fetchOne(
            $db->select()->from($this->resource->getTableName('url_rewrite'), ['request_path'])
                ->where('entity_type = ?', $type)->where('entity_id = ?', $id)->where('store_id = ?', $storeId)
                ->where('redirect_type = 0')->where('metadata IS NULL')->limit(1)
        );
        return $path === false ? null : (string)$path;
    }

    /**
     * @param int $id
     * @param int $storeId store view of the page being rendered (the identifier setting is read there)
     * @param array<int,StoreInterface> $stores
     * @return array<int,string>
     */
    private function cms(int $id, int $storeId, array $stores): array
    {
        $db = $this->resource->getConnection();
        $page = $this->resource->getTableName('cms_page');
        $urls = [];
        $group = $this->translations->group('cms_page', $id);
        if ($group) {
            // The manual group wins: each member page in its own store view.
            $identifiers = $db->fetchPairs(
                $db->select()->from($page, ['page_id', 'identifier'])->where('page_id IN (?)', array_values($group))->where('is_active = 1')
            );
            foreach ($group as $sid => $pageId) {
                if (isset($stores[$sid], $identifiers[$pageId])) {
                    $urls[$sid] = $this->base($stores[$sid]) . $identifiers[$pageId];
                }
            }
            return $urls;
        }
        if (!$this->config->matchCmsByIdentifier($storeId)) {
            return [];
        }
        $identifier = $db->fetchOne($db->select()->from($page, ['identifier'])->where('page_id = ?', $id));
        if ($identifier === false) {
            return [];
        }
        foreach ($stores as $sid => $store) {
            $found = $db->fetchOne(
                $db->select()->from(['p' => $page], ['page_id'])
                    ->join(['s' => $this->resource->getTableName('cms_page_store')], 's.page_id = p.page_id', [])
                    ->where('p.identifier = ?', $identifier)->where('p.is_active = 1')->where('s.store_id IN (?)', [0, $sid])->limit(1)
            );
            if ($found !== false) {
                $urls[$sid] = $this->base($store) . $identifier;
            }
        }
        return $urls;
    }

    /**
     * Blog entities link only through a manual group.
     *
     * @param string $type
     * @param int $id
     * @param array<int,StoreInterface> $stores
     * @return array<int,string>
     */
    private function blog(string $type, int $id, array $stores): array
    {
        $kind = self::BLOG_TYPES[$type];
        $helper = $this->objectManager->get(\SMCstylus\Blog\Helper\Data::class);
        $urls = [];
        foreach ($this->translations->group($type, $id) as $sid => $entityId) {
            if (!isset($stores[$sid])) {
                continue;
            }
            $entity = $helper->getObjectByParam($entityId, null, $kind);
            if ($entity->getId() && (int)$entity->getEnabled() === 1) {
                $urls[$sid] = $helper->getBlogUrl($entity->getUrlKey(), $kind, $sid);
            }
        }
        return $urls;
    }
}
