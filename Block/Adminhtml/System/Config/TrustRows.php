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
use Magento\Framework\DataObject;
use SMCstylus\SeoLite\Model\Config\Source\TrustLinkType;

/**
 * Editable rows: Icon | Text | Only if attribute | equals | Only in category IDs | Only with a linked product (type,
 * from attribute set) | Sort order.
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
        $this->addColumn('icon', ['label' => __('Icon'), 'renderer' => $this->select('icon', IconSelect::class)]);
        $this->addColumn('text', ['label' => __('Text'), 'class' => 'required-entry', 'style' => 'width:240px']);
        $this->addColumn('attribute', ['label' => __('Only if attribute (code)'), 'style' => 'width:100px']);
        $this->addColumn('attribute_value', ['label' => __('equals (empty = has a value)'), 'style' => 'width:80px']);
        $this->addColumn('categories', ['label' => __('Only in category IDs'), 'style' => 'width:80px']);
        $this->addColumn('link_type', ['label' => __('Only with a linked product'), 'renderer' => $this->select('link_type', RowSelect::class, (new TrustLinkType())->toOptionArray())]);
        $this->addColumn('link_set', ['label' => __('from attribute set'), 'renderer' => $this->select('link_set', RowSelect::class,
            array_merge([['value' => '', 'label' => __('Any')]], $this->attributeSets->toOptionArray()))]);
        $this->addColumn('sort_order', ['label' => __('Sort order'), 'class' => 'validate-number', 'style' => 'width:45px']);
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
