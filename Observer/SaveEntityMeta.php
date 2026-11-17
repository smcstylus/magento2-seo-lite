<?php
/**
 * SMCstylus_SeoLite – stores the panel's SMC fields (and CMS/Blog translations) after the host entity is saved.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Observer;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Image\MediaPathGuard;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\MetaStore;
use SMCstylus\SeoLite\Model\Translations;
use SMCstylus\SeoLite\Ui\PanelBuilder;

/**
 * Admin save of a product, category, CMS page or Blog entity (*_save_after, adminhtml only). Acts only when the panel
 * is on and the form posted the smc_seolite group, so imports, API and mass actions never touch the table. Use Default
 * Value comes as use_default[smc_<field>]; an empty uploader posts no og_image key, which means "removed". CMS pages and
 * Blog entities have no native store switcher: their values live on store 0, or on the store view picked in the
 * panel's dropdown (posted as store_id, kept only when the entity is in that store view), plus the translations table
 * (hreflang group). On a store view a CMS page's meta title/description/keywords go to the SeoLite table too.
 */
class SaveEntityMeta implements ObserverInterface
{
    /** Event => [meta entity type, panel switch, event data key of the entity]. */
    private const TYPES = [
        'catalog_product_save_after' => ['product', 'product', 'product'],
        'catalog_category_save_after' => ['category', 'category', 'category'],
        'cms_page_save_after' => ['cms_page', 'cms', 'data_object'],
        'smcstylus_blog_post_save_after' => ['blog_post', 'blog_post', 'data_object'],
        'smcstylus_blog_category_save_after' => ['blog_category', 'blog_category', 'data_object'],
        'smcstylus_blog_tag_save_after' => ['blog_tag', 'blog_tag', 'data_object'],
        'smcstylus_blog_topic_save_after' => ['blog_topic', 'blog_topic', 'data_object'],
    ];

    /** @var Config */
    private Config $config;
    /** @var MetaStore */
    private MetaStore $metaStore;
    /** @var Translations */
    private Translations $translations;
    /** @var RequestInterface */
    private RequestInterface $request;
    /** @var CacheInterface */
    private CacheInterface $cache;
    /** @var EventManager */
    private EventManager $eventManager;
    /** @var MessageManager */
    private MessageManager $messageManager;
    /** @var PanelBuilder */
    private PanelBuilder $builder;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var MediaPathGuard */
    private MediaPathGuard $guard;

