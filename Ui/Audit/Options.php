<?php
/**
 * SMCstylus_SeoLite – audit grid option lists.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Ui\Audit;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Filter options of the audit grid; $kind = problem|entity|store (virtual types in etc/adminhtml/di.xml).
 */
class Options implements OptionSourceInterface
{
    public const PROBLEM_LABELS = [
        'missing_title' => 'Missing title',
        'missing_description' => 'Missing description',
        'title_too_long' => 'Title too long (>60)',
        'description_too_long' => 'Description too long (>160)',
        'duplicate_title' => 'Duplicate title',
        'duplicate_description' => 'Duplicate description',
        'noindex' => 'Noindex',
        'missing_translation' => 'Missing in a language',
    ];
    public const ENTITY_LABELS = ['product' => 'Product', 'category' => 'Category', 'cms_page' => 'CMS page', 'blog_post' => 'Blog post'];

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var string */
    private string $kind;

    /**
     * @param StoreManagerInterface $storeManager
     * @param string $kind
     */
    public function __construct(StoreManagerInterface $storeManager, string $kind = 'problem')
    {
        $this->storeManager = $storeManager;
        $this->kind = $kind;
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        if ($this->kind === 'store') {
            foreach ($this->storeManager->getStores() as $store) {
                if ($store->getIsActive()) {
                    $options[] = ['value' => (string)$store->getId(), 'label' => $store->getName() . ' (' . $store->getCode() . ')'];
                }
            }
            return $options;
        }
        $labels = $this->kind === 'entity' ? self::ENTITY_LABELS : self::PROBLEM_LABELS;
        foreach ($labels as $value => $label) {
            $options[] = ['value' => $value, 'label' => __($label)];
        }
        return $options;
    }
}
