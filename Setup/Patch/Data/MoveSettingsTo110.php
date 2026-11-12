<?php
/**
 * SMCstylus_SeoLite – Moves the 1.0.x organization settings to their 1.1.0 paths, once.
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
 * Keeps scope and scope id; a row whose target already exists is left alone. The old single-line address
 * (schema/org_address) is not moved: 1.1.0 has street, city and postcode fields instead.
 */
class MoveSettingsTo110 implements DataPatchInterface
{
    private const MOVES = [
        'smc_seolite/social/profiles' => 'smc_seolite/organization/social_profiles',
        'smc_seolite/schema/org_name' => 'smc_seolite/organization/name',
        'smc_seolite/schema/org_phone' => 'smc_seolite/organization/phone',
        'smc_seolite/schema/org_email' => 'smc_seolite/organization/email',
        'smc_seolite/schema/org_logo' => 'smc_seolite/organization/logo',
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
        $table = $this->setup->getTable('core_config_data');
        foreach (self::MOVES as $old => $new) {
            foreach ($db->fetchAll($db->select()->from($table)->where('path = ?', $old)) as $row) {
                $exists = (int)$db->fetchOne($db->select()->from($table, 'COUNT(*)')
                    ->where('path = ?', $new)->where('scope = ?', $row['scope'])->where('scope_id = ?', $row['scope_id']));
                if ($exists === 0) {
                    $db->update($table, ['path' => $new], ['config_id = ?' => $row['config_id']]);
                }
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
