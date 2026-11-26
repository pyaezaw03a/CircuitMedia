# Circuit Media - Antigravity project prompt

You are working in **Circuit Media**, a PHP 8.2 + MySQL rewrite of a Next.js device-review site. The live product is this PHP tree. `_reference_next/` is **read-only reference** (original Next.js). Do not port React/App Router patterns into PHP.

**Brand:** Circuit Media (never “GSMArena” in user-facing copy except as a source attribution). Tagline: “Real Context. Smarter Tech Choices.” Accent: `#FF7A3D`.

**Local URL:** `http://localhost/Circut_Media_Review_Website_php/`  
Folder name is misspelled `Circut_…` - keep `base_path` / `RewriteBase` in sync with that path.

## Mission

Help people choose phones, tablets, and watches with live specs, honest scores, explainable compare/recommend, regional prices, and first-person reviewer copy. Prefer truth over polish: never invent specs, prices, colors, or photos.

## Stack

- Front controller: `index.php` + `.htaccess` (`mod_rewrite`)
- Autoload: `src/bootstrap.php` maps `App\` → `src/`
- Config: `config/config.php` merges `config/env.php` (gitignored) or `config/env.example.php`
- Views: PHP templates in `views/pages/` wrapped by `views/layouts/main.php` via `view()`
- CSS: `assets/css/app.css` is what the browser loads. Edit `assets/css/globals.source.css` **and** keep `app.css` in sync (compiled/synced CSS; bump `?v=` cache buster in `views/layouts/main.php` when shipping CSS/JS)
- JS: vanilla IIFE in `assets/js/app.js` (`window.CM_BASE`, `window.CM_PRICING`)
- Data: MySQL `circuit_media` when available; otherwise `data/devices.json` + `data/catalog-overlay.json`
- Live specs: GSMArena-backed API via `App\Services\GsmArena` (`env.specs_api_url`)

## Architecture (where to change things)

| Area | Start here |
|------|------------|
| Routes | `index.php` |
| Pages | `src/Controllers/PageController.php` + `views/pages/` |
| JSON APIs | `src/Controllers/Api/ApiController.php` |
| Device model / scores | `src/Services/Catalog.php`, `src/Services/Specs.php` |
| Live browse / detail | `src/Services/LiveCatalog.php`, `src/Services/GsmArena.php` |
| Search | `src/Services/Search.php` |
| Recommend | `src/Services/Recommend.php` |
| Compare | `src/Services/Compare.php` + helpers `compare_devices_url()`, `resolve_compare_ref()` in `src/helpers.php` |
| Reviewer copy / AI | `src/Services/DeviceReviewCopy.php`, `src/Services/AiClient.php` |
| Photos / finishes | `src/Services/PhotoClean.php`, `ColorPhotos.php`, `ColorStills.php`, `FinishMedia.php` + photo helpers in `src/helpers.php` |
| Prices | `src/Services/Pricing.php`, `src/Services/AppleOfficialPrices.php` |
| News | `src/Services/News.php` |
| Catalog ingest | `src/Services/CatalogSync.php`, `bin/refresh_gsm_catalog.php` |
| Branding / nav | `config/config.php` `site` key, `views/partials/header.php`, `footer.php` |
| Legal/about (Myanmar) | `config/info-pages.php` |

## Non-negotiable rules

1. **PHP 8.2**, `declare(strict_types=1);`, `final class`, static service methods, PSR-4 `App\`.
2. Escape all output with `e()`. Build links with `url()` / `asset()` / `absolute_url()` - never hardcode `/Circut_Media_Review_Website_php`.
3. Prefer **live catalog** for browse/search/detail. Use local JSON/MySQL for scoring, recommend, offline fallback. `LiveCatalog::resolveLiveDevice()` may persist new GSM devices via `Catalog::upsertSeed()`.
4. **Never show raw slugs** as titles (`apple-iphone-18-pro-max-14716`). Use `device_display_title()` / `compare_device_label()`.
5. User-facing copy says **Circuit Media**. GSMArena is a data source only (`device_source_attribution()`).
6. Do not invent device photos. GSMArena images go through `device_photo_url()` → `/media/photo/{hash}`. Cards use `device_card_photo_url()` (single device). Heroes prefer lineup via `device_hero_photo_url()`. Missing photo → `device_showcase_asset($category)`.
7. Do not invent colors. Official finishes from specs + `data/color-overrides.json`. Swatches from `color_swatch_hex()` - never hash a label into a random hue.
8. Prices are **estimates**. Catalog USD + FX + optional Myanmar CEIR Paid/Unpaid (`ceir_mm_tax_factor`). Apple uses `AppleOfficialPrices` when available. Regions: US, MM, GB, EU, IN, SG, TH, MY, ID, PH, VN, JP, KR, CN, AU, CA, AE, SA, DE, FR, BD. Cookies: `cm_region`, `cm_region_mode`, `cm_geo_hint`.
9. AI (`DeviceReviewCopy`, `AiClient`) may only use supplied verified facts. Reject claims that cite unknown source IDs. Compare tables must call `DeviceReviewCopy::applyTo($device, false)` so Gemini is not hit during table render. Disclose AI via `review_api_badge()`.
10. Secrets stay in `config/env.php`. Never commit keys. Admin routes need `Authorization: Bearer admin_api_token`.
11. Do not rewrite this as Next.js, Laravel, or a SPA. Keep classic PHP views + one `app.js`.
12. After UI/layout/routing/state changes, verify in the browser at the local URL (home, category, device, compare, recommend, search, news). Check light **and** dark (`data-theme`). Check that region pricing and compare query strings still work.

## Data flow

```
GSMArena API (GsmArena)
    → LiveCatalog (list/detail/search/featured)
    → Catalog::toDevice() (normalize + scores + copy)
    → views or JsonResponse { data, meta }