    /**
     * @param Config $config
     * @param MetaStore $metaStore
     * @param Translations $translations
     * @param RequestInterface $request
     * @param CacheInterface $cache
     * @param EventManager $eventManager
     * @param MessageManager $messageManager
     * @param PanelBuilder $builder
     * @param StoreManagerInterface $storeManager
     * @param ResourceConnection $resource
     * @param MediaPathGuard $guard
     */
    public function __construct(
        Config $config,
        MetaStore $metaStore,
        Translations $translations,
        RequestInterface $request,
        CacheInterface $cache,
        EventManager $eventManager,
        MessageManager $messageManager,
        PanelBuilder $builder,
        StoreManagerInterface $storeManager,
        ResourceConnection $resource,
        MediaPathGuard $guard
    ) {
        $this->config = $config;
        $this->metaStore = $metaStore;
        $this->translations = $translations;
        $this->request = $request;
        $this->cache = $cache;
        $this->eventManager = $eventManager;
        $this->messageManager = $messageManager;
        $this->builder = $builder;
        $this->storeManager = $storeManager;
        $this->resource = $resource;
        $this->guard = $guard;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        [$type, $switch, $key] = self::TYPES[$observer->getEvent()->getName()] ?? [null, null, null];
        $entity = $type ? $observer->getEvent()->getData($key) : null;
        // "Save & Duplicate" saves a copy: it must not inherit the original's overrides (canonical above all).
        if (!$entity || !(int)$entity->getId() || $entity->getIsDuplicate() || $entity->getData('duplicate')
            || $this->request->getParam('duplicate') || !$this->config->isPanelOn($switch)
            || ($type === 'cms_page' && $this->isCmsDuplicate($entity))
        ) {
            return;
        }
        $translated = isset(PanelBuilder::TRANSLATED[$type]);
        // CMS copies the whole post into the page; the Blog posts its own fields under its own key, ours apart.
        $posted = $entity->getData(PanelBuilder::SCOPE) ?? ($translated ? $this->request->getPost(PanelBuilder::SCOPE) : null);
        if (!is_array($posted)) {
            return;
        }
        $useDefault = [];
        foreach ((array)$this->request->getParam('use_default', []) as $name => $flag) {
            // '1' from a UI form, 'on' from a plain form (Blog) checkbox.
            if (!in_array((string)$flag, ['1', 'on'], true)) {
                continue;
            }
            if (str_starts_with((string)$name, PanelBuilder::PREFIX)) {
                $useDefault[] = substr((string)$name, strlen(PanelBuilder::PREFIX));
            } elseif (in_array((string)$name, MetaStore::STORE_META, true)) {
                $useDefault[] = (string)$name;
            }
        }
        $storeId = (int)$entity->getStoreId();
        if ($translated) {
            $storeId = (int)($posted['store_id'] ?? 0);
            $storeId = isset($this->builder->editableStores($this->selfStores($type, $entity))[$storeId]) ? $storeId : 0;
            if ($storeId > 0) {
                // Save redirects with '_current' (route params): the form comes back in the same store view.
                $this->request->setParams([PanelBuilder::STORE_PARAM => $storeId]);
            }
        }
        $changed = $this->store($type, $entity, $storeId, $posted, $useDefault);
        // A select set back to "(none)" posts nothing, so with every row unlinked the key is missing: the marker
        // (added to the form data by PanelBuilder::data()) tells the table was on the form, so missing = none.
        // Without the marker (panel not on the form) the links stay untouched.
        if ($translated && (is_array($posted['translations'] ?? null) || !empty($posted[PanelBuilder::TRANSLATIONS_SHOWN]))) {
            $members = $this->storeTranslations($type, $entity, (array)($posted['translations'] ?? []));
            if ($members) {
                // Every page that was or now is in the group shows other hreflang links.
                $this->cleanMembers($type, $members);
                $changed = true;
            }
        }
        if ($type === 'cms_page') {
            // Pages sharing the identifier in the website show this page's hreflang links: refresh them on every save.
            $this->cleanMembers($type, [(int)$entity->getId()]);
        }
        if ($changed) {
            // The entity itself may not have changed; its cached pages show the new values only after this.
            if ($entity instanceof IdentityInterface) {
                $this->cache->clean($entity->getIdentities());
            }
            $this->eventManager->dispatch('clean_cache_by_tags', ['object' => $entity]);
            if ($type === 'category') {
                // Product pages show the category's FAQ; Category::getIdentities() adds this tag only on data changes.
                $this->cleanTags([\Magento\Catalog\Model\Category::CACHE_TAG . '_p_' . (int)$entity->getId()]);
            }
        }
    }

