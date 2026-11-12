<?php
/**
 * SMCstylus_SeoLite – Open Graph and twitter card tags.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Head;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\Resolver;
use SMCstylus\SeoLite\Model\Resolver\Context as PageContext;

/**
 * The only og:* set of the page (the layout removes Magento's opengraph.general and the Blog's post head): product,
 * category, CMS/home and Blog entities. Product keeps og:type=product and the price tags.
 */
class OpenGraph extends AbstractBlock
{
    /** @var Config */
    private Config $config;
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var Resolver */
    private Resolver $resolver;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /**
     * @param Context $context
     * @param Config $config
     * @param CurrentPage $currentPage
     * @param Resolver $resolver
     * @param StoreManagerInterface $storeManager
     * @param array $data
     */
    public function __construct(
        Context $context,
        Config $config,
        CurrentPage $currentPage,
        Resolver $resolver,
        StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->currentPage = $currentPage;
        $this->resolver = $resolver;
        $this->storeManager = $storeManager;
    }

    /**
     * @return string
     */
    protected function _toHtml(): string
    {
        $ctx = $this->currentPage->context();
        if ($ctx === null) {
            return '';
        }
        $store = $this->storeManager->getStore($ctx->storeId);
        $og = $this->resolver->og($ctx);
        $entity = $ctx->entity;
        $description = $og['description'] !== '' ? $og['description'] : $this->plain((string)$entity->getData('short_description'));
        $type = $ctx->type === 'product' ? 'product' : ($ctx->type === 'blog_post' ? 'article' : 'website');
        $tags = [
            ['og:type', $type],
            ['og:site_name', (string)$store->getName()],
            ['og:url', $this->resolver->canonical($ctx) ?? $this->url($ctx)],
            ['og:title', $this->plain($og['title'])],
            ['og:description', $this->plain($description)],
            ['og:image', $og['image']],
        ];
        if ($ctx->type === 'blog_post' && $entity->getPublishDate()) {
            $tags[] = ['article:published_time', date(DATE_ATOM, strtotime((string)$entity->getPublishDate()))];
        }
        if ($ctx->type === 'product') {
            $amount = $entity->getPriceInfo()->getPrice('final_price')->getAmount()->getValue();
            if ($amount) {
                $tags[] = ['product:price:amount', (string)round((float)$amount, 2)];
                $tags[] = ['product:price:currency', (string)$store->getCurrentCurrencyCode()];
            }
        }
        $html = '';
        foreach ($tags as [$property, $content]) {
            $html .= $this->meta('property', $property, (string)$content);
        }
        $html .= $this->meta('name', 'twitter:card', $og['image'] !== '' ? 'summary_large_image' : 'summary');
        $html .= $this->meta('name', 'twitter:site', $this->config->twitterSite($ctx->storeId));
        $html .= $this->meta('property', 'fb:app_id', $this->config->facebookAppId($ctx->storeId));
        return $html;
    }

    /**
     * @param PageContext $ctx
     * @return string
     */
    private function url(PageContext $ctx): string
    {
        $entity = $ctx->entity;
        return match ($ctx->type) {
            'product' => (string)$entity->getProductUrl(),
            'category', 'blog_post', 'blog_category', 'blog_tag', 'blog_topic' => (string)$entity->getUrl(),
            default => $this->getRequest()->getFullActionName() === 'cms_index_index'
                ? $this->storeManager->getStore($ctx->storeId)->getBaseUrl(UrlInterface::URL_TYPE_LINK, true)
                : $this->storeManager->getStore($ctx->storeId)->getBaseUrl(UrlInterface::URL_TYPE_LINK, true) . $entity->getIdentifier(),
        };
    }

    /**
     * @param string $text
     * @return string
     */
    private function plain(string $text): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * @param string $attr property|name
     * @param string $key
     * @param string $content
     * @return string
     */
    private function meta(string $attr, string $key, string $content): string
    {
        if ($content === '') {
            return '';
        }
        $value = str_contains($content, '://') && !str_contains($content, ' ')
            ? $this->escapeUrl($content) : $this->escapeHtmlAttr($content);
        return '<meta ' . $attr . '="' . $key . '" content="' . $value . '" />' . "\n";
    }
}
