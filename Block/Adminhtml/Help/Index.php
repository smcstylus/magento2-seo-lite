<?php
/**
 * SMCstylus_SeoLite – Help block.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-seo-lite
 */
declare(strict_types=1);

namespace SMCstylus\SeoLite\Block\Adminhtml\Help;

use SMCstylus\MainCore\Block\Adminhtml\AbstractHelp;

class Index extends AbstractHelp
{
    public function getModuleSystemName(): string
    {
        return 'SMCstylus_SeoLite';
    }

    public function getIconClass(): string
    {
        return 'ri-search-eye-line';
    }

    public function getConfigUrl(): ?string
    {
        return $this->getUrl('adminhtml/system_config/edit', ['section' => 'smc_seolite']);
    }

    public function getAboutUrl(): ?string
    {
        return $this->getUrl('smcseolite/about/index');
    }

    public function getDocSections(): array
    {
        return [
            [
                'id' => 'overview',
                'title' => (string)__('1. What it does'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('SMCstylus SEO Lite puts all the SEO of a page in one panel, **SMCstylus SEO**, on products, categories, CMS pages and, with SMCstylus Blog, on Blog posts, categories, tags and topics. It edits Magento\'s own title, description, keywords and URL key, per store view, and adds what Magento lacks: focus keyphrase, robots, canonical, Open Graph and the translations of a page.')],
                    ['type' => 'p', 'text' => (string)__('On the storefront it adds, once and correctly: robots, canonical, hreflang, Open Graph and twitter:card, Organization and WebSite schema (BlogPosting for Blog posts) and the site verification tags. It also has an AI assistant and an SEO audit.')],
                    ['type' => 'note', 'text' => (string)__('The module is off after installation: with Enable SeoLite set to No nothing changes on the storefront and the theme keeps its own canonical and hreflang.')],
                ],
            ],
            [
                'id' => 'settings',
                'title' => (string)__('2. Settings'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Stores > Configuration > SMCstylus > SEO, or SMCstylus Tools > SEO > Settings. Most settings can be changed per store view.')],
                    ['type' => 'p', 'text' => (string)__('Changes to storefront output (tags, titles, canonical, hreflang) may need a page cache refresh: when Magento shows the cache-invalidated notice, refresh the cache in System > Cache Management.')],
                    ['type' => 'table', 'head' => [(string)__('Group'), (string)__('What it does')], 'rows' => [
                        [(string)__('General'), (string)__('Switches the storefront output on, sets the title separator and the title suffix, and whether the suffix is added when missing (only if the title stays within 60 characters).')],
                        [(string)__('Where the SMCstylus SEO panel is used'), (string)__('One Yes/No per place: products, categories, CMS pages, Blog posts, categories, tags and topics. No brings back the native Magento fields. Switching never loses data.')],
                        [(string)__('Fallback templates'), (string)__('Title and description templates used only when the field is empty. Variables: {name} {category} {price} {store} {brand} {short_description} {sep}.')],
                        [(string)__('Robots'), (string)__('Noindex for search results, for filtered navigation URLs (No by default: the canonical already covers filters) and for pagination beyond a page; the default for products and categories.')],
                        [(string)__('hreflang'), (string)__('On or off, the x-default store view, a regional language code override, and matching CMS pages by the same identifier.')],
                        [(string)__('Social'), (string)__('Default Open Graph image (1200 x 630 px recommended), Facebook App ID and X/Twitter account.')],
                        [(string)__('Schema (JSON-LD)'), (string)__('Which types SeoLite outputs: Organization, WebSite, Product, BreadcrumbList and BlogPosting.')],
                        [(string)__('Organization'), (string)__('Name, address, contact, VAT ID, social profile URLs and the logo (at least 112 x 112 px, ideally square 512 x 512 px). Empty fields fall back to Store Information and the theme logo.')],
                        [(string)__('Product schema, Shipping, Returns, Unit price'), (string)__('Brand, item condition, unit price per pack, shipping rates and delivery times, and the return policy, all per store view; used by the Product and Organization schema. Returns is off by default: switch it on after checking the values.')],
                        [(string)__('Site verification'), (string)__('The content of the Google, Bing, Yandex and Pinterest verification tags. Output only when Enabled is Yes (off by default).')],
                        [(string)__('AI'), (string)__('Default provider, model and Thinking, and the agents (see below).')],
                        [(string)__('Legacy cleanup'), (string)__('Read-only: the old SEO attributes removed at installation, and when.')],
                    ]],
                ],
            ],
            [
                'id' => 'panel',
                'title' => (string)__('3. The SMCstylus SEO panel'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('The panel opens expanded on every edit page that uses it. From the top it has:')],
                    ['type' => 'ul', 'items' => [
                        (string)__('The header: type, status, visibility, indexing and the store view being edited.'),
                        (string)__('Scores for coverage, title length (up to 60), description length (up to 160), keyphrase, relevance and social, with a Google preview (desktop and mobile) and a social preview.'),
                        (string)__('The AI card (see below).'),
                        (string)__('Search appearance: title, description, URL key with the redirect option, canonical, focus keyphrase, indexing and link following.'),
                        (string)__('Social: Open Graph title, description and image.'),
                        (string)__('Alternate languages: read-only for products and categories; an editable table of translations for CMS pages and Blog entries.'),
                        (string)__('Advanced: meta keywords.'),
                    ]],
                    ['type' => 'p', 'text' => (string)__('On a store view, "Use Default Value" works as in Magento: ticked, the store view reads the default value. Nothing is stored for a store view until you change a field there.')],
                    ['type' => 'note', 'text' => (string)__('Translations: CMS pages are matched by the same identifier unless a manual group is set; Blog entries are linked only by the manual table, because the Blog keeps every URL key unique across all posts.')],
                ],
            ],
            [
                'id' => 'storefront',
                'title' => (string)__('4. On the storefront'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('For every field the order is: the value set in the panel, then Magento\'s own value, then the fallback template, then Magento\'s default.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Robots: one robots tag per page, from the panel, then the Robots settings, then Magento\'s default.'),
                        (string)__('Canonical: exactly one per page, without the query string (the page number is kept), or the override set in the panel. The theme\'s and the Blog\'s canonical are removed.'),
                        (string)__('hreflang: one set per page, the active store views of the same website, plus x-default. Nothing is written with fewer than two alternates. The theme\'s hreflang block is removed.'),
                        (string)__('Open Graph and twitter:card: from the panel, then the meta tags, then the name and image of the page, then the default image.'),
                        (string)__('Schema: one JSON-LD graph per page: Organization and WebSite on the home page, Product with price, availability, shipping and returns on products, BreadcrumbList on every page type, BlogPosting on Blog posts. The theme\'s own schema is removed only for the types SeoLite outputs on that page; a type you turn off here stays as the theme made it.'),
                    ]],
                ],
            ],
            [
                'id' => 'ai',
                'title' => (string)__('5. AI in the panel'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('The AI card uses the connectors of Main Core (Stores > Configuration > SMCstylus > Main Core > AI Connectors). SeoLite must be switched on in Modules Allowed To Use AI, and the user needs the permission "AI in the SMCstylus SEO panel". When AI is off, the card says so and links to the Main Core settings.')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Choose the provider, the model, the Thinking level and an agent; the language is always the one of the store view being edited.'),
                        (string)__('Generate all, or only the title, description, keyphrase or social texts; improve the existing text; ask for 3 variants.'),
                        (string)__('Each suggestion has an Apply button that fills the form. Nothing is saved until you press Save.'),
                        (string)__('Thinking: Off asks OpenRouter-style providers to skip reasoning, so the whole budget goes to the answer. Other providers ignore it.'),
                    ]],
                    ['type' => 'p', 'text' => (string)__('Agents are sets of instructions with a tone and the maximum title and description length, edited in the AI settings group. The prompt is built from the name, descriptions, category and main attributes of the page, or its content without HTML (up to 6000 characters).')],
                    ['type' => 'warn', 'text' => (string)__('The text of the page is sent to the AI provider you choose. Prompts and answers are never written to the log.')],
                ],
            ],
            [
                'id' => 'audit',
                'title' => (string)__('6. The audit'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('SMCstylus Tools > SEO > Audit lists, per store view, the products, categories, CMS pages and Blog posts with missing titles or descriptions, titles over 60 and descriptions over 160 characters, duplicate titles and descriptions, noindex and pages missing in a language.')],
                    ['type' => 'p', 'text' => (string)__('The audit is rebuilt completely with the Rebuild button and every night at 02:40 by cron; it is not updated at every save. Use the filters and the chips with the totals, and Open to go to the edit page.')],
                ],
            ],
            [
                'id' => 'legacy',
                'title' => (string)__('7. Legacy cleanup and uninstalling'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('At installation the module removes, once, the old SEO attributes of former extensions (m_seo_canonical, seo_canonical_url, seo_canonical_store_id, seo_category, seo_meta_robots and seo_page_header), unless the extension that owns them is still enabled. The result is shown in the Legacy cleanup group.')],
                    ['type' => 'p', 'text' => (string)__('Disabling or uninstalling the module keeps its data. Only bin/magento module:uninstall with --remove-data deletes the SeoLite tables and settings.')],
                ],
            ],
        ];
    }
}
