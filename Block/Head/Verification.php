<?php
/**
 * SMCstylus_SeoLite – Site verification meta tags.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Head;

use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Context;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Config;

/**
 * Search engine and Pinterest verification tags from the settings.
 */
class Verification extends AbstractBlock
{
    private const TAGS = [
        'google' => 'google-site-verification',
        'bing' => 'msvalidate.01',
        'yandex' => 'yandex-verification',
        'pinterest' => 'p:domain_verify',
    ];

    /** @var Config */
    private Config $config;

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;

    /**
     * @param Context $context
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param array $data
     */
    public function __construct(Context $context, Config $config, StoreManagerInterface $storeManager, array $data = [])
    {
        parent::__construct($context, $data);
        $this->config = $config;
        $this->storeManager = $storeManager;
    }

    /**
     * @return string
     */
    protected function _toHtml(): string
    {
        $html = '';
        foreach ($this->config->verification((int)$this->storeManager->getStore()->getId()) as $key => $value) {
            if ($value !== '' && isset(self::TAGS[$key])) {
                $html .= '<meta name="' . self::TAGS[$key] . '" content="' . $this->escapeHtmlAttr($value) . '"/>' . "\n";
            }
        }
        return $html;
    }
}
