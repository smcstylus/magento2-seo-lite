<?php
/**
 * SMCstylus_SeoLite – IndexNow key regeneration switch.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Config\Backend;

use Magento\Framework\App\Config\Value;

/**
 * A one-shot Yes/No: Yes writes a new random key to the default scope after the save commits (and purges the old key
 * file) and stores No itself, so the switch never stays on.
 */
class IndexNowRegenerate extends IndexNowKey
{
    /**
     * @return $this
     */
    public function beforeSave()
    {
        if ((string)$this->getValue() === '1') {
            // Written (and the old key file purged) by afterSave() once the save commits.
            $this->scheduleKey(bin2hex(random_bytes(16)));
        }
        $this->setValue('0');
        // Not IndexNowKey::beforeSave(): that would schedule a second key while the old one is still unreadable.
        return Value::beforeSave();
    }
}
