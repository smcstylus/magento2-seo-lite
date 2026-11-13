<?php
/**
 * SMCstylus_SeoLite – 404 log and disabled product redirects on the storefront.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Observer;

use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Logger\LoggerManager;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\NotFoundLog;
use SMCstylus\SeoLite\Model\ProductRedirect;

/**
 * controller_action_predispatch_cms_noroute_index: a disabled product forwarded here gets a 301 (GET/HEAD, no log row:
 * it is no longer a 404); otherwise counts the 404 (GET only). Every 404 reaches PHP because the page
 * is sent with no-store (Varnish passes it), so nothing is missed.
 * layout_render_before_cms_noroute_index: re-asserts no-store after the layout may have set public cache headers,
 * so a theme or module that makes the 404 cacheable cannot silently stop the counting.
 */
class NotFoundObserver implements ObserverInterface
{
    private const NO_STORE = 'no-store, no-cache, must-revalidate, max-age=0';

    /** @var Config */
    private Config $config;
    /** @var NotFoundLog */
    private NotFoundLog $log;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var HttpRequest */
    private HttpRequest $request;
    /** @var HttpResponse */
    private HttpResponse $response;
    /** @var LoggerManager */
    private LoggerManager $loggers;
    /** @var ProductRedirect */
    private ProductRedirect $productRedirect;
    /** @var ActionFlag */
    private ActionFlag $actionFlag;

    /**
     * @param Config $config
     * @param NotFoundLog $log
     * @param StoreManagerInterface $storeManager
     * @param HttpRequest $request
     * @param HttpResponse $response
     * @param LoggerManager $loggers
     * @param ProductRedirect $productRedirect
     * @param ActionFlag $actionFlag
     */
    public function __construct(
        Config $config,
        NotFoundLog $log,
        StoreManagerInterface $storeManager,
        HttpRequest $request,
        HttpResponse $response,
        LoggerManager $loggers,
        ProductRedirect $productRedirect,
        ActionFlag $actionFlag
    ) {
        $this->config = $config;
        $this->log = $log;
        $this->storeManager = $storeManager;
        $this->request = $request;
        $this->response = $response;
        $this->loggers = $loggers;
        $this->productRedirect = $productRedirect;
        $this->actionFlag = $actionFlag;
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        try {
            $storeId = (int)$this->storeManager->getStore()->getId();
            if ($observer->getEvent()->getName() !== 'controller_action_predispatch_cms_noroute_index') {
                if ($this->config->notFoundOn($storeId)) {
                    $this->response->setHeader('Cache-Control', self::NO_STORE, true);
                }
                return;
            }
            if (!$this->request->isGet() && !$this->request->isHead()) {
                return;
            }
            [$type, $id] = $this->forwardedEntity();
            $url = $type === 'product' ? $this->productRedirect->disabledProductUrl((int)$id) : null;
            if ($url !== null) {
                // no-store: Varnish passes it and browsers do not keep the 301, so enabling the product again works.
                $this->response->setRedirect($url, 301)->setHeader('Cache-Control', self::NO_STORE, true);
                $this->actionFlag->set('', ActionInterface::FLAG_NO_DISPATCH, true);
                return;
            }
            if (!$this->request->isGet() || !$this->config->notFoundOn($storeId)) {
                return;
            }
            $this->log->record($storeId, (string)$this->request->getOriginalPathInfo(), (string)$this->request->getServer('HTTP_REFERER', ''), $type, $id);
        } catch (\Throwable $e) {
            // Never break the 404 page for the log or the redirect.
            $this->loggers->getForModule('SMCstylus_SeoLite')->error('404 hook failed', ['exception' => get_class($e), 'code' => $e->getCode()]);
        }
    }

    /**
     * The entity whose view forwarded to the 404 (a product that cannot be shown: disabled, not visible, other
     * website), from the forward info Magento keeps on the request.
     *
     * @return array{0:?string,1:?int}
     */
    private function forwardedEntity(): array
    {
        $id = (int)$this->request->getParam('id');
        if ($id > 0 && $this->request->getBeforeForwardInfo('route_name') === 'catalog'
            && $this->request->getBeforeForwardInfo('controller_name') === 'product'
        ) {
            return ['product', $id];
        }
        return [null, null];
    }
}
