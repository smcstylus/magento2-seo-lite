<?php
/**
 * SMCstylus_SeoLite – the "SMCstylus SEO" panel shared by the product, category and CMS forms.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Ui;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Ai\Suggestions;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\Hreflang;
use SMCstylus\SeoLite\Model\MetaStore;
use SMCstylus\SeoLite\Model\Resolver;
use SMCstylus\SeoLite\Model\Resolver\Context;
use SMCstylus\SeoLite\Model\Translations;

/**
 * Builds what every host form needs: the SMC fields (data scope smc_seolite, component names smc_<field>, so the
 * posted Use Default flags are use_default[smc_<field>]), their values, and the panel component config (header,
 * score inputs, preview inputs, hreflang rows). The host decides where the native fields come from.
 */
class PanelBuilder
{
    public const SCOPE = 'smc_seolite';
    public const PREFIX = 'smc_';
    /** Posted with the form data when the translations table was on the form (see SaveEntityMeta). */
    public const TRANSLATIONS_SHOWN = 'translations_shown';
    /** URL parameter of the store view edited in a CMS page / Blog form (0 = All Store Views); posted back as store_id. */
    public const STORE_PARAM = 'smc_store';
    /** FAQ rows in the form data (dynamicRows key = component name), and the marker posted when the list was shown. */
    public const FAQ = 'smc_faq';
    public const FAQ_SHOWN = 'faq_shown';
    public const COMPONENT = 'SMCstylus_SeoLite/js/seo-panel';
    public const OG_DIR = 'smc_seolite/og';
    public const OG_MAX_BYTES = 4194304;
    /** Types whose pages are linked across store views by hand (translations table): table, id column. */
    public const TRANSLATED = [
        'cms_page' => ['cms_page', 'page_id'],
        'blog_post' => ['smcstylus_blog_post', 'post_id'],
        'blog_category' => ['smcstylus_blog_category', 'category_id'],
        'blog_tag' => ['smcstylus_blog_tag', 'tag_id'],
        'blog_topic' => ['smcstylus_blog_topic', 'topic_id'],
    ];

    /** @var MetaStore */
    private MetaStore $metaStore;
    /** @var Hreflang */
    private Hreflang $hreflang;
    /** @var Config */
    private Config $config;
    /** @var Resolver */
    private Resolver $resolver;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var BackendUrl */
    private BackendUrl $backendUrl;
    /** @var Translations */
    private Translations $translations;

    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var Suggestions */
    private Suggestions $suggestions;
    /** @var RequestInterface */
    private RequestInterface $request;

    /**
     * @param MetaStore $metaStore
     * @param Hreflang $hreflang
     * @param Config $config
     * @param Resolver $resolver
     * @param StoreManagerInterface $storeManager
     * @param BackendUrl $backendUrl
     * @param Translations $translations
     * @param ResourceConnection $resource
     * @param Suggestions $suggestions
     * @param ScopeConfigInterface $scopeConfig
     * @param RequestInterface $request
     */
    public function __construct(
        MetaStore $metaStore,
        Hreflang $hreflang,
        Config $config,
        Resolver $resolver,
        StoreManagerInterface $storeManager,
        BackendUrl $backendUrl,
        Translations $translations,
        ResourceConnection $resource,
        Suggestions $suggestions,
        ScopeConfigInterface $scopeConfig,
        RequestInterface $request
    ) {
        $this->request = $request;
        $this->scopeConfig = $scopeConfig;
        $this->metaStore = $metaStore;
        $this->hreflang = $hreflang;
        $this->config = $config;
        $this->resolver = $resolver;
        $this->storeManager = $storeManager;
        $this->backendUrl = $backendUrl;
        $this->translations = $translations;
        $this->resource = $resource;
        $this->suggestions = $suggestions;
    }

