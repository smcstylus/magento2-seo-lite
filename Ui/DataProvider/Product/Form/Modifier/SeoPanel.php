<?php
/**
 * SMCstylus_SeoLite – "SMCstylus SEO" panel in the product form.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Ui\DataProvider\Product\Form\Modifier;

use Magento\Catalog\Model\Locator\LocatorInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Ui\DataProvider\Product\Form\Modifier\AbstractModifier;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Ui\PanelBuilder;

/**
 * Runs after Eav (builds the native "search-engine-optimization" group) and ProductUrlRewrite (adds the redirect
 * checkbox next to url_key). Moves the native SEO fields into the "SMCstylus SEO" fieldset with their own config,
 * so Magento still loads, saves and offers "Use Default Value" for them, adds the SMC fields and hides the native
 * group. Switch off = the meta and data are returned untouched.
 */
class SeoPanel extends AbstractModifier
{
    public const GROUP = 'smcstylus_seo';
    /** Group codes of the native SEO group (Magento's default, and the British spelling some sets use). */
    public const NATIVE_GROUPS = ['search-engine-optimization', 'search_engine_optimisation'];
    public const NATIVE_FIELDS = ['url_key', 'meta_title', 'meta_description', 'meta_keyword'];
    private const LABELS = [
        'url_key' => 'URL key',
        'meta_title' => 'SEO title',
        'meta_description' => 'Meta description',
        'meta_keyword' => 'Meta keywords',
    ];
    private const NOTES = [
        'meta_title' => 'Stored in meta_title. Empty = fallback template from Settings.',
        'meta_description' => 'Stored in meta_description.',
        'meta_keyword' => 'Native meta_keyword. Ignored by Google; kept for other engines.',
    ];

    /** @var LocatorInterface */
    private LocatorInterface $locator;
    /** @var Config */
    private Config $config;
    /** @var PanelBuilder */
    private PanelBuilder $builder;
    /** @var Visibility */
    private Visibility $visibility;
    /** @var ScopeConfigInterface */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @param LocatorInterface $locator
     * @param Config $config
     * @param PanelBuilder $builder
     * @param Visibility $visibility
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        LocatorInterface $locator,
        Config $config,
        PanelBuilder $builder,
        Visibility $visibility,
        ScopeConfigInterface $scopeConfig
    ) {
        $this->locator = $locator;
        $this->config = $config;
        $this->builder = $builder;
        $this->visibility = $visibility;
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @inheritdoc
     */
    public function modifyData(array $data)
    {
        $id = (int)$this->locator->getProduct()->getId();
        if (!$id || !$this->config->isPanelOn('product')) {
            return $data;
        }
        $data[$id][self::DATA_SOURCE_DEFAULT][PanelBuilder::SCOPE] = $this->builder->data('product', $id, $this->storeId());
        return $data;
    }

    /**
     * @inheritdoc
     */
    public function modifyMeta(array $meta)
    {
        $group = null;
        foreach (self::NATIVE_GROUPS as $code) {
            if (isset($meta[$code]['children'])) {
                $group = $code;
                break;
            }
        }
        if ($group === null || !$this->config->isPanelOn('product')) {
            return $meta;
        }
        $native = &$meta[$group]['children'];
        $children = [];
        foreach (self::NATIVE_FIELDS as $code) {
            $container = self::CONTAINER_PREFIX . $code;
            if (!isset($native[$container]['children'])) {
                continue;
            }
            // The container's fields (url_key + url_key_create_redirect) become direct children of the panel.
            foreach ($native[$container]['children'] as $name => $child) {
                $config = &$child['arguments']['data']['config'];
                if ($name === $code) {
                    $config['label'] = __(self::LABELS[$code]);
                    if (isset(self::NOTES[$code])) {
                        $config['notice'] = __(self::NOTES[$code]);
                    }
                }
                unset($config);
                $children[$name] = $child;
            }
            unset($native[$container]);
        }
        if (!$children) {
            return $meta;
        }
        // Anything else an attribute set put in the native group stays there, visible.
        $sortOrder = (int)($meta[$group]['arguments']['data']['config']['sortOrder'] ?? 0) ?: 90;
        if (!$native) {
            unset($meta[$group]);
        }
        unset($native);

        $product = $this->locator->getProduct();
        $id = (int)$product->getId();
        $storeId = $this->storeId();
        $name = (string)$product->getName();
        $suffix = (string)$this->scopeConfig->getValue('catalog/seo/product_url_suffix', ScopeInterface::SCOPE_STORE, $storeId);
        $meta[self::GROUP] = [
            'arguments' => ['data' => ['config' => [
                'componentType' => 'fieldset',
                'dataScope' => self::DATA_SCOPE_PRODUCT,
                'sortOrder' => $sortOrder,
            ] + $this->builder->panel('product', $id, $storeId, [
                'label' => (string)__('Product'),
                'name' => $name,
                'namePath' => 'data.product.name',
                'stats' => $this->stats($product),
                'content' => $this->builder->plainText((string)$product->getData('short_description') . ' ' . (string)$product->getData('description')),
                'image' => $this->imageUrl((string)$product->getData('image')),
                'urlPrefix' => '',
                'urlSuffix' => $suffix,
                'keywords' => 'meta_keyword',
            ])]],
            'children' => $children + $this->builder->fields('product', $id, $storeId, [
                'autoUrl' => $this->builder->storeBase($storeId) . $product->getData('url_key') . $suffix,
                'title' => (string)($product->getData('meta_title') ?: $name),
                'description' => (string)$product->getData('meta_description'),
                'imageNote' => __('No image selected. Falls back to the product base image, then the default OG image from Settings.'),
            ]),
        ];
        return $meta;
    }

    /**
     * @return int
     */
    private function storeId(): int
    {
        return (int)$this->locator->getStore()->getId();
    }

    /**
     * @param \Magento\Catalog\Api\Data\ProductInterface $product
     * @return list<array{label:string,value:string,dot:string}>
     */
    private function stats($product): array
    {
        $enabled = (int)$product->getStatus() === Status::STATUS_ENABLED;
        $visibility = (int)$product->getVisibility();
        return [
            ['label' => (string)__('Status'), 'value' => (string)($enabled ? __('Enabled') : __('Disabled')), 'dot' => $enabled ? 'g' : 'r'],
            ['label' => (string)__('Visibility'), 'value' => (string)($this->visibility->getOptionText($visibility) ?: ''), 'dot' => ''],
        ];
    }

    /**
     * @param string $file
     * @return string
     */
    private function imageUrl(string $file): string
    {
        if ($file === '' || $file === 'no_selection') {
            return '';
        }
        return $this->locator->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . 'catalog/product/' . ltrim($file, '/');
    }
}