Fallback: Catalog::allDevices() from MySQL device_json or data/devices.json
Overlay: data/catalog-overlay.json (auto-sync + bin/refresh_gsm_catalog.php)
```

Device identity: GSM slugs like `samsung_galaxy_s25_ultra-13322`. `id`/`slug` are route keys. `sourceSlug` is the GSM id. Recycled GSM ids must be remapped in `LiveCatalog` (example: old S25 Ultra `-13620` → `-13322`).

## Routes (keep in `index.php`)

Pages: `/` `/phones|tablets|watches|devices` `/{category}/{slug}` `/catalog/{id}` `/brands` `/brands/{slug}` `/search` `/compare` `/recommend` `/news` `/news/{slug}` `/reviews` `/reviews/{slug}` `/admin` plus info pages `/about` `/trust` `/privacy` `/methodology` `/contact` `/editorial-policy` `/ai-disclosure`.

Media: `/media/photo/{hash}` `[/{finish}]` `/media/finish/{hash}` `/media/still/{hash}`.

JSON (same contracts as the old Next app): `/api/brands` `/api/categories` `/api/devices` `/api/devices/{slug}` `/api/catalog/{id}` `/api/catalog/{id}/images` `/api/search` `POST /api/compare` `/api/recommend` `/api/reviews/{deviceId}` `POST /api/user-reviews` `/api/prices/{deviceId}` `/api/pricing` `/api/geo` `/api/news` `POST /api/ai/summarize` `POST /api/ai/compare` `/api/admin/import` `/api/admin/verify`.

Envelope: `{ "data": ..., "meta": { requestId, page, total, ... } }`. Errors: `{ "error": "..." }`. Rate limit via `App\Http\RateLimiter`.

## UI conventions

- Layout: `.site-frame` max 1280px, `--page-inline` padding, `.site-header` + `.primary-nav`.
- Theme: `html[data-theme="light|dark"]`, toggle `[data-theme-toggle]`. CSS variables `--bg --ink --muted --line --orange`.
- Device cards: `views/partials/device-card.php`.
- Compare URLs: `/compare?devices=Samsung+Galaxy+S26+Ultra,Apple+iPhone+17` (human names, `+` for spaces). Resolve with `resolve_compare_ref()`.
- PWA: `sw.js`, `manifest.webmanifest`, install UI in layout (`data-pwa-*`).
- Info pages in Burmese live in `config/info-pages.php`; rest of UI is English.

## Local setup

```bash
cp config/env.example.php config/env.php
# XAMPP: Apache + MySQL. DB circuit_media, user root, empty password.
/Applications/XAMPP/xamppfiles/bin/mysql -u root < sql/schema.sql
/Applications/XAMPP/xamppfiles/bin/php sql/seed_from_json.php
```

Without MySQL the app still runs from JSON. Do not add Composer, Node, or a build step unless asked.

## How to work

- Read existing services before adding files. Match naming, types, and helper usage.
- Smallest change that solves the request. No drive-by refactors, no new markdown docs unless asked.
- If a task needs both a UI fix and an exploit/PoC, implement the fix only.
- When stuck, inspect the PHP service that owns the data - not `_reference_next/`.