    /**
     * Values for the smc_seolite data scope: the store view value over the default one (what the storefront reads).
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return array<string,mixed>
     */
    public function data(string $type, int $id, int $storeId, array $native = []): array
    {
        $values = $this->metaStore->get($type, $id, $storeId);
        foreach (MetaStore::STORE_META as $field) {
            // Only a CMS page on a store view edits them here; shown with the entity's value when not overridden.
            if ($type === 'cms_page' && $storeId > 0) {
                $values[$field] = $values[$field] !== '' ? $values[$field] : (string)($native[$field] ?? '');
            } else {
                unset($values[$field]);
            }
        }
        $image = $values['og_image'];
        $values['og_image'] = [];
        if ($image !== '') {
            $values['og_image'][] = [
                'name' => basename($image),
                'file' => $image,
                'url' => $this->mediaUrl($storeId) . $image,
            ];
        }
        $faq = $values['faq'];
        unset($values['faq']);
        if ($this->faqOn($type, $storeId)) {
            $values[self::FAQ] = [];
            foreach (MetaStore::decodeFaq($faq) as $i => $row) {
                $values[self::FAQ][] = ['record_id' => $i, 'position' => $i + 1] + $row;
            }
            $values[self::FAQ_SHOWN] = '1';
        }
        if (isset(self::TRANSLATED[$type])) {
            // storeId => linked entity, the entity itself left out (its rows are fixed, not selects).
            $values['translations'] = array_map('strval', array_filter(
                $id > 0 ? $this->translations->group($type, $id) : [],
                static fn ($entityId) => $entityId !== $id
            ));
            $values[self::TRANSLATIONS_SHOWN] = '1';
            $values['store_id'] = (string)$storeId;
        }
        return $values;
    }

    /**
     * The SMC field components, keyed by component name.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @param array{autoUrl?:string,title?:string,description?:string,imageNote?:string} $hints
     * @return array<string,array>
     */
    public function fields(string $type, int $id, int $storeId, array $hints = []): array
    {
        $raw = $storeId > 0 && $id > 0 ? ($this->metaStore->getRaw($type, $id, $storeId) ?? []) : [];
        [$defIndex, $defFollow] = explode(',', $this->resolver->robots(new Context($type, 0, $storeId)));
        $fields = [
            'canonical' => [
                'formElement' => 'input',
                'label' => __('Canonical URL override'),
                'placeholder' => isset($hints['autoUrl']) ? __('Automatic: %1', $hints['autoUrl']) : '',
                // Absolute http(s) URL or a /path: checked on save (SaveEntityMeta), validate-url would refuse paths.
                'notice' => __('Leave empty for automatic. Use only to point a near-duplicate at another URL.'),
            ],
            'keyphrase' => [
                'formElement' => 'input',
                'label' => __('Focus keyphrase'),
                'notice' => __('Stored by SeoLite; used only for scoring, never output in the page.'),
            ],
            'robots_index' => [
                'formElement' => 'select',
                'label' => __('Search engine indexing'),
                'options' => [
                    ['value' => '', 'label' => __('Use default (%1)', $defIndex === 'NOINDEX' ? __('Noindex') : __('Index'))],
                    ['value' => 'INDEX', 'label' => __('Index')],
                    ['value' => 'NOINDEX', 'label' => __('Noindex')],
                ],
            ],
            'robots_follow' => [
                'formElement' => 'select',
                'label' => __('Link following'),
                'options' => [
                    ['value' => '', 'label' => __('Use default (%1)', $defFollow === 'NOFOLLOW' ? __('Nofollow') : __('Follow'))],
                    ['value' => 'FOLLOW', 'label' => __('Follow')],
                    ['value' => 'NOFOLLOW', 'label' => __('Nofollow')],
                ],
            ],
            'og_title' => [
                'formElement' => 'input',
                'label' => __('Open Graph title'),
                'placeholder' => $hints['title'] ?? '',
            ],
            'og_description' => [
                'formElement' => 'input',
                'label' => __('Open Graph description'),
                'placeholder' => $hints['description'] ?? '',
            ],
            'og_image' => [
                'formElement' => 'fileUploader',
                'component' => 'Magento_Ui/js/form/element/file-uploader',
                'template' => 'SMCstylus_SeoLite/og-image',
                'label' => __('Open Graph image'),
                'notice' => $hints['imageNote'] ?? __('No image selected. Falls back to the default OG image from Settings.'),
                // The input is named after the data scope (product[smc_seolite][og_image]); post the file under one fixed name.
                'uploaderConfig' => [
                    'url' => $this->backendUrl->getUrl('smcseolite/og/upload'),
                    'paramName' => self::PREFIX . 'og_image',
                ],
                'allowedExtensions' => 'jpg jpeg png gif webp',
                'maxFileSize' => self::OG_MAX_BYTES,
                'isMultipleFiles' => false,
            ],
        ];
        $out = [];
        $sort = 0;
        foreach ($fields as $field => $config) {
            $config += [
                'componentType' => 'field',
                'dataType' => 'text',
                'dataScope' => self::SCOPE . '.' . $field,
                // CMS pages and Blog entries are assigned to store views whole: their values have no store scope.
                'scopeLabel' => $this->storeManager->isSingleStoreMode() || (isset(self::TRANSLATED[$type]) && $storeId === 0)
                    ? '' : __('[STORE VIEW]'),
                'sortOrder' => $sort += 10,
            ];
            if ($storeId > 0) {
                // Like Magento: ticked (and the field locked) while the store view has no value of its own.
                $config['service'] = ['template' => 'ui/form/element/helper/service'];
                $config['disabled'] = ($raw[$field] ?? '') === '';
            }
            $out[self::PREFIX . $field] = ['arguments' => ['data' => ['config' => self::noTmpl($config)]]];
        }
        if ($this->faqOn($type, $storeId)) {
            $out += $this->faqFields($storeId, ($raw['faq'] ?? '') === '');
        }
        return $out;
    }

