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
use SMCstylus\SeoLite\Block\Adminhtml\System\SettingsNav;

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

    /** The first SEO settings section this admin may open; no link when none. */
    public function getConfigUrl(): ?string
    {
        $section = SettingsNav::firstAllowedSection($this->_authorization);
        return $section === null ? null : $this->getUrl('adminhtml/system_config/edit', ['section' => $section]);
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
                    ['type' => 'p', 'text' => (string)__('Stores > Configuration > SMCstylus, in four sections: SEO — General, SEO — Schema & store, SEO — AI & templates and SEO — Integrations & tools; a tab bar at the top of each switches between them. SMCstylus Tools > SEO > Settings opens the first. Most settings can be changed per store view.')],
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
                        [(string)__('Trust block'), (string)__('A short list of reassurances on product pages (off by default): rows with an icon and one line, filled with the Shipping, Returns, phone and product attribute values, optional conditions by product attribute, category or linked product, next to Add to Cart and/or under the description.')],
                        [(string)__('Site verification'), (string)__('The content of the Google, Bing, Yandex and Pinterest verification tags. Output only when Enabled is Yes (off by default).')],
                        [(string)__('AI'), (string)__('Default provider, model and Thinking, and the agents (see below). Per store view: the product and category description instructions, the images sent with product description drafts, their detail and whether they go embedded or as links, and the public site URL of the export and of image links.')],
                        [(string)__('Canonical'), (string)__('Keep the page number with extra parameters (Yes by default) and the parameters that never count as filters.')],
                        [(string)__('Audit: content checks'), (string)__('Minimum words for product descriptions, short descriptions and category texts, duplicate content, and images without their own label (off by default).')],
                        [(string)__('AI drafts'), (string)__('Background AI drafts (off by default): drafts per cron run, pause between calls and maximum attempts.')],
                        [(string)__('404 log'), (string)__('Records the paths that answer "page not found" (off by default), with a row cap, the cleanup of rarely hit paths and the paths to ignore.')],
                        [(string)__('Automatic 301 for products'), (string)__('301 from disabled and from deleted products to their category or the home page (off by default).')],
                        [(string)__('Image alt text'), (string)__('Alt text from a template for product images without their own label, in the gallery and in listings (off by default).')],
                        [(string)__('FAQ'), (string)__('Questions and answers per product and category, the category\'s questions on product pages and a general CMS block (off by default).')],
                        [(string)__('LLMs.txt'), (string)__('Serves /llms.txt, a Markdown summary of the store view for AI assistants (off by default): summary (or written with AI), more details, and which sections to list.')],
                        [(string)__('IndexNow'), (string)__('Tells IndexNow search engines about new and changed URLs (off by default); the key file and a new key.')],
                        [(string)__('Google Search Console'), (string)__('Clicks, impressions, CTR, position and top queries per page (off by default): property per store view, the opportunity threshold and a Test button.')],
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
                        (string)__('Schema: one JSON-LD graph per page: Organization and WebSite on every page (full on the home page, compact elsewhere; or the home page only), Product with price, availability, shipping and returns on products, BreadcrumbList on every page type, BlogPosting on Blog posts. The theme\'s own schema is removed only for the types SeoLite outputs on that page; a type you turn off here stays as the theme made it.'),
                        (string)__('Pagination: page 2 and later keep ?p=N in the canonical when the URL also has tracking or sort parameters, and hreflang points to the same page in every language. Filtered pages point to the unfiltered page and get no hreflang.'),
                        (string)__('The "page not found" page gets noindex, follow.'),
                        (string)__('Image alt text: product images without their own label get an alt text from a template when the page is built; nothing is saved. Pages already in the full page cache show it after the cache is cleaned.'),
                        (string)__('Trust block: the rows of the Trust block settings as a list with icons, right under the add to cart form and/or at the end of the description. {free_over}, {transit_min} and the other variables take the same values as the shipping and return policy of the Product schema, so the page and Google say the same thing; a row whose variable has no value (for example no free-shipping threshold, or Returns off) is not shown. Rows can be switched off one by one; a row\'s note shows in small text under the list, marked *, **.'),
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
                        (string)__('Thinking: Off asks OpenRouter-style providers to skip reasoning, so the whole budget goes to the answer. On the OpenAI ChatGPT subscription, whose backend cannot turn reasoning off, Off sends the model\'s lowest reasoning level and Low the nearest level the model supports; Model default sends nothing. Other providers ignore it.'),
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
                'id' => 'drafts',
                'title' => (string)__('7. Content checks and AI drafts'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('The audit also checks the content (settings group Audit: content checks): product descriptions and short descriptions under a minimum number of words, category descriptions under their own minimum, the same description on another item and, for information only, images without their own label. With Search Console on, the Clicks and Position columns sort the problems by importance.')],
                    ['type' => 'p', 'text' => (string)__('The Audit actions "Generate missing with AI (drafts)" and "Generate FAQ with AI (drafts)" queue drafts for the selected rows: SEO title, meta description, description, FAQ and image alt text. A cron job of its own cron group (smcstylus_seolite_ai) sends them to the provider, model and first agent of the AI group, a few at a time.')],
                    ['type' => 'p', 'text' => (string)__('SMCstylus Tools > SEO > AI drafts lists the drafts: edit the text inline, then Approve and save, Reject, Generate again or Delete. Approve writes the value on the item, in its store view; nothing is written before.')],
                    ['type' => 'p', 'text' => (string)__('Description drafts follow the store view\'s "Content: Product description" (AI templates group) or "Category description instructions" (AI group) when set: structure, sections, tone, call to action and shop-wide statements such as delivery. Product facts and every figure come only from the item\'s attributes and text; delivery, price or origin statements only from the instructions. With "Images sent with product description drafts" at 1 or 2, the main gallery image (and the next one) go with the request for the look of the product.')],
                    ['type' => 'p', 'text' => (string)__('In the product panel, the AI result buttons show clear feedback: a check mark on the button, a flash on the filled field and a status line. The Content row has a Content template choice: No template, Template, Template + adapt current content (the AI rewrites the current text of the form on the template\'s structure) or Template + keep current content (the current wording stays as it is, laid on the template\'s structure). On/off options in the panel are switches.')],
                    ['type' => 'p', 'text' => (string)__('Dynamic values: in AI templates, {var:CODE} (Custom Variable) and {attribute:CODE} (product attribute) are written into the text as ProductShortcodes spans, so the storefront shows the live value and the written fallback text stays when it is empty. A broken or empty marker is reported and the draft is refused. The storefront values need SMCstylus_ProductShortcodes 1.4.0 or later; without it the fallback text shows.')],
                    ['type' => 'p', 'text' => (string)__('Without a connected provider, use ChatGPT in the browser: filter the Audit grid by one store view, select products or categories and choose "Export descriptions for ChatGPT". Paste the downloaded text into ChatGPT, then paste its answer in AI drafts > Import ChatGPT answer. The descriptions become drafts ready for review, marked with the provider "manual". Image and page links in the export use "Public site URL for exports", so a test copy of the shop can point to the live site.')],
                    ['type' => 'note', 'text' => (string)__('CMS pages and Blog entries keep one title and description for all the store views they are assigned to, so an approved draft changes it for all of them.')],
                    ['type' => 'warn', 'text' => (string)__('The text of the page is sent to the AI provider you choose. Prompts and answers are never written to the log.')],
                ],
            ],
            [
                'id' => 'faq',
                'title' => (string)__('8. FAQ'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('With FAQ on, the SMCstylus SEO panel of products and categories gets a FAQ group: questions and answers in plain text, per store view, with "Use Default Value".')],
                    ['type' => 'ul', 'items' => [
                        (string)__('Product pages: the product\'s questions, then its category\'s (the same category as the breadcrumb). Display mode "Separate tab" shows them in a FAQ tab of the product details; "Same tab as the general FAQ block" puts them before the general block\'s questions (prepend) or shows them instead of those (replace; the general questions stay when the product has none). The general block keeps its own tab, from the theme or a tab manager.'),
                        (string)__('Category pages: the category\'s questions under the product list.'),
                        (string)__('FAQPage schema: only from the product\'s or category\'s own questions, only when they are shown on the page; never from the general block.'),
                        (string)__('CMS pages: mark each question with the class smcseo-faq-q and its answer with smcseo-faq-a (they can sit next to your own classes, e.g. class="my-faq-question smcseo-faq-q"); the page then gets a FAQPage of the marked pairs, in page order, as shown. It needs the FAQPage switch (Schema), not the FAQ group.'),
                    ]],
                    ['type' => 'note', 'text' => (string)__('The FAQ handles the clicks on its questions itself and stops them there, so a click tracker listening on the page does not see them.')],
                ],
            ],
            [
                'id' => 'not_found',
                'title' => (string)__('9. 404 log and automatic 301'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('With the 404 log on, every storefront path that answers "page not found" (GET, without the query string) is counted in SMCstylus Tools > SEO > 404 log, with the first and last hit and the last referer. Paths that bots probe are ignored by pattern, and the log has a row cap.')],
                    ['type' => 'p', 'text' => (string)__('Create 301 sends the selected paths to a path of the same store view, "/" or a full URL, as a permanent redirect in Marketing > URL Rewrites; a path that still belongs to a product, category or page is refused. Ignore and Delete keep the list short.')],
                    ['type' => 'p', 'text' => (string)__('Automatic 301 for products: the URL of a disabled product is redirected at each visit to its deepest category (or the home page) and nothing is saved, so enabling the product again brings its page back. When a product is deleted, its URLs become permanent redirects.')],
                    ['type' => 'note', 'text' => (string)__('Products deleted by a catalog import, or by code that passes only the product ID to the resource model, are not redirected.')],
                ],
            ],
            [
                'id' => 'search_console',
                'title' => (string)__('10. Search Console'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Every night at 02:10 a job reads, per property, the clicks, impressions, CTR and average position of each page over the last 28 days, and its top 10 search queries. SMCstylus Tools > SEO > Search Console lists them, with the Opportunities filter (position 5 to 20 with a low CTR), the queries of each page, Edit and the action "AI draft of title and description", whose prompt includes those queries.')],
                    ['type' => 'p', 'text' => (string)__('It uses the Google service account key of Stores > Configuration > SMCstylus > Main Core > Google (one key for every SMCstylus module). Enable the Google Search Console API for it in Google Cloud and add the service account\'s e-mail as a user of each property. Test connection checks every property; right after the key changes it may still answer with the previous token, for up to 55 minutes.')],
                ],
            ],
            [
                'id' => 'indexnow',
                'title' => (string)__('11. IndexNow'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('Saving a product, category, CMS page or Blog entity queues its store-view URLs; a job every 10 minutes sends them to IndexNow (Bing, Yandex, Seznam, Naver and others, not Google), one request per https host. The key file is served at /<key>.txt while the switch is on.')],
                    ['type' => 'warn', 'text' => (string)__('If the domain redirects visitors by country, exclude /<key>.txt (or every .txt path) from that redirect, otherwise the search engines get a redirect instead of the key and refuse the requests.')],
                    ['type' => 'note', 'text' => (string)__('A catalog import does not save products one by one, so its changes are not queued.')],
                ],
            ],
            [
                'id' => 'llms',
                'title' => (string)__('12. LLMs.txt'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('With the switch on, each store view answers https://its-host/llms.txt with a Markdown guide for AI assistants (format of llmstxt.org): the organization name, the summary, your extra details, then the menu categories, the chosen CMS pages, the Blog categories, the contact data and the XML sitemaps. Nothing is stored: it is built from the store\'s data and cached for a day; saving the settings refreshes it at once.')],
                    ['type' => 'p', 'text' => (string)__('SMCstylus Tools > SEO > LLMs.txt shows the file of each store view, also while it is off. "Write with AI" in the settings writes the summary in the store view\'s language from that file; nothing is saved before Save Config.')],
                    ['type' => 'warn', 'text' => (string)__('If the domain redirects visitors by country, exclude /llms.txt from that redirect.')],
                ],
            ],
            [
                'id' => 'legacy',
                'title' => (string)__('13. Legacy cleanup and uninstalling'),
                'blocks' => [
                    ['type' => 'p', 'text' => (string)__('At installation the module removes, once, the old SEO attributes of former extensions (m_seo_canonical, seo_canonical_url, seo_canonical_store_id, seo_category, seo_meta_robots and seo_page_header), unless the extension that owns them is still enabled. The result is shown in the Legacy cleanup group.')],
                    ['type' => 'p', 'text' => (string)__('Disabling or uninstalling the module keeps its data. Only bin/magento module:uninstall with --remove-data deletes the SeoLite tables and settings.')],
                ],
            ],
        ];
    }
}
