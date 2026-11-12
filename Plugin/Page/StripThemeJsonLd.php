<?php
/**
 * SMCstylus_SeoLite – Drops the page's other JSON-LD for the entity types SeoLite output on it.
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
use SMCstylus\SeoLite\Model\Schema\Graph;

/**
 * Theme-independent: on pages with the smc_seolite_enabled handle, once on the rendered body, every JSON-LD node whose
 * type SeoLite emitted on this page (plus Article/NewsArticle next to its BlogPosting and ItemList on categories) is
 * removed from the other `<script type="application/ld+json">` blocks; a script left without nodes goes. Everything
 * else (visible markup, other schema, the theme's types SeoLite did not emit) stays. SeoLite's own script carries
 * `data-smc-seolite` and is never touched. Disabled stores never get the handle, so nothing changes there.
 */
class StripThemeJsonLd
{
    /** Any ld+json script, quoted or not, with or without "; charset=..."; group 1 = attributes, 2 = JSON. */
    public const SCRIPT = '#<script\b(?=[^>]*\btype\s*=\s*["\']?\s*application/ld\+json\b)([^>]*)>(.*?)</script>(\s*)#is';
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;

    /** @var Graph */
    private Graph $graph;
    /** @var RequestInterface */
    private RequestInterface $request;

    /**
     * @param Graph $graph
     * @param RequestInterface $request
     */
    public function __construct(Graph $graph, RequestInterface $request)
    {
        $this->graph = $graph;
        $this->request = $request;
    }

    /**
     * @param Page $subject
     * @param mixed $result
     * @param ResponseInterface $response
     * @return mixed
     */
    public function afterRenderResult(Page $subject, $result, ResponseInterface $response)
    {
        if (!$response instanceof HttpResponse) {
            return $result;
        }
        $body = (string)$response->getBody();
        if (strpos($body, 'ld+json') === false
            || !in_array('smc_seolite_enabled', $subject->getLayout()->getUpdate()->getHandles(), true)) {
            return $result;
        }
        $owned = $this->graph->types();
        if (in_array('BlogPosting', $owned, true)) {
            array_push($owned, 'Article', 'NewsArticle');
        }
        if ($this->request->getFullActionName() === 'catalog_category_view') {
            $owned[] = 'ItemList';
        }
        if ($owned !== []) {
            $response->setBody(self::strip($body, $owned));
        }
        return $result;
    }

    /**
     * @param string $html
     * @param list<string> $owned types to remove
     * @return string
     */
    public static function strip(string $html, array $owned): string
    {
        $out = preg_replace_callback(self::SCRIPT, static function (array $m) use ($owned): string {
            if (preg_match('#\bdata-smc-seolite\b#i', $m[1])) {
                return $m[0];
            }
            $json = self::filter($m[2], $owned);
            if ($json === null) {
                return $m[0];
            }
            return $json === '' ? '' : '<script' . $m[1] . '>' . $json . '</script>' . $m[3];
        }, $html);
        // A PCRE failure (backtrack/JIT limit) returns null: keep the page as it was.
        return $out ?? $html;
    }

    /**
     * @param string $json
     * @param list<string> $owned
     * @return string|null null = unchanged, '' = drop the script, else the JSON without the owned nodes
     */
    private static function filter(string $json, array $owned): ?string
    {
        $data = json_decode(trim($json), true);
        if (!is_array($data)) {
            // Invalid JSON: dropped when it names an owned type.
            $types = implode('|', array_map(static fn ($t) => preg_quote($t, '#'), $owned));
            return preg_match('#"@type"\s*:\s*"(?:https?://schema\.org/)?(' . $types . ')"#i', $json) ? '' : null;
        }
        $isGraph = isset($data['@graph']) && is_array($data['@graph']);
        $nodes = $isGraph ? $data['@graph'] : (array_is_list($data) ? $data : [$data]);
        $keep = array_values(array_filter(
            $nodes,
            static fn ($n) => !is_array($n) || !array_intersect(
                // "https://schema.org/Product" names the same type as "Product".
                array_map(static fn ($t) => (string)preg_replace('#^https?://schema\.org/#i', '', (string)$t), (array)($n['@type'] ?? [])),
                $owned
            )
        ));
        if (count($keep) === count($nodes)) {
            return null;
        }
        if ($keep === []) {
            return '';
        }
        if ($isGraph) {
            $data['@graph'] = $keep;
        } else {
            $data = $keep;
        }
        return (string)json_encode($data, self::FLAGS);
    }
}