    /**
     * The FAQ list is on the product / category form when the FAQ group and its entity switch are on (edited store view).
     *
     * @param string $type
     * @param int $storeId
     * @return bool
     */
    private function faqOn(string $type, int $storeId): bool
    {
        return in_array($type, ['product', 'category'], true) && $this->config->faqOn($type, $storeId ?: null);
    }

    /**
     * smc_faq: repeatable question / answer rows (data smc_seolite.smc_faq). A dynamicRows has no Use Default
     * service, so on a store view a separate checkbox posts use_default[smc_faq] and locks the rows while ticked.
     *
     * @param int $storeId
     * @param bool $useDefault the store view has no list of its own
     * @return array<string,array>
     */
    private function faqFields(int $storeId, bool $useDefault): array
    {
        // Rows added from the data after load do not get the list's disabled state: each cell follows it itself.
        $lock = $storeId > 0
            ? ['imports' => ['disabled' => 'ns = ${ $.ns }, index = ' . self::FAQ . ':disabled', '__disableTmpl' => ['disabled' => false]]]
            : [];
        $field = static fn (array $config): array => ['arguments' => ['data' => ['config' => self::noTmpl($config + $lock + [
            'componentType' => 'field',
            'dataType' => 'text',
        ])]]];
        $out = [self::FAQ => [
            'arguments' => ['data' => ['config' => self::noTmpl([
                'componentType' => 'dynamicRows',
                'label' => __('FAQ'),
                'addButtonLabel' => __('Add question'),
                'renderDefaultRecord' => false,
                'recordTemplate' => 'record',
                // Rows live at <data scope>.<component name>: smc_seolite.smc_faq.
                'dataScope' => self::SCOPE,
                'scopeLabel' => $this->storeManager->isSingleStoreMode() ? '' : __('[STORE VIEW]'),
                'additionalClasses' => 'smc-faq',
                'sortOrder' => 900,
            ] + ($storeId > 0 ? ['imports' => ['disabled' => '${ $.parentName }.' . self::FAQ . '_default:checked', '__disableTmpl' => ['disabled' => false]]] : []))]],
            'children' => ['record' => [
                'arguments' => ['data' => ['config' => [
                    'componentType' => 'container',
                    'component' => 'Magento_Ui/js/dynamic-rows/record',
                    'isTemplate' => true,
                    'is_collection' => true,
                    'positionProvider' => 'position',
                    'dataScope' => '',
                ]]],
                'children' => [
                    'question' => $field([
                        'formElement' => 'input',
                        'label' => __('Question'),
                        'dataScope' => 'question',
                        'sortOrder' => 10,
                        'validation' => ['required-entry' => true, 'max_text_length' => MetaStore::FAQ_MAX_QUESTION],
                    ]),
                    'answer' => $field([
                        'formElement' => 'textarea',
                        'label' => __('Answer'),
                        'dataScope' => 'answer',
                        'rows' => 3,
                        'sortOrder' => 20,
                        'validation' => ['required-entry' => true, 'max_text_length' => MetaStore::FAQ_MAX_ANSWER],
                    ]),
                    'position' => $field([
                        'formElement' => 'input',
                        'dataType' => 'number',
                        'dataScope' => 'position',
                        'visible' => false,
                        'sortOrder' => 30,
                    ]),
                    // The delete button template has no disable binding: hidden while the list is locked.
                    'action_delete' => ['arguments' => ['data' => ['config' => [
                        'componentType' => 'actionDelete',
                        'dataType' => 'text',
                        'label' => '',
                        'fit' => true,
                        'sortOrder' => 40,
                    ] + ($storeId > 0 ? ['imports' => [
                        'visible' => '!ns = ${ $.ns }, index = ' . self::FAQ . ':disabled',
                        '__disableTmpl' => ['visible' => false],
                    ]] : [])]]],
                ],
            ]],
        ]];
        if ($storeId > 0) {
            $out[self::FAQ . '_default'] = ['arguments' => ['data' => ['config' => self::noTmpl([
                'componentType' => 'field',
                'formElement' => 'checkbox',
                'prefer' => 'checkbox',
                'dataType' => 'boolean',
                'description' => __('Use Default Value'),
                'valueMap' => ['true' => '1', 'false' => '0'],
                'default' => $useDefault ? '1' : '0',
                // Not stored: only what it exports, the flag the save reads like the other fields' Use Default.
                'dataScope' => self::SCOPE . '.' . self::FAQ . '_default',
                'exports' => ['value' => '${ $.provider }:data.use_default.' . self::FAQ, '__disableTmpl' => ['value' => false]],
                'sortOrder' => 901,
            ])]]];
        }
        return $out;
    }

