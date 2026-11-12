<?php
/**
 * SMCstylus_SeoLite – "SMCstylus SEO" panel in the category form.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Ui\DataProvider\Category;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Category\DataProvider;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\ScopeInterface;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Ui\PanelBuilder;

/**
 * category_form.xml declares the "smcstylus_seo" fieldset with copies of the native SEO fields. Panel on: the native
 * fieldset is disabled (never built), the panel gets the native fields' "Use Default Value" state, the SMC fields and
 * its config. Panel off: the panel is disabled and the native fieldset is exactly Magento's.
 */
class SeoPanelPlugin
{
    private const NATIVE = 'search_engine_optimization';
    private const PANEL = 'smcstylus_seo';
    private const NATIVE_FIELDS = ['url_key', 'meta_title', 'meta_description', 'meta_keywords'];
    private const NOTES = [
        'meta_title' => 'Stored in meta_title. Empty = fallback template from Settings.',
        'meta_description' => 'Stored in meta_description.',
        'meta_keywords' => 'Native meta_keywords. Ignored by Google; kept for other engines.',
    ];

    /** @var Config */
    private Config $config;
    /** @var PanelBuilder */
    private PanelBuilder $builder;
    /** @var RequestInterface */
    private RequestInterface $request;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param Config $config
     * @param PanelBuilder $builder
     * @param RequestInterface $request
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(Config $config, PanelBuilder $builder, RequestInterface $request, ScopeConfigInterface $scopeConfig)
    {
        $this->config = $config;
        $this->builder = $builder;
        $this->request = $request;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @param DataProvider $subject
     * @param array $meta
     * @return array
     */
    public function afterGetMeta(DataProvider $subject, $meta)
    {
        if (!$this->config->isPanelOn('category')) {
            $meta[self::PANEL]['arguments']['data']['config']['componentDisabled'] = true;
            return $meta;
        }
        $category = $subject->getCurrentCategory();
        $id = $category ? (int)$category->getId() : 0;
        $storeId = $this->storeId();
        foreach (self::NATIVE_FIELDS as $code) {
            $native = $meta[self::NATIVE]['children'][$code]['arguments']['data']['config'] ?? [];
            $config = array_intersect_key($native, array_flip(['service', 'disabled']));
            if (isset(self::NOTES[$code])) {
                $config['notice'] = __(self::NOTES[$code]);
            }
            $meta[self::PANEL]['children'][$code]['arguments']['data']['config'] = array_replace(
                $meta[self::PANEL]['children'][$code]['arguments']['data']['config'] ?? [],
                $config,
                ['label' => $this->label($code)]
            );
        }
        $meta[self::NATIVE]['arguments']['data']['config']['componentDisabled'] = true;

        $name = $category ? (string)$category->getName() : '';
        $suffix = (string)$this->scopeConfig->getValue('catalog/seo/category_url_suffix', ScopeInterface::SCOPE_STORE, $storeId);
        $path = $category ? (string)$category->getUrlPath() : '';
        $prefix = str_contains($path, '/') ? substr($path, 0, strrpos($path, '/') + 1) : '';
        $meta[self::PANEL]['arguments']['data']['config'] = array_replace(
            $meta[self::PANEL]['arguments']['data']['config'] ?? [],
            $this->builder->panel('category', $id, $storeId, [
                'label' => (string)__('Category'),
                'name' => $name,
                'namePath' => 'data.name',
                'stats' => $category ? $this->stats($category) : [],
                'content' => $category ? $this->builder->plainText((string)$category->getData('description')) : '',
                'image' => $category ? (string)$category->getImageUrl() : '',
                'urlPrefix' => $prefix,
                'urlSuffix' => $suffix,
                'keywords' => 'meta_keywords',
            ])
        );
        $meta[self::PANEL]['children'] = ($meta[self::PANEL]['children'] ?? []) + $this->builder->fields('category', $id, $storeId, [
            'autoUrl' => $this->builder->storeBase($storeId) . $path . $suffix,
            'title' => $category ? (string)($category->getData('meta_title') ?: $name) : '',
            'description' => $category ? (string)$category->getData('meta_description') : '',
            'imageNote' => __('No image selected. Falls back to the category image, then the default OG image from Settings.'),
        ]);
        return $meta;
    }

    /**
     * @param DataProvider $subject
     * @param array|null $data
     * @return array|null
     */
    public function afterGetData(DataProvider $subject, $data)
    {
        $category = $subject->getCurrentCategory();
        $id = $category ? (int)$category->getId() : 0;
        if (!$id || !isset($data[$id]) || !$this->config->isPanelOn('category')) {
            return $data;
        }
        $data[$id][PanelBuilder::SCOPE] = $this->builder->data('category', $id, $this->storeId());
        return $data;
    }

    /**
     * @param string $code
     * @return \Magento\Framework\Phrase
     */
    private function label(string $code)
    {
        return match ($code) {
            'url_key' => __('URL key'),
            'meta_title' => __('SEO title'),
            'meta_description' => __('Meta description'),
            default => __('Meta keywords'),
        };
    }

    /**
     * @return int
     */
    private function storeId(): int
    {
        return (int)$this->request->getParam('store', 0);
    }

    /**
     * @param Category $category
     * @return list<array{label:string,value:string,dot:string}>
     */
    private function stats(Category $category): array
    {
        $active = (bool)$category->getIsActive();
        return [
            ['label' => (string)__('Status'), 'value' => (string)($active ? __('Enabled') : __('Disabled')), 'dot' => $active ? 'g' : 'r'],
            ['label' => (string)__('In menu'), 'value' => (string)($category->getIncludeInMenu() ? __('Yes') : __('No')), 'dot' => ''],
        ];
    }
}
