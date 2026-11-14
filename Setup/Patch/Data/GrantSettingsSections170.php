<?php
/**
 * SMCstylus_SeoLite – 1.7.0 split the settings into four config sections, each with its own ACL resource under
 * "Settings". Gives every role that was allowed "Settings" the four new resources, once.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Magento denies a restricted role every resource it has no rule for (Acl\Loader\Rule), so without this patch a role
 * saved before 1.7.0 would lose the settings. Roles with "all" need nothing; a role that has a rule for a new resource
 * already is left alone.
 */
class GrantSettingsSections170 implements DataPatchInterface
{
    public const SECTIONS = [
        'SMCstylus_SeoLite::settings_general',
        'SMCstylus_SeoLite::settings_schema',
        'SMCstylus_SeoLite::settings_ai',
        'SMCstylus_SeoLite::settings_tools',
    ];

    /** @var ModuleDataSetupInterface */
    private ModuleDataSetupInterface $setup;

    /**
     * @param ModuleDataSetupInterface $setup
     */
    public function __construct(ModuleDataSetupInterface $setup)
    {
        $this->setup = $setup;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $db = $this->setup->getConnection();
        $table = $this->setup->getTable('authorization_rule');
        $roles = $db->fetchCol($db->select()->from($table, 'role_id')
            ->where('resource_id = ?', 'SMCstylus_SeoLite::settings')->where('permission = ?', 'allow'));
        foreach ($roles as $role) {
            $has = $db->fetchCol($db->select()->from($table, 'resource_id')
                ->where('role_id = ?', $role)->where('resource_id IN (?)', self::SECTIONS));
            foreach (array_diff(self::SECTIONS, $has) as $resource) {
                $db->insert($table, ['role_id' => $role, 'resource_id' => $resource, 'privileges' => null, 'permission' => 'allow']);
            }
        }
        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
