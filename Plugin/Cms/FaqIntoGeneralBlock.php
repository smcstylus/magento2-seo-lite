<?php
/**
 * SMCstylus_SeoLite – FAQ display modes "prepend" and "replace": the own questions inside the general CMS FAQ block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Plugin\Cms;

use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Block\Faq;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\Schema\Graph;

/**
 * After toHtml() of the CMS block classes (by identifier, by id, widget) whose block is the configured general FAQ
 * block, on product pages only: "prepend" puts the own questions as items before the first item of the block's first
 * .faq-acc list (the block's own script handles them; without such a list the SeoLite accordion goes before the
 * block); "replace" returns the SeoLite accordion instead of the block while there are own questions. Only the
 * returned HTML changes, after any block cache, so nothing product-specific is cached for the CMS block. Once per
 * request: a second copy of the block on the page stays as it is. The FAQPage of the product's own questions goes right
 * after them, in its own script (the head has none in these modes), so it is on the page only when they are: a block
 * that a tab manager does not show on this product brings neither.
 */
class FaqIntoGeneralBlock
{
    /** First .faq-acc opening tag (the class may carry others). */
    private const LIST_TAG = '#<div\b[^>]*\bclass="(?:[^"]*\s)?faq-acc(?:\s[^"]*)?"[^>]*>#';

    /** @var Config */
    private Config $config;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var BlockRepositoryInterface */
    private BlockRepositoryInterface $blocks;
    /** @var Graph */
    private Graph $graph;
    /** @var bool the questions were placed on this request */
    private bool $done = false;

    /**
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param BlockRepositoryInterface $blocks
     * @param Graph $graph
     */
    public function __construct(
        Config $config,
        StoreManagerInterface $storeManager,
        BlockRepositoryInterface $blocks,
        Graph $graph
    ) {
        $this->config = $config;
        $this->storeManager = $storeManager;
        $this->blocks = $blocks;
        $this->graph = $graph;
    }

    /**
     * @param AbstractBlock $subject
     * @param string $result
     * @return string
     */
    public function afterToHtml(AbstractBlock $subject, $result)
    {
        $sid = (int)$this->storeManager->getStore()->getId();
        if ($this->done || !is_string($result) || trim($result) === '' || !$this->config->isEnabled($sid)
            || !$this->config->faqOn('', $sid) || ($mode = $this->config->faqDisplayMode($sid)) === 'tab'
            || ($general = $this->config->faqGenericBlock($sid)) === ''
            || $subject->getRequest()->getFullActionName() !== 'catalog_product_view' || $this->identifier($subject) !== $general) {
            return $result;
        }
        $faq = $subject->getLayout()->createBlock(Faq::class);
        if (!$faq instanceof Faq || !$faq->inGeneralBlock() || ($lists = $faq->ownLists()) === []) {
            return $result;
        }
        $this->done = true;
        $schema = $this->config->schemaOn('faq_page', $sid) && ($rows = $faq->ownQuestions()) !== []
            ? $this->graph->bodyScript(Faq::faqPageNode($rows), 'data-smc-seolite-faq')
            : '';
        if ($mode === 'replace') {
            return $faq->accordionHtml() . $schema;
        }
        if (!preg_match(self::LIST_TAG, $result, $m, PREG_OFFSET_CAPTURE)) {
            return $faq->accordionHtml() . $result . $schema;
        }
        $items = '';
        foreach ($lists as $list) {
            foreach ($list as $qa) {
                $items .= $faq->itemHtml($qa, false);
            }
        }
        $at = $m[0][1] + strlen($m[0][0]);
        return substr($result, 0, $at) . $items . substr($result, $at) . $schema;
    }

    /**
     * The CMS identifier the block renders: `identifier` (BlockByIdentifier) or `block_id` (Block, widget), which
     * may also be a numeric id.
     *
     * @param AbstractBlock $subject
     * @return string
     */
    private function identifier(AbstractBlock $subject): string
    {
        $id = trim((string)($subject->getData('identifier') ?? $subject->getData('block_id')));
        if ($id !== '' && ctype_digit($id)) {
            try {
                return (string)$this->blocks->getById((int)$id)->getIdentifier();
            } catch (\Exception $e) {
                return '';
            }
        }
        return $id;
    }
}
