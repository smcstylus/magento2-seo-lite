<?php
/**
 * SMCstylus_SeoLite – FAQPage from the marked questions of a CMS page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Plugin\Page;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Result\Page;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\SeoLite\Block\Faq;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\Schema\Graph;

/**
 * On CMS pages (and the home page), once on the rendered body: each element with the class smcseo-faq-q is a question,
 * the n-th element with smcseo-faq-a its answer (plain text of both). The FAQPage goes in the body before </body>, so it
 * always matches what the visitor sees; any other FAQPage of the page (theme) is removed here, whatever the order of the
 * result plugins. No marked question = nothing changes.
 */
class CmsFaqPage
{
    public const QUESTION = 'smcseo-faq-q';
    public const ANSWER = 'smcseo-faq-a';

    public function __construct(
        private readonly Config $config,
        private readonly Graph $graph,
        private readonly RequestInterface $request,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param Page $subject
     * @param mixed $result
     * @param ResponseInterface $response
     * @return mixed
     */
    public function afterRenderResult(Page $subject, $result, ResponseInterface $response)
    {
        if (!$response instanceof HttpResponse
            || !in_array($this->request->getFullActionName(), ['cms_page_view', 'cms_index_index'], true)) {
            return $result;
        }
        $body = (string)$response->getBody();
        $end = strripos($body, '</body>');
        if ($end === false || strpos($body, self::QUESTION) === false
            || !in_array('smc_seolite_enabled', $subject->getLayout()->getUpdate()->getHandles(), true)
            || !$this->config->schemaOn('faq_page', (int)$this->storeManager->getStore()->getId())
            || in_array('FAQPage', $this->graph->types(), true)) {
            return $result;
        }
        $rows = self::questions($body);
        if ($rows !== []) {
            $script = $this->graph->bodyScript(Faq::faqPageNode($rows), 'data-smc-seolite-faq');
            $body = StripThemeJsonLd::strip(substr($body, 0, $end), ['FAQPage']) . $script . substr($body, $end);
            $response->setBody($body);
        }
        return $result;
    }

    /**
     * Question/answer pairs of the marked elements, in page order; a pair with an empty side is left out.
     *
     * @param string $html
     * @return list<array{question:string,answer:string}>
     */
    public static function questions(string $html): array
    {
        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xpath = new \DOMXPath($dom);
        $text = static function (string $class) use ($xpath): array {
            $out = [];
            // Scripts and styles inside a marked element are not text the visitor reads.
            foreach ($xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' $class ')]") ?: [] as $node) {
                foreach (iterator_to_array($xpath->query('.//script|.//style', $node) ?: []) as $skip) {
                    $skip->parentNode->removeChild($skip);
                }
                $out[] = trim((string)preg_replace('/\s+/u', ' ', $node->textContent));
            }
            return $out;
        };
        $questions = $text(self::QUESTION);
        $answers = $text(self::ANSWER);
        $rows = [];
        foreach ($questions as $i => $q) {
            if ($q !== '' && ($answers[$i] ?? '') !== '') {
                $rows[] = ['question' => $q, 'answer' => $answers[$i]];
            }
        }
        return $rows;
    }
}
