<?php
/**
 * SMCstylus_SeoLite – CMS pages for the /llms.txt "Pages" list.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Source;

use Magento\Cms\Model\ResourceModel\Page\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Every active CMS page, "Title (identifier)"; /llms.txt keeps only those of the store view being served.
 */
class CmsPages implements OptionSourceInterface
{
    public function __construct(private readonly CollectionFactory $pages)
    {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->pages->create()->addFieldToFilter('is_active', 1)->setOrder('title', 'ASC') as $page) {
            $options[] = ['value' => (string)$page->getId(), 'label' => $page->getTitle() . ' (' . $page->getIdentifier() . ')'];
        }
        return $options;
    }
}
