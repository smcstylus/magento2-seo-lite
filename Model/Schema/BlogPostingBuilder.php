<?php
/**
 * SMCstylus_SeoLite – BlogPosting node of a Blog post.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Schema;

use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\Resolver;
use SMCstylus\SeoLite\Model\Resolver\Context;

/**
 * Headline, description and image as the page's Open Graph resolves them; dates in the store's time zone; author as a
 * Person (with the Blog author page when the author has one), else the Organization; publisher = the Organization.
 */
class BlogPostingBuilder
{
    private const MAX_HEADLINE = 110;

    /** @var Config */
    private Config $config;
    /** @var Resolver */
    private Resolver $resolver;
    /** @var Graph */
    private Graph $graph;
    /** @var TimezoneInterface */
    private TimezoneInterface $timezone;
    /** @var ObjectManagerInterface */
    private ObjectManagerInterface $objectManager;

    /**
     * @param Config $config
     * @param Resolver $resolver
     * @param Graph $graph
     * @param TimezoneInterface $timezone
     * @param ObjectManagerInterface $objectManager
     */
    public function __construct(
        Config $config,
        Resolver $resolver,
        Graph $graph,
        TimezoneInterface $timezone,
        ObjectManagerInterface $objectManager
    ) {
        $this->config = $config;
        $this->resolver = $resolver;
        $this->graph = $graph;
        $this->timezone = $timezone;
        $this->objectManager = $objectManager;
    }

    /**
     * @param Context $ctx a blog_post context
     * @return array<string,mixed>
     */
    public function build(Context $ctx): array
    {
        $post = $ctx->entity;
        $sid = $ctx->storeId;
        $og = $this->resolver->og($ctx);
        $org = $this->config->schemaOn('organization', $sid) ? $this->graph->ref('organization') : null;
        $published = $this->date($post->getData('publish_date'), $sid);
        $modified = $this->date($post->getData('updated_at'), $sid);
        // Never modified before it was published (a post scheduled after its last edit).
        if ($published !== '' && ($modified === '' || strtotime($modified) < strtotime($published))) {
            $modified = $published;
        }
        return Graph::clean([
            '@type' => 'BlogPosting',
            'headline' => mb_substr(ProductBuilder::text($post->getName()), 0, self::MAX_HEADLINE),
            'description' => ProductBuilder::text($og['description']),
            'image' => $og['image'],
            'datePublished' => $published,
            'dateModified' => $modified,
            'author' => $this->author($post) ?? $org,
            'publisher' => $org,
            'mainEntityOfPage' => $this->resolver->canonical($ctx) ?? (string)$post->getUrl(),
            'inLanguage' => $this->config->languageCode($sid),
        ]);
    }

    /**
     * Blog dates are stored in UTC.
     *
     * @param mixed $value
     * @param int $sid
     * @return string ISO 8601 with offset, or ''
     */
    private function date($value, int $sid): string
    {
        if (!is_string($value) || $value === '' || strtotime($value) === false) {
            return '';
        }
        $date = new \DateTime($value, new \DateTimeZone('UTC'));
        $date->setTimezone(new \DateTimeZone((string)$this->timezone->getConfigTimezone('store', $sid)));
        return $date->format(DATE_ATOM);
    }

    /**
     * @param object $post
     * @return array<string,string>|null
     */
    private function author(object $post): ?array
    {
        // The Blog is optional: its helper is fetched at runtime, never injected.
        $record = $this->objectManager->get(\SMCstylus\Blog\Helper\Data::class)->getAuthorByPost($post);
        $name = ProductBuilder::text($record->getName());
        if ($name === '') {
            return null;
        }
        return ['@type' => 'Person', 'name' => $name] + ((string)$record->getUrlKey() !== '' ? ['url' => (string)$record->getUrl()] : []);
    }
}
