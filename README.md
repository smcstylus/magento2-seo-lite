<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# SMCstylus SEO Lite

**SEO for the Magento 2 store: one "SMCstylus SEO" panel for products, categories, CMS pages and Blog entries, with the storefront SEO output (robots, canonical, hreflang, Open Graph, structured data), FAQ, AI suggestions and drafts, a content audit, a 404 log, Search Console data and IndexNow.**

[![Magento](https://img.shields.io/badge/Magento-2.4.6%20–%202.4.6--p15%20tested-EE672F?logo=magento&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.1%20–%208.2-777BB4?logo=php&logoColor=white)](#requirements)
[![License: MIT](https://img.shields.io/badge/License-MIT-2ea44f)](LICENSE)
![Languages](https://img.shields.io/badge/i18n-en%20·%20ro%20·%20fr%20·%20de%20·%20it-0a7bbb)

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Settings](#settings) · [AI](#ai-in-the-panel) · [Audit](#audit) · [AI drafts](#ai-drafts) · [FAQ](#faq) · [Trust block](#trust-block) · [404](#404-log-and-automatic-301) · [Search Console](#search-console) · [IndexNow](#indexnow) · [Developer notes](#developer-notes)

<br>

<a href="media/readme/seo-panel.png"><img src="media/readme/seo-panel.png" alt="The SMCstylus SEO panel on a demo product: status cards, the coverage, title, description, keyphrase, relevance and social scores, the search result and social previews, and the AI card below" width="900"></a>

<sub>The SMCstylus SEO panel on a product: scores, Google and social previews, AI card (demo store).</sub>

</div>

---

## What it does

| | |
| --- | --- |
| **One panel** | The native "Search Engine Optimization" box is replaced by **SMCstylus SEO** on products, categories, CMS pages and, with SMCstylus Blog, Blog posts, categories, tags and topics. It opens expanded. |
| **Native fields stay native** | It edits Magento's own `url_key`, `meta_title`, `meta_description` and `meta_keyword(s)` (and the Blog's), per store view, with "Use Default Value" as in Magento. |
| **What Magento lacks** | Focus keyphrase, robots (index and follow), canonical override, Open Graph title, description and image, and the translations of a CMS page or Blog entry. |
| **Scores and previews** | Coverage, title and description length, keyphrase, relevance and social scores, with a Google preview (desktop and mobile) and a social preview. |
| **Storefront output** | One robots tag, one canonical, one hreflang set, Open Graph and `twitter:card`, one JSON-LD graph per page (Organization and WebSite on the home page, Product, BreadcrumbList on every page type, BlogPosting for Blog posts) and the site verification tags. The theme's own canonical and hreflang blocks, and its schema of the types SeoLite outputs, are removed when the module is on. |
| **AI** | Suggestions for title, description, keyphrase and social texts through the connectors of Main Core. Nothing is saved until you press Save. |
| **Audit** | A grid of missing, too long, duplicated and noindex titles and descriptions per store view, plus short, missing and duplicate content and images without their own label. |
| **AI drafts** | Titles, descriptions, texts, FAQ and image alt texts generated in the background for many items at once, saved only after an admin approves them. |
| **FAQ** | Questions and answers per product and category, shown on the storefront, with FAQPage schema from the page's own questions. |
| **Trust block** | A short list of reassurances on product pages (icon + one line) with the same shipping, return and phone values as the structured data. |
| **404 and 301** | A log of the paths that answer "page not found" with a Create 301 action, and automatic 301 for disabled and deleted products. |
| **Search Console and IndexNow** | Clicks, impressions, CTR, position and the top search queries of every page; new and changed URLs sent to IndexNow search engines. |
| **Clean** | No EAV attributes are added; the old SEO attributes of former extensions are removed once. |

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6 or later (tested up to 2.4.6-p15)
- PHP 8.1 – 8.2
- [SMCstylus_MainCore](https://github.com/smcstylus/magento2-main-core) 1.30.2 or later
- Optional: SMCstylus Blog, for the Blog panels, translations, BlogPosting and audit rows

## Install

Prerequisites: a working Magento 2.4.6 or later store, PHP 8.1 or 8.2, Composer 2 and shell access to the store.

```bash
composer require smcstylus/module-seo-lite
bin/magento module:enable SMCstylus_SeoLite
bin/magento setup:upgrade
bin/magento setup:di:compile          # production mode
bin/magento setup:static-content:deploy   # production mode
bin/magento cache:flush
```

`composer require` also installs SMCstylus Main Core, which the module needs.

**First run:** the module is off after installation (`Enable SeoLite` = No): nothing changes on the storefront and
the theme keeps its canonical and hreflang. Turn it on in **Stores → Configuration → SMCstylus → SEO — General**.

**Update:** `composer update smcstylus/module-seo-lite`, then `bin/magento setup:upgrade`, `setup:di:compile` and
`setup:static-content:deploy` (production mode) and `cache:flush`. The admin scripts and templates change between
versions, so `setup:static-content:deploy` is needed in production mode at every update.

## Settings

Four sections in **Stores → Configuration → SMCstylus**, with a tab bar at the top of each (under the module's own tab
bar) to switch between them; **SMCstylus Tools → SEO → Settings** opens the first. Most settings are per store view.

- **SEO — General**: General, Where the SMCstylus SEO panel is used, Robots, Canonical, hreflang, Social, Site verification.
- **SEO — Schema & store**: Schema (JSON-LD), Organization, Product schema, Unit price, Shipping, Returns, Trust block,
  Automatic 301 for products, Image alt text, FAQ.
- **SEO — AI & templates**: AI, AI drafts, Fallback templates.
- **SEO — Integrations & tools**: Audit: content checks, 404 log, IndexNow, Google Search Console, Legacy cleanup.

Every setting keeps its stored path `smc_seolite/<group>/<field>` (1.7.0 only moved the fields between pages), so
`bin/magento config:set smc_seolite/...`, `app/etc/config.php`/`env.php` locks and existing values are unchanged. Each
section has its own ACL resource under **SEO → Settings** (System → Permissions → User Roles); at the update to 1.7.0
every role that had **Settings** gets all four.

<a href="media/readme/settings.png"><img src="media/readme/settings.png" alt="The SEO settings page: the General group with Enable SeoLite set to No by default, the switches for where the panel is used, and the other groups collapsed" width="760"></a>

<sub>Stores → Configuration → SMCstylus → SEO (before 1.7.0, one page): off by default, then one group per topic.</sub>

| Group | Section (SEO — …) | What it does |
| --- | --- | --- |
| General | General | Enable SeoLite (default No), title separator, title suffix, add the suffix when missing (only if the title stays within 60 characters). |
| Where the SMCstylus SEO panel is used | General | One Yes/No (global) for products, categories, CMS pages, Blog posts, Blog categories, Blog tags and Blog topics. Defaults: Yes, except Blog tags and topics (No). The Blog switches show only when SMCstylus Blog is installed. |
| Fallback templates | AI & templates | Title and description templates for products, categories, CMS pages and Blog posts, used only when the field is empty. Variables: `{name} {category} {price} {store} {brand} {short_description} {sep}`. |
| Robots | General | Noindex for search results, for filtered navigation URLs (No by default: the canonical covers filters), for pagination beyond a page and for the 404 page (Yes by default); the default for products and categories. |
| Canonical | General | "Keep the page number with extra parameters" (Yes by default: page 2 keeps `?p=2` when the URL also has tracking, unknown or sort/limit parameters; filters still point to the unfiltered page) and "Ignored parameters" (one per line, `utm_*` matches a prefix; never counted as filters). |
| hreflang | General | On/off, x-default store view, language code override (for example `fr-BE`), disabled stores, "hreflang on paginated listings" (Yes by default: page N points to page N in every language; filtered pages get no hreflang) and "Match CMS pages by same identifier" (Yes by default; a manual group wins). |
| Social | General | Default Open Graph image (1200 x 630 px recommended), Facebook App ID, X/Twitter account. |
| Schema (JSON-LD) | Schema & store | Switches for Organization, WebSite, Product, BreadcrumbList, BlogPosting and FAQPage. A type that is off is not output and the theme's own schema of that type stays. |
| Organization | Schema & store | Name, legal name, phone, e-mail, address, VAT ID, social profile URLs (`sameAs`) and the logo (at least 112 x 112 px, ideally square 512 x 512 px, PNG/JPG/WebP; a smaller logo is saved with a warning). Empty fields fall back to Store Information and the theme logo. |
| Product schema | Schema & store | Brand attribute and fallback, item condition and an optional unit price (quantity per pack and unit code). |
| Shipping, Returns | Schema & store | Rates, countries, free-shipping threshold and delivery times; return days, fees and method. Used by the Product offer and the Organization. Returns is off by default; switch it on after checking the values. |
| Trust block | Schema & store | Enabled (No by default), position (next to Add to Cart by default, under the description, both) and the rows: on/off switch, icon, text with variables, optional note, optional attribute and category conditions, sort order. See [Trust block](#trust-block). |
| Site verification | General | Google, Bing, Yandex and Pinterest verification tags; output only when "Enabled" is Yes (off by default). |
| AI | AI & templates | Default provider, model and Thinking, and the agents. Per store view: product and category description instructions (empty = built-in prompt), images sent with product description drafts (0 by default, 1 = main image, 2 = main + next), image detail (Low by default; Auto, Low, High, Original), send images as (Embedded by default, or Link) and the public site URL for exports and image links (empty = the store view's base URL). |
| AI drafts | AI & templates | Enable AI drafts (No by default), drafts per cron run (20), pause between calls (1000 ms) and maximum attempts (3). |
| Audit: content checks | Integrations & tools | Flag products with short content and the minimum words of the description (50) and the short description (0 = not checked), flag categories with short content and the minimum words of their description (0 = only empty), flag duplicate content, flag images without their own label (No by default). |
| 404 log | Integrations & tools | Enable the 404 log (No by default), maximum rows, how long rarely hit paths are kept, minimum hits to keep a path, and the paths to ignore (regular expressions). |
| Automatic 301 for products | Schema & store | Redirect disabled products (at each visit, nothing saved), the target (deepest category or home page), and redirect deleted products (permanent URL rewrites). No by default. |
| Image alt text | Schema & store | Gallery and listing switches (No by default) and their templates. Variables: the fallback ones plus `{n}` (image position) and `{attribute:CODE}`. |
| FAQ | Schema & store | Enable FAQ (No by default), product questions, category questions, the category's questions on product pages, the general CMS block and the display mode on product pages (separate tab by default, or inside the general block: prepend or replace). |
| IndexNow | Integrations & tools | Enable IndexNow per store view (No by default), the key (generated at the first save) and Generate a new key. |
| Google Search Console | Integrations & tools | Enable per store view (No by default), the property (empty = the secure base URL), the opportunity CTR threshold and Test connection. |
| Legacy cleanup | Integrations & tools | Read-only: the old SEO attributes removed at installation. |

For every field the storefront value is: the panel value, then the native Magento value, then the fallback template,
then Magento's default.

## The panel

From the top: the header (type, status, visibility, indexing, store view), the scores and previews, the AI card,
**Search appearance** (title, description, URL key with the redirect option, canonical, keyphrase, indexing, link
following), **Social** (Open Graph), **Alternate languages** (read-only on products and categories; an editable
translations table on CMS pages and Blog entries) and **Advanced** (meta keywords).

- Switching a panel off brings back the native fieldset; both edit the same fields, so no data is lost, and the extra
  SMC fields are kept while hidden.
- CMS pages are matched across store views by the same identifier, unless a manual group is set. Blog entries are
  linked only by the manual table (the Blog keeps every URL key unique across all posts).
- The panel follows the ACL of the host form: whoever may edit the product may edit its SEO.

## AI in the panel

Uses the connectors of Main Core (**Stores → Configuration → SMCstylus → Main Core → AI Connectors**). SeoLite declares
`"ai": true` in its composer.json, so it must be switched on in **Modules Allowed To Use AI**; the user needs the ACL
resource `SMCstylus_SeoLite::panel` ("AI in the SMCstylus SEO panel"). When AI is off or nothing is connected, the card
says so and links to the Main Core settings.

- Pick the provider, the model, the **Thinking** level (Off, Low, Model default) and an agent. The language is always
  the locale of the store view being edited.
- Generate all, only the title, description, keyphrase or social texts; improve the existing text; ask for 3 variants.
  **Apply** fills the form; nothing is saved until Save.
- Thinking Off asks OpenRouter-style providers to skip reasoning, so the whole budget goes to the answer. On the
  OpenAI ChatGPT subscription, whose backend cannot turn reasoning off, Off sends the model's lowest reasoning level
  and Low the nearest level the model supports; Model default sends nothing. Other providers ignore it. Prefer a
  non-reasoning instruct model.
- Agents (settings group AI, **SEO — AI & templates**) are sets of instructions with a tone and a maximum title and description length.
<a href="media/readme/ai-card.png"><img src="media/readme/ai-card.png" alt="The AI card after Generate all: three suggestions each for the SEO title, meta description, focus keyphrase and Open Graph texts, with their length and an Apply button" width="900"></a>

<sub>Generate all: three suggestions per field with their length; Apply fills the form, Save keeps it.</sub>

- The prompt is built from the name, descriptions, category and main attributes of the page (the attributes shown on
  the storefront, plus Magento's **Country of Manufacture** whenever the product has one, so instructions can tie an
  origin statement to it), or its content without HTML (up to 6000 characters). The text is sent to the provider you chose; prompts and answers are never logged.

## Audit

<a href="media/readme/audit.png"><img src="media/readme/audit.png" alt="The SEO Audit grid filtered to demo products: problem chips with totals, and rows with missing title, missing description, description too long and duplicate title per store view" width="900"></a>

<sub>The audit: totals per problem (click a chip to filter) and one row per item and store view.</sub>

**SMCstylus Tools → SEO → Audit** lists, per store view, products, categories, CMS pages and Blog posts with: missing
title, missing description, title over 60, description over 160, duplicate title, duplicate description, noindex,
missing in a language. The index is rebuilt completely with the **Rebuild** button and every night at 02:40 by cron
(not at every save); there is no export or bulk edit.

The settings group **Audit: content checks** (**SEO — Integrations & tools**) adds: content too short (product description and short description under
a minimum number of words, category description under its own minimum), duplicate content (the same description on
another item of the store view, compared only from the minimum length up; for categories from the larger of the
category and product minimums, so shared standard sentences stay out) and images without their own label (off by default: Magento
already uses the product name as their alt text, so this only shows that they all share it). Words are counted
without HTML, style and script blocks. With Search Console on, the **Clicks** and **Position** columns sort the
problems by importance.

## AI drafts

**SMCstylus Tools → SEO → AI drafts** (settings group **AI drafts** in **SEO — AI & templates**, off by default). In the Audit grid, **Generate
missing with AI (drafts)** queues a draft for each problem of the selected rows (SEO title, meta description,
description, image alt text) and **Generate FAQ with AI (drafts)** queues questions and answers for products and
categories. A cron job of its own group `smcstylus_seolite_ai` runs every minute and sends a few drafts at a time to
the provider, model and first agent of the AI group; a timeout or an unusable answer puts the draft back in the queue
until the maximum attempts. A rate limit (HTTP 429) uses no attempt: the whole queue waits until the provider's reset
time when it sends one (plus one minute), otherwise 15 minutes doubled for each rate limit in a row, at most 6 hours;
the AI drafts page shows the pause. Image alt drafts send the image to models that can see images.

The AI drafts grid filters by status, item, field and store view; the text can be edited inline. **Approve and save**
writes the value on the item in its store view, **Reject**, **Generate again** and **Delete** do what they say.
Nothing is written to a product, category or page before an admin approves it, and only users who may edit the item
can approve its drafts. Description drafts are simple HTML: other tags and all attributes are removed.

**Description instructions.** "Product description instructions" and "Category description instructions" (AI group,
store view scope) are free text the model follows for the structure, sections, tone and closing call to action of
description drafts, written in the store view's language. Facts and figures (dimensions, pieces per box, coverage,
material) always come from the item's attributes and text in the prompt's data; the prompt tells the model never to
invent or convert a figure, and to state delivery, price, origin or guarantees only as written in the instructions.
Headings come out as `<p><strong>`. Empty instructions keep the built-in prompt. With "Images sent with product
description drafts" at 1 or 2, the first readable enabled gallery images go with the request (embedded as a
downscaled JPEG, or as public links on the "Public site URL for exports"; a link the provider drops or refuses is
sent again embedded), for the look of the product only.

**Manual path (ChatGPT in the browser).** Filter the Audit grid by one store view, select products or categories and
choose **Export descriptions for ChatGPT**: a Markdown file with the store view's instructions, the facts rules, one
`<data id="product:123:1">` block per item (name, SKU, categories, attributes in the store view's language, current
text, page URL and image links) and the required answer: a JSON array `[{"id":"product:123:1","description":"<p>…</p>"}]`.
Paste the file into ChatGPT, then its answer in **AI drafts → Import ChatGPT answer** (or upload it). Code fences and
text around the JSON are ignored; each item is checked (id, store view, item exists, the admin may edit it), cleaned like
a generated draft and stored as a ready draft with the provider `manual`. An item whose description draft was already
approved or rejected is skipped (with the reason) unless "Replace approved and rejected drafts" is ticked. Nothing is
applied before approval. One export or import takes at most 500 items; paste the answer or upload its file, not both.

CMS pages and Blog entries keep one title and description for all the store views they are assigned to, so an
approved draft changes it for all of them.

## FAQ

Settings group **FAQ** (**SEO — Schema & store**; off by default). The SMCstylus SEO panel of products and categories gets a **FAQ** group:
questions and answers in plain text, per store view, with "Use Default Value".

- Product pages: the product's questions, then its category's (the same category as the breadcrumb, switch "Show the
  category's questions on product pages"). **Display mode on product pages** (store view):
  - **Separate tab** (default): a SeoLite FAQ tab of the product details with only these questions; the tab disappears
    when there are none. The general block keeps its own tab.
  - **Same tab as the general FAQ block, prepend**: the questions go into the general block (the CMS block whose
    identifier is set in "General FAQ block"), before the first item of its first `.faq-acc` list, so the block's own
    accordion script handles them; a block without such a list gets the SeoLite accordion before it.
  - **Same tab as the general FAQ block, replace**: the SeoLite accordion instead of the general block while the product
    has questions; the general block as it is when it has none.

  In both "Same tab" modes the SeoLite tab stays empty (no duplicate). The block is matched wherever it is rendered by
  identifier, id or widget (a tab manager's CMS block tab included), on product pages only; only the printed HTML
  changes, so the CMS block's cache stays product-independent. Without a usable general block ("General FAQ block"
  empty, or the block missing or disabled for the store view) both modes work as "Separate tab", so the questions
  never disappear. Not supported: the general block placed as a widget inside another CMS block (or any other block
  that caches its HTML); the outer block would cache one product's questions for every product.
- Category pages: the category's questions under the product list.
- **FAQPage** schema (Schema group): only from the product's or category's own questions and only when they are shown
  on the page; never from the general block. One FAQPage per page: in the head graph for the SeoLite tab and category
  pages; in the "Same tab" modes in its own script (`data-smc-seolite-faq`) right after the questions inside the
  general block, so a block the tab manager does not show on a product brings no FAQPage either. The theme's FAQPage
  nodes are removed in both cases.
- The FAQ script handles the clicks on its questions inside the SeoLite FAQ only and stops them there, so a click
  tracker listening on the page does not see them. When the SeoLite tab comes before the general block on the page, a
  CMS block's own accordion script binds to the SeoLite list, so the SeoLite script also handles the general block's
  list (no double toggle, no dead list).

## Trust block

Settings group **Trust block** (**SEO — Schema & store**; store view scope, off by default; the storefront output also needs Enable SeoLite).
Each row is an icon from a built-in set (truck, return, factory, lock, phone, sample, tools, leaf, check mark; inline
SVG, no icon font) and one line of text, written in the store view's language. The rows show as a list on product
pages, right under the add to cart form (`after="product.info"` in `product.info.main`), at the end of the theme's
standard description block (`product.info.description`), or both.

- **Variables**: `{free_over}` `{currency}` `{transit_min}` `{transit_max}` `{handling_min}` `{handling_max}` (Shipping
  group), `{return_days}` (Returns group), `{phone}` (Organization phone, else Store Information). They take the same
  values, with the same rules, as the shipping details and the return policy of the Product schema, so the page and
  Google say the same thing: shipping values only while the schema has shipping (Shipping enabled, a country, a rate
  or a free-shipping threshold), the return days only
  while Returns is enabled and allows returns, a missing day bound takes the other one, `{currency}` is the store view's
  currency code and `{free_over}` is written as the store view's locale writes numbers (`2.000` in Romanian). A row
  whose variable has no value is not shown; an unknown `{word}` stays as written.
- **`{attribute:CODE}`**: the product's own value, as the storefront shows it in the store view (option labels in the
  store view's language, multiselect joined with ", "), for example `{attribute:availability}` for a per-product
  delivery time. Empty, `0` or `0.000000` = no value, so the row is hidden. This text is not the schema's
  `transitTime`, which always comes from the Shipping group.
- **Conditions** (optional; all that are set must match): "Only if attribute (code)" with "equals" empty = the
  attribute has a value (not empty, not 0 / No); with a value = its raw value, one of its multiselect values or its
  option label equals that text (case-insensitive); a comma list (`3,4`) = any of them, also for a multiselect (the
  product has at least one of these values); with a leading `!` and a comma list (`!110,111`) = none of them
  (a product without a value passes), e.g. to leave out an option that is not a delivery time. A value that itself
  contains a comma: write the comma as `\,` (`Red\, white,Blue` = "Red, white" or "Blue"); the whole text also counts
  as one value, with or without `!`, so `Red, white` alone still matches the label "Red, white". An unknown attribute
  never matches. "Only in category IDs" (comma
  separated) = the product is in one of them or in one of their subcategories (only categories active in the store
  view count). "Only with a linked product" (related, up-sell or cross-sell) "from attribute set" = the product has
  such a link to a product of that attribute set (for example an up-sell to a sample product) that is enabled in the
  store view, assigned to its website and in stock; one query per product page.
- **Enabled** (Yes / No, per row): No keeps the row saved but never shows it, so it can be switched back on later. Rows
  saved before this column existed count as enabled.
- **Note (optional)**: a footnote for the row, in small text under the list. The row text gets a marker (`*`, `**`, …
  in the order of the shown rows that have a note) and the note starts with the same marker. Same variables as the
  text; a note whose variable has no value is left out (the row still shows); a hidden row hides its note too.
- Rows are sorted by their sort order, then as entered.
- The output is the same for every visitor (settings and product data only, tagged with the product), so product pages
  stay in the full page cache; refresh the page cache after changing the settings. Products assigned to a category
  from the category's own page (Products in Category) or linked from the other product keep their cached page until
  it is cleaned, so flush the page cache after such changes when a row depends on them. No script; its own small stylesheet
  is linked only on pages that show rows. The list is a `<ul role="list">`; the icons are `aria-hidden`.
- A tab manager that prints the description itself (without the theme's `product.info.description` block) does not
  show the "under the description" list; use "next to Add to Cart" there.

## 404 log and automatic 301

**SMCstylus Tools → SEO → 404 log** (settings group **404 log** in **SEO — Integrations & tools**, off by default). Every storefront path that answers
"page not found" (GET, without the query string) is counted, with the first and last hit, the last referer and the
entity it belonged to. Paths that bots probe (scripts, static and hidden files) are ignored by pattern, the log has a
row cap, and a daily job deletes rarely hit paths. **Create 301** writes a permanent redirect to a path of the same
store view, `/` or a full URL in **Marketing → URL Rewrites** (description "SMCstylus SEO 404 redirect"); a path that
still belongs to a product, category or page is refused. **Ignore** and **Delete** keep the list short.

Settings group **Automatic 301 for products** (**SEO — Schema & store**; off by default):

- **Redirect disabled products:** decided at each visit, nothing is saved; the redirect goes to the product's deepest
  active category in the store view (or the home page) and is sent with `no-store`, so enabling the product again
  brings its page back.
- **Redirect deleted products:** each URL of the deleted product becomes a permanent redirect to its category. A URL
  that already has another rewrite is left alone. Products deleted by a catalog import, or by code that passes only
  the product ID to the resource model, are not redirected.

## Search Console

**SMCstylus Tools → SEO → Search Console** (settings group **Google Search Console** in **SEO — Integrations & tools**, off by default). Every night at
02:10, before the audit, a job reads per property the clicks, impressions, CTR and average position of every page
over the last 28 days (the data ends 3 days ago) and its top 10 search queries. The page lists them with an
**Opportunities** filter (position 5 to 20 with a CTR under the threshold), the queries of each page, **Edit** and
**AI draft of title and description**, whose prompt includes the real queries.

It uses the Google service account key of **Stores → Configuration → SMCstylus → Main Core → Google** (one key for
every SMCstylus module, Main Core 1.28.0). Enable the "Google Search Console API" for it in Google Cloud and add the
service account's e-mail as a user of each property (read access is enough). **Test connection** checks every
property of the store views where Search Console is on; right after the key changes it may still answer with the
previous token, for up to 55 minutes.

## IndexNow

Settings group **IndexNow** (**SEO — Integrations & tools**; off by default, per store view; keep it off on test sites). Saving a product, category,
CMS page or Blog entity only queues its store-view URLs; a job every 10 minutes sends them to IndexNow (Bing, Yandex,
Seznam, Naver and others; Google does not use IndexNow), one request per https host. The key is generated at the first
save and its file is served at `https://<host>/<key>.txt` while the switch is on. A catalog import does not save
products one by one, so its changes are not queued; neither are deletes that pass only a product ID.

> If the domain redirects visitors by country (for example with a GeoIP redirect module), exclude `/<key>.txt` (or
> every `.txt` path) from that redirect, otherwise the search engines get a redirect instead of the key and refuse
> the requests.

## Storefront notes

- Pagination: page 2 and later keep `?p=N` in the canonical when the URL also has tracking or sort parameters, and
  hreflang points to the same page in every language. Filtered pages point to the unfiltered page and get no hreflang.
- The "page not found" page gets `noindex, follow`.
- Image alt text (settings group **Image alt text** in **SEO — Schema & store**, off by default): product images without their own label get an
  alt text from a template when the page is built; images with a label are never changed and nothing is saved. Pages
  already in the full page cache show it after the cache is cleaned.

## Legacy cleanup

At installation a data patch removes, once and idempotently, the old SEO attributes `m_seo_canonical`,
`seo_canonical_url`, `seo_canonical_store_id`, `seo_category`, `seo_meta_robots` (product) and `seo_page_header`
(category), with their values, unless the module that owns them is still enabled. The result is shown in the Legacy
cleanup settings group (**SEO — Integrations & tools**).

## Uninstall

Disabling the module, or `bin/magento module:uninstall` without `--remove-data`, keeps its data. Only
`module:uninstall --remove-data` drops the tables `smcstylus_seolite_meta`, `smcstylus_seolite_translation`,
`smcstylus_seolite_audit`, `smcstylus_seolite_ai_draft`, `smcstylus_seolite_not_found`,
`smcstylus_seolite_indexnow_queue` and `smcstylus_seolite_gsc`, and the `smc_seolite/*` settings. The 301 redirects
created by the module stay in Marketing → URL Rewrites (description "SMCstylus SEO 404 redirect").

## Developer notes

- Every SMC field lives in `smcstylus_seolite_meta` (entity type, entity, store view; store 0 is the default), not in
  EAV: attributes outside the attribute set are dropped on save, and attributes inside it become orphans when a module
  is disabled. Translation groups are in `smcstylus_seolite_translation`; the audit index in `smcstylus_seolite_audit`.
  The FAQ is a JSON column of `smcstylus_seolite_meta`; AI drafts, the 404 log, the IndexNow queue and the Search
  Console data have their own tables.
- `Model\ListingQuery::classify()` sorts the query parameters of a listing (page, tracking, toolbar, filters) once for
  canonical, robots and hreflang.
- Cron: `smcstylus_seolite_gsc_pull` 02:10, `smcstylus_seolite_audit_rebuild` 02:40, `smcstylus_seolite_not_found_cleanup`
  03:20, `smcstylus_seolite_indexnow_send` every 10 minutes (group `default`); `smcstylus_seolite_ai_drafts` every minute
  in its own group `smcstylus_seolite_ai`, so a long run does not hold up the other jobs.
- `Model\Resolver` computes each storefront value through the fallback chain; `Model\MetaStore` reads and writes the
  table with "Use Default" semantics; `Model\Hreflang` builds the alternates.
- The storefront output is switched by `smc_seolite/general/enabled`; only when it is Yes does the layout handle
  `smc_seolite_enabled` remove the theme's `custom.canonical` and `custom.hreflang` blocks.
- Structured data: `Model\Schema\*` builders feed one graph (`Model\Schema\Graph`, output by `Block\Head\JsonLd`); `Plugin\Page\StripThemeJsonLd` removes, once on the rendered page, only the node types SeoLite emitted from the other JSON-LD scripts. Images uploaded in the settings and the panel go through Main Core's `MediaPathGuard`.
- Admin panels: UI component modifiers/plugins for products, categories and CMS pages (`Ui\`), an observer on the Blog's
  classic form tabs (`Observer\BlogSeoPanel`); one shared JS component `view/adminhtml/web/js/seo-panel.js`.
- Logging through Main Core's `LoggerManager` (`smcstylus_seolite.log`).
- Self-checks: `php Test/check-*.php` (`check-i18n.php` verifies that every phrase is in the ten language files).
- Translations: `i18n/{en,ro,fr,de,it}.csv`, each identical to its `_XX` twin; `fr` uses CRLF.

## Where it is in the admin

- **SMCstylus Tools → SEO** — Audit, Search Console, AI drafts, 404 log, Settings, Help, About (the same pages as a tab
  bar at the top of each one)
- **Stores → Configuration → SMCstylus → SEO — General**, **SEO — Schema & store**, **SEO — AI & templates**,
  **SEO — Integrations & tools** (one tab bar across the four)

## Links

- Repository: <https://github.com/smcstylus/magento2-seo-lite>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-seo-lite/issues>

## License

MIT. See [LICENSE](LICENSE).

© Mihai Calin Simion · [simion.mihai.calin@gmail.com](mailto:simion.mihai.calin@gmail.com) · [smcstylus.com](https://smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
