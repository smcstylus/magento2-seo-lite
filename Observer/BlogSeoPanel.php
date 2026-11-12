<?php
/**
 * SMCstylus_SeoLite – "SMCstylus SEO" panel in the Blog post, category, tag and topic forms.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Observer;

use Magento\Config\Model\Config\Source\Design\Robots;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Block\Adminhtml\Panel;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Ui\PanelBuilder;

/**
 * adminhtml_blog_edit_form_prepare_form (dispatched only by SMCstylus_Blog, so nothing runs without it). Panel on:
 * the Blog's "seo_fieldset" and its url_key field are replaced by the panel, whose inputs carry the Blog's own names
 * (post[meta_title], ...), so the Blog's save keeps writing meta_title/description/keywords/robots in its own format;
 * robots stays the Blog's meta_robots (the single source for Blog). The SMC fields post as smc_seolite[...].
 */
class BlogSeoPanel implements ObserverInterface
{
    /** Form field name suffix => content field. */
    private const KINDS = ['post' => 'post_content', 'category' => 'description', 'tag' => 'description', 'topic' => 'description'];
    private const NATIVE = ['url_key', 'meta_title', 'meta_description', 'meta_keywords', 'meta_robots'];

    /** @var Config */
    private Config $config;
    /** @var PanelBuilder */
    private PanelBuilder $builder;
    /** @var RequestInterface */
    private RequestInterface $request;
    /** @var Robots */
    private Robots $robots;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ObjectManagerInterface */
    private ObjectManagerInterface $objectManager;

    /**
     * @param Config $config
     * @param PanelBuilder $builder
     * @param RequestInterface $request
     * @param Robots $robots
     * @param StoreManagerInterface $storeManager
     * @param ObjectManagerInterface $objectManager Blog helper, only once the Blog dispatched its event
     */
    public function __construct(
        Config $config,
        PanelBuilder $builder,
        RequestInterface $request,
        Robots $robots,
        StoreManagerInterface $storeManager,
        ObjectManagerInterface $objectManager
    ) {
        $this->config = $config;
        $this->builder = $builder;
        $this->request = $request;
        $this->robots = $robots;
        $this->storeManager = $storeManager;
        $this->objectManager = $objectManager;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $block = $observer->getEvent()->getData('block');
        $form = $block ? $block->getForm() : null;
        $kind = $form instanceof Form ? (string)$form->getFieldNameSuffix() : '';
        $type = 'blog_' . $kind;
        if (!isset(self::KINDS[$kind]) || !$this->config->isPanelOn($type) || !$form->getElement('seo_fieldset')) {
            return;
        }
        $value = static fn (string $code) => $form->getElement($code) ? $form->getElement($code)->getValue() : null;
        $native = [];
        foreach (self::NATIVE as $code) {
            $native[$code] = (string)$value($code);
        }
        // Out: the Blog's SEO card and its URL key field (the panel carries both).
        foreach ($form->getElement('seo_fieldset')->getElements() as $element) {
            $form->removeField($element->getId());
        }
        // Data\Form::removeField() only drops the id index (getElement()); the rendered collection needs remove() too.
        $form->getElements()->remove('seo_fieldset');
        $form->removeField('seo_fieldset');
        if ($form->getElement('url_key')) {
            $form->getElement('url_key')->getContainer()->removeField('url_key');
        }

        $id = $this->request->getParam('duplicate') ? 0 : (int)$this->request->getParam('id');
        $stores = $value('store_ids');
        $stores = array_map('intval', is_array($stores) ? $stores : explode(',', (string)$stores));
        $storeId = (int)(current(array_diff($stores, [0])) ?: 0);
        $name = (string)$value('name');
        $enabled = (int)$value('enabled') === 1;
        [$prefix, $suffix] = $this->urlParts($kind, $storeId);
        $image = $kind === 'post' ? $this->imageUrl((string)$value('image'), $storeId) : '';
        $translations = $this->builder->translations($type, $id, $storeId, $stores, $name);

        $panel = $this->builder->panel($type, $id, $storeId, [
            'label' => (string)__('Blog %1', $kind),
            'name' => $name,
            'stats' => [
                ['label' => (string)__('Status'), 'value' => (string)($enabled ? __('Enabled') : __('Disabled')), 'dot' => $enabled ? 'g' : 'r'],
            ],
            'content' => $this->builder->plainText((string)$value(self::KINDS[$kind]) . ' ' . (string)$value('short_description')),
            'image' => $image,
            'urlPrefix' => $prefix,
            'urlSuffix' => $suffix,
            'keywords' => 'meta_keywords',
            'translations' => $translations['panel'],
        ]);
        $hints = [
            'autoUrl' => $this->builder->storeBase($storeId) . $prefix . $native['url_key'] . $suffix,
            'title' => $native['meta_title'] ?: $name,
            'description' => $native['meta_description'],
        ];
        if ($kind === 'post') {
            $hints['imageNote'] = __('No image selected. Falls back to the post featured image, then the default OG image from Settings.');
        }
        $smc = $this->builder->fields($type, $id, 0, $hints);
        // Blog robots live in its own meta_robots (one select), not in the SeoLite table.
        unset($smc[PanelBuilder::PREFIX . 'robots_index'], $smc[PanelBuilder::PREFIX . 'robots_follow']);

        /** @var Panel $renderer */
        $renderer = $block->getLayout()->createBlock(Panel::class);
        $renderer->setPanel(
            $panel,
            $this->nativeFields($kind) + $smc + $translations['fields'],
            [$kind => $native, PanelBuilder::SCOPE => $this->builder->data($type, $id, 0)]
        );
        $form->addFieldset('smc_seolite_fieldset', ['class' => 'smc-seolite-host'])
            ->addField('smc_seolite_panel', 'note', [])
            ->setRenderer($renderer);
    }

