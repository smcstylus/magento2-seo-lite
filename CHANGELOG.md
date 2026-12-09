# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.11.1] - 2026-12-09

### Changed

- Author identity and contact details (name Mihai-Călin SIMION, smcstylus@gmail.com, www.smcstylus.com); single author.

## [1.11.0] - 2026-12-05

Requires SMCstylus Main Core 1.30.2 (unchanged). Suggests SMCstylus ProductShortcodes 1.4.0 or later for the storefront values of dynamic values (soft: without it the fallback text shows).

### Added

- **Content template modes** on the Content row (and in the prompt window): No template, Template, Template + adapt current content (the AI rewrites the form's current text on the template's structure), Template + keep current content (the current wording stays, laid on the template's structure). The old Use template switch maps to Template.
- **Dynamic values**: `{var:CODE}` (Custom Variable) and `{attribute:CODE}` (product attribute) markers in AI templates become ProductShortcodes spans (`<span class="smc-sc smc-sc--var_CODE">fallback</span>`), so the storefront shows the live value. Broken or empty markers are reported and such drafts are refused.
- `{attribute:NAME}` also resolves the ProductShortcodes built-ins (`price_with_vat`, `price`, `sku`, `weight`, `area_from_size`...) when that module is enabled; spans stored entity-escaped by Page Builder are turned back into markers when the AI adapts the current text. The "copy markers exactly" rule is part of every prompt that embeds a template with markers (panel, background drafts, ChatGPT export), once.

- **Values that count as no value** (AI templates group, store view scope): `attribute_code: option id or label, ...` per line. Matching values count as no value for `{attribute:CODE}` and in the product facts. The prompt of a product lists its markers without a value (empty, `0` or these values) and tells the model to leave out the sentence or clause that would contain them; a number `0` is no longer given as a product fact.

### Changed

- AI result buttons give visible feedback: a check mark on the button, a flash on the filled field and a status line; new card layout.
- On/off options in the panel are switches.

## [1.10.0] - 2026-11-17

Requires SMCstylus Main Core 1.30.2 (unchanged).

### Added

- **Store view dropdown** in the SEO panel of CMS pages and Blog entries (post, category, tag, topic) that are in more than one store view (or in all): **All Store Views** or one store view. On a store view every SEO field has **Use Default Value** and inherits the All Store Views value until it gets its own; the form opens again in the same store view after Save. Pages in a single store view are unchanged.
- CMS pages: meta title, meta description and meta keywords per store view (new columns in `smcstylus_seolite_meta`); the storefront shows the store view's value, else the page's own.
- Blog entries: meta title, description, keywords and robots per store view in the Blog's own per store view format; the URL key stays shared.

### Changed

- Upgrade: three nullable columns are added to `smcstylus_seolite_meta`; existing rows stay as they are (values saved so far keep applying to All Store Views).

## [1.9.0] - 2026-11-16

Requires SMCstylus Main Core 1.30.2 (unchanged).

### Added

- **llms.txt**: each store view answers `/llms.txt` with a Markdown guide for AI assistants (llmstxt.org format): organization name, summary (setting, else the home page's meta description), optional extra details, then the menu categories (two levels, with their meta descriptions), the chosen CMS pages, the Blog categories, the contact data of the Organization schema and the XML sitemaps; each section has its own switch. Built on request, cached a day, refreshed when its settings are saved. Settings group **LLMs.txt** (SEO — Integrations & tools, per store view, off by default) with **Write with AI** for the summary; preview page **SMCstylus Tools → SEO → LLMs.txt**.
- **FAQPage on CMS pages**: elements with the class `smcseo-faq-q` are questions and the n-th `smcseo-faq-a` is the answer; the page gets a FAQPage of those pairs as shown (any other FAQPage on the page is removed). Uses the existing **FAQPage** schema switch.
- **Organization and WebSite on every page** (Schema, default Yes): the full Organization stays on the home page, the other pages get the compact one (name, URL, logo) and the WebSite. No = home page only, as before.

## [1.8.0] - 2026-11-16

Requires SMCstylus Main Core 1.30.2 (unchanged).

### Added

- Product SEO panel: the AI buttons in two rows. **Metadata** (Generate all, Title, Description = meta description, Keyphrase, Social, Improve existing, 3 variants) and **Content** (Generate all, Title = product name, Description, Short description), each row with a **Use template** switch remembered per admin user in the browser (default off). Content results are shown as a preview with **Put in field**, **Copy** and **Again**; Put in field fills the product form (with Page Builder, the description becomes an HTML Code element and the stage is rebuilt from it), nothing is saved before Save. Each result says which store view and which templates were used. Categories and other pages keep the panel as it was.
- **Generate AI prompt** (products): a window with the Metadata and Content fields to tick and a Use template toggle builds, without any AI call, a prompt for a chat assistant for this product and store view (data block, page URL, image links, one task per field, a JSON object answer). **Copy** copies it; **Paste the answer** + **Apply** reads the assistant's JSON, cleans every value like a draft and fills the SEO fields and the product form, without saving.
- Settings **AI templates** (SEO — AI & templates, store view scope): one template per button (Metadata: SEO title, Meta description, Focus keyphrase, Social; Content: Product name, Product description, Short description). Empty = the built-in prompt. The public module ships them empty.
- **Extra product facts** (AI templates group): product attributes given to every AI prompt of a product (panel, drafts, exports) even when they are not visible on the storefront, e.g. coverage per box.

### Changed

- "Product description instructions" moved to **Content: Product description** (`smc_seolite/ai_templates/content_description`); a data patch copies every scope's value, and the old path is still read while the new one is not set. AI description drafts and "Export descriptions for ChatGPT" keep using it.

## [1.7.1] - 2026-11-14

Requires SMCstylus Main Core 1.30.2 (unchanged).

### Changed

- AI prompts: Magento's native **Country of Manufacture** (`country_of_manufacture`) is always one of the product facts when the product has a value, even when the attribute is not shown on the storefront, so description instructions can state an origin only when the data has it.

## [1.7.0] - 2026-11-14

Requires SMCstylus Main Core 1.30.2 (unchanged).

### Changed

- Settings split into four sections of Stores > Configuration > SMCstylus: **SEO — General** (General, panel switches, Robots, Canonical, hreflang, Social, Site verification), **SEO — Schema & store** (Schema, Organization, Product schema, Unit price, Shipping, Returns, Trust block, Automatic 301, Image alt text, FAQ), **SEO — AI & templates** (AI, AI drafts, Fallback templates) and **SEO — Integrations & tools** (Audit content checks, 404 log, IndexNow, Search Console, Legacy cleanup). A tab bar at the top of each section, under the module's tab bar, switches between them (only the sections the role may open); SMCstylus Tools > SEO > Settings opens the first. Every setting keeps its stored path (`smc_seolite/<group>/<field>`): values, defaults, "Use Default/Website" and `config:set` are unchanged.
- ACL: one resource per section under SEO > Settings. A data patch gives the four to every role that had Settings (Magento denies a restricted role any resource it has no rule for). The Search Console connection test needs SEO — Integrations & tools.
- Help and About link to the first settings section the admin may open (none: no link); the "AI drafts are switched off" message names SEO — AI & templates. Uninstall also removes any row stored under the new section ids.

### Fixed

- Trust block "equals": `\,` is a literal comma inside one value (`Red\, white,Blue` = "Red, white" or "Blue"), and the whole text now counts as one value with `!` too, so `!Red, white` leaves out the label "Red, white" just as `Red, white` matches it.

## [1.6.0] - 2026-11-14

Requires SMCstylus Main Core 1.30.2 (unchanged).

### Added

- Trust block rows: an **Enabled** switch per row (No = saved but not shown; rows saved before count as enabled).
- Trust block rows: an optional **Note** per row, shown in small text under the list; the row text gets a marker (`*`, `**`, … in the order of the shown rows with a note). Same variables as the text; left out when one of them has no value; hidden with its row.
- Trust block: "equals" with a comma list (`3,4`) = the attribute has any of these values or labels; works for multiselect attributes (a row for products made of either material). A single value that itself contains a comma still matches as a whole.

### Fixed

- Trust block rows editor (Stores > Configuration): the wide table squeezed the label column (labels one letter per line) and ran past the right edge. The editor now spans the value, scope and hint columns and shows each row as a two-line card (Enabled, Icon, Text, Note, Sort order / the conditions and delete); nothing scrolls at 1280–1920 px. The "Use Website" checkbox sits under the editor.

## [1.5.1] - 2026-11-14

### Added

- Trust block: "equals" accepts a leading `!` with a comma list (`!110,111`) = the attribute is none of these values or labels; a product without a value passes. Lets a row skip a wrong option (e.g. a "discontinued" value in a delivery time attribute).

### Fixed

- Trust block linked-product condition: the linked product must be enabled in the store view, assigned to the store's website and in stock; a disabled, foreign or out-of-stock sample no longer shows the row. Works on editions with content staging (row id).
- `{attribute:CODE}`: HTML entities of the value are decoded before the page escapes it (no `&amp;nbsp;`); attribute codes with capitals are recognised.

## [1.5.0] - 2026-11-14

Requires SMCstylus Main Core 1.30.2 (unchanged).

### Added

- **Trust block on product pages** (new settings group, store view scope, off by default): a compact list of rows, each a built-in inline SVG icon (truck, return, factory, lock, phone, sample, tools, leaf, check mark) and one line of text, right under the add to cart form (default), at the end of the theme's description block, or both. The text takes the variables `{free_over}` `{currency}` `{transit_min}` `{transit_max}` `{handling_min}` `{handling_max}` `{return_days}` `{phone}` from the Shipping, Returns and Organization settings, with the same rules as the Product schema, so the page and the structured data agree; a row whose variable has no value is hidden. `{attribute:CODE}` puts the product's own value in the text (option label in the store view's language; empty or 0 hides the row), e.g. a per-product delivery time. Optional conditions per row, all that are set must match: a product attribute that has a value or equals a value (raw or option label); category IDs (subcategories included, inactive categories ignored); a linked product (related, up-sell or cross-sell) from a chosen attribute set, one query per page. Own small stylesheet, no script, list semantics with hidden icons; same output for every visitor, so pages stay in the full page cache.

## [1.4.0] - 2026-11-14

Requires SMCstylus Main Core 1.30.2 (images over the ChatGPT subscription, `image_detail` including `original`, https image links with `image_fallback`).

### Added

- **Description instructions per store view** (AI group): "Product description instructions" and "Category description instructions", free text the model follows for the structure, sections, tone and call to action of AI description drafts. The prompt keeps every fact and figure to the item's data, allows delivery, price, origin or guarantee statements only as written in the instructions, and asks for headings as `<p><strong>`. Empty = the built-in prompt, unchanged.
- **Images with product description drafts** (AI group, store view): 0 (default), 1 (main image) or 2 (main + next) readable enabled gallery images, for the look of the product only; **Image detail** (Auto, Low (default), High, Original) for description and image alt drafts; **Send images as** Embedded (default, downscaled JPEG data URI) or Link (public URL on "Public site URL for exports"); a link the provider drops or refuses is sent again embedded, and a model that does not look at images gets the text-only prompt.
- **Manual path for ChatGPT in the browser**: the Audit action "Export descriptions for ChatGPT" (products and categories of one store view) downloads a Markdown request with the instructions, the facts rules, one data block per item (same facts as the automatic drafts, page URL and image links) and the JSON answer format; **AI drafts → Import ChatGPT answer** reads the answer (pasted or uploaded; code fences and text around it ignored, JSON array or JSON lines; the search for the array stops after 50 `[` or 10 MB walked, so unclosed brackets in a long answer cannot stall the import), checks each id, store view, item (product in the store view's website, category under its root) and edit permission, cleans the text like a generated draft and stores it as a ready draft with the provider `manual`; an item whose draft was already approved or rejected is skipped with its reason unless "Replace approved and rejected drafts" is ticked. Nothing is applied before approval. At most 500 items per export and per import (the rest is reported, to do in another batch); a pasted answer and a file together are refused.
- Setting **Public site URL for exports** (store view): base of the export's page and image links and of image links sent to providers (the store's media path is kept; a media URL on its own host, such as a CDN, is used as it is); empty = the store view's own base URL.

### Changed

- Description drafts with instructions may use up to 3000 output tokens (1500 without).

## [1.3.0] - 2026-11-14

Requires SMCstylus Main Core 1.29.2 (`Catalog\OptionText`).

### Added

- **FAQ display mode on product pages** (FAQ group, store view scope, "Separate tab" by default = the 1.2.0 tab without the general block): "Same tab as the general FAQ block" puts the product's own questions (and its category's, with "Show the category's questions on product pages") before the general CMS block's questions (prepend, inside its first `.faq-acc` list, handled by the block's own script; a block without such a list gets the SeoLite accordion before it) or shows the SeoLite accordion instead of the block while the product has questions (replace). Works wherever the general block is rendered (by identifier, by id or as a widget, a tab manager's CMS block tab included), on product pages only, without any change to the tab manager; the SeoLite tab then stays empty. Only the printed HTML changes, after the block cache. FAQPage stays limited to the product's own questions; in these modes it is printed in the body, in its own script right after the questions inside the general block, so it is on the page only when they are (a block that a tab manager hides on a product brings neither), one FAQPage per page and the theme's removed as before. Without a usable general block (none set, missing or disabled for the store view) both modes work as "Separate tab", so the questions never disappear. The general block placed as a widget inside another (cached) CMS block is not supported.

### Changed

- The SeoLite FAQ tab no longer includes the general CMS block (it keeps its own tab, from the theme or a tab manager).

### Fixed

- When the SeoLite FAQ tab comes before the general FAQ block on the page, the block's inline accordion script binds to the SeoLite list and the general block's list stopped opening; the SeoLite script now handles that list too.
- Select and multiselect option texts were read in the current store view instead of the entity's: AI drafts made by cron got the default store view's texts (admin texts from the panel), and `{attribute:CODE}` / `{brand}` in templates previewed in the admin showed admin texts. The AI prompt context, the template variables and the Product schema now read them in the entity's store view; the AI drafts worker also reads the prompt context under the store view's frontend environment, so Yes/No and other translated labels come in its language (one emulation per store view of the batch, none nested in an emulation already running), and the template preview reads Yes/No and source-model labels in the store view's language too.
- A queued AI draft for a store view that no longer exists stopped every AI drafts run (the batch is grouped by store view and that store view could not be emulated), so the whole queue stalled. Such drafts now fail alone with the error code `store`, without using an attempt, and the rest of the batch runs.

## [1.2.0] - 2026-11-13

Requires SMCstylus Main Core 1.28.0. Every new feature has its own switch; with the switches off the storefront behaves as in 1.1.1, except the pagination and 404 fixes, which are on by default.

### Added

- **Content checks in the audit** (settings group Audit: content checks, on by default): product description and short description under a minimum number of words, category description under its own minimum (0 = only an empty one), duplicate content (the same description on another item of the store view, compared from the minimum length up; for categories from the larger of the category and product minimums) and images without their own label (off by default; information only). New chips and pills, word counts without HTML, style and script blocks.
- **AI drafts** (SMCstylus Tools > SEO > AI drafts, settings group AI drafts, off by default): the Audit actions "Generate missing with AI (drafts)" (SEO title, meta description, description, image alt text) and "Generate FAQ with AI (drafts)" queue drafts in `smcstylus_seolite_ai_draft`; a cron job in its own cron group `smcstylus_seolite_ai` sends a batch every minute (lock, time budget, pause between calls, retry on timeout or unusable answer up to the maximum attempts; a rate limit uses no attempt and pauses the queue until the provider's reset time, or a growing backoff of 15 minutes to 6 hours). The grid has inline edit, Approve and save, Reject, Generate again and Delete, checked against the edit permission of each item type. Nothing is written before approval. Description drafts are rebuilt as simple HTML (allowed tags only, no attributes, `{{`/`}}` neutralised so no template directive runs); image alt drafts send the image (size-capped) to models that can see images.
- Approved category drafts are written with `saveAttribute()` at the store view (only that attribute), not through the category repository, so no other value is copied to the store view.
- **Image alt text** (settings group Image alt text, off by default): product images without their own label get an alt text from a template when the page is built (gallery, and with a second switch listings, cart, mini cart and wishlist); nothing is saved and images with a label are never changed. New template variables `{n}` (image position) and `{attribute:CODE}`.
- **404 log** (SMCstylus Tools > SEO > 404 log, off by default): every storefront GET that answers "page not found" is counted per store view and path (one indexed update per known path, a row count only for a new path, without the query string, ignore patterns, row cap — empty or 0 means the default 20000 —, daily cleanup of rarely hit paths). Create 301 (through Main Core's `RedirectWriter`, refused when the path still belongs to an entity; needs the URL Rewrites permission too), Ignore and Delete.
- **Automatic 301 for products** (off by default): a disabled product's URL redirects at each visit to its deepest active category (or the home page), sent with `no-store` and never saved, so enabling the product brings the page back (not for products that are "Not Visible Individually": they keep the plain 404); a deleted product's URLs become permanent redirects (description "SMCstylus SEO 404 redirect"), except URLs that already have another rewrite.
- **FAQ** (settings group FAQ, off by default): questions and answers per product and category in the SMCstylus SEO panel (JSON column `faq` of `smcstylus_seolite_meta`, per store view with "Use Default Value"); a FAQ tab on product pages (the product's questions, its category's, then a general CMS block), the category's questions under category product lists, and **FAQPage** schema from the page's own questions only (Schema > FAQPage).
- **Google Search Console** (SMCstylus Tools > SEO > Search Console, off by default): a nightly job (02:10) reads clicks, impressions, CTR, position and the top 10 queries of every page over 28 days into `smcstylus_seolite_gsc`; a grid (store views with the switch on only) with an Opportunities filter, the queries of each page, Edit and "AI draft of title and description" (the real queries go into the prompt); Clicks and Position columns in the Audit; property per store view and a Test connection button.
- **IndexNow** (off by default, per store view): saves of products, categories, CMS pages and Blog entities queue their store-view URLs in `smcstylus_seolite_indexnow_queue` (one row per store view and URL; a URL shared by store views is sent once); a job every 10 minutes sends them, one request per https host (a 400/422 answer drops the URLs, 403/429/5xx keep them for a retry); the key file is served at `/<key>.txt` while the switch is on; Generate a new key.
- Canonical settings: "Keep the page number with extra parameters" and "Ignored parameters"; hreflang setting "hreflang on paginated listings"; Robots setting "Noindex for the 404 page".
- A tab bar with the module's pages (Main Core `ModuleNav`) on every SeoLite page and on the SEO settings section. Menu order: Audit, Search Console, AI drafts, 404 log, Settings, Help, About.
- Help and README sections for every new feature; texts in en, ro, fr, de and it.

### Fixed

- **Canonical on paginated listings:** page 2 and later keep `?p=N` when the URL also has tracking, unknown or sort/limit parameters (before, any extra parameter sent the canonical to page 1). One `ListingQuery::classify()` now serves canonical, robots and hreflang.
- **hreflang on paginated listings:** page N points to page N in every language (before, to page 1); filtered pages get no hreflang.
- **Noindex for filtered navigation URLs** did nothing for attribute filters since 1.1.1 (only price, category and search counted as filters): the filterable attributes are now read from the catalog layer, so `filtered_noindex` works and filtered pages always get the canonical without the page number.
- The "page not found" page gets `noindex, follow` (Magento sends `index, follow`).
- **hreflang translation options** (CMS pages and Blog entries) list only the pages explicitly assigned to that store view, without the system pages (404, home page, cookies page of that store view); before, pages on All Store Views were offered and the first one was shown, and saved, although nobody picked it. Unlinking every row with "(none)" now dissolves the group. Existing links to entries that are no longer eligible (pages on All Store Views, system pages, Blog entries on all store views) drop at the next save of the linked page. Home pages assigned to another store view stay offered.

### Changed

- Search Console uses the Google service account key of Main Core > Google (one key for every SMCstylus module); SeoLite has no key field of its own.
- Requires Main Core 1.28.0 (Google token, `RedirectWriter` description, AI image input, `ModuleNav`).

### Removed

- The unused audit mass-action component (`audit-massaction.js` and its template based on Magento_Ui's, AFL-3.0) and its NOTICE entry.

### Notes

- **IndexNow and country redirects:** if the domain redirects visitors by country (GeoIP redirect), exclude `/<key>.txt` (or every `.txt` path) there, otherwise the search engines get a redirect instead of the key and refuse the requests.
- **Image alt text and product redirects:** pages already in the full page cache (or Varnish) show the new alt text, or the redirect of a disabled product, only after the full page cache is cleaned: clean it after switching either on.
- **Imports and deletes by ID** do not trigger IndexNow or the deleted-product 301: imports do not save or delete products one by one, and a delete that passes only a numeric ID to the resource model gives SeoLite no product to read.
- **CMS pages and Blog entries** have no per-store-view meta: they keep one title and description for all the store views they are assigned to, and an approved draft changes it for all of them.
- **FAQ clicks:** the FAQ script captures clicks inside the SeoLite FAQ container and stops them there, so analytics listeners on the document (click trackers, tag managers) do not see those clicks.
- **Search Console Test:** right after the key changes, Test connection may still answer with the cached token (up to 55 minutes).
- Deploy: run `setup:upgrade` (four new tables), and `setup:static-content:deploy` in production mode (admin scripts and templates changed).

## [1.1.1] - 2026-11-12

First public release, under the MIT licence. Needs SMCstylus Main Core 1.26.0 or later.

### Added

- One "SMCstylus SEO" panel instead of the native SEO box on products, categories, CMS pages and, with SMCstylus Blog, Blog posts, categories, tags and topics: Magento's own URL key, meta title, description and keywords per store view, plus focus keyphrase, robots, canonical override, Open Graph texts and image, and the translations of CMS pages and Blog entries.
- Scores (coverage, title and description length, keyphrase, relevance, social) with a Google preview (desktop and mobile) and a social preview.
- Storefront output, off until "Enable SeoLite" is set to Yes: one robots tag, canonical, hreflang set, Open Graph and twitter:card, site verification tags and one JSON-LD graph per page (Organization and WebSite on the home page, Product with shipping and returns, BreadcrumbList, BlogPosting).
- AI suggestions for title, description, keyphrase and social texts through the AI connectors of Main Core; nothing is saved until Save.
- SEO Audit grid: missing, too long, duplicate and noindex titles and descriptions, and items missing in a language, per store view, rebuilt nightly or on demand.
- A one-time cleanup of the old SEO attributes left by former extensions.
- Translations: English, Romanian, French, German, Italian.
