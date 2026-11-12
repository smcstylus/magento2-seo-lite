# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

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