    /**
     * Config of the panel component (the fieldset itself).
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @param array $info label, name, namePath (provider path of the live name), stats (list of label/value/dot),
     *                    content (plain text), image (URL), urlPrefix, urlSuffix, keywords (native field name)
     * @return array
     */
    public function panel(string $type, int $id, int $storeId, array $info): array
    {
        $store = $this->editedStore($storeId);
        $base = $this->storeBase($storeId);
        $defaultOg = $this->config->defaultOgImage($store->getId() ? (int)$store->getId() : null);
        // The default the "Use default" robots option stands for (the entity's own values left out).
        $robots = $this->resolver->robots(new Context($type, 0, $storeId));
        $namePath = $info['namePath'] ?? '';
        unset($info['namePath']);
        return [
            'component' => self::COMPONENT,
            'label' => __('SMCstylus SEO'),
            'collapsible' => true,
            'opened' => true,
            'additionalClasses' => 'smc-seolite',
            'imports' => ['entityName' => '${ $.provider }:' . $namePath, '__disableTmpl' => ['entityName' => false]],
            // Entity text (names, content, store names, translation rows) is data, never a ${ } template.
            'ignoreTmpls' => ['panel' => true],
            'panel' => self::inert($info + [
                'type' => $type,
                'storeLabel' => $storeId > 0 ? $store->getName() . ' - ' . parse_url($base, PHP_URL_HOST) : __('All Store Views'),
                'storeCode' => $storeId > 0 ? strtoupper((string)$store->getCode()) : __('All'),
                'host' => (string)parse_url($base, PHP_URL_HOST),
                'base' => $base,
                'siteName' => (string)$store->getWebsite()->getName(),
                'defaultOg' => $defaultOg ? $this->mediaUrl((int)$store->getId()) . $defaultOg : '',
                'defaultIndex' => strtok($robots, ','),
                'hreflang' => $id > 0 ? $this->hreflangRows($type, $id, $storeId) : [],
                'keywords' => $info['keywords'] ?? 'meta_keyword',
                'ai' => $this->suggestions->card($type, $id, $storeId),
            ]),
        ];
    }

    /**
     * Active store views a CMS page / Blog entry assigned to $selfStores (0 = all) can be edited in, by id; [] when it
     * is in one store view only (its values then stay on All Store Views, as before).
     *
     * @param int[] $selfStores
     * @return array<int,Store>
     */
    public function editableStores(array $selfStores): array
    {
        $all = in_array(0, $selfStores, true);
        $out = [];
        foreach ($this->storeManager->getStores() as $sid => $store) {
            if ($store->getIsActive() && ($all || in_array((int)$sid, $selfStores, true))) {
                $out[(int)$sid] = $store;
            }
        }
        uasort($out, static fn ($a, $b) => (int)$a->getSortOrder() <=> (int)$b->getSortOrder());
        return count($out) > 1 ? $out : [];
    }

    /**
     * The store view asked for in the URL when the entity can be edited there, else 0 (All Store Views).
     *
     * @param int[] $selfStores
     * @return int
     */
    public function requestedStore(array $selfStores): int
    {
        $sid = (int)$this->request->getParam(self::STORE_PARAM, 0);
        return isset($this->editableStores($selfStores)[$sid]) ? $sid : 0;
    }

