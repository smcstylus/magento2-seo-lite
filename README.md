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

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Settings](#settings) · [Features](#the-panel-and-ai-suggestions) · [Reference](#reference)

<br>

<a href="media/readme/seo-panel.png"><img src="media/readme/seo-panel.png" alt="The SMCstylus SEO panel on a demo product: status cards, the coverage, title, description, keyphrase, relevance and social scores, the search result and social previews, and the AI card below" width="900"></a>

<sub>The SMCstylus SEO panel on a product: scores, Google and social previews, AI card (demo store).</sub>

</div>

---

## What it does

| | |
| --- | --- |
| 🧭 **One SEO panel** | Replaces the native "Search Engine Optimization" box on products, categories, CMS pages and Blog entries, with scores and previews. |
| 🌐 **Storefront output** | One robots tag, canonical, hreflang set, Open Graph and one JSON-LD graph per page. |
| ✨ **AI** | Suggestions in the panel, and drafts generated in the background that an admin approves. |
| ❓ **FAQ** | Questions per product and category on the storefront, with FAQPage schema. |
| ✅ **Trust block** | Short reassurances (delivery, returns, payment) next to Add to Cart. |
| 🔎 **Audit, 404, Search Console, IndexNow** | Finds what is missing or duplicated, logs broken links, shows Google data, notifies search engines. |
| 🤖 **llms.txt** | A Markdown guide of each store view for AI assistants, built from the store's own data. |

Every feature has its own switch; everything that changes the storefront or calls an outside service is off after installation. It edits Magento's own SEO fields and adds no EAV attributes.

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6 or later (tested up to 2.4.6-p15)
- PHP 8.1 – 8.2
- [SMCstylus_MainCore](https://github.com/smcstylus/magento2-main-core) 1.30.2 or later
- Optional: SMCstylus Blog, for the Blog panels, translations, BlogPosting and audit rows
- Optional: [SMCstylus_ProductShortcodes](https://github.com/smcstylus/magento2-product-shortcodes) 1.4.0 or later, for the storefront values of dynamic values (without it the fallback text shows)

## Install

Prerequisites: a working Magento 2.4.6 or later store, PHP 8.1 or 8.2, Composer 2 and shell access to the store.

```bash
composer require smcstylus/module-seo-lite
bin/magento module:enable SMCstylus_SeoLite
bin/magento setup:upgrade
bin/magento setup:di:compile              # production mode
bin/magento setup:static-content:deploy   # production mode
bin/magento cache:flush
```

`composer require` also installs SMCstylus Main Core, which the module needs.

**First run:** nothing changes on the storefront until **Enable SeoLite** is Yes in **Stores → Configuration → SMCstylus → SEO — General**. The panel works in the admin either way.

**Update:** `composer update smcstylus/module-seo-lite`, then the same `setup:upgrade`, `setup:di:compile`, `setup:static-content:deploy` and `cache:flush`.

## Settings

Four sections in **Stores → Configuration → SMCstylus**, joined by a tab bar; **SMCstylus Tools → SEO → Settings** opens the first. Most settings are per store view.

- **SEO — General**
  - General: the main switch, title separator and suffix
  - Where the SMCstylus SEO panel is used (one switch per page type)
  - Robots, Canonical, hreflang
  - Social (default Open Graph image, X account), Site verification
- **SEO — Schema & store**
  - Schema (one switch per JSON-LD type), Organization, Product schema, Unit price
  - Shipping, Returns
  - Trust block, FAQ, Image alt text, Automatic 301 for products
- **SEO — AI & templates**
  - AI (provider, model, agents, images), AI templates (one per panel button, extra product facts, values that count as no value)
  - AI drafts, Fallback templates
- **SEO — Integrations & tools**
  - Audit: content checks, 404 log, IndexNow, Google Search Console, Legacy cleanup

<a href="media/readme/settings.png"><img src="media/readme/settings.png" alt="The SEO — General settings section: the tab bar for the four SEO sections, the General group with Enable SeoLite and the title options, and the switches for where the panel is used" width="900"></a>

<sub>SEO — General, with the tab bar that switches between the four SEO sections.</sub>

## The panel and AI suggestions

- On every product, category, CMS page and Blog entry, per store view, with "Use Default Value" as in Magento.
- CMS pages and Blog entries in several store views get a store view dropdown in the panel (meta title, description and keywords included).
- Edits the native URL key, meta title, description and keywords, plus focus keyphrase, robots, canonical, Open Graph and the translations of CMS pages and Blog entries.
- Scores (coverage, length, keyphrase, relevance, social) and a Google and social preview update as you type.
- The AI card suggests the title, description, keyphrase and social texts through the Main Core AI connectors; **Apply** fills the form, nothing is saved before **Save**.
- On products, a second row (**Content**) writes the product name, description and short description (**Put in field**, Page Builder included), each row has a **Use template** switch for the store view's AI templates, and **Generate AI prompt** builds a prompt to paste into a chat assistant, then applies its answer.
- AI result buttons show a check mark, flash the filled field and report in a status line. The Content row has a template choice: **No template**, **Template**, **Template + adapt current content** or **Template + keep current content**; on/off options in the panel are switches.
- Dynamic values: `{var:CODE}` and `{attribute:CODE}` in AI templates become ProductShortcodes spans (`smc-sc smc-sc--var_CODE`); broken or empty markers are reported and the draft is refused. The prompt of a product names its markers that have no value (empty, `0`, or listed in the setting "Values that count as no value", e.g. `availability: 110`) so the AI leaves out that sentence.
- Switch: **Where the SMCstylus SEO panel is used** (SEO — General). AI needs SeoLite allowed in **Main Core → AI Connectors**.

<a href="media/readme/ai-card.png"><img src="media/readme/ai-card.png" alt="The AI card after Generate all: three suggestions each for the SEO title, meta description, focus keyphrase and Open Graph texts, with their length and an Apply button" width="900"></a>

<sub>Generate all: three suggestions per field with their length; Apply fills the form.</sub>

## AI drafts

- Generates titles, descriptions, product texts, FAQ and image alt texts for many items at once, in the background (cron).
- Start from the **Audit** grid: select rows, then **Generate missing with AI (drafts)** or **Generate FAQ with AI (drafts)**.
- Review in **SMCstylus Tools → SEO → AI drafts**: edit inline, then **Approve and save**, **Reject** or **Generate again**. Nothing reaches a product before approval.
- Description instructions per store view (structure, tone, call to action) and up to two product images sent with the request; facts always come from the product's own data.
- Manual path: **Export descriptions for ChatGPT** from the Audit grid, paste the file into ChatGPT, then **Import ChatGPT answer** on the AI drafts page.
- Switch: **AI drafts** (SEO — AI & templates).

<a href="media/readme/ai-drafts.png"><img src="media/readme/ai-drafts.png" alt="The AI drafts grid filtered to demo products: drafts ready for review, applied, queued and failed, for SEO titles, meta descriptions, descriptions, FAQ and image alt text, with the Import ChatGPT answer button" width="900"></a>

<sub>AI drafts: every draft waits for an admin; edit the text inline, then approve or reject it.</sub>

## FAQ

- Questions and answers per product and category, in the panel, per store view.
- Product pages show them in their own tab, or inside your general FAQ block (prepend or replace); category pages show them under the product list.
- FAQPage schema comes only from questions that are shown on the page.
- CMS pages: mark each question with the class `smcseo-faq-q` and its answer with `smcseo-faq-a` (next to your own classes, e.g. `class="faq-question smcseo-faq-q"`); the page gets a FAQPage of the marked pairs, in page order. Needs only the **FAQPage** schema switch.
- Switch: **FAQ** (SEO — Schema & store), with **Display mode on product pages**.

<a href="media/readme/faq.png"><img src="media/readme/faq.png" alt="The FAQ group of the SMCstylus SEO panel on a demo product: three questions and answers, with drag handles, delete buttons and Add question" width="900"></a>

<sub>The FAQ group in the panel: plain-text questions and answers, sorted by dragging.</sub>

## Trust block

- A short list on product pages: an icon and one line each (delivery, free shipping, returns, payment, phone).
- Next to Add to Cart, under the description, or both.
- Rows can use the same shipping and return values as the structured data, or a product attribute, and can be limited to products by attribute, category or linked product. Each row has its own switch and an optional footnote.
- Switch: **Trust block** (SEO — Schema & store), per store view.

<a href="media/readme/trust-block.png"><img src="media/readme/trust-block.png" alt="A demo product page: name, price and Add to Cart, with the trust block below: delivery time with a footnote, free delivery, returns, secure payment and phone" width="900"></a>

<sub>The trust block under Add to Cart, with a footnote for the first row.</sub>

## 404 log and 301 redirects

- Logs every storefront path that answers "page not found", with hits, dates and the last referer.
- **Create 301** writes a permanent redirect in Marketing → URL Rewrites; **Ignore** and **Delete** keep the list short.
- Optional automatic 301 for disabled products (to their category, nothing saved) and for deleted products.
- Switches: **404 log** (SEO — Integrations & tools), **Automatic 301 for products** (SEO — Schema & store).

<a href="media/readme/not-found.png"><img src="media/readme/not-found.png" alt="The 404 log grid with demo paths: store view, hits, first and last hit, last referer and state" width="900"></a>

<sub>The 404 log: the most hit paths first, with where the visitors came from.</sub>

## Search Console

- Every night, the clicks, impressions, CTR, position and top queries of every page from Google Search Console.
- **Opportunities** marks pages on positions 5–20 with a low CTR. **Edit** opens the item; the **AI draft of title and description** action queues drafts whose prompt includes the real queries.
- Uses the Google service account key of **Main Core → Google**, with read access to each property.
- Switch: **Google Search Console** (SEO — Integrations & tools), per store view.

<a href="media/readme/search-console.png"><img src="media/readme/search-console.png" alt="The Search Console grid with demo product pages: clicks, impressions, CTR and average position, two pages marked as opportunities, and the top queries of the first page opened" width="900"></a>

<sub>Search Console data per page, with the queries that bring visitors.</sub>

## IndexNow

- Sends new and changed product, category, CMS and Blog URLs to IndexNow search engines (Bing, Yandex and others) every 10 minutes.
- The key is generated at the first save and served at `/<key>.txt`.
- Switch: **IndexNow** (SEO — Integrations & tools), per store view. Keep it off on test sites.

## llms.txt

- Each store view answers `/llms.txt` with Markdown in the [llmstxt.org](https://llmstxt.org/) format: name, summary, your extra details, then the menu categories, the CMS pages you choose, the Blog categories, the contact data and the XML sitemaps.
- Nothing is stored: it is built from the store's data and cached for a day; saving the settings refreshes it at once.
- **SMCstylus Tools → SEO → LLMs.txt** previews the file of each store view; **Write with AI** fills the summary in the store view's language.
- Switch: **LLMs.txt** (SEO — Integrations & tools), per store view.

## Audit

- **SMCstylus Tools → SEO → Audit** lists, per store view, missing, too long and duplicated titles and descriptions, noindex pages and missing translations.
- Optional content checks: short or duplicate descriptions, images without their own label.
- Rebuilt with **Rebuild** and every night by cron; with Search Console on, sort by clicks or position.
- Switch: **Audit: content checks** (SEO — Integrations & tools) for the optional checks.

<a href="media/readme/audit.png"><img src="media/readme/audit.png" alt="The SEO Audit grid filtered to demo products in one store view: problem chips with totals, rows with missing title, missing description, short content and duplicate title, and the Search Console clicks and position" width="900"></a>

<sub>Totals per problem (click a chip to filter), one row per item and store view, with Search Console clicks and position.</sub>

## Uninstall

Disabling the module, or `bin/magento module:uninstall` without `--remove-data`, keeps its data. `module:uninstall --remove-data` drops the `smcstylus_seolite_*` tables and the `smc_seolite/*` settings. The 301 redirects it created stay in Marketing → URL Rewrites.

## Developer notes

- SMC fields live in the module's own table `smcstylus_seolite_meta` (per entity and store view), not in EAV.
- Storefront value order: panel value, native Magento value, fallback template, Magento default.
- Structured data: `Model\Schema\*` builders feed one graph; the theme's JSON-LD nodes of the same types are removed.
- Cron jobs: Search Console 02:10, audit 02:40, 404 cleanup 03:20, IndexNow every 10 minutes, AI drafts every minute in their own group `smcstylus_seolite_ai`.
- Logging through Main Core's `LoggerManager` (`smcstylus_seolite.log`); prompts, answers and keys are never logged.
- Translations: `i18n/{en,ro,fr,de,it}.csv`, each identical to its `_XX` twin.

## Reference

- **Settings paths:** every setting is stored as `smc_seolite/<group>/<field>`, so `bin/magento config:set` and config locks work as usual. Each of the four sections has its own ACL resource under **SEO → Settings**.
- **Template variables:** `{name} {category} {price} {store} {brand} {short_description} {sep}`; image alt text adds `{n}` and `{attribute:CODE}`.
- **Trust block variables:** `{free_over} {currency} {transit_min} {transit_max} {handling_min} {handling_max} {return_days} {phone} {attribute:CODE}`. A row whose variable has no value is hidden.
- **Trust block conditions:** "equals" empty = the attribute has a value; `3,4` = any of them; `!110,111` = none of them; `\,` = a comma inside a value.
- **Cache:** the trust block, FAQ and image alt text are part of the cached page; clean the full page cache after changing their settings.
- **IndexNow, llms.txt and GeoIP:** if the domain redirects visitors by country, exclude `/<key>.txt` and `/llms.txt` from that redirect.
- **The full guide** is the module's Help page in the admin (**SMCstylus Tools → SEO → Help**).

## Where it is in the admin

- **SMCstylus Tools → SEO** — Audit, Search Console, AI drafts, 404 log, LLMs.txt, Settings, Help, About
- **Stores → Configuration → SMCstylus** — SEO — General, Schema & store, AI & templates, Integrations & tools

## Links

- Repository: <https://github.com/smcstylus/magento2-seo-lite>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-seo-lite/issues>
- Packagist: <https://packagist.org/packages/smcstylus/module-seo-lite>

## License

MIT. See [LICENSE](LICENSE).

© Mihai-Călin SIMION · smcstylus@gmail.com · [www.smcstylus.com](https://www.smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
