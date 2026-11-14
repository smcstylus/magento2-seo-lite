<?php
/**
 * SMCstylus_SeoLite – Trust block on product pages.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block;

use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use SMCstylus\SeoLite\Model\Config\Source\TrustIcon;
use SMCstylus\SeoLite\Model\CurrentPage;
use SMCstylus\SeoLite\Model\TrustBlock as TrustRows;

/**
 * Printed by the layout under the add to cart form ("addtocart"), and by Plugin\Catalog\TrustUnderDescription at the
 * end of the description ("description"); each place prints only when the Position setting includes it. Same output
 * for every visitor (store view settings and product data only), so the page stays in the full page cache.
 */
class TrustBlock extends Template implements IdentityInterface
{
    /** @var string */
    protected $_template = 'SMCstylus_SeoLite::trust-block.phtml';

    /** @var CurrentPage */
    private CurrentPage $currentPage;
    /** @var TrustRows */
    private TrustRows $trust;
    /** @var array|null forProduct() of this request */
    private ?array $result = null;

    /**
     * @param Context $context
     * @param CurrentPage $currentPage
     * @param TrustRows $trust
     * @param array $data
     */
    public function __construct(Context $context, CurrentPage $currentPage, TrustRows $trust, array $data = [])
    {
        parent::__construct($context, $data);
        $this->currentPage = $currentPage;
        $this->trust = $trust;
    }

    /**
     * The list for $where (addtocart|description), '' when that place is not in the Position setting or nothing shows.
     *
     * @param string $where
     * @return string
     */
    public function listHtml(string $where): string
    {
        $result = $this->result();
        if ($result['rows'] === [] || !in_array($result['position'], [$where, 'both'], true)) {
            return '';
        }
        $this->setData('rows', $result['rows']);
        $this->setData('where', $where);
        return parent::_toHtml();
    }

    /**
     * @param string $icon key of TrustIcon::SVG
     * @return string
     */
    public function iconSvg(string $icon): string
    {
        return '<svg class="smc-seolite-trust-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">'
            . (TrustIcon::SVG[$icon] ?? TrustIcon::SVG['check']) . '</svg>';
    }

    /**
     * @return string[]
     */
    public function getIdentities(): array
    {
        $ctx = $this->currentPage->context();
        return $ctx !== null && $ctx->type === 'product' ? [Product::CACHE_TAG . '_' . $ctx->id] : [];
    }

    /**
     * The stylesheet only when there is something to show, in a place this page has: with "description" only, the
     * page must have the description block (the layout structure is complete when blocks are created).
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        $result = $this->result();
        if ($result['rows'] !== []
            && ($result['position'] !== 'description' || $this->getLayout()->hasElement('product.info.description'))) {
            $this->pageConfig->addPageAsset('SMCstylus_SeoLite::css/trust.css');
        }
        return parent::_prepareLayout();
    }

    /**
     * @return string
     */
    protected function _toHtml(): string
    {
        return $this->listHtml('addtocart');
    }

    /**
     * @return array{position:string,rows:list<array{icon:string,text:string,marker:string,note:string}>}
     */
    private function result(): array
    {
        if ($this->result === null) {
            $ctx = $this->currentPage->context();
            $this->result = $ctx !== null && $ctx->type === 'product' && $ctx->entity instanceof Product
                ? $this->trust->forProduct($ctx->entity, $ctx->storeId)
                : ['position' => 'addtocart', 'rows' => []];
        }
        return $this->result;
    }
}
