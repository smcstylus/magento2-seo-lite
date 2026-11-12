<?php
/**
 * SMCstylus_SeoLite – "SMCstylus SEO" panel in the CMS page form.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Ui\DataProvider\Cms;

use Magento\Cms\Model\Page\DataProvider;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Ui\PanelBuilder;

/**
 * cms_page_form.xml declares the "smcstylus_seo" fieldset with copies of the native SEO fields. Panel on: the native
 * fieldset is disabled, the panel gets the SMC fields, the translations table and its config. A CMS page is assigned
 * to store views as a whole (no store switcher, no Use Default Value), so its SMC values live on store 0; the panel
 * previews it in the first store view it is assigned to. Panel off: the panel is disabled, the native fieldset is
 * exactly Magento's.
 */
class SeoPanelPlugin
{
    private const NATIVE = 'search_engine_optimisation';
    private const PANEL = 'smcstylus_seo';
    private const TYPE = 'cms_page';

    /** @var Config */
    private Config $config;
    /** @var PanelBuilder */
    private PanelBuilder $builder;

    /**
     * @param Config $config
     * @param PanelBuilder $builder
     */
    public function __construct(Config $config, PanelBuilder $builder)
    {
        $this->config = $config;
        $this->builder = $builder;
    }

    /**
     * @param DataProvider $subject
     * @param array $meta
     * @return array
     */
    public function afterGetMeta(DataProvider $subject, $meta)
    {
        if (!$this->config->isPanelOn('cms')) {
            $meta[self::PANEL]['arguments']['data']['config']['componentDisabled'] = true;
            return $meta;
        }
        $data = (array)$subject->getData();
        $page = (array)(reset($data) ?: []);
        $id = (int)($page['page_id'] ?? 0);
        $stores = array_map('intval', (array)($page['store_id'] ?? []));
        $storeId = (int)(current(array_diff($stores, [0])) ?: 0);
        $name = (string)($page['title'] ?? '');
        $meta[self::NATIVE]['arguments']['data']['config']['componentDisabled'] = true;

        $active = (int)($page['is_active'] ?? 1) === 1;
        $translations = $this->builder->translations(self::TYPE, $id, $storeId, $stores, $name);
        $config = $this->builder->panel(self::TYPE, $id, $storeId, [
            'label' => (string)__('CMS page'),
            'name' => $name,
            'namePath' => 'data.title',
            'stats' => [
                ['label' => (string)__('Status'), 'value' => (string)($active ? __('Enabled') : __('Disabled')), 'dot' => $active ? 'g' : 'r'],
                ['label' => (string)__('Layout'), 'value' => (string)($page['page_layout'] ?? ''), 'dot' => ''],
            ],
            'content' => $this->builder->plainText((string)($page['content'] ?? '')),
            'image' => '',
            'urlPrefix' => '',
            'urlSuffix' => '',
            'urlKey' => 'identifier',
            'keywords' => 'meta_keywords',
            'translations' => $translations['panel'],
        ]);
        $meta[self::PANEL]['arguments']['data']['config'] = array_replace(
            $meta[self::PANEL]['arguments']['data']['config'] ?? [],
            $config
        );
        $meta[self::PANEL]['children'] = ($meta[self::PANEL]['children'] ?? [])
            + $this->builder->fields(self::TYPE, $id, 0, [
                'autoUrl' => $this->builder->storeBase($storeId) . ($page['identifier'] ?? ''),
                'title' => (string)(($page['meta_title'] ?? '') ?: $name),
                'description' => (string)($page['meta_description'] ?? ''),
            ])
            + $translations['fields'];
        return $meta;
    }

    /**
     * @param DataProvider $subject
     * @param array|null $data
     * @return array|null
     */
    public function afterGetData(DataProvider $subject, $data)
    {
        if (!is_array($data) || !$this->config->isPanelOn('cms')) {
            return $data;
        }
        foreach ($data as $id => $page) {
            if ((int)$id > 0 && is_array($page) && !isset($page[PanelBuilder::SCOPE])) {
                $data[$id][PanelBuilder::SCOPE] = $this->builder->data(self::TYPE, (int)$id, 0);
            }
        }
        return $data;
    }
}
