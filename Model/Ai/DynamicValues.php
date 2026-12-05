<?php
/**
 * SMCstylus_SeoLite – Converts AI markers ({var:CODE}, {attribute:CODE}) to ProductShortcodes spans and back.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model\Ai;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Escaper;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Variable\Model\Variable;
use Magento\Variable\Model\VariableFactory;
use SMCstylus\SeoLite\Model\Config;
use SMCstylus\SeoLite\Model\TrustBlock;

/**
 * The AI writes markers; the saved text keeps spans that ProductShortcodes fills on the storefront (smc-sc--var_CODE =
 * Custom Variable plain value, smc-sc--CODE = product attribute). Markers become spans only AFTER DraftApplier::clean
 * (which drops every attribute), with the current value as fallback text. A span named var_X always reads back as
 * {var:X}, so an attribute whose code starts with "var_" cannot be told apart.
 */
class DynamicValues
{
    public const MARKER = '/\{(var|attribute):([a-zA-Z][a-zA-Z0-9_]*)\}/';
    /** Anything that tries to be a marker, valid or not. */
    private const LOOKS_LIKE_MARKER = '/\{\s*(var|attribute)\s*:[^}]*\}/i';
    private const SPAN = '#<span\s+class="[^"]*\bsmc-sc--([a-zA-Z][a-zA-Z0-9_]*)[^"]*"[^>]*>.*?</span>#s';
    /** The same span inside an entity-escaped text (a Page Builder HTML block stores its content that way). */
    private const SPAN_ESCAPED = '#&lt;span\b(?:(?!&gt;).)*?\bclass=&quot;(?:(?!&quot;).)*?\bsmc-sc--([a-zA-Z][a-zA-Z0-9_]*)\b(?:(?!&gt;).)*?&gt;.*?&lt;/span&gt;#s';

    /** @var TrustBlock */
    private TrustBlock $trustBlock;
    /** @var VariableFactory */
    private VariableFactory $variables;
    /** @var ProductRepositoryInterface */
    private ProductRepositoryInterface $products;
    /** @var Escaper */
    private Escaper $escaper;
    /** @var StoreManagerInterface */
    private StoreManagerInterface $storeManager;
    /** @var ModuleManager */
    private ModuleManager $modules;
    /** @var Config */
    private Config $config;

    /**
     * @param TrustBlock $trustBlock
     * @param VariableFactory $variables
     * @param ProductRepositoryInterface $products
     * @param Escaper $escaper
     * @param StoreManagerInterface $storeManager
     * @param ModuleManager $modules
     * @param Config $config
     */
    public function __construct(
        TrustBlock $trustBlock,
        VariableFactory $variables,
        ProductRepositoryInterface $products,
        Escaper $escaper,
        StoreManagerInterface $storeManager,
        ModuleManager $modules,
        Config $config
    ) {
        $this->trustBlock = $trustBlock;
        $this->variables = $variables;
        $this->products = $products;
        $this->escaper = $escaper;
        $this->storeManager = $storeManager;
        $this->modules = $modules;
        $this->config = $config;
    }

    /**
     * Valid markers become spans with the current value (escaped) as fallback; broken ones stay and are listed.
     *
     * @param string $html
     * @param int $productId
     * @param int $storeId
     * @return array{html: string, problems: list<string>}
     */
    public function toSpans(string $html, int $productId, int $storeId): array
    {
        $r = $this->replace($html, $productId, $storeId, true, true);
        return ['html' => $r['text'], 'problems' => $r['problems']];
    }

    /**
     * Markers replaced by their current plain value (name is plain text; for an HTML field such as the short
     * description pass $escape so the inserted value cannot add markup).
     *
     * @param string $text
     * @param int $productId
     * @param int $storeId
     * @param bool $escape HTML-escape the inserted values
     * @return string
     */
    public function toPlain(string $text, int $productId, int $storeId, bool $escape = false): string
    {
        return $this->replace($text, $productId, $storeId, false, $escape)['text'];
    }