    /**
     * The Blog's own SEO fields, posted under its form name (post[meta_title], ...).
     *
     * @param string $kind
     * @return array<string,array>
     */
    private function nativeFields(string $kind): array
    {
        $fields = [
            'meta_title' => ['formElement' => 'input', 'label' => __('SEO title'),
                'notice' => __('Blog meta_title. Empty = fallback template from Settings.')],
            'meta_description' => ['formElement' => 'textarea', 'label' => __('Meta description'),
                'notice' => __('Blog meta_description.')],
            'url_key' => ['formElement' => 'input', 'label' => __('URL key')],
            'meta_robots' => ['formElement' => 'select', 'label' => __('Search engine indexing and link following'),
                'options' => $this->robots->toOptionArray(),
                'notice' => __('Blog meta_robots (the Blog keeps robots in its own field).')],
            'meta_keywords' => ['formElement' => 'textarea', 'label' => __('Meta keywords'),
                'notice' => __('Blog meta_keywords. Ignored by Google; kept for other engines.')],
        ];
        $out = [];
        foreach ($fields as $code => $config) {
            $out[$code] = ['arguments' => ['data' => ['config' => $config + [
                'dataType' => 'text',
                'dataScope' => $kind . '.' . $code,
            ]]]];
        }
        return $out;
    }

    /**
     * What comes before and after the URL key in the entity's storefront URL (blog/post/ ... .html).
     *
     * @param string $kind
     * @param int $storeId
     * @return array{0:string,1:string}
     */
    private function urlParts(string $kind, int $storeId): array
    {
        try {
            $store = $storeId ?: null;
            $url = (string)$this->objectManager->get(\SMCstylus\Blog\Helper\Data::class)->getBlogUrl('__smc_key__', $kind, $store);
            $path = (string)parse_url($url, PHP_URL_PATH);
            $base = (string)parse_url($this->builder->storeBase($storeId), PHP_URL_PATH);
            $path = str_starts_with($path, $base) ? substr($path, strlen($base)) : ltrim($path, '/');
            [$prefix, $suffix] = explode('__smc_key__', $path, 2) + [1 => ''];
            return [$prefix, $suffix];
        } catch (\Throwable $e) {
            return ['', ''];
        }
    }

    /**
     * @param string $file
     * @param int $storeId
     * @return string
     */
    private function imageUrl(string $file, int $storeId): string
    {
        $file = ltrim($file, '/');
        if ($file === '') {
            return '';
        }
        $path = str_starts_with($file, 'smcstylus/blog/') ? $file : 'smcstylus/blog/post/' . $file;
        $store = $storeId ? $this->storeManager->getStore($storeId) : $this->storeManager->getDefaultStoreView();
        return $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . $path;
    }
}
