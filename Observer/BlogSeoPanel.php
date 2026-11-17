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
 * An entry in several store views gets the store view dropdown (?smc_store=<id>): the Blog keeps its meta fields as a
 * JSON map storeId => value, so the edited store view's value posts as post[meta_title][<id>] (Use Default = not
 * posted) and the other store views' values post along unchanged as hidden inputs; the URL key stays shared.
 */
class BlogSeoPanel implements ObserverInterface
{
    /** Form field name suffix => content field. */
    private const KINDS = ['post' => 'post_content', 'category' => 'description', 'tag' => 'description', 'topic' => 'description'];
    private const NATIVE = ['url_key', 'meta_title', 'meta_description', 'meta_keywords', 'meta_robots'];
    /** Blog fields kept per store view (a JSON map) by the Blog itself. */
    private const PER_STORE = ['meta_title', 'meta_description', 'meta_keywords', 'meta_robots'];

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
        $edit = $this->builder->requestedStore($stores);
        $storeId = $edit ?: (int)(current(array_diff($stores, [0])) ?: 0);
        $maps = [];
        foreach (self::PER_STORE as $code) {
            $maps[$code] = self::storeMap($native[$code]);
            // The edited store view's value (All Store Views: the default), for the previews and hints.
            $native[$code] = (string)($maps[$code][$edit] ?? ($edit > 0 ? ($maps[$code][0] ?? '') : ''));
        }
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
        ] + $this->builder->storeSwitch($stores, $edit));
        $hints = [
            'autoUrl' => $this->builder->storeBase($storeId) . $prefix . $native['url_key'] . $suffix,
            'title' => $native['meta_title'] ?: $name,
            'description' => $native['meta_description'],
        ];
        if ($kind === 'post') {
            $hints['imageNote'] = __('No image selected. Falls back to the post featured image, then the default OG image from Settings.');
        }
        $smc = $this->builder->fields($type, $id, $edit, $hints);
        // Blog robots live in its own meta_robots (one select), not in the SeoLite table.
        unset($smc[PanelBuilder::PREFIX . 'robots_index'], $smc[PanelBuilder::PREFIX . 'robots_follow']);

        /** @var Panel $renderer */
        $renderer = $block->getLayout()->createBlock(Panel::class);
        $renderer->setPanel(
            $panel,
            $this->scoped($this->nativeFields($kind), $kind, $edit, $maps, $native) + $smc + $translations['fields']
                + $this->hidden(PanelBuilder::SCOPE . '.store_id'),
            [$kind => $native, PanelBuilder::SCOPE => $this->builder->data($type, $id, $edit)]
        );
        $form->addFieldset('smc_seolite_fieldset', ['class' => 'smc-seolite-host'])
            ->addField('smc_seolite_panel', 'note', [])
            ->setRenderer($renderer);
    }

    /**
     * The Blog's per store view fields as a map once the entry has values per store view or a store view is edited:
     * the edited value posts under its store id (Use Default on a store view = not posted), every other store view's
     * value posts along as a hidden input, so the Blog's save writes the whole map back. Nothing changes otherwise.
     *
     * @param array<string,array> $fields
     * @param string $kind
     * @param int $edit
     * @param array<string,array<int,string>> $maps
     * @param array<string,mixed> $native form values, by reference: map fields become storeId => value
     * @return array<string,array>
     */
    private function scoped(array $fields, string $kind, int $edit, array $maps, array &$native): array
    {
        $out = [];
        foreach ($fields as $code => $field) {
            $map = $maps[$code] ?? null;
            if ($map === null) {
                if ($code === 'url_key' && $edit > 0) {
                    $field['arguments']['data']['config']['disabled'] = true;
                    $field['arguments']['data']['config']['notice'] = __('Shared by every store view; edit it on All Store Views.');
                }
                $out[$code] = $field;
                continue;
            }
            if ($edit === 0 && array_keys($map) === [0] || !$map && $edit === 0) {
                $out[$code] = $field;
                continue;
            }
            $config = &$field['arguments']['data']['config'];
            $config['dataScope'] = $kind . '.' . $code . '.' . $edit;
            if ($edit > 0) {
                $config = PanelBuilder::storeScoped($config, ($map[$edit] ?? '') === '');
            }
            unset($config);
            $value = $native[$code];
            $native[$code] = [];
            foreach ($map as $sid => $stored) {
                if ($sid !== $edit) {
                    $native[$code][(string)$sid] = $stored;
                    $out += $this->hidden($kind . '.' . $code . '.' . $sid, $code . '_' . $sid);
                }
            }
            $native[$code][(string)$edit] = $value;
            $out[$code] = $field;
        }
        return $out;
    }

    /**
     * A hidden input posting the provider value at $scope.
     *
     * @param string $scope
     * @param string|null $name component name
     * @return array<string,array>
     */
    private function hidden(string $scope, ?string $name = null): array
    {
        return ['smc_hidden_' . ($name ?? str_replace('.', '_', $scope)) => ['arguments' => ['data' => ['config' => [
            'formElement' => 'hidden',
            'template' => 'ui/form/element/hidden',
            'dataType' => 'text',
            'dataScope' => $scope,
        ]]]]];
    }

    /**
     * A Blog meta value as storeId => value: a JSON map, or one plain value for all store views ('' = none).
     *
     * @param mixed $raw
     * @return array<int,string>
     */
    private static function storeMap($raw): array
    {
        $raw = (string)$raw;
        $map = $raw !== '' && $raw[0] === '{' ? json_decode($raw, true) : null;
        if (!is_array($map)) {
            return $raw !== '' ? [0 => $raw] : [];
        }
        $out = [];
        foreach ($map as $sid => $v) {
            if (is_scalar($v) && (string)$v !== '') {
                $out[(int)$sid] = (string)$v;
            }
        }
        ksort($out);
        return $out;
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
