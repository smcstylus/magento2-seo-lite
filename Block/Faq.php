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
use Magento\Cms\Api\GetBlockByIdentifierInterface;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\MetaStore;
use SMCstylus\SeoLite\Model\Schema\BreadcrumbBuilder;

/**
 * Product page ("detailed info" tab, display mode "tab"): the product's questions, then its category's. In the
 * "prepend"/"replace" modes with a usable general CMS block the tab stays empty and Plugin\Cms\FaqIntoGeneralBlock
 * shows them inside that block, with their FAQPage. Category page: the category's questions. Empty output when off or
 * with nothing to show, so the tab disappears. Block\Head\JsonLd reads faqPageQuestions() for the head FAQPage (the
 * head renders before this block).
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
    /** @var GetBlockByIdentifierInterface */
    private GetBlockByIdentifierInterface $cmsBlocks;
    /** @var array|null ownLists() of this request */
    private ?array $lists = null;
    /** @var bool|null inGeneralBlock() of this request */
    private ?bool $inGeneral = null;

    /**
     * @param Context $context
     * @param Config $config
     * @param MetaStore $metaStore
     * @param CurrentPage $currentPage
     * @param BreadcrumbBuilder $breadcrumb
     * @param GetBlockByIdentifierInterface $cmsBlocks
     * @param array $data
     */
    public function __construct(
        Context $context,
        Config $config,
        MetaStore $metaStore,
        CurrentPage $currentPage,
        BreadcrumbBuilder $breadcrumb,
        GetBlockByIdentifierInterface $cmsBlocks,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->metaStore = $metaStore;
        $this->currentPage = $currentPage;
        $this->breadcrumb = $breadcrumb;
        $this->cmsBlocks = $cmsBlocks;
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
     * The non-empty question lists shown on this page (own, then the category's), worked out once per request.
     *
     * @return list<list<array{question:string,answer:string}>>
     */
    public function ownLists(): array
    {
        return $this->lists ??= array_values(array_filter([$this->ownQuestions(), $this->categoryQuestions()]));
    }

    /**
     * Product pages in the "prepend"/"replace" modes with a usable general CMS block (configured, existing and enabled
     * for the store view): the questions go inside that block, not in this tab. Without one the page works as in
     * "tab", so the own questions never disappear.
     *
     * @return bool
     */
    public function inGeneralBlock(): bool
    {
        if ($this->inGeneral !== null) {
            return $this->inGeneral;
        }
        $ctx = $this->currentPage->context();
        $sid = $this->storeId();
        if ($ctx === null || $ctx->type !== 'product' || $this->config->faqDisplayMode($sid) === 'tab'
            || ($identifier = $this->config->faqGenericBlock($sid)) === '') {
            return $this->inGeneral = false;
        }
        try {
            return $this->inGeneral = (bool)$this->cmsBlocks->execute($identifier, $sid)->isActive();
        } catch (\Exception $e) {
            return $this->inGeneral = false;
        }
    }

    /**
     * FAQPage rows of the head graph: the own questions when this tab shows them. Inside the general block the
     * FAQPage goes in the body next to them (Plugin\Cms\FaqIntoGeneralBlock, faqPageNode()), only when they are
     * really put there, so the head has none.
     *
     * @return list<array{question:string,answer:string}>
     */
    public function faqPageQuestions(): array
    {
        return $this->inGeneralBlock() ? [] : $this->ownQuestions();
    }

    /**
     * The FAQPage node of $rows (plain-text answers).
     *
     * @param list<array{question:string,answer:string}> $rows
     * @return array<string,mixed>
     */
    public static function faqPageNode(array $rows): array
    {
        return ['@type' => 'FAQPage', 'mainEntity' => array_map(static fn (array $qa): array => [
            '@type' => 'Question',
            'name' => $qa['question'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $qa['answer']],
        ], $rows)];
    }

    /**
     * The SeoLite accordion of ownLists() (own markup, stylesheet class and script), whatever the display mode.
     *
     * @return string
     */
    public function accordionHtml(): string
    {
        if (($lists = $this->ownLists()) === []) {
            return '';
        }
        $this->setData('lists', $lists);
        return parent::_toHtml();
    }

    /**
     * One accordion item, same markup as a CMS FAQ block. Without $aria for items inside a foreign accordion whose
     * script does not update aria-expanded.
     *
     * @param array{question:string,answer:string} $qa
     * @param bool $aria
     * @return string
     */
    public function itemHtml(array $qa, bool $aria = true): string
    {
        return '<div class="faq-acc-item"><button type="button" class="faq-acc-q"' . ($aria ? ' aria-expanded="false"' : '')
            . '><span>' . $this->escapeHtml($qa['question']) . '</span><span class="faq-acc-caret"></span></button>'
            . '<div class="faq-acc-a"><div class="faq-acc-a-inner">' . $this->paragraphs($qa['answer']) . '</div></div></div>';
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
     * The stylesheet only when there are questions to show (in this tab or inside the general block).
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        // Also in the "prepend"/"replace" modes: the head is rendered before the general block that shows them.
        if ($this->ownLists() !== []) {
            $this->pageConfig->addPageAsset('SMCstylus_SeoLite::css/faq.css');
        }
        return parent::_prepareLayout();
    }

    /**
     * @return string
     */
    protected function _toHtml(): string
    {
        return $this->inGeneralBlock() ? '' : $this->accordionHtml();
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
