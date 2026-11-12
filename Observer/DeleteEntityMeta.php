<?php
/**
 * SMCstylus_SeoLite – cleanup when a host entity is deleted.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use SMCstylus\SeoLite\Model\MetaStore;
use SMCstylus\SeoLite\Model\Translations;

/**
 * The meta table has no foreign key (one polymorphic entity_id), so every delete event removes its rows.
 * The Blog events simply never fire when SMCstylus_Blog is absent.
 */
class DeleteEntityMeta implements ObserverInterface
{
    private const TYPES = [
        'catalog_product_delete_after' => 'product',
        'catalog_category_delete_after' => 'category',
        'cms_page_delete_after' => 'cms_page',
        'smcstylus_blog_post_delete_after' => 'blog_post',
        'smcstylus_blog_category_delete_after' => 'blog_category',
        'smcstylus_blog_tag_delete_after' => 'blog_tag',
        'smcstylus_blog_topic_delete_after' => 'blog_topic',
    ];

    /** @var MetaStore */
    private MetaStore $metaStore;
    /** @var Translations */
    private Translations $translations;

    /**
     * @param MetaStore $metaStore
     * @param Translations $translations
     */
    public function __construct(MetaStore $metaStore, Translations $translations)
    {
        $this->metaStore = $metaStore;
        $this->translations = $translations;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $type = self::TYPES[$observer->getEvent()->getName()] ?? null;
        $object = $observer->getEvent()->getData('data_object');
        if ($type === null || !$object || !(int)$object->getId()) {
            return;
        }
        $this->metaStore->deleteEntity($type, (int)$object->getId());
        $this->translations->deleteEntity($type, (int)$object->getId());
    }
}
