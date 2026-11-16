<?php
/**
 * SMCstylus_SeoLite – LLMs.txt page: the file of each store view, as served.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\Llms;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\LlmsTxt;

class Preview extends Template
{
    /** @var string */
    protected $_template = 'SMCstylus_SeoLite::llms/preview.phtml';

    public function __construct(
        Context $context,
        private readonly StoreManagerInterface $storeManager,
        private readonly Config $config,
        private readonly LlmsTxt $llmsTxt,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return list<array{id:int,name:string,selected:bool,url:string}>
     */
    public function stores(): array
    {
        $current = $this->storeId();
        $out = [];
        foreach ($this->storeManager->getStores() as $store) {
            $out[] = ['id' => (int)$store->getId(), 'name' => $store->getName() . ' (' . $store->getCode() . ')',
                'selected' => (int)$store->getId() === $current, 'url' => $this->getUrl('*/*/*', ['store' => $store->getId()])];
        }
        return $out;
    }

    /**
     * @return int the store view asked for, else the default one
     */
    public function storeId(): int
    {
        $sid = (int)$this->getRequest()->getParam('store');
        return isset($this->storeManager->getStores()[$sid]) ? $sid : (int)$this->storeManager->getDefaultStoreView()->getId();
    }

    /**
     * @return bool
     */
    public function isOn(): bool
    {
        return $this->config->llmsOn($this->storeId());
    }

    /**
     * @return string
     */
    public function publicUrl(): string
    {
        return $this->storeManager->getStore($this->storeId())->getBaseUrl() . 'llms.txt';
    }

    /**
     * @return string
     */
    public function settingsUrl(): string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_seolite_tools', 'store' => $this->storeId()]) . '#smc_seolite_tools_llms-link';
    }

    /**
     * @return string
     */
    public function content(): string
    {
        return $this->llmsTxt->build($this->storeId());
    }
}
