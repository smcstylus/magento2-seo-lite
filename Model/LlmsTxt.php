<?php
/**
 * SMCstylus_SeoLite – the /llms.txt of a store view.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */

declare(strict_types=1);

namespace SMCstylus\SeoLite\Model;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as PageCollectionFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use SMCstylus\MainCore\Model\Catalog\OptionText;
use SMCstylus\SeoLite\Model\Schema\OrganizationBuilder;

/**
 * Markdown as described at llmstxt.org: "# name", "> summary", optional free text, then "## section" lists of links.
 * Everything comes from the store view's own data: the summary (setting, else the home page's meta description, else
 * the default meta description), the categories of its root shown in the menu (two levels), the CMS pages chosen in
 * the settings, the Blog categories (SMCstylus Blog), the contact data of the Organization schema and the sitemaps.
 * Built in the store view's frontend environment, so it is the same from the storefront and from the admin preview.
 */
class LlmsTxt
{
    public const CACHE_TAG = 'smc_seolite_llms';

    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Emulation $emulation,
        private readonly CategoryCollectionFactory $categories,
        private readonly PageCollectionFactory $pages,
        private readonly ResourceConnection $resource,
        private readonly OrganizationBuilder $organization,
        private readonly ModuleManager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly State $appState
    ) {
    }

    /**
     * @param int $storeId
     * @return string
     */
    public function build(int $storeId): string
    {
        // The admin needs it for any store view (also the one it reports as current).
        $emulate = $this->appState->getAreaCode() !== Area::AREA_FRONTEND
            || (int)$this->storeManager->getStore()->getId() !== $storeId;
        if ($emulate) {
            $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        }
        try {
            // Emulation alone leaves the admin's translations loaded: the section titles in the store view's language.
            return $emulate ? OptionText::withStoreLocale($storeId, fn (): string => $this->render($storeId)) : $this->render($storeId);
        } finally {
            if ($emulate) {
                $this->emulation->stopEnvironmentEmulation();
            }
        }
    }

    /**
     * @param int $sid
     * @return string
     */
    private function render(int $sid): string
    {
        $set = $this->config->llms($sid);
        $org = $this->organization->build();
        $summary = $set['summary'] ?: $this->homeDescription($sid);
        $out = ['# ' . $this->organization->name()];
        if ($summary !== '') {
            $out[] = '> ' . self::oneLine($summary);
        }
        if ($set['details'] !== '') {
            $out[] = $set['details'];
        }
        $sections = [
            (string)__('Categories') => $set['categories'] ? $this->categoryLinks($sid) : [],
            (string)__('Pages') => $this->pageLinks($sid, $set['cms_pages']),
            (string)__('Blog') => $set['blog'] ? $this->blogLinks($sid) : [],
            (string)__('Contact') => $set['contact'] ? $this->contact($org) : [],
            (string)__('Sitemap') => $set['sitemap'] ? $this->sitemaps($sid) : [],
        ];
        foreach ($sections as $title => $lines) {
            if ($lines !== []) {
                $out[] = "## $title\n\n" . implode("\n", $lines);
            }
        }
        return implode("\n\n", $out) . "\n";
    }

    /**
     * @param int $sid
     * @return string
     */
    private function homeDescription(int $sid): string
    {
        $identifier = strtok((string)$this->scopeConfig->getValue('web/default/cms_home_page', ScopeInterface::SCOPE_STORE, $sid), '|');
        $page = $this->pages->create()->addStoreFilter($sid)->addFieldToFilter('identifier', (string)$identifier)
            ->addFieldToFilter('is_active', 1)->setPageSize(1)->getFirstItem();
        return trim((string)$page->getData('meta_description'))
            ?: trim((string)$this->scopeConfig->getValue('design/head/default_description', ScopeInterface::SCOPE_STORE, $sid));
    }

    /**
     * The menu categories under the store view's root: level 1 as items, level 2 nested under them (or as items when
     * their parent is not in the menu).
     *
     * @param int $sid
     * @return list<string>
     */
    private function categoryLinks(int $sid): array
    {
        $root = (int)$this->storeManager->getStore($sid)->getRootCategoryId();
        $collection = $this->categories->create()->setStoreId($sid)
            ->addAttributeToSelect(['name', 'meta_description'])
            ->addAttributeToFilter('is_active', 1)
            ->addAttributeToFilter('include_in_menu', 1)
            ->addFieldToFilter('path', ['like' => "1/$root/%"])
            ->addFieldToFilter('level', ['in' => [2, 3]])
            ->joinUrlRewrite()
            ->setOrder('position', 'ASC');
        $byParent = [];
        foreach ($collection as $category) {
            $byParent[(int)$category->getParentId()][] = $category;
        }
        $lines = [];
        // A level-2 category whose parent is not in the menu is listed as a top item itself.
        $top = $byParent[$root] ?? [];
        $shown = array_map(static fn ($c) => (int)$c->getId(), $top);
        foreach ($collection as $category) {
            if ((int)$category->getLevel() === 3 && !in_array((int)$category->getParentId(), $shown, true)) {
                $top[] = $category;
            }
        }
        // The store view's base + its rewrite: getUrl() in the admin builds on the default base URL.
        $base = $this->storeManager->getStore($sid)->getBaseUrl();
        $url = static fn ($c): string => $c->getData('request_path') ? $base . $c->getData('request_path') : (string)$c->getUrl();
        foreach ($top as $item) {
            $lines[] = self::link((string)$item->getName(), $url($item), (string)$item->getData('meta_description'));
            if ((int)$item->getLevel() === 2) {
                foreach ($byParent[(int)$item->getId()] ?? [] as $child) {
                    $lines[] = '  ' . self::link((string)$child->getName(), $url($child), (string)$child->getData('meta_description'));
                }
            }
        }
        return $lines;
    }

    /**
     * The chosen CMS pages that are active in this store view, in the chosen order.
     *
     * @param int $sid
     * @param list<int> $ids
     * @return list<string>
     */
    private function pageLinks(int $sid, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $pages = $this->pages->create()->addStoreFilter($sid)->addFieldToFilter('page_id', ['in' => $ids])
            ->addFieldToFilter('is_active', 1);
        $base = $this->storeManager->getStore($sid)->getBaseUrl();
        $lines = [];
        foreach ($ids as $id) {
            $page = $pages->getItemById($id);
            if ($page !== null) {
                $lines[] = self::link((string)$page->getTitle(), $base . $page->getIdentifier(), (string)$page->getData('meta_description'));
            }
        }
        return $lines;
    }

    /**
     * The blog home, then its enabled categories of this store view.
     *
     * @param int $sid
     * @return list<string>
     */
    private function blogLinks(int $sid): array
    {
        if (!$this->moduleManager->isEnabled('SMCstylus_Blog')) {
            return [];
        }
        $helper = $this->objectManager->get(\SMCstylus\Blog\Helper\Data::class);
        $lines = [self::link((string)__('Blog'), (string)$helper->getBlogUrl('', null, $sid), '')];
        foreach ($helper->getObjectList('category', $sid)->addFieldToFilter('level', ['gt' => 0])->setOrder('position', 'ASC') as $category) {
            $lines[] = '  ' . self::link((string)$category->getName(), (string)$helper->getBlogUrl($category->getUrlKey(), 'category', $sid), '');
        }
        return $lines;
    }

    /**
     * @param array<string,mixed> $org the full Organization node
     * @return list<string>
     */
    private function contact(array $org): array
    {
        $a = $org['address'] ?? [];
        $address = implode(', ', array_filter([$a['streetAddress'] ?? '', $a['postalCode'] ?? '', $a['addressLocality'] ?? '', $a['addressCountry'] ?? '']));
        return array_values(array_filter([
            ($org['email'] ?? '') !== '' ? '- ' . __('E-mail') . ': ' . $org['email'] : '',
            ($org['telephone'] ?? '') !== '' ? '- ' . __('Phone') . ': ' . $org['telephone'] : '',
            $address !== '' ? '- ' . __('Address') . ': ' . $address : '',
        ]));
    }

    /**
     * The sitemaps generated for this store view (Marketing > Site Map).
     *
     * @param int $sid
     * @return list<string>
     */
    private function sitemaps(int $sid): array
    {
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()->from($this->resource->getTableName('sitemap'), ['sitemap_path', 'sitemap_filename'])
            ->where('store_id = ?', $sid));
        $base = $this->storeManager->getStore($sid)->getBaseUrl();
        return array_map(static function (array $r) use ($base): string {
            $url = $base . ltrim(trim((string)$r['sitemap_path'], '/') . '/' . $r['sitemap_filename'], '/');
            return self::link((string)$r['sitemap_filename'], $url, '');
        }, $rows);
    }

    /**
     * "- [text](url): description", Markdown-safe.
     *
     * @param string $text
     * @param string $url
     * @param string $description
     * @return string
     */
    private static function link(string $text, string $url, string $description): string
    {
        $text = str_replace(['[', ']'], ['(', ')'], self::oneLine($text));
        $url = str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $url);
        $description = self::oneLine($description);
        return "- [$text]($url)" . ($description !== '' ? ": $description" : '');
    }

    /**
     * @param string $s
     * @return string tags removed, whitespace collapsed
     */
    private static function oneLine(string $s): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
