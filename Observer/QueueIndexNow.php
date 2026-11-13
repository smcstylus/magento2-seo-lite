<?php
/**
 * SMCstylus_SeoLite – queues the store-view URLs of a saved entity for IndexNow.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Observer;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\Hreflang;
use SMCstylus\SeoLite\Model\IndexNow\Queue;

/**
 * *_save_after of a product, category, CMS page or Blog entity. Only INSERT IGNOREs absolute URLs of the store views
 * that have IndexNow on into the queue (the cron sends them); no HTTP call and never an exception during a save.
 */
class QueueIndexNow implements ObserverInterface
{
    /** Event => [type, event data key of the entity]. */
    private const TYPES = [
        'catalog_product_save_after' => ['product', 'product'],
        'catalog_category_save_after' => ['category', 'category'],
        'cms_page_save_after' => ['cms_page', 'data_object'],
        'smcstylus_blog_post_save_after' => ['post', 'data_object'],
        'smcstylus_blog_category_save_after' => ['category', 'data_object'],
        'smcstylus_blog_tag_save_after' => ['tag', 'data_object'],
        'smcstylus_blog_topic_save_after' => ['topic', 'data_object'],
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Hreflang $hreflang,
        private readonly Queue $queue,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResourceConnection $resource,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ModuleManager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly LoggerManager $loggers
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent()->getName();
        [$type, $key] = self::TYPES[$event] ?? [null, null];
        $entity = $type ? $observer->getEvent()->getData($key) : null;
        if (!$entity || !(int)$entity->getId()) {
            return;
        }
        try {
            $stores = [];
            foreach ($this->storeManager->getStores() as $store) {
                if ($store->getIsActive() && $this->config->indexNowOn((int)$store->getId())) {
                    $stores[(int)$store->getId()] = $store;
                }
            }
            if (!$stores) {
                return;
            }
            foreach ($this->urls($event, $type, $entity, $stores) as $sid => $url) {
                $this->queue->add((int)$sid, [$url]);
            }
        } catch (\Throwable $e) {
            $this->loggers->getForModule('SMCstylus_SeoLite')->error('IndexNow queue failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
        }
    }

    /**
     * @param string $event
     * @param string $type
     * @param \Magento\Framework\DataObject $entity
     * @param array<int,\Magento\Store\Api\Data\StoreInterface> $stores store views with IndexNow on
     * @return array<int,string> storeId => URL
     */
    private function urls(string $event, string $type, $entity, array $stores): array
    {
        $id = (int)$entity->getId();
        if ($type === 'product' || ($type === 'category' && $event === 'catalog_category_save_after')) {
            // One call per website: the helper returns every active store view of the website of the store it is given.
            $byWebsite = [];
            foreach ($stores as $sid => $store) {
                $byWebsite[(int)$store->getWebsiteId()] ??= $sid;
            }
            $out = [];
            foreach ($byWebsite as $sid) {
                $out += array_intersect_key($this->hreflang->forEntity($type, $id, $sid), $stores);
            }
            return $out;
        }
        if ($type === 'cms_page') {
            return $this->cms($id, $stores);
        }
        if (!$this->moduleManager->isEnabled('SMCstylus_Blog') || (int)$entity->getEnabled() !== 1) {
            return [];
        }
        $ids = $entity->getData('store_ids');
        $ids = is_array($ids) ? $ids : explode(',', (string)$ids);
        $all = !$ids || in_array('0', array_map('strval', $ids), true) || in_array('', array_map('strval', $ids), true);
        $helper = $this->objectManager->get(\SMCstylus\Blog\Helper\Data::class);
        $out = [];
        foreach ($stores as $sid => $store) {
            if ($all || in_array((string)$sid, array_map('strval', $ids), true)) {
                $out[$sid] = $helper->getBlogUrl($entity->getUrlKey(), $type, $sid);
            }
        }
        return $out;
    }

    /**
     * @param int $id
     * @param array<int,\Magento\Store\Api\Data\StoreInterface> $stores
     * @return array<int,string>
     */
    private function cms(int $id, array $stores): array
    {
        $db = $this->resource->getConnection();
        $identifier = $db->fetchOne(
            $db->select()->from($this->resource->getTableName('cms_page'), ['identifier'])
                ->where('page_id = ?', $id)->where('is_active = 1')
        );
        if ($identifier === false) {
            return [];
        }
        $assigned = array_map('intval', $db->fetchCol(
            $db->select()->from($this->resource->getTableName('cms_page_store'), ['store_id'])->where('page_id = ?', $id)
        ));
        $out = [];
        foreach ($stores as $sid => $store) {
            if (in_array(0, $assigned, true) || in_array($sid, $assigned, true)) {
                // The setting may hold "identifier|page_id".
                $home = explode('|', (string)$this->scopeConfig->getValue('web/default/cms_home_page', 'store', $sid))[0];
                $out[$sid] = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, true) . ($identifier === $home ? '' : $identifier);
            }
        }
        return $out;
    }
}
