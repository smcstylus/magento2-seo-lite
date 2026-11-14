<?php
/**
 * SMCstylus_SeoLite – Stores > Configuration: on the four SEO sections, the module's tab bar (MainCore ModuleNav,
 * "Settings" active) and under it one tab per section the admin may open.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\System;

use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\AuthorizationInterface;
use SMCstylus\MainCore\Block\Adminhtml\ModuleNav;

class SettingsNav extends ModuleNav
{
    /** Config section id => tab label, in tab order. Every field keeps its stored path smc_seolite/<group>/<field>. */
    public const SECTION_LABELS = [
        'smc_seolite' => 'General',
        'smc_seolite_schema' => 'Schema & store',
        'smc_seolite_ai' => 'AI & templates',
        'smc_seolite_tools' => 'Integrations & tools',
    ];

    /** Config section id => its ACL resource (etc/adminhtml/system.xml), same order. */
    public const SECTION_RESOURCES = [
        'smc_seolite' => 'SMCstylus_SeoLite::settings_general',
        'smc_seolite_schema' => 'SMCstylus_SeoLite::settings_schema',
        'smc_seolite_ai' => 'SMCstylus_SeoLite::settings_ai',
        'smc_seolite_tools' => 'SMCstylus_SeoLite::settings_tools',
    ];

    /** @var string */
    protected $_template = 'SMCstylus_SeoLite::system/settings-nav.phtml';

    public function __construct(
        Context $context,
        MenuConfig $menuConfig,
        private readonly Structure $structure,
        array $data = []
    ) {
        parent::__construct($context, $menuConfig, $data);
    }

    /** The module's tab bar, only on the SEO sections (layout arguments: menu_id, active). */
    public function getTabs(): array
    {
        return $this->isSettingsPage() ? parent::getTabs() : [];
    }

    /** @return list<array{id:string,label:string,url:string,active:bool}> */
    public function getSectionTabs(): array
    {
        if (!$this->isSettingsPage()) {
            return [];
        }
        $current = (string)$this->getRequest()->getParam('section');
        $tabs = [];
        foreach (self::SECTION_LABELS as $id => $label) {
            $section = $this->structure->getElement($id);
            if ($section instanceof Section && $section->isAllowed()) {
                $tabs[] = ['id' => $id, 'label' => (string)__($label), 'active' => $id === $current,
                    'url' => $this->getUrl('adminhtml/system_config/edit', ['_current' => true, 'section' => $id])];
            }
        }
        return $tabs;
    }

    /** The first SEO section the admin may open (Help and About link to it), null when none. */
    public static function firstAllowedSection(AuthorizationInterface $authorization): ?string
    {
        foreach (self::SECTION_RESOURCES as $id => $resource) {
            if ($authorization->isAllowed($resource)) {
                return $id;
            }
        }
        return null;
    }

    private function isSettingsPage(): bool
    {
        return isset(self::SECTION_LABELS[(string)$this->getRequest()->getParam('section')]);
    }
}
