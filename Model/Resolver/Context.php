<?php
/**
 * SMCstylus_SeoLite – entity context for the resolver.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Resolver;

/**
 * What the resolver is asked about: entity type (product|category|cms_page|blog_post|blog_category|blog_tag|
 * blog_topic), its id, the store view and the loaded entity (store-view aware model).
 */
class Context
{
    /** @var string */
    public string $type;
    /** @var int */
    public int $id;
    /** @var int */
    public int $storeId;
    /** @var object|null */
    public ?object $entity;

    /**
     * @param string $type
     * @param int $id
     * @param int $storeId
     * @param object|null $entity
     */
    public function __construct(string $type, int $id, int $storeId, ?object $entity = null)
    {
        $this->type = $type;
        $this->id = $id;
        $this->storeId = $storeId;
        $this->entity = $entity;
    }
}
