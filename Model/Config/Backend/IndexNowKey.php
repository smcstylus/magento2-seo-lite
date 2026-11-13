<?php
/**
 * SMCstylus_SeoLite – IndexNow key setting.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

/**
 * Backend of the IndexNow "enabled" switch: any save of the switch, in any scope, makes sure the installation has a
 * key (16 random bytes, hex, default scope); an existing valid key is kept. "Generate a new key" replaces it. The key
 * is written once per save, after the config save commits. The key
 * is public by design (it is served at /{key}.txt) but is never logged. A change purges the cached key file (its
 * cache tag), so switching off or replacing the key does not wait for the 1 h TTL.
 */
class IndexNowKey extends Value
{
    public const PATH = 'smc_seolite/indexnow/key';
    public const CACHE_TAG = 'smc_seolite_indexnow';

    /** Key to write once the config save is committed ('' = none). */
    private string $newKey = '';

    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        protected readonly WriterInterface $writer,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * @return $this
     */
    public function beforeSave()
    {
        // "Generate a new key" in the same save writes its own key: one key per save.
        if ((string)$this->getFieldsetDataValue('regenerate') !== '1'
            && !preg_match('/^[A-Za-z0-9-]{8,128}$/', (string)$this->_config->getValue(self::PATH))) {
            $this->scheduleKey(bin2hex(random_bytes(16)));
        }
        return parent::beforeSave();
    }

    /**
     * @return $this
     */
    public function afterSave()
    {
        if ($this->newKey !== '' || $this->isValueChanged()) {
            // After the commit: a rolled-back save writes no key, and the key file is purged once the new state is visible.
            $this->_getResource()->addCommitCallback(function (): void {
                if ($this->newKey !== '') {
                    $this->writer->save(self::PATH, $this->newKey);
                    $this->newKey = '';
                }
                $this->purgeKeyFile();
            });
        }
        return parent::afterSave();
    }

    /**
     * @param string $key written to the default scope after the commit
     * @return void
     */
    protected function scheduleKey(string $key): void
    {
        $this->newKey = $key;
    }

    /**
     * Cleans the full page cache / Varnish entries of /{key}.txt (the router tags them with CACHE_TAG).
     *
     * @return void
     */
    protected function purgeKeyFile(): void
    {
        $context = new CacheContext();
        $context->registerTags([self::CACHE_TAG]);
        $this->_eventManager->dispatch('clean_cache_by_tags', ['object' => $context]);
    }
}
