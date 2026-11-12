<?php
/**
 * SMCstylus_SeoLite – WebSite node (home page only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Schema;

use SMCstylus\SeoLite\Model\Config;

/**
 * No potentialAction: Google dropped the sitelinks search box.
 */
class WebSiteBuilder
{
    /** @var Config */
    private Config $config;
    /** @var OrganizationBuilder */
    private OrganizationBuilder $organization;
    /** @var Graph */
    private Graph $graph;

    /**
     * @param Config $config
     * @param OrganizationBuilder $organization
     * @param Graph $graph
     */
    public function __construct(Config $config, OrganizationBuilder $organization, Graph $graph)
    {
        $this->config = $config;
        $this->organization = $organization;
        $this->graph = $graph;
    }

    /**
     * @return array<string,mixed>
     */
    public function build(): array
    {
        $sid = (int)$this->graph->storeId();
        return Graph::clean([
            '@type' => 'WebSite',
            '@id' => $this->graph->id('website'),
            'name' => $this->organization->name(),
            'url' => $this->graph->baseUrl(),
            'publisher' => $this->config->schemaOn('organization', $sid) ? $this->graph->ref('organization') : null,
        ]);
    }
}
