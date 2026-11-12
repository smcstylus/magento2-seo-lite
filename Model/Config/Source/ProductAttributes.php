<?php
/**
 * SMCstylus_SeoLite – Source model: product attributes of given input types.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Product attributes whose frontend input is one of INPUTS, by label, with a "None" first.
 */
abstract class ProductAttributes implements OptionSourceInterface
{
    protected const INPUTS = [];

    /** @var CollectionFactory */
    private CollectionFactory $collectionFactory;

    /**
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(CollectionFactory $collectionFactory)
    {
        $this->collectionFactory = $collectionFactory;
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        $collection = $this->collectionFactory->create()->addFieldToFilter('frontend_input', ['in' => static::INPUTS]);
        foreach ($collection as $attribute) {
            $label = (string)$attribute->getFrontendLabel();
            $options[] = ['value' => (string)$attribute->getAttributeCode(), 'label' => ($label !== '' ? $label . ' ' : '') . '(' . $attribute->getAttributeCode() . ')'];
        }
        usort($options, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));
        return array_merge([['value' => '', 'label' => __('-- None --')]], $options);
    }
}