    /**
     * Writes the row; true when it changed.
     *
     * @param string $type
     * @param \Magento\Framework\Model\AbstractModel $entity
     * @param int $storeId
     * @param array $posted
     * @param string[] $useDefault
     * @return bool
     */
    public function store(string $type, $entity, int $storeId, array $posted, array $useDefault): bool
    {
        $values = [];
        foreach (MetaStore::FIELDS as $field) {
            if ($field === 'faq') {
                // Only through the sanitising branch below, never as a posted raw string.
                continue;
            } elseif (in_array($field, MetaStore::STORE_META, true)) {
                // Store view values of a CMS page only; elsewhere these are the entity's own fields.
                if ($type === 'cms_page' && $storeId > 0 && is_scalar($posted[$field] ?? null)) {
                    $values[$field] = (string)$posted[$field];
                }
            } elseif ($field === 'og_image') {
                $values[$field] = $this->imagePath($posted[$field] ?? []);
            } elseif (array_key_exists($field, $posted) && is_scalar($posted[$field])) {
                $values[$field] = (string)$posted[$field];
            }
        }
        // The rows post nothing once all are removed: the marker (PanelBuilder::data()) tells the list was on the form.
        // Switches off (or another entity type): the FAQ is left as it is, like 1.1.1.
        $faqOn = in_array($type, ['product', 'category'], true) && $this->config->faqOn($type, $storeId ?: null);
        if (!$faqOn) {
            // A posted use_default[smc_faq] must not clear the stored list either.
            $useDefault = array_values(array_diff($useDefault, ['faq']));
        } elseif (is_array($posted[PanelBuilder::FAQ] ?? null) || !empty($posted[PanelBuilder::FAQ_SHOWN])) {
            $faq = MetaStore::cleanFaq((array)($posted[PanelBuilder::FAQ] ?? []));
            // A store view with no rows stores [] ("none here"); empty means "use the default list".
            $values['faq'] = $faq ? (string)json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ($storeId > 0 ? '[]' : '');
        }
        if (isset($values['canonical']) && !$this->isCanonical($values['canonical'] = trim($values['canonical']))) {
            $this->messageManager->addErrorMessage(__('The canonical URL "%1" was ignored: use an http(s) URL or a path starting with /.', $values['canonical']));
            unset($values['canonical']);
        }
        foreach (['robots_index' => ['INDEX', 'NOINDEX'], 'robots_follow' => ['FOLLOW', 'NOFOLLOW']] as $field => $allowed) {
            if (isset($values[$field]) && !in_array($values[$field], $allowed, true)) {
                $values[$field] = '';
            }
        }
        $id = (int)$entity->getId();
        $before = $this->metaStore->getRaw($type, $id, $storeId);
        $this->metaStore->save($type, $id, $storeId, $values, $useDefault);
        return $this->metaStore->getRaw($type, $id, $storeId) !== $before;
    }

    /**
     * The translations table: storeId => linked entity id ('' = none). Only picks of an entity assigned to an active
     * store view of the edited entity's website are kept. The entity joins the group in the store views it is
     * assigned to; nothing picked dissolves the group. Returns the ids of the old and new members when it changed.
     *
     * @param string $type
     * @param \Magento\Framework\Model\AbstractModel $entity
     * @param array $posted
     * @return int[]
     */
    private function storeTranslations(string $type, $entity, array $posted): array
    {
        $id = (int)$entity->getId();
        $self = $this->selfStores($type, $entity);
        $own = array_values(array_diff($self, [0]));
        $map = [];
        // Assigned to all store views (or none): it is its own translation everywhere, nothing to pick.
        if ($own && !in_array(0, $self, true)) {
            $websiteId = (int)$this->storeManager->getStore($own[0])->getWebsiteId();
            foreach ($posted as $storeId => $entityId) {
                $storeId = (int)$storeId;
                $entityId = (int)$entityId;
                if ($entityId <= 0 || in_array($storeId, $self, true)) {
                    continue;
                }
                if ($entityId === $id || !$this->builder->isAssignable($type, $entityId, $storeId, $websiteId)) {
                    $this->messageManager->addWarningMessage(
                        __('The translation picked for store view ID %1 was ignored: it is not assigned to that store view.', $storeId)
                    );
                    continue;
                }
                $map[$storeId] = $entityId;
            }
            if ($map) {
                foreach ($own as $storeId) {
                    $map[$storeId] = $id;
                }
            }
        }
        ksort($map);
        $before = $this->translations->group($type, $id);
        if ($map === $before) {
            return [];
        }
        $this->translations->setGroup($type, $id, $map);
        return array_values(array_unique(array_merge($before, $map, $this->translations->group($type, $id), [$id])));
    }

