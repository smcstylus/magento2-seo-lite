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
 * Filter options of the audit, 404 log and AI drafts grids; $kind = problem|entity|store|state|draft_status|draft_field|opportunity
 * (virtual types in etc/adminhtml/di.xml).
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
        'content_too_short' => 'Content too short',
        'short_description_too_short' => 'Short description too short',
        'duplicate_content' => 'Duplicate content',
        'image_no_label' => 'Images without own label',
    ];
    public const ENTITY_LABELS = ['product' => 'Product', 'category' => 'Category', 'cms_page' => 'CMS page', 'blog_post' => 'Blog post'];
    public const STATE_LABELS = ['new' => 'New', 'redirected' => 'Redirected', 'ignored' => 'Ignored'];
    public const DRAFT_STATUS_LABELS = ['queued' => 'Queued', 'ready' => 'Ready for review', 'failed' => 'Failed', 'applied' => 'Applied', 'rejected' => 'Rejected'];
    public const DRAFT_FIELD_LABELS = [
        'meta_title' => 'SEO title', 'meta_description' => 'Meta description', 'description' => 'Description',
        'short_description' => 'Short description', 'faq' => 'FAQ', 'image_alt' => 'Image alt text',
    ];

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
        $labels = match ($this->kind) {
            'entity' => self::ENTITY_LABELS,
            'state' => self::STATE_LABELS,
            'draft_status' => self::DRAFT_STATUS_LABELS,
            'draft_field' => self::DRAFT_FIELD_LABELS,
            'opportunity' => ['1' => 'Opportunities'],
            default => self::PROBLEM_LABELS,
        };
        foreach ($labels as $value => $label) {
            $options[] = ['value' => $value, 'label' => __($label)];
        }
        return $options;
    }
}
