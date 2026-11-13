<?php
/**
 * SMCstylus_SeoLite – Classifies the query string of a listing page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Catalog\Model\Layer\Category\FilterableAttributeList;

/**
 * One rule for canonical, robots and hreflang. Classes: p (integer above 1); toolbar (sort, direction, limit, mode:
 * the canonical keeps ?p=N); filters (layered navigation attributes, price, cat, q: the canonical has no p); the rest
 * (tracking and unknown parameters, plus the configured ignore list) changes nothing.
 */
class ListingQuery
{
    private const TOOLBAR = ['product_list_order', 'product_list_dir', 'product_list_limit', 'product_list_mode'];

    /** @var Config */
    private Config $config;
    /** @var FilterableAttributeList */
    private FilterableAttributeList $filterableAttributes;
    /** @var string[]|null filterParams() of this request */
    private ?array $filterCodes = null;
    /** @var string[]|null Config::ignoredParams() of this request */
    private ?array $ignoredList = null;

    /**
     * @param Config $config
     * @param FilterableAttributeList $filterableAttributes
     */
    public function __construct(Config $config, FilterableAttributeList $filterableAttributes)
    {
        $this->config = $config;
        $this->filterableAttributes = $filterableAttributes;
    }

    /**
     * @param array $query request query parameters
     * @return array{page:int,filtered:bool} page = N when N > 1 else 0; filtered = has a filter parameter
     */
    public function classify(array $query): array
    {
        $page = (int)($query['p'] ?? 0);
        $filtered = false;
        foreach (array_keys($query) as $name) {
            $name = (string)$name;
            if ($name === 'p' || in_array($name, self::TOOLBAR, true) || $this->ignored($name)) {
                continue;
            }
            if (in_array($name, $this->filterParams(), true)) {
                $filtered = true;
                break;
            }
        }
        return ['page' => $page > 1 ? $page : 0, 'filtered' => $filtered];
    }

    /**
     * Layered navigation request params: attribute codes filterable in category listings plus price, cat and q
     * (the layer itself has no attribute list: Layer::getFilterableAttributes() is a magic getter returning null).
     * Tracking and unknown params (utm_*, gclid, fbclid...) are not filters.
     *
     * @return string[]
     */
    public function filterParams(): array
    {
        if ($this->filterCodes === null) {
            $this->filterCodes = ['price', 'cat', 'q'];
            foreach ($this->filterableAttributes->getList() as $attribute) {
                $this->filterCodes[] = (string)$attribute->getAttributeCode();
            }
        }
        return $this->filterCodes;
    }

    /**
     * @param string $name
     * @return bool
     */
    private function ignored(string $name): bool
    {
        $this->ignoredList ??= $this->config->ignoredParams();
        foreach ($this->ignoredList as $pattern) {
            if ($pattern === $name || (str_ends_with($pattern, '*') && str_starts_with($name, substr($pattern, 0, -1)))) {
                return true;
            }
        }
        return false;
    }
}