    /**
     * Store views the entity is assigned to (0 = all).
     *
     * @param string $type
     * @param \Magento\Framework\Model\AbstractModel $entity
     * @return int[]
     */
    private function selfStores(string $type, $entity): array
    {
        $stores = $type === 'cms_page' ? ($entity->getData('store_id') ?? $entity->getData('stores')) : $entity->getData('store_ids');
        return array_map('intval', is_array($stores) ? $stores : explode(',', (string)$stores));
    }

    /**
     * Cleans the cache tags (app cache, full page cache, Varnish) of the given CMS pages / Blog entities.
     *
     * @param string $type
     * @param int[] $ids
     * @return void
     */
    private function cleanMembers(string $type, array $ids): void
    {
        // cms_p_<id> (Magento\Cms\Model\Page::CACHE_TAG); Blog: smcstylus_blog_<kind>_<id> (its models' CACHE_TAG).
        if ($type === 'cms_page') {
            // Pages matched by the same identifier show the group's links too (or lose them).
            $db = $this->resource->getConnection();
            $page = $this->resource->getTableName('cms_page');
            $ids = array_merge($ids, $db->fetchCol($db->select()->from($page, ['page_id'])->where(
                'identifier IN (?)',
                $db->select()->from($page, ['identifier'])->where('page_id IN (?)', $ids)
            )));
        }
        $prefix = $type === 'cms_page' ? \Magento\Cms\Model\Page::CACHE_TAG : 'smcstylus_' . $type;
        $this->cleanTags(array_values(array_unique(array_map(static fn ($id) => $prefix . '_' . (int)$id, $ids))));
    }

    /**
     * Cleans cache tags in the app cache, the full page cache and Varnish.
     *
     * @param string[] $tags
     * @return void
     */
    private function cleanTags(array $tags): void
    {
        $this->cache->clean($tags);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => new class ($tags) implements IdentityInterface {
            /** @var string[] */
            private array $tags;

            /**
             * @param string[] $tags
             */
            public function __construct(array $tags)
            {
                $this->tags = $tags;
            }

            /**
             * @return string[]
             */
            public function getIdentities()
            {
                return $this->tags;
            }
        }]);
    }

    /**
     * CMS "Save & Duplicate" saves the posted data a second time as the copy: a new, disabled page whose identifier
     * is the original's + "-" + uniqid(). Only that copy is skipped; the original's identifier may differ from the
     * posted one (Magento derives an empty one from the title and normalises it).
     *
     * @param \Magento\Framework\Model\AbstractModel $entity
     * @return bool
     */
    private function isCmsDuplicate($entity): bool
    {
        if ($this->request->getParam('back') !== 'duplicate') {
            return false;
        }
        $postedId = (int)$this->request->getParam('page_id');
        if ($postedId) {
            return $postedId !== (int)$entity->getId();
        }
        return !(int)$entity->getIsActive() && (bool)preg_match('/-[0-9a-f]{13}$/', (string)$entity->getIdentifier());
    }

    /**
     * Empty (automatic), an absolute http(s) URL or a site-relative path.
     *
     * @param string $url
     * @return bool
     */
    private function isCanonical(string $url): bool
    {
        if ($url === '' || (str_starts_with($url, '/') && !str_starts_with($url, '//') && !preg_match('/\s/', $url))) {
            return true;
        }
        return (bool)preg_match('#^https?://[^\s/?\#]+[^\s]*$#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Media-relative path of the uploaded OG image; anything outside the SeoLite OG folder is ignored.
     *
     * @param mixed $value uploader value: list of {file, url, name, ...}
     * @return string
     */
    private function imagePath($value): string
    {
        $file = is_array($value) ? (string)($value[0]['file'] ?? '') : '';
        $file = ltrim($file, '/');
        // Confined to the OG folder; the guard refuses '..', hidden segments, private roots, other types and symlinks out.
        if (!str_starts_with($file, PanelBuilder::OG_DIR . '/') || !$this->guard->isValidRelative($file)
            || $this->guard->confine($file) === null) {
            return '';
        }
        return $file;
    }
}
