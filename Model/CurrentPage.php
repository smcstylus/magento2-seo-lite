<?php
/**
 * SMCstylus_SeoLite – Entity behind the current storefront page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Cms\Model\Page as CmsPage;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Resolver\Context;

/**
 * Maps the current request to a resolver Context (product, category, CMS page, Blog post/category/tag/topic), or null
 * on pages that are not one of those (cart, account, search...).
 */
class CurrentPage
{
    private const BLOG = [
        'smcstylus_blog_post_view' => ['blog_post', 'post'],
        'smcstylus_blog_category_view' => ['blog_category', 'category'],
        'smcstylus_blog_tag_view' => ['blog_tag', 'tag'],
        'smcstylus_blog_topic_view' => ['blog_topic', 'topic'],
    ];

    /** @var RequestInterface */
    private RequestInterface $request;
    /** @var Registry */
    private Registry $registry;
    /** @var CmsPage */
    private CmsPage $cmsPage;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ModuleManager */
    private ModuleManager $moduleManager;
    /** @var ObjectManagerInterface */
    private ObjectManagerInterface $objectManager;
    /** @var array<string,Context|null> */
    private array $cache = [];

    /**
     * @param RequestInterface $request
     * @param Registry $registry
     * @param CmsPage $cmsPage
     * @param StoreManagerInterface $storeManager
     * @param ModuleManager $moduleManager
     * @param ObjectManagerInterface $objectManager
     */
    public function __construct(
        RequestInterface $request,
        Registry $registry,
        CmsPage $cmsPage,
        StoreManagerInterface $storeManager,
        ModuleManager $moduleManager,
        ObjectManagerInterface $objectManager
    ) {
        $this->request = $request;
        $this->registry = $registry;
        $this->cmsPage = $cmsPage;
        $this->storeManager = $storeManager;
        $this->moduleManager = $moduleManager;
        $this->objectManager = $objectManager;
    }

    /**
     * @return Context|null
     */
    public function context(): ?Context
    {
        $action = (string)$this->request->getFullActionName();
        if (!array_key_exists($action, $this->cache)) {
            $this->cache[$action] = $this->build($action);
        }
        return $this->cache[$action];
    }

    /**
     * @param string $action
     * @return Context|null
     */
    private function build(string $action): ?Context
    {
        $store = (int)$this->storeManager->getStore()->getId();
        $entity = null;
        $type = '';
        if ($action === 'catalog_product_view') {
            [$type, $entity] = ['product', $this->registry->registry('current_product')];
        } elseif ($action === 'catalog_category_view') {
            [$type, $entity] = ['category', $this->registry->registry('current_category')];
        } elseif ($action === 'cms_page_view' || $action === 'cms_index_index') {
            [$type, $entity] = ['cms_page', $this->cmsPage->getId() ? $this->cmsPage : null];
        } elseif (isset(self::BLOG[$action]) && $this->moduleManager->isEnabled('SMCstylus_Blog')) {
            $type = self::BLOG[$action][0];
            $id = (int)$this->request->getParam('id');
            // The Blog is optional: its helper is fetched at runtime, never injected.
            $entity = $id ? $this->objectManager->get(\SMCstylus\Blog\Helper\Data::class)
                ->getObjectByParam($id, null, self::BLOG[$action][1]) : null;
        }
        if ($type === '' || !is_object($entity) || !(int)$entity->getId()) {
            return null;
        }
        return new Context($type, (int)$entity->getId(), $store, $entity);
    }
}
