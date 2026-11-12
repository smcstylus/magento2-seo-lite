<?php
/**
 * SMCstylus_SeoLite – Settings row shown only when SMCstylus Blog is installed.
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
use Magento\Framework\Module\Manager as ModuleManager;

class BlogOnly extends Field
{
    /** @var ModuleManager */
    private ModuleManager $modules;

    /**
     * @param Context $context
     * @param ModuleManager $modules
     * @param array $data
     */
    public function __construct(Context $context, ModuleManager $modules, array $data = [])
    {
        parent::__construct($context, $data);
        $this->modules = $modules;
    }

    /**
     * @inheritdoc
     */
    public function render(AbstractElement $element)
    {
        return $this->modules->isEnabled('SMCstylus_Blog') ? parent::render($element) : '';
    }
}
