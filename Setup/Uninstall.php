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
        $tables = [
            'smcstylus_seolite_meta', 'smcstylus_seolite_translation', 'smcstylus_seolite_audit',
            'smcstylus_seolite_ai_draft', 'smcstylus_seolite_not_found', 'smcstylus_seolite_indexnow_queue',
            'smcstylus_seolite_gsc',
        ];
        foreach ($tables as $table) {
            $db->dropTable($setup->getTable($table));
        }
        // smc_seolite/* covers every setting, the IndexNow key included; the AI cron group may have its own rows. The
        // 1.7.0 section ids never store anything, but a config save outside the admin area could leave such rows.
        foreach (['smc\_seolite/%', 'smc\_seolite\_schema/%', 'smc\_seolite\_ai/%', 'smc\_seolite\_tools/%'] as $like) {
            $db->delete($setup->getTable('core_config_data'), ['path LIKE ?' => $like]);
        }
        $db->delete($setup->getTable('core_config_data'), ['path LIKE ?' => 'system/cron/smcstylus\_seolite\_ai/%']);
        $db->delete($setup->getTable('flag'), ['flag_code IN (?)' => ['smc_seolite_legacy_cleanup', 'smc_seolite_audit_last']]);
        $setup->endSetup();
    }
}
