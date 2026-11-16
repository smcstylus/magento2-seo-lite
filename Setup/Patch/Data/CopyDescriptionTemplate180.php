<?php
/**
 * SMCstylus_SeoLite – Copies the 1.7 product description instructions to the 1.8.0 AI templates path, once.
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
 * smc_seolite/ai/description_product becomes smc_seolite/ai_templates/content_description (Content › Description of
 * the panel, the drafts and the manual export). Every scope is copied, a target row that already exists is left alone;
 * the old rows stay for one version (Config::aiTemplate() falls back to them).
 */
class CopyDescriptionTemplate180 implements DataPatchInterface
{
    private const FROM = 'smc_seolite/ai/description_product';
    private const TO = 'smc_seolite/ai_templates/content_description';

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
        foreach ($db->fetchAll($db->select()->from($table, ['scope', 'scope_id', 'value'])->where('path = ?', self::FROM)) as $row) {
            $exists = (int)$db->fetchOne($db->select()->from($table, 'COUNT(*)')
                ->where('path = ?', self::TO)->where('scope = ?', $row['scope'])->where('scope_id = ?', $row['scope_id']));
            if ($exists === 0) {
                $db->insert($table, ['path' => self::TO] + $row);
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