    /**
     * Panel config of the store view dropdown: one option per store view (and All Store Views) with the URL of
     * the same form in that scope; [] when there is nothing to pick. Also replaces the header's store label.
     *
     * @param int[] $selfStores
     * @param int $current
     * @return array
     */
    public function storeSwitch(array $selfStores, int $current): array
    {
        $stores = $this->editableStores($selfStores);
        if (!$stores) {
            return [];
        }
        $options = [['value' => '0', 'label' => (string)__('All Store Views'), 'url' => $this->scopeUrl(0)]];
        foreach ($stores as $sid => $store) {
            $options[] = ['value' => (string)$sid, 'label' => $store->getName() . ' (' . strtoupper((string)$store->getCode()) . ')',
                'url' => $this->scopeUrl($sid)];
        }
        $out = ['storeSwitch' => ['current' => (string)$current, 'options' => $options]];
        if ($current === 0) {
            $out += ['storeLabel' => (string)__('All Store Views'), 'storeCode' => (string)__('All')];
        }
        return $out;
    }

    /**
     * @param int $storeId
     * @return string the edited form's URL in that scope
     */
    private function scopeUrl(int $storeId): string
    {
        return $this->backendUrl->getUrl('*/*/*', ['_current' => true, self::STORE_PARAM => $storeId ?: null]);
    }

    /**
     * Whether the store view has its own value of the field (SeoLite table).
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @param string $field
     * @return bool
     */
    public function hasOwn(string $type, int $id, int $storeId, string $field): bool
    {
        return $id > 0 && (($this->metaStore->getRaw($type, $id, $storeId) ?? [])[$field] ?? '') !== '';
    }

    /**
     * Use Default Value on a store view for a field whose default is the entity's own value: ticked and locked
     * while the store view has none of its own.
     *
     * @param array $config field config
     * @param bool $useDefault
     * @return array
     */
    public static function storeScoped(array $config, bool $useDefault): array
    {
        return array_replace($config, [
            'service' => ['template' => 'ui/form/element/helper/service'],
            'disabled' => $useDefault,
            'scopeLabel' => __('[STORE VIEW]'),
        ]);
    }

    /**
     * The editable "Translations of this page" table (CMS pages, Blog entities): one row per store view of the
     * website, a select of the entities assigned to that store view (fields smc_tr_<storeId>, data scope
     * smc_seolite.translations.<storeId>) except where the entity itself is assigned.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId store view shown in the panel (its website is used)
     * @param int[] $selfStores store views the entity is assigned to (0 = all)
     * @param string $name the entity's title
     * @return array{fields:array<string,array>,panel:array}
     */
    public function translations(string $type, int $id, int $storeId, array $selfStores, string $name): array
    {
        $store = $this->editedStore($storeId);
        $cms = $type === 'cms_page';
        $group = $id > 0 ? $this->translations->group($type, $id) : [];
        // No manual group: CMS pages may still be linked by the same identifier.
        $auto = $cms && !$group && $id > 0 ? $this->hreflang->forEntity($type, $id, (int)$store->getId()) : [];
        $all = in_array(0, $selfStores, true);
        $fields = $rows = [];
        $stores = $store->getWebsite()->getStores();
        uasort($stores, static fn($a, $b) => (int)$a->getSortOrder() <=> (int)$b->getSortOrder());
        foreach ($stores as $sid => $s) {
            $sid = (int)$sid;
            $row = ['code' => strtoupper((string)$s->getCode()), 'store' => (string)$s->getName(), 'field' => '', 'label' => '', 'off' => false];
            if (!$s->getIsActive()) {
                $row = ['status' => (string)__('Store disabled'), 'cls' => 'n', 'off' => true] + $row;
            } elseif ($all || in_array($sid, $selfStores, true)) {
                $row['label'] = (string)($cms ? __('This page: %1', $name) : __('This entry: %1', $name));
                $row += ['status' => (string)__('Editing'), 'cls' => 'n'];
            } else {
                $row['field'] = 'smc_tr_' . $sid;
                $fields[$row['field']] = ['arguments' => ['data' => ['config' => self::noTmpl([
                    'componentType' => 'field',
                    'formElement' => 'select',
                    'dataType' => 'text',
                    'dataScope' => self::SCOPE . '.translations.' . $sid,
                    'label' => (string)$s->getName(),
                    'caption' => (string)__('(none)'),
                    'options' => $this->translationOptions($type, $id, $sid),
                ])]]];
                $linked = isset($group[$sid]) && $group[$sid] !== $id;
                $row += $linked ? ['status' => (string)__('Linked'), 'cls' => 'g']
                    : (isset($auto[$sid]) ? ['status' => (string)__('Same identifier (automatic)'), 'cls' => 'g']
                    : ['status' => (string)__('No translation'), 'cls' => 'a']);
            }
            $rows[] = $row;
        }
        $default = $this->storeManager->getStore($this->config->xDefaultStoreId((int)$store->getWebsiteId()));
        return ['fields' => $fields, 'panel' => [
            'intro' => (string)($cms
                ? __('Each store view has its own CMS page. Pick the page that translates this one.')
                : __('Entries are assigned per store view. Pick the one that translates this one.')),
            'note' => (string)($cms
                ? __('Pages with the same identifier are matched automatically (Settings). A manual choice here wins.')
                : __('Blog entries are matched only manually.')),
            'xdefault' => (string)__('x-default = %1 (from settings). The mapping is shared: saving it here updates the linked entries too.', strtoupper((string)$default->getCode())),
            'rows' => $rows,
        ]];
    }

