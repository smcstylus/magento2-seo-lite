<?php
/**
 * SMCstylus_SeoLite – Agents table (dynamic rows) in the settings.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\DataObject;

/** Editable rows: Name | Instructions | Tone | Max title | Max description. */
class Agents extends AbstractFieldArray
{
    private ?ToneSelect $toneRenderer = null;

    /**
     * @inheritdoc
     */
    protected function _prepareToRender()
    {
        $this->addColumn('name', ['label' => __('Name'), 'class' => 'required-entry']);
        $this->addColumn('instructions', ['label' => __('Instructions'), 'class' => 'required-entry']);
        $this->addColumn('tone', ['label' => __('Tone'), 'renderer' => $this->toneRenderer()]);
        $this->addColumn('max_title', ['label' => __('Max title'), 'class' => 'validate-digits']);
        $this->addColumn('max_description', ['label' => __('Max desc.'), 'class' => 'validate-digits']);
        $this->_addAfter = false;
        $this->_addButtonLabel = (string)__('Add agent');
    }

    /**
     * @inheritdoc
     */
    protected function _prepareArrayRow(DataObject $row)
    {
        $row->setData('option_extra_attrs', [
            'option_' . $this->toneRenderer()->calcOptionHash((string)$row->getData('tone')) => 'selected="selected"',
        ]);
    }

    /**
     * @return ToneSelect
     */
    private function toneRenderer(): ToneSelect
    {
        return $this->toneRenderer ??= $this->getLayout()->createBlock(
            ToneSelect::class,
            '',
            ['data' => ['is_render_to_js_template' => true]]
        );
    }
}
