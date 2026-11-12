<?php
/**
 * SMCstylus_SeoLite – Single canonical.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Plugin\Page;

use Magento\Framework\View\Page\Config as PageConfig;
use SMCstylus\SeoLite\Model\Config;

/**
 * Magento core (product/category) and the Blog add their own canonical as a remote page asset. When SeoLite is on it
 * prints the only canonical itself (Block\Head\Canonical), so those assets are dropped.
 */
class DropCanonicalAsset
{
    /** @var Config */
    private Config $config;

    /**
     * @param Config $config
     */
    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @param PageConfig $subject
     * @param callable $proceed
     * @param string $url
     * @param string $contentType
     * @param array $properties
     * @param string|null $name
     * @return PageConfig
     */
    public function aroundAddRemotePageAsset(
        PageConfig $subject,
        callable $proceed,
        $url,
        $contentType,
        array $properties = [],
        $name = null
    ) {
        if ($contentType === 'canonical' && $this->config->isEnabled()) {
            return $subject;
        }
        return $proceed($url, $contentType, $properties, $name);
    }
}