    /**
     * Whether $entityId may be picked as the translation in $storeId of an entity of $websiteId: the store view is
     * active and in that website, and the entity exists and is assigned to it (or to all store views).
     *
     * @param string $type
     * @param int $entityId
     * @param int $storeId
     * @param int $websiteId
     * @return bool
     */
    public function isAssignable(string $type, int $entityId, int $storeId, int $websiteId): bool
    {
        if (!isset(self::TRANSLATED[$type]) || $entityId <= 0 || $storeId <= 0) {
            return false;
        }
        try {
            $store = $this->storeManager->getStore($storeId);
        } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
            return false;
        }
        if (!$store->getIsActive() || (int)$store->getWebsiteId() !== $websiteId) {
            return false;
        }
        $key = self::TRANSLATED[$type][1];
        return (bool)$this->resource->getConnection()->fetchOne(
            $this->assignable($type, $storeId)->where("e.$key = ?", $entityId)->limit(1)
        );
    }

    /**
     * Entities assigned explicitly to a store view (not those on all store views, nor the CMS system pages), the
     * edited one left out.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return list<array{value:string,label:string}>
     */
    private function translationOptions(string $type, int $id, int $storeId): array
    {
        $key = self::TRANSLATED[$type][1];
        // "(none)" is the select's caption, not an option: a value-'' option makes Magento's select (knockout) fall
        // back to the first real option, which then gets saved as a link nobody picked.
        $options = [];
        $rows = $this->resource->getConnection()->fetchAll($this->assignable($type, $storeId)->where("e.$key <> ?", $id));
        foreach ($rows as $row) {
            $options[] = [
                'value' => (string)$row[$key],
                'label' => $row['title'] . ' (/' . $row['identifier'] . ')' . ((int)$row['is_active'] ? '' : ' - ' . __('disabled')),
            ];
        }
        return $options;
    }

    /**
     * @param string $type
     * @param int $storeId
     * @return \Magento\Framework\DB\Select entities assigned explicitly to the store view
     */
    private function assignable(string $type, int $storeId)
    {
        [$table, $key] = self::TRANSLATED[$type];
        $db = $this->resource->getConnection();
        if ($type === 'cms_page') {
            return $db->select()->from(['e' => $this->resource->getTableName($table)], [$key, 'title', 'identifier', 'is_active'])
                ->join(['s' => $this->resource->getTableName('cms_page_store')], 's.page_id = e.page_id', [])
                ->where('s.store_id = ?', $storeId)->where('e.identifier NOT IN (?)', $this->systemIdentifiers($storeId))
                ->group('e.page_id')->order('e.title');
        }
        return $db->select()->from(['e' => $this->resource->getTableName($table)], [$key, 'title' => 'name', 'identifier' => 'url_key', 'is_active' => 'enabled'])
            ->where('FIND_IN_SET(?, e.store_ids)', $storeId)->order('e.name');
    }

    /**
     * Identifiers of the CMS system pages (no-route, home, no-cookies); the setting may be "identifier|id".
     *
     * @param int $storeId
     * @return string[] never empty (an empty IN () is invalid SQL)
     */
    private function systemIdentifiers(int $storeId): array
    {
        $out = [''];
        foreach (['cms_no_route', 'cms_home_page', 'cms_no_cookies'] as $name) {
            $value = trim(explode('|', (string)$this->scopeConfig->getValue('web/default/' . $name, ScopeInterface::SCOPE_STORE, $storeId))[0]);
            if ($value !== '') {
                $out[] = $value;
            }
        }
        return $out;
    }

    /**
     * Field config with its texts (label, placeholder, notice, option labels) kept out of Magento UI's ${ } template
     * rendering: they may hold entity names or titles.
     *
     * @param array $config
     * @return array
     */
    public static function noTmpl(array $config): array
    {
        $keys = [];
        foreach (['label', 'placeholder', 'notice', 'caption'] as $key) {
            if (isset($config[$key])) {
                $config[$key] = self::inert((string)$config[$key]);
                $keys[$key] = true;
            }
        }
        foreach ($config['options'] ?? [] as $i => $option) {
            $config['options'][$i] = ['label' => self::inert((string)$option['label']), '__disableTmpl' => true] + $option;
        }
        $current = $config['__disableTmpl'] ?? [];
        $config['__disableTmpl'] = $current === true ? true : $keys + (is_array($current) ? $current : []);
        return $config;
    }

    /**
     * Defense in depth: "${" in any string becomes "$" + zero-width space + "{", which no template engine evaluates.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function inert($value)
    {
        if (is_array($value)) {
            return array_map([self::class, 'inert'], $value);
        }
        if (is_string($value) || $value instanceof \Magento\Framework\Phrase) {
            return str_replace('${', "\$\u{200B}{", (string)$value);
        }
        return $value;
    }

    /**
     * One row per store view of the website (disabled ones too), plus x-default.
     *
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @return list<array{store:string,lang:string,url:string,status:string,cls:string,editing:bool,off:bool}>
     */
    public function hreflangRows(string $type, int $id, int $storeId): array
    {
        $store = $this->editedStore($storeId);
        $urls = $this->hreflang->forEntity($type, $id, (int)$store->getId());
        $rows = [];
        $stores = $store->getWebsite()->getStores();
        uasort($stores, static fn($a, $b) => (int)$a->getSortOrder() <=> (int)$b->getSortOrder());
        foreach ($stores as $sid => $s) {
            $sid = (int)$sid;
            $active = (bool)$s->getIsActive();
            $url = $urls[$sid] ?? '';
            $rows[] = [
                'store' => (string)$s->getName(),
                'lang' => $this->config->languageCode($sid),
                'url' => $url,
                'status' => (string)(!$active ? __('Store disabled') : ($url !== '' ? __('Has URL') : __('Missing, not emitted'))),
                'cls' => !$active ? 'n' : ($url !== '' ? 'g' : 'r'),
                'editing' => $sid === $storeId,
                'off' => !$active,
            ];
        }
        $default = $this->config->xDefaultStoreId((int)$store->getWebsiteId());
        if (isset($urls[$default]) && count($urls) > 1) {
            $rows[] = [
                'store' => 'x-default',
                'lang' => 'x-default',
                'url' => $urls[$default],
                'status' => (string)__('= %1 (from settings)', $this->storeManager->getStore($default)->getName()),
                'cls' => 'n',
                'editing' => false,
                'off' => false,
            ];
        }
        return $rows;
    }

    /**
     * Plain text of an entity's content, for the keyphrase and relevance scores.
     *
     * @param string $html
     * @return string
     */
    public function plainText(string $html): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)))));
        return mb_substr($text, 0, 6000);
    }

    /**
     * Storefront base URL of the edited store view.
     *
     * @param int $storeId
     * @return string
     */
    public function storeBase(int $storeId): string
    {
        return $this->editedStore($storeId)->getBaseUrl(UrlInterface::URL_TYPE_LINK, true);
    }

    /**
     * The store view being edited; "All Store Views" shows the default store view.
     *
     * @param int $storeId
     * @return Store
     */
    private function editedStore(int $storeId): Store
    {
        return $storeId > 0 ? $this->storeManager->getStore($storeId) : $this->storeManager->getDefaultStoreView();
    }

    /**
     * @param int $storeId
     * @return string
     */
    private function mediaUrl(int $storeId): string
    {
        return $this->editedStore($storeId)->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
    }
}
