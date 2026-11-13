<?php
/**
 * SMCstylus_SeoLite – FAQ on product and category pages.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block;

use Magento\Catalog\Model\Category;
use Magento\Cms\Block\BlockByIdentifier;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\MetaStore;
use SMCstylus\SeoLite\Model\Schema\BreadcrumbBuilder;

/**
 * Product page ("detailed info" tab): the product's questions, then its category's, then the general CMS block.
 * Category page: the category's questions. Empty output when off or with nothing to show, so the tab disappears.
 * Block\Head\JsonLd reads ownQuestions() for FAQPage (the head renders before this block).
 */
class Faq extends Template implements IdentityInterface
{
    /** @var string */
    protected $_template = 'SMCstylus_SeoLite::faq.phtml';

    /** @var Config */
    private Config $config;
    /** @var MetaStore */
    private MetaStore $metaStore;
    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var BreadcrumbBuilder */
    private BreadcrumbBuilder $breadcrumb;
    /** @var array|null content() of this request */
    private ?array $content = null;

    /**
     * @param Context $context
     * @param Config $config
     * @param MetaStore $metaStore
     * @param CurrentPage $currentPage
     * @param BreadcrumbBuilder $breadcrumb
     * @param array $data
     */
    public function __construct(
        Context $context,
        Config $config,
        MetaStore $metaStore,
        CurrentPage $currentPage,
        BreadcrumbBuilder $breadcrumb,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->metaStore = $metaStore;
        $this->currentPage = $currentPage;
        $this->breadcrumb = $breadcrumb;
    }

    /**
     * The page's own questions as shown (product or category), [] when off. The only source of FAQPage.
     *
     * @return list<array{question:string,answer:string}>
     */
    public function ownQuestions(): array
    {
        $ctx = $this->currentPage->context();
        if ($ctx === null || !in_array($ctx->type, ['product', 'category'], true)
            || !$this->config->isEnabled($ctx->storeId) || !$this->config->faqOn($ctx->type, $ctx->storeId)) {
            return [];
        }
        return $this->metaStore->faq($ctx->type, $ctx->id, $ctx->storeId);
    }

    /**
     * Product pages: the questions of the product's category (the breadcrumb's category), [] when off.
     *
     * @return list<array{question:string,answer:string}>
     */
    public function categoryQuestions(): array
    {
        $category = $this->productCategory();
        return $category !== null ? $this->metaStore->faq('category', (int)$category->getId(), $this->storeId()) : [];
    }

    /**
     * Product pages: the general CMS block ('' when none, missing or disabled).
     *
     * @return string
     */
    public function genericHtml(): string
    {
        $ctx = $this->currentPage->context();
        $sid = $this->storeId();
        if ($ctx === null || $ctx->type !== 'product' || !$this->config->isEnabled($sid) || !$this->config->faqOn('', $sid)
            || ($identifier = $this->config->faqGenericBlock($sid)) === '') {
            return '';
        }
        return trim((string)$this->getLayout()->createBlock(BlockByIdentifier::class, '', ['data' => ['identifier' => $identifier]])
            ->toHtml());
    }

    /**
     * Plain-text answer to paragraphs: one per line, escaped.
     *
     * @param string $answer
     * @return string
     */
    public function paragraphs(string $answer): string
    {
        $html = '';
        foreach (preg_split('/\n+/', trim($answer)) as $line) {
            $html .= '<p>' . $this->escapeHtml($line) . '</p>';
        }
        return $html;
    }

    /**
     * The category's own tag: its questions also show on its products' pages (SaveEntityMeta cleans it).
     *
     * @return string[]
     */
    public function getIdentities(): array
    {
        $category = $this->productCategory();
        return $category !== null ? [Category::CACHE_TAG . '_p_' . (int)$category->getId()] : [];
    }

    /**
     * The stylesheet only when the block will print something (same condition as _toHtml()).
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        [$lists, $generic] = $this->content();
        if ($lists !== [] || $generic !== '') {
            $this->pageConfig->addPageAsset('SMCstylus_SeoLite::css/faq.css');
        }
        return parent::_prepareLayout();
    }

    /**
     * @return string
     */
    protected function _toHtml(): string
    {
        [$lists, $generic] = $this->content();
        if ($lists === [] && $generic === '') {
            return '';
        }
        $this->setData('lists', $lists)->setData('generic_html', $generic);
        return parent::_toHtml();
    }

    /**
     * The non-empty question lists and the general block, worked out once per request.
     *
     * @return array{0:list<list<array{question:string,answer:string}>>,1:string}
     */
    private function content(): array
    {
        return $this->content ??= [array_values(array_filter([$this->ownQuestions(), $this->categoryQuestions()])), $this->genericHtml()];
    }

    /**
     * Product pages with "category questions on product pages" on: the breadcrumb's category.
     *
     * @return Category|null
     */
    private function productCategory(): ?Category
    {
        $ctx = $this->currentPage->context();
        $sid = $this->storeId();
        if ($ctx === null || $ctx->type !== 'product' || !$this->config->isEnabled($sid)
            || !$this->config->faqOn('category_on_product', $sid) || !$this->config->faqOn('category', $sid)) {
            return null;
        }
        return $this->breadcrumb->productCategory($ctx->entity);
    }

    /**
     * @return int
     */
    private function storeId(): int
    {
        return (int)$this->_storeManager->getStore()->getId();
    }
}