    /**
     * One pass over the markers of a text: broken-looking ones stay and are listed, valid ones are replaced (by a
     * span or by their value) and listed when they have no value.
     *
     * @param string $text
     * @param int $productId
     * @param int $storeId
     * @param bool $spans true: span with the value as fallback; false: the value alone
     * @param bool $escape HTML-escape the value (always for spans)
     * @return array{text: string, problems: list<string>}
     */
    private function replace(string $text, int $productId, int $storeId, bool $spans, bool $escape): array
    {
        $problems = [];
        $storeId = $this->viewId($storeId);
        $exact = '/^' . substr(self::MARKER, 1, -1) . '$/';
        preg_match_all(self::LOOKS_LIKE_MARKER, $text, $found);
        foreach (array_unique($found[0]) as $bad) {
            if (!preg_match($exact, $bad)) {
                $problems[] = (string)__('%1 is not a valid marker and was left as it is.', $bad);
            }
        }
        $product = null;
        $text = preg_replace_callback(self::MARKER, function (array $m) use (&$problems, &$product, $productId, $storeId, $spans, $escape): string {
            $value = $this->value($m[1], $m[2], $productId, $storeId, $product);
            if ($value === '') {
                $problems[] = (string)__('%1 has no value on store view %2.', $m[0], $this->storeName($storeId));
            }
            $shown = $spans || $escape ? $this->escaper->escapeHtml($value) : $value;
            return $spans ? '<span class="smc-sc smc-sc--' . ($m[1] === 'var' ? 'var_' . $m[2] : $m[2]) . '">' . $shown . '</span>' : $shown;
        }, $text);
        return ['text' => $text, 'problems' => array_values(array_unique($problems))];
    }

