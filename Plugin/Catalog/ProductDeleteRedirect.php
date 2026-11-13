<?php
/**
 * SMCstylus_SeoLite – Redirects for the URLs of deleted products.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Plugin\Catalog;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\ProductRedirect;

/**
 * A plugin, not catalog_product_delete_before: Magento's own observer on that event (CatalogUrlRewrite, loaded first)
 * already removed the rewrites when ours would run. Never blocks the delete.
 */
class ProductDeleteRedirect
{
    /** @var ProductRedirect */
    private ProductRedirect $productRedirect;
    /** @var LoggerManager */
    private LoggerManager $loggers;

    /**
     * @param ProductRedirect $productRedirect
     * @param LoggerManager $loggers
     */
    public function __construct(ProductRedirect $productRedirect, LoggerManager $loggers)
    {
        $this->productRedirect = $productRedirect;
        $this->loggers = $loggers;
    }

    /**
     * @param ProductResource $subject
     * @param mixed $object
     * @return null
     */
    public function beforeDelete(ProductResource $subject, $object)
    {
        if ($object instanceof Product) {
            try {
                $this->productRedirect->collect($object);
            } catch (\Throwable $e) {
                $this->loggers->getForModule('SMCstylus_SeoLite')->error('Deleted product redirect failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
            }
        }
        return null;
    }

    /**
     * @param ProductResource $subject
     * @param ProductResource $result
     * @param mixed $object
     * @return ProductResource
     */
    public function afterDelete(ProductResource $subject, $result, $object)
    {
        if ($object instanceof Product) {
            try {
                $this->productRedirect->write($object);
            } catch (\Throwable $e) {
                $this->loggers->getForModule('SMCstylus_SeoLite')->error('Deleted product redirect failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
            }
        }
        return $result;
    }
}
