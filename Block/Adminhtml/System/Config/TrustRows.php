<?php
/**
 * SMCstylus_SeoLite – Trust block rows (dynamic rows) in the settings.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Catalog\Model\Product\AttributeSet\Options as AttributeSets;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\DataObject;
use SMCstylus\SeoLite\Model\Config\Source\TrustLinkType;

/**
 * Editable rows: Enabled | Icon | Text | Note | Only if attribute | equals | Only in category IDs | Only with a linked
 * product (type, from attribute set) | Sort order.
 */
class TrustRows extends AbstractFieldArray
{
    /** @var array<string,RowSelect> column => renderer */
    private array $selects = [];
    /** @var AttributeSets */
    private AttributeSets $attributeSets;

    /**
     * @param Context $context
     * @param AttributeSets $attributeSets
     * @param array $data
     */
    public function __construct(Context $context, AttributeSets $attributeSets, array $data = [])
    {
        parent::__construct($context, $data);
        $this->attributeSets = $attributeSets;
    }

    /**
     * @inheritdoc
     */
    protected function _prepareToRender()
    {
        // "Yes" first: rows saved before this column existed show (and count) as enabled.
        $this->addColumn('enabled', ['label' => __('Enabled'), 'renderer' => $this->select('enabled', RowSelect::class,
            [['value' => '1', 'label' => __('Yes')], ['value' => '0', 'label' => __('No')]])]);
        $this->addColumn('icon', ['label' => __('Icon'), 'renderer' => $this->select('icon', IconSelect::class)]);
        $this->addColumn('text', ['label' => __('Text'), 'class' => 'required-entry']);
        $this->addColumn('note', ['label' => __('Note (optional)')]);
        $this->addColumn('attribute', ['label' => __('Only if attribute (code)')]);
        $this->addColumn('attribute_value', ['label' => __('equals (empty = has a value)')]);
        $this->addColumn('categories', ['label' => __('Only in category IDs')]);
        $this->addColumn('link_type', ['label' => __('Only with a linked product'), 'renderer' => $this->select('link_type', RowSelect::class, (new TrustLinkType())->toOptionArray())]);
        $this->addColumn('link_set', ['label' => __('from attribute set'), 'renderer' => $this->select('link_set', RowSelect::class,
            array_merge([['value' => '', 'label' => __('Any')]], $this->attributeSets->toOptionArray()))]);
        $this->addColumn('sort_order', ['label' => __('Sort order'), 'class' => 'validate-number']);
        $this->_addAfter = false;
        $this->_addButtonLabel = (string)__('Add row');
    }

    /**
     * @inheritdoc
     */
    protected function _prepareArrayRow(DataObject $row)
    {
        $attrs = [];
        foreach ($this->selects as $column => $select) {
            $attrs['option_' . $select->calcOptionHash((string)$row->getData($column))] = 'selected="selected"';
        }
        $row->setData('option_extra_attrs', $attrs);
    }

    /**
     * The editor is wide: its cell spans the value, scope and hint columns, so the label column keeps its width (the
     * rows are laid out as two-line cards by css/trust-rows.css). The inherit checkbox follows the editor inside that
     * cell; its toggle disables the fields of its previous sibling, the editor.
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _renderValue(AbstractElement $element)
    {
        $inherit = $this->_isInheritCheckboxRequired($element)
            ? str_replace(['<td class="use-default">', '</td>'], ['<div class="use-default">', '</div>'], parent::_renderInheritCheckbox($element))
            : '';
        $note = $element->getComment() ? '<p class="note"><span>' . $element->getComment() . '</span></p>' : '';
        return '<td class="value" colspan="3"><div>' . $this->_getElementHtml($element) . '</div>' . $inherit . $note . '</td>';
    }

    /**
     * Rendered inside the value cell (see _renderValue()).
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _renderInheritCheckbox(AbstractElement $element)
    {
        return '';
    }

    /**
     * The value cell spans the hint column.
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _renderHint(AbstractElement $element)
    {
        return '';
    }

    /**
     * @param string $column
     * @param string $class
     * @param array $options
     * @return RowSelect
     */
    private function select(string $column, string $class, array $options = []): RowSelect
    {
        if (!isset($this->selects[$column])) {
            $this->selects[$column] = $this->getLayout()->createBlock($class, '', ['data' => ['is_render_to_js_template' => true]]);
            if ($options !== []) {
                $this->selects[$column]->setOptions($options);
            }
        }
        return $this->selects[$column];
    }
}
