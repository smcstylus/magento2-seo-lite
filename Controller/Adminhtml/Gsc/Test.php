<?php
/**
 * SMCstylus_SeoLite – Search Console connection test (settings button).
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Controller\Adminhtml\Gsc;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\SeoLite\Cron\SearchConsolePull;
use SMCstylus\SeoLite\Model\SearchConsole\Client;

/**
 * POST only. One small query (1 row, last week) per property of the store views with Search Console on, with the
 * saved key. Answers fixed texts only.
 */
class Test extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'SMCstylus_SeoLite::settings_tools';

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param Client $client
     * @param SearchConsolePull $pull
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Client $client,
        private readonly SearchConsolePull $pull
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();
        $properties = array_keys($this->pull->properties());
        if (!$properties) {
            return $result->setData(['ok' => false, 'message' => (string)__('Search Console is not enabled for any active store view.')]);
        }
        $end = new \DateTimeImmutable('-3 days', new \DateTimeZone('America/Los_Angeles'));
        $body = ['startDate' => $end->modify('-6 days')->format('Y-m-d'), 'endDate' => $end->format('Y-m-d')];
        foreach ($properties as $property) {
            try {
                $this->client->query($property, $body, 1, 1); // one request per property, never paging
            } catch (LocalizedException $e) {
                return $result->setData(['ok' => false, 'message' => $property . ': ' . $e->getMessage()]);
            } catch (\Throwable) {
                return $result->setData(['ok' => false, 'message' => $property . ': ' . __('The connection test failed.')]);
            }
        }
        return $result->setData(['ok' => true, 'message' => (string)__('Connection OK (%1 properties checked).', count($properties))]);
    }
}
