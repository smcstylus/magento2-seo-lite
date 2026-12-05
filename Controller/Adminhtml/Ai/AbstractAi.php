<?php
/**
 * SMCstylus_SeoLite – Shared base of the panel's AI endpoints: panel ACL plus the host form's ACL.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Ai;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Module\Manager;
use SMCstylus\SeoLite\Model\Ai\Suggestions;

/**
 * The panel ACL (SMCstylus_SeoLite::panel, checked by the framework) is not enough: whoever may use the AI card must
 * also be allowed to edit the host entity, so the endpoint never reads content the admin could not open.
 */
abstract class AbstractAi extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::panel';

    /** @var JsonFactory */
    protected JsonFactory $json;
    /** @var Manager */
    private Manager $modules;

    /**
     * @param Context $context
     * @param JsonFactory $json
     * @param Manager $modules
     */
    public function __construct(Context $context, JsonFactory $json, Manager $modules)
    {
        parent::__construct($context);
        $this->json = $json;
        $this->modules = $modules;
    }

    /**
     * @param string $type panel entity type
     * @return bool
     */
    protected function hostAllowed(string $type): bool
    {
        $resources = Suggestions::HOST_RESOURCES[$type] ?? [];
        if (str_starts_with($type, 'blog_') && !$this->modules->isEnabled('SMCstylus_Blog')) {
            return false;
        }
        foreach ($resources as $resource) {
            if ($this->_authorization->isAllowed($resource)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    protected function refused()
    {
        return $this->json->create()->setData(['ok' => false, 'error' => (string)__('You are not allowed to use AI suggestions for this item.'), 'code' => 'forbidden']);
    }

    /**
     * The posted "current" array (the form's text by field), scalar values only.
     *
     * @return array<string,string>
     */
    protected function currentTexts(): array
    {
        $raw = $this->getRequest()->getParam('current');
        return is_array($raw) ? array_map('strval', array_filter($raw, 'is_scalar')) : [];
    }
}
