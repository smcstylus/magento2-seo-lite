<?php
/**
 * SMCstylus_SeoLite – Writes an approved AI draft to its entity, in the draft's store view.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Ai;

use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\LocalizedException;
use SMCstylus\SeoLite\Model\MetaStore;

/**
 * The only writer of drafts (Approve in the AI drafts grid). Products: store view attribute values (mass attribute
 * action). Categories: only that attribute at the store view (saveAttribute; a repository save would copy every
 * attribute to the store view). CMS pages: the page (not store scoped). Blog posts: the Blog table, as its form does.
 * FAQ: SeoLite's own table. Image alt: the store view gallery row.
 */
class DraftApplier
{
    /** The only tags a description keeps (no attributes); the manual export names exactly these. */
    public const HTML_TAGS = ['p', 'ul', 'ol', 'li', 'strong', 'em', 'br'];
    /** Elements dropped with everything inside them (other unknown elements are unwrapped: their text stays). */
    private const DROP_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math',
        'head', 'title', 'textarea', 'select', 'button', 'form', 'frame', 'frameset', 'noframes', 'xmp', 'plaintext'];
    /** Text characters kept in a description / short description (tags not counted). */
    public const HTML_MAX = ['description' => 10000, 'short_description' => 1000];

    /** @var ProductAction */
    private ProductAction $productAction;
    /** @var CategoryFactory */
    private CategoryFactory $categories;
    /** @var PageRepositoryInterface */
    private PageRepositoryInterface $pages;
    /** @var ResourceConnection */
    private ResourceConnection $resource;
    /** @var MetaStore */
    private MetaStore $metaStore;
    /** @var DraftImages */
    private DraftImages $images;
    /** @var CacheInterface */
    private CacheInterface $cache;
    /** @var EventManager */
    private EventManager $eventManager;
    /** @var DynamicValues */
    private DynamicValues $dynamicValues;

    /**
     * @param ProductAction $productAction
     * @param CategoryFactory $categories
     * @param PageRepositoryInterface $pages
     * @param ResourceConnection $resource
     * @param MetaStore $metaStore
     * @param DraftImages $images
     * @param CacheInterface $cache
     * @param EventManager $eventManager
     * @param DynamicValues $dynamicValues
     */
    public function __construct(
        ProductAction $productAction,
        CategoryFactory $categories,
        PageRepositoryInterface $pages,
        ResourceConnection $resource,
        MetaStore $metaStore,
        DraftImages $images,
        CacheInterface $cache,
        EventManager $eventManager,
        DynamicValues $dynamicValues
    ) {
        $this->productAction = $productAction;
        $this->categories = $categories;
        $this->pages = $pages;
        $this->resource = $resource;
        $this->metaStore = $metaStore;
        $this->images = $images;
        $this->cache = $cache;
        $this->eventManager = $eventManager;
        $this->dynamicValues = $dynamicValues;
    }

    /**
     * Cleans a draft for its field: meta and alt texts plain (one line, at most 255 characters), descriptions simple
     * HTML without attributes, FAQ through the panel's own sanitising (MetaStore::cleanFaq) as stored JSON.
     *
     * @param string $field
     * @param mixed $value string, or rows / JSON for faq
     * @return string '' when nothing usable is left
     */
    public static function clean(string $field, $value): string
    {
        if ($field === 'faq') {
            $rows = is_string($value) ? json_decode($value, true) : $value;
            $rows = is_array($rows) ? MetaStore::cleanFaq(array_values($rows)) : [];
            return $rows ? (string)json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
        }
        if (!is_string($value)) {
            return '';
        }
        if ($field === 'description' || $field === 'short_description') {
            return self::html($value, self::HTML_MAX[$field]);
        }
        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return mb_substr(trim((string)preg_replace('/\s+/u', ' ', $text)), 0, 255);
    }

    /**
     * Rebuilds HTML from the parsed tree (never by pattern matching): only HTML_TAGS, without any attribute; text
     * re-escaped; DROP_TAGS removed with their content; other elements unwrapped; "{{" / "}}" broken by a zero-width
     * space so no template directive runs, even after the WYSIWYG editor re-saves the text. libxml never loads anything.
     *
     * @param string $html
     * @param int $max text characters kept
     * @return string
     */
    private static function html(string $html, int $max): string
    {
        if (trim($html) === '') {
            return '';
        }
        // A stray </body> or </html> would end the parsed body early and lose the text after it. Removing an end tag
        // cannot add markup: the output is rebuilt from the tree below.
        $html = (string)preg_replace('~</(?:body|html)\b[^>]*>~i', '', $html);
        $doc = new \DOMDocument();
        $errors = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="UTF-8"?><html><body><div>' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }
        $body = $doc->getElementsByTagName('body')->item(0);
        $left = $max;
        // The catalog output helper runs template directives ({{config}}, {{block}}, {{widget}}) in descriptions:
        // never let a draft's text form "{{" or "}}" (checked on the whole output, unwrapped elements join text).
        // A zero-width space between the braces, not an entity: the WYSIWYG editor decodes entities on re-save.
        return $body ? self::breakDirectives(trim(self::walk($body, $left))) : '';
    }

    /**
     * Puts a zero-width space between two braces until no "{{" or "}}" is left (also after entity decoding).
     *
     * @param string $html
     * @return string
     */
    private static function breakDirectives(string $html): string
    {
        $zw = "\u{200B}";
        while (str_contains($html, '{{') || str_contains($html, '}}')) {
            $html = str_replace(['{{', '}}'], ['{' . $zw . '{', '}' . $zw . '}'], $html);
        }
        return $html;
    }

    /**
     * @param \DOMNode $node
     * @param int $left text characters still allowed
     * @return string
     */
    private static function walk(\DOMNode $node, int &$left): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($left <= 0) {
                break;
            }
            if ($child instanceof \DOMText) {
                $text = mb_substr((string)$child->nodeValue, 0, $left);
                $left -= mb_strlen($text);
                $out .= htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
            } elseif ($child instanceof \DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, self::DROP_TAGS, true)) {
                    continue;
                }
                if ($tag === 'br') {
                    $out .= '<br>';
                } elseif (in_array($tag, self::HTML_TAGS, true)) {
                    $inner = self::walk($child, $left);
                    $out .= trim($inner) !== '' ? "<$tag>$inner</$tag>" : '';
                } else {
                    $out .= self::walk($child, $left);
                }
            }
        }
        return $out;
    }

    /**
     * @param array $row draft row (entity_type, entity_id, store_id, field, target_id, draft_value)
     * @return void
     * @throws LocalizedException nothing usable to write, or the entity / image is gone
     */
    public function apply(array $row): void
    {
        $type = (string)$row['entity_type'];
        $field = (string)$row['field'];
        $id = (int)$row['entity_id'];
        $storeId = (int)$row['store_id'];
        if (!in_array($type, DraftQueue::FIELDS[$field] ?? [], true)) {
            throw new LocalizedException(__('Unknown request.'));
        }
        $value = self::clean($field, (string)$row['draft_value']);
        if ($value === '') {
            throw new LocalizedException(__('Draft %1 is empty or not valid.', (int)$row['draft_id']));
        }
        if ($type !== 'product' && ($problems = $this->dynamicValues->outsideProduct($value))) {
            $this->refuse($problems, (int)$row['draft_id']);
        }
        if ($type === 'product' && in_array($field, ['faq', 'image_alt'], true)) {
            $value = $field === 'faq' ? $this->preparedFaq($id, $storeId, $value, (int)$row['draft_id'])
                : $this->prepared($id, $storeId, $field, $value, (int)$row['draft_id']);
        }
        if ($field === 'faq') {
            $this->metaStore->save($type, $id, $storeId, ['faq' => $value]);
            $this->cleanCache($type === 'product' ? ['cat_p_' . $id] : ['cat_c_' . $id, 'cat_c_p_' . $id]);
            return;
        }
        if ($field === 'image_alt') {
            // Someone may have labelled the image since the draft was made: never overwrite a label.
            foreach ($this->images->images($id, $storeId) as $image) {
                if ($image['value_id'] === (int)$row['target_id'] && $image['label'] !== '') {
                    throw new LocalizedException(__('Draft %1: the image has a label of its own by now; nothing was changed.', (int)$row['draft_id']));
                }
            }
            if (!$this->images->setLabel($id, (int)$row['target_id'], $storeId, $value)) {
                throw new LocalizedException(__('Draft %1: the image is no longer in the gallery.', (int)$row['draft_id']));
            }
            $this->cleanCache(['cat_p_' . $id]);
            return;
        }
        match ($type) {
            'product' => $this->product($id, $storeId, $field, $value, (int)$row['draft_id']),
            'category' => $this->category($id, $storeId, $field, $value),
            'cms_page' => $this->page($id, $field, $value),
            'blog_post' => $this->blogPost($id, $field, $value),
        };
    }

    /**
     * @param int $id
     * @param int $storeId
     * @param string $field
     * @param string $value
     * @param int $draftId
     * @return void
     * @throws LocalizedException
     */
    private function product(int $id, int $storeId, string $field, string $value, int $draftId = 0): void
    {
        $exists = $this->resource->getConnection()->fetchOne(
            'SELECT entity_id FROM ' . $this->resource->getTableName('catalog_product_entity') . ' WHERE entity_id = ?',
            [$id]
        );
        if (!$exists) {
            throw new LocalizedException(__('The item no longer exists.'));
        }
        $this->productAction->updateAttributes([$id], [$field => $this->prepared($id, $storeId, $field, $value, $draftId)], $storeId);
        $this->cleanCache(['cat_p_' . $id]);
    }

    /**
     * The value product() writes: after clean() (which strips attributes), markers become spans in a description and
     * plain text in every other field (name, meta, alt...). A marker without a value or a broken one refuses the draft, so
     * nothing half-converted is ever written (bulk and imported drafts both come through apply()).
     *
     * @param int $id
     * @param int $storeId
     * @param string $field
     * @param string $value cleaned text
     * @param int $draftId named in the refusal when given (0 = none)
     * @return string
     * @throws LocalizedException
     */
    public function prepared(int $id, int $storeId, string $field, string $value, int $draftId = 0): string
    {
        $converted = $this->dynamicValues->convert([$field => $value], $id, $storeId);
        $this->refuse($converted['warnings'], $draftId);
        $text = $converted['values'][$field];
        // A plain field is one line of at most 255 characters: text without markers is left as it is (clean() capped it),
        // a converted one that outgrew the cap is refused, never cut in the middle of an inserted value.
        if (!in_array($field, ['description', 'short_description'], true) && $text !== $value && mb_strlen($text) > 255) {
            $this->refuse([(string)__('The text is too long after the values were inserted (%1 characters, at most 255).', mb_strlen($text))], $draftId);
        }
        return $text;
    }

    /**
     * FAQ rows (JSON) with markers in questions and answers turned into plain values.
     *
     * @param int $id
     * @param int $storeId
     * @param string $json cleaned FAQ JSON
     * @param int $draftId
     * @return string
     * @throws LocalizedException
     */
    private function preparedFaq(int $id, int $storeId, string $json, int $draftId): string
    {
        $rows = (array)json_decode($json, true);
        $problems = [];
        foreach ($rows as $i => $row) {
            $converted = $this->dynamicValues->convert($row, $id, $storeId);
            $rows[$i] = $converted['values'];
            $problems = array_merge($problems, $converted['warnings']);
        }
        $this->refuse(array_values(array_unique($problems)), $draftId);
        return (string)json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param list<string> $problems
     * @param int $draftId named in the refusal when given (0 = none)
     * @return void
     * @throws LocalizedException when there is any problem
     */
    private function refuse(array $problems, int $draftId): void
    {
        if ($problems) {
            throw new LocalizedException($draftId > 0
                ? __('Draft %1: not applied. %2', $draftId, implode(' ', $problems))
                : __('The draft was not applied: %1', implode(' ', $problems)));
        }
    }

    /**
     * @param int $id
     * @param int $storeId
     * @param string $field
     * @param string $value
     * @return void
     * @throws LocalizedException
     */
    private function category(int $id, int $storeId, string $field, string $value): void
    {
        $category = $this->categories->create()->setStoreId($storeId)->load($id);
        if (!$category->getId()) {
            throw new LocalizedException(__('The item no longer exists.'));
        }
        $category->setData($field, $value);
        $category->getResource()->saveAttribute($category, $field);
        $this->cleanCache(['cat_c_' . $id]);
    }

    /**
     * @param int $id
     * @param string $field
     * @param string $value
     * @return void
     * @throws LocalizedException
     */
    private function page(int $id, string $field, string $value): void
    {
        $page = $this->pages->getById($id);
        $page->setData($field, $value);
        $this->pages->save($page);
    }

    /**
     * @param int $id
     * @param string $field meta_title|meta_description
     * @param string $value
     * @return void
     * @throws LocalizedException
     */
    private function blogPost(int $id, string $field, string $value): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('smcstylus_blog_post');
        if (!$db->isTableExists($table) || !$db->update($table, [$field => $value], ['post_id = ?' => $id])
            && !$db->fetchOne("SELECT post_id FROM $table WHERE post_id = ?", [$id])) {
            throw new LocalizedException(__('The item no longer exists.'));
        }
        $this->cleanCache(['smcstylus_blog_post_' . $id]);
    }

    /**
     * Application cache and full page cache (Varnish included) by tag.
     *
     * @param string[] $tags
     * @return void
     */
    private function cleanCache(array $tags): void
    {
        $this->cache->clean($tags);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => new class ($tags) implements IdentityInterface {
            /** @var string[] */
            private array $tags;

            /**
             * @param string[] $tags
             */
            public function __construct(array $tags)
            {
                $this->tags = $tags;
            }

            /**
             * @return string[]
             */
            public function getIdentities()
            {
                return $this->tags;
            }
        }]);
    }
}
