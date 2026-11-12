<?php
/**
 * SMCstylus_SeoLite – Read-only Legacy cleanup block of the settings.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\FlagManager;

class LegacyCleanup extends Field
{
    public const FLAG = 'smc_seolite_legacy_cleanup';

    /** @var FlagManager */
    private FlagManager $flags;

    /**
     * @param Context $context
     * @param FlagManager $flags
     * @param array $data
     */
    public function __construct(Context $context, FlagManager $flags, array $data = [])
    {
        parent::__construct($context, $data);
        $this->flags = $flags;
    }

    /**
     * What the cleanup patch recorded, or null when it has not run.
     *
     * @return array|null
     */
    public function getSummary(): ?array
    {
        $data = $this->flags->getFlagData(self::FLAG);
        return is_array($data) ? $data : null;
    }

    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $this->setTemplate('SMCstylus_SeoLite::system/config/legacy-cleanup.phtml');
        return $this->toHtml();
    }
}
