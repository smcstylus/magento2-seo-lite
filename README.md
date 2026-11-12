<div align="center">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="media/readme/logo-light.svg">
  <img src="media/readme/logo.svg" alt="SMCstylus" width="72">
</picture>

# SMCstylus SEO Lite

**SEO for the Magento 2 store: one "SMCstylus SEO" panel for products, categories, CMS pages and Blog entries, with the storefront SEO output (robots, canonical, hreflang, Open Graph, structured data), AI suggestions and an audit.**

[![Magento](https://img.shields.io/badge/Magento-2.4.6%20–%202.4.6--p15%20tested-EE672F?logo=magento&logoColor=white)](#requirements)
[![PHP](https://img.shields.io/badge/PHP-8.1%20–%208.2-777BB4?logo=php&logoColor=white)](#requirements)
[![License: MIT](https://img.shields.io/badge/License-MIT-2ea44f)](LICENSE)
![Languages](https://img.shields.io/badge/i18n-en%20·%20ro%20·%20fr%20·%20de%20·%20it-0a7bbb)

[What it does](#what-it-does) · [Requirements](#requirements) · [Install](#install) · [Settings](#settings) · [AI](#ai-in-the-panel) · [Audit](#audit) · [Developer notes](#developer-notes)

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
| **Audit** | A grid of missing, too long, duplicated and noindex titles and descriptions per store view. |
| **Clean** | No EAV attributes are added; the old SEO attributes of former extensions are removed once. |

## Requirements

- Magento Open Source / Adobe Commerce 2.4.6 or later (tested up to 2.4.6-p15)
- PHP 8.1 – 8.2
- [SMCstylus_MainCore](https://github.com/smcstylus/magento2-main-core) 1.26.0 or later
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
the theme keeps its canonical and hreflang. Turn it on in **Stores → Configuration → SMCstylus → SEO**.

**Update:** `composer update smcstylus/module-seo-lite`, then `bin/magento setup:upgrade`, `setup:di:compile` and
`setup:static-content:deploy` (production mode) and `cache:flush`.

## Settings

**Stores → Configuration → SMCstylus → SEO** (also **SMCstylus Tools → SEO → Settings**). Most settings are per store view.

<a href="media/readme/settings.png"><img src="media/readme/settings.png" alt="The SEO settings page: the General group with Enable SeoLite set to No by default, the switches for where the panel is used, and the other groups collapsed" width="760"></a>

<sub>Stores → Configuration → SMCstylus → SEO: off by default, then one group per topic.</sub>

| Group | What it does |
| --- | --- |
| General | Enable SeoLite (default No), title separator, title suffix, add the suffix when missing (only if the title stays within 60 characters). |
| Where the SMCstylus SEO panel is used | One Yes/No (global) for products, categories, CMS pages, Blog posts, Blog categories, Blog tags and Blog topics. Defaults: Yes, except Blog tags and topics (No). The Blog switches show only when SMCstylus Blog is installed. |
| Fallback templates | Title and description templates for products, categories, CMS pages and Blog posts, used only when the field is empty. Variables: `{name} {category} {price} {store} {brand} {short_description} {sep}`. |
| Robots | Noindex for search results, for filtered navigation URLs (No by default: the canonical covers filters) and for pagination beyond a page; the default for products and categories. |
| hreflang | On/off, x-default store view, language code override (for example `fr-BE`), disabled stores, and "Match CMS pages by same identifier" (Yes by default; a manual group wins). |
| Social | Default Open Graph image (1200 x 630 px recommended), Facebook App ID, X/Twitter account. |
| Schema (JSON-LD) | Switches for Organization, WebSite, Product, BreadcrumbList and BlogPosting. A type that is off is not output and the theme's own schema of that type stays. |
| Organization | Name, legal name, phone, e-mail, address, VAT ID, social profile URLs (`sameAs`) and the logo (at least 112 x 112 px, ideally square 512 x 512 px, PNG/JPG/WebP; a smaller logo is saved with a warning). Empty fields fall back to Store Information and the theme logo. |
| Product schema | Brand attribute and fallback, item condition and an optional unit price (quantity per pack and unit code). |
| Shipping, Returns | Rates, countries, free-shipping threshold and delivery times; return days, fees and method. Used by the Product offer and the Organization. Returns is off by default; switch it on after checking the values. |
| Site verification | Google, Bing, Yandex and Pinterest verification tags; output only when "Enabled" is Yes (off by default). |
| AI | Default provider, model and Thinking, and the agents. |
| Legacy cleanup | Read-only: the old SEO attributes removed at installation. |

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
- Thinking Off asks OpenRouter-style providers to skip reasoning, so the whole budget goes to the answer; other
  providers ignore it. Prefer a non-reasoning instruct model.
- Agents (settings group AI) are sets of instructions with a tone and a maximum title and description length.
<a href="media/readme/ai-card.png"><img src="media/readme/ai-card.png" alt="The AI card after Generate all: three suggestions each for the SEO title, meta description, focus keyphrase and Open Graph texts, with their length and an Apply button" width="900"></a>

<sub>Generate all: three suggestions per field with their length; Apply fills the form, Save keeps it.</sub>

- The prompt is built from the name, descriptions, category and main attributes of the page, or its content without
  HTML (up to 6000 characters). The text is sent to the provider you chose; prompts and answers are never logged.

## Audit

<a href="media/readme/audit.png"><img src="media/readme/audit.png" alt="The SEO Audit grid filtered to demo products: problem chips with totals, and rows with missing title, missing description, description too long and duplicate title per store view" width="900"></a>

<sub>The audit: totals per problem (click a chip to filter) and one row per item and store view.</sub>

**SMCstylus Tools → SEO → Audit** lists, per store view, products, categories, CMS pages and Blog posts with: missing
title, missing description, title over 60, description over 160, duplicate title, duplicate description, noindex,
missing in a language. The index is rebuilt completely with the **Rebuild** button and every night at 02:40 by cron
(not at every save); there is no export or bulk edit.

## Legacy cleanup

At installation a data patch removes, once and idempotently, the old SEO attributes `m_seo_canonical`,
`seo_canonical_url`, `seo_canonical_store_id`, `seo_category`, `seo_meta_robots` (product) and `seo_page_header`
(category), with their values, unless the module that owns them is still enabled. The result is shown in the Legacy
cleanup settings group.

## Uninstall

Disabling the module, or `bin/magento module:uninstall` without `--remove-data`, keeps its data. Only
`module:uninstall --remove-data` drops the tables `smcstylus_seolite_meta`, `smcstylus_seolite_translation` and
`smcstylus_seolite_audit` and the `smc_seolite/*` settings.

## Developer notes

- Every SMC field lives in `smcstylus_seolite_meta` (entity type, entity, store view; store 0 is the default), not in
  EAV: attributes outside the attribute set are dropped on save, and attributes inside it become orphans when a module
  is disabled. Translation groups are in `smcstylus_seolite_translation`; the audit index in `smcstylus_seolite_audit`.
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

- **SMCstylus Tools → SEO** — Settings, Audit, Help, About
- **Stores → Configuration → SMCstylus → SEO**

## Links

- Repository: <https://github.com/smcstylus/magento2-seo-lite>
- Changelog: [CHANGELOG.md](CHANGELOG.md)
- Issues: <https://github.com/smcstylus/magento2-seo-lite/issues>

## License

MIT. See [LICENSE](LICENSE).

© Mihai Calin Simion · [simion.mihai.calin@gmail.com](mailto:simion.mihai.calin@gmail.com) · [smcstylus.com](https://smcstylus.com) · [github.com/smcstylus](https://github.com/smcstylus)
