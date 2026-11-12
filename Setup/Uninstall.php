<?php
/**
 * SMCstylus_SeoLite – Module removal: drops the module tables and settings (module:uninstall --remove-data only).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Setup;

use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use Magento\Framework\Setup\UninstallInterface;

class Uninstall implements UninstallInterface
{
    /**
     * @inheritdoc
     */
    public function uninstall(SchemaSetupInterface $setup, ModuleContextInterface $context): void
    {
        $setup->startSetup();
        $db = $setup->getConnection();
        foreach (['smcstylus_seolite_meta', 'smcstylus_seolite_translation', 'smcstylus_seolite_audit'] as $table) {
            $db->dropTable($setup->getTable($table));
        }
        $db->delete($setup->getTable('core_config_data'), ['path LIKE ?' => 'smc\_seolite/%']);
        $db->delete($setup->getTable('flag'), ['flag_code IN (?)' => ['smc_seolite_legacy_cleanup', 'smc_seolite_audit_last']]);
        $setup->endSetup();
    }
}
