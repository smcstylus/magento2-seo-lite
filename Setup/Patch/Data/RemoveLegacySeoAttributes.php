<?php
/**
 * SMCstylus_SeoLite – Removes the dead SEO attributes left by old extensions (Mirasvit), once.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Setup\Patch\Data;

use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\FlagManager;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Block\Adminhtml\System\Config\LegacyCleanup;

class RemoveLegacySeoAttributes implements DataPatchInterface
{
    private const ATTRIBUTES = [
        'catalog_product' => ['m_seo_canonical', 'seo_canonical_url', 'seo_canonical_store_id', 'seo_category', 'seo_meta_robots'],
        'catalog_category' => ['seo_page_header'],
    ];
    private const VALUE_TYPES = ['varchar', 'int', 'text', 'decimal', 'datetime'];

    /** @var ModuleDataSetupInterface */
    private ModuleDataSetupInterface $setup;
    /** @var EavSetupFactory */
    private EavSetupFactory $eavFactory;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var FlagManager */
    private FlagManager $flags;
    /** @var LoggerManager */
    private LoggerManager $loggers;

    /**
     * @param ModuleDataSetupInterface $setup
     * @param EavSetupFactory $eavFactory
     * @param ModuleManager $modules
     * @param FlagManager $flags
     * @param LoggerManager $loggers
     */
    public function __construct(
        ModuleDataSetupInterface $setup,
        EavSetupFactory $eavFactory,
        ModuleManager $modules,
        FlagManager $flags,
        LoggerManager $loggers
    ) {
        $this->setup = $setup;
        $this->eavFactory = $eavFactory;
        $this->modules = $modules;
        $this->flags = $flags;
        $this->loggers = $loggers;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $log = $this->loggers->getForModule('SMCstylus_SeoLite');
        $summary = ['date' => gmdate('Y-m-d H:i:s') . ' UTC', 'removed' => [], 'skipped' => ''];

        if ($this->modules->isEnabled('Mirasvit_Seo')) {
            // The attributes belong to a live module: leave them alone.
            $summary['skipped'] = 'Mirasvit_Seo is enabled: nothing was removed, and this will not retry automatically. To rerun: disable Mirasvit_Seo, delete the RemoveLegacySeoAttributes row from the patch_list table, then run bin/magento setup:upgrade.';
            $log->warning('Legacy SEO attributes kept: Mirasvit_Seo is enabled.');
            $this->flags->saveFlag(LegacyCleanup::FLAG, $summary);
            return $this;
        }

        $db = $this->setup->getConnection();
        $eav = $this->eavFactory->create(['setup' => $this->setup]);
        foreach (self::ATTRIBUTES as $entity => $codes) {
            foreach ($codes as $code) {
                $id = $eav->getAttributeId($entity, $code);
                if (!$id) {
                    continue;
                }
                $values = 0;
                foreach (self::VALUE_TYPES as $type) {
                    $table = $this->setup->getTable($entity . '_entity_' . $type);
                    if ($db->isTableExists($table)) {
                        $values += (int)$db->fetchOne($db->select()->from($table, 'COUNT(*)')->where('attribute_id = ?', $id));
                    }
                }
                $eav->removeAttribute($entity, $code); // values go with it (FK cascade)
                $summary['removed'][] = ['code' => $code, 'entity' => $entity, 'values' => $values];
                $log->info('Legacy SEO attribute removed.', ['code' => $code, 'entity' => $entity, 'values' => $values]);
            }
        }
        // Nothing left to remove must not overwrite the record of an earlier run.
        if ($summary['removed'] !== [] || $this->flags->getFlagData(LegacyCleanup::FLAG) === null) {
            $this->flags->saveFlag(LegacyCleanup::FLAG, $summary);
        }
        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
