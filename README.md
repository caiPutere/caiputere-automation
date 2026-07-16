# CP Automation — Architecture Sample

Redacted architecture sample from the custom WordPress plugin powering [caiPutere.ro](https://caiputere.ro) — a **free** business-listing platform for Romania's automotive industry (dealerships, repair shops, tire shops, body shops, car washes, rental agencies, transport companies).

It's not a static directory. It's a self-service platform: every business gets its own auto-generated page, editable via a magic link (no account/password), with an optional upgrade to Premium.

## About this file

`cp-automation.sample.php` is a **redacted excerpt** of the production plugin, published to demonstrate architecture and coding patterns — not a drop-in installable package. The following are intentionally omitted or generalized:

- Sidecar modules (Premium design, self-service editing UI, layout variants, gallery compression, etc.) — referenced by filename in the bootstrap loader, but not included
- Forminator field IDs and form-specific mapping logic
- Full UI templates and HTML output
- Any secrets, tokens, or credentials (webhook token is a placeholder; real value lives in `wp-config.php` on the production server, never in code)

The production plugin (`cp-automation.php`) stays local and is not published in this repo.

## What it demonstrates

- **Modular bootstrap** — sidecar files load conditionally only if present, so the core plugin runs standalone or extended without touching core logic
- **Webhook intake** — receives form submissions via the REST API, verifies a token (`hash_equals`), extracts and validates payload fields
- **Deduplication by tax ID (CUI)** — prevents duplicate business listings; resolves category from a hidden field or the referring page URL
- **Slug generation** — strict, collision-checked slug building for new listings
- **Magic-link authentication** — passwordless edit access for business owners via a signed token, with expiry and resolution logic
- **Premium status logic** — resolves free vs. paid tier per listing
- **Shortcodes** — sample listing and directory shortcode structure

## Stack

- WordPress (Custom Post Types + Taxonomies + REST API + hooks)
- PHP 8
- Forminator (front-end form intake)
- Structured for a modular, sidecar-based plugin architecture

## Security patterns shown

- Token verification via `hash_equals()` (timing-attack safe)
- No secrets committed — tokens and credentials are expected in `wp-config.php`
- Input validation and sanitization on webhook payloads
- Slug/category resolution with collision checks before writing to the database

## Note

Code extracted from an active, production WordPress plugin, redacted for public sharing. Built solo, from idea to production, with AI assistance (Claude) as part of the workflow — used as an execution accelerator, not a substitute for architectural decisions.

---

**Author:** Mihai Nistor — [caiPutere.ro](https://caiputere.ro)
