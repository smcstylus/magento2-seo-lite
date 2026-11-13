<?php
/**
 * SMCstylus_SeoLite – One JSON-LD @graph per page.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Schema;

use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\UrlInterface;

/**
 * Collects the schema nodes of the current request and renders them as a single script. Shared per request.
 */
class Graph
{
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;

    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var list<array<string,mixed>> */
    private array $nodes = [];
    /** @var array<string,bool> */
    private array $referenced = [];
    /** @var list<string> types of the nodes put in the body by bodyScript() */
    private array $bodyTypes = [];

    /**
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(StoreManagerInterface $storeManager)
    {
        $this->storeManager = $storeManager;
    }

    /**
     * @param array<string,mixed> $node
     * @return void
     */
    public function add(array $node): void
    {
        $this->nodes[] = $node;
    }

    /**
     * @return string
     */
    public function baseUrl(): string
    {
        return $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_LINK, true);
    }

    /**
     * @param string $entity organization|website
     * @return string
     */
    public function id(string $entity): string
    {
        return $this->baseUrl() . '#' . $entity;
    }

    /**
     * @return int
     */
    public function storeId(): int
    {
        return (int)$this->storeManager->getStore()->getId();
    }

    /**
     * A reference to an entity of this page's graph; remembered so the caller can make sure the target exists.
     *
     * @param string $entity organization|website
     * @return array{'@id':string}
     */
    public function ref(string $entity): array
    {
        $this->referenced[$entity] = true;
        return ['@id' => $this->id($entity)];
    }

    /**
     * @param string $entity
     * @return bool
     */
    public function isReferenced(string $entity): bool
    {
        return isset($this->referenced[$entity]);
    }

    /**
     * @param string $entity
     * @return bool
     */
    public function has(string $entity): bool
    {
        foreach ($this->nodes as $n) {
            if (($n['@id'] ?? '') === $this->id($entity)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return string empty when there are no nodes
     */
    public function render(): string
    {
        if ($this->nodes === []) {
            return '';
        }
        $json = json_encode(['@context' => 'https://schema.org', '@graph' => $this->nodes], self::FLAGS);
        // The marker tells SeoLite's own script apart from the theme's (Plugin\Page\StripThemeJsonLd never cuts it).
        return '<script type="application/ld+json" data-smc-seolite>' . $json . "</script>\n";
    }

    /**
     * A node rendered on its own in the body, next to what it describes (the head has rendered by then). Its types
     * count as SeoLite's (types()), so the theme's nodes of those types are stripped; $marker starts with
     * data-smc-seolite, so the stripper never cuts this script.
     *
     * @param array<string,mixed> $node
     * @param string $marker attribute, e.g. data-smc-seolite-faq
     * @return string
     */
    public function bodyScript(array $node, string $marker): string
    {
        array_push($this->bodyTypes, ...(array)($node['@type'] ?? []));
        $json = json_encode(['@context' => 'https://schema.org'] + $node, self::FLAGS);
        return '<script type="application/ld+json" ' . $marker . '>' . $json . "</script>\n";
    }

    /**
     * @return list<string> the @type values of the nodes added so far (head graph and bodyScript())
     */
    public function types(): array
    {
        $types = array_fill_keys($this->bodyTypes, true);
        foreach ($this->nodes as $n) {
            foreach ((array)($n['@type'] ?? []) as $t) {
                $types[$t] = true;
            }
        }
        return array_keys($types);
    }

    /**
     * Recursively drops null, '' and empty arrays (never emit an empty property); 0 and false are kept.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    public static function clean(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $v = self::clean($v);
            }
            if ($v === null || $v === '' || $v === []) {
                unset($data[$k]);
            } else {
                $data[$k] = $v;
            }
        }
        return $data;
    }
}
