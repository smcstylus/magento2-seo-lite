<?php
/**
 * SMCstylus_SeoLite – About block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */
declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\About;

use SMCstylus\MainCore\Block\Adminhtml\AbstractAbout;
use SMCstylus\SeoLite\Block\Adminhtml\System\SettingsNav;

class Index extends AbstractAbout
{
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_SeoLite';
    }

    public function getIconClass(): string
    {
        return 'ri-search-eye-line';
    }

    /** The first SEO settings section this admin may open; no link when none. */
    public function getConfigUrl(): ?string
    {
        $section = SettingsNav::firstAllowedSection($this->_authorization);
        return $section === null ? null : $this->getUrl('adminhtml/system_config/edit', ['section' => $section]);
    }

    public function getHelpUrl(): ?string
    {
        return $this->getUrl('smcseolite/help/index');
    }
}