    /**
     * Markers in a set of AI answers (keys of PromptBuilder::SINGLE_FIELDS, or FAQ question/answer): description to
     * spans, short description to plain text HTML-escaped (an HTML field), every other key (name, meta_title,
     * meta_description, keyphrase, og_*, image_alt...) to plain unescaped text.
     *
     * @param array<string,string> $values
     * @param int $productId
     * @param int $storeId
     * @return array{values: array<string,string>, warnings: list<string>}
     */
    public function convert(array $values, int $productId, int $storeId): array
    {
        $warnings = [];
        foreach ($values as $field => $text) {
            $r = $this->replace((string)$text, $productId, $storeId, $field === 'description', $field === 'short_description');
            $values[$field] = $r['text'];
            $warnings = array_merge($warnings, $r['problems']);
        }
        return ['values' => $values, 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * Lists of plain texts (the metadata suggestions: key => variants). Product: markers become current plain values.
     * Any other entity has no product to read: its markers stay and are reported.
     *
     * @param array<string,list<string>> $lists
     * @param string $type product|category|cms_page|blog_post
     * @param int $id
     * @param int $storeId
     * @return array{lists: array<string,list<string>>, warnings: list<string>}
     */
    public function convertLists(array $lists, string $type, int $id, int $storeId): array
    {
        $warnings = [];
        foreach ($lists as $key => $items) {
            foreach ($items as $i => $text) {
                if ($type === 'product') {
                    $r = $this->replace($text, $id, $storeId, false, false);
                    $items[$i] = trim($r['text']);
                    $warnings = array_merge($warnings, $r['problems']);
                } else {
                    $warnings = array_merge($warnings, $this->outsideProduct($text));
                }
            }
            // An empty value (already reported) leaves an empty variant: drop it unless it is the only one.
            $kept = array_values(array_filter($items, static fn (string $t): bool => $t !== ''));
            $lists[$key] = array_values(array_unique($kept ?: $items));
        }
        return ['lists' => $lists, 'warnings' => array_values(array_unique($warnings))];
    }

    /**
     * Problems of a text for an entity that is not a product: every marker (valid or not) has nothing to read from.
     *
     * @param string $text
     * @return list<string>
     */
    public function outsideProduct(string $text): array
    {
        preg_match_all(self::LOOKS_LIKE_MARKER, $text, $found);
        return array_map(
            static fn (string $m): string => (string)__('%1 can only be used in a product text and was left as it is.', $m),
            array_values(array_unique($found[0]))
        );
    }

    /**
     * Spans back to markers (what the AI sees when it adapts an existing text).
     *
     * @param string $html
     * @return string
     */
    public function toMarkers(string $html): string
    {
        $marker = static fn (array $m): string => preg_match('/^var_([a-zA-Z][a-zA-Z0-9_]*)$/', $m[1], $v)
            ? '{var:' . $v[1] . '}' : '{attribute:' . $m[1] . '}';
        return preg_replace_callback(self::SPAN_ESCAPED, $marker, preg_replace_callback(self::SPAN, $marker, $html));
    }

    /**
     * The sentence added to every prompt that may contain markers.
     *
     * @return string
     */
    public function rule(): string
    {
        return 'Copy every {var:…} and {attribute:…} marker exactly as written, in the place it fits; never translate, change or invent markers.';
    }

    /**
     * The valid markers of $text that have no value for the product (each once, as written).
     *
     * @param string $text the template(s) and current text that go into a prompt
     * @param int $productId
     * @param int $storeId
     * @return list<string>
     */
    public function missing(string $text, int $productId, int $storeId): array
    {
        $storeId = $this->viewId($storeId);
        $product = null;
        $missing = [];
        preg_match_all(self::MARKER, $text, $found, PREG_SET_ORDER);
        foreach ($found as $m) {
            if (!in_array($m[0], $missing, true) && $this->value($m[1], $m[2], $productId, $storeId, $product) === '') {
                $missing[] = $m[0];
            }
        }
        return $missing;
    }

    /**
     * The instruction for a prompt of one product, said once with every marker that has no value for it.
     *
     * @param list<string> $markers from missing()
     * @return string
     */
    public function missingRule(array $markers): string
    {
        return 'These markers have no value for this product: ' . implode(', ', $markers)
            . '. Leave out the sentence or clause that would contain them; never write them.';
    }

    /**
     * Store 0 (admin scope, e.g. the prompt window's Apply) reads like the default store view, as productPrompt does.
     *
     * @param int $storeId
     * @return int
     */
    private function viewId(int $storeId): int
    {
        return $storeId > 0 ? $storeId : (int)$this->storeManager->getDefaultStoreView()->getId();
    }

    /**
     * @param string $kind var|attribute
     * @param string $code
     * @param int $productId
     * @param int $storeId
     * @param Product|null $product loaded on the first attribute marker and kept for the rest of the call
     * @return string
     */
    private function value(string $kind, string $code, int $productId, int $storeId, ?Product &$product): string
    {
        if ($kind === 'var') {
            return trim((string)$this->variables->create()->setStoreId($storeId)->loadByCode($code)->getValue(Variable::TYPE_TEXT));
        }
        try {
            $product ??= $this->products->getById($productId, false, $storeId);
        } catch (NoSuchEntityException $e) {
            return '';
        }
        // Same rule as the storefront renderer: only attributes shown on the storefront, never internal data (cost...).
        $attribute = $product->getResource()->getAttribute($code);
        if (!$attribute || !$attribute->getIsVisibleOnFront()) {
            return $this->builtIn($code, $product, $storeId);
        }
        $text = $this->trustBlock->attributeText($product, $code, $storeId);
        $raw = $product->getData($code);
        // "Values that count as no value" (settings): an option such as "discontinued" has no text to show.
        return $text !== '' && $this->config->aiCountsAsNoValue($code, is_scalar($raw) ? (string)$raw : '', $text, $storeId) ? '' : $text;
    }

    /**
     * A ProductShortcodes built-in (price_with_vat, price, sku, weight, area_from_size...) as plain text; '' when that
     * module is not installed and enabled, or the name is unknown or has no value. Soft dependency: the class is only
     * fetched when it exists, and ProductShortcodes itself refuses attributes that are not shown on the storefront.
     *
     * @param string $code
     * @param Product $product loaded for the store view
     * @param int $storeId
     * @return string
     */
    private function builtIn(string $code, Product $product, int $storeId): string
    {
        $class = 'SMCstylus\\ProductShortcodes\\Model\\Processor';
        if (!class_exists($class) || !$this->modules->isEnabled('SMCstylus_ProductShortcodes')) {
            return '';
        }
        // The Processor formats prices and reads variables for the current store: use the store view of the text.
        $before = $this->storeManager->getStore();
        $this->storeManager->setCurrentStore($storeId);
        try {
            $sentinel = "\x00";
            $text = ObjectManager::getInstance()->get($class)
                ->process('<span class="smc-sc smc-sc--' . $code . '">' . $sentinel . '</span>', $product);
        } finally {
            $this->storeManager->setCurrentStore($before->getId());
        }
        return str_contains($text, $sentinel) ? '' : trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param int $storeId
     * @return string
     */
    private function storeName(int $storeId): string
    {
        return (string)$this->storeManager->getStore($storeId)->getName();
    }
}
