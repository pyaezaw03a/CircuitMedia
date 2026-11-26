---
activation: always_on
description: Live catalog, scoring, photos, pricing, recommend, compare, and AI copy
---

# Catalog, media, pricing, recommend

## Device record

Normalized by `Catalog::toDevice($seed)`:

- Identity: `id`, `slug`, `sourceSlug`, `brand`, `model`, `category` (`phone|tablet|watch`)
- Scores: `score` (overall), `componentScores` `{performance, display, camera, battery, build}`, `popularity`
- Copy: `summary`, `bestFor`, `pros`, `cons` from `DeviceReviewCopy`
- Media: `image.url`, `photos[]`, `colors[]`, `accent`
- Specs: `specifications` groups; raw features via `Catalog::featuresOf($device)`
- Price: `startingPrice` USD; display through `device_price()` / `Pricing`

Repair GSM slug-as-name bugs with `GsmArena::repairDeviceIdentity()` and `device_display_title()`.

## Live vs local

- **Live:** `GsmArena` → specs API (`env.specs_api_url`, default `https://mobile-specs-api-sandy.vercel.app`). Cached in memory + files.
- **Orchestration:** `LiveCatalog` (`liveList`, `liveSearch`, `liveFeatured`, `liveBrands`, `resolveLiveDevice`).
- **Local:** `Catalog::allDevices()` from MySQL or `data/devices.json`, merged with `data/catalog-overlay.json`.
- Home calls `CatalogSync::maybeAutoSync()` (rate-limited ingest of new GSM phones).
- Prefer a fully scored local row when it already has ≥3 spec groups; otherwise fetch live and `upsertSeed`.

Watch for recycled GSM numeric ids (handled in `LiveCatalog::resolveLiveDevice`).

## Photos and colors

- GSMArena CDN hosts only: `fdn.gsmarena.com`, `fdn2`, `fdn1`.
- Public photo URL: `device_photo_url($url)` → `/media/photo/{hash}` (`PhotoClean`).
- Card thumb: `device_card_photo_url()` - one device, not a color lineup.
- Hero: `device_hero_photo_url()` prefers lineup (`*-2.jpg` on GSM `/vv/pics/`).
- Finish stills: `ColorPhotos`, `ColorStills`, `FinishMedia`; match labels with `lookup_finish_image()`.
- Missing image: neon outline `device_showcase_asset($category)`.
- Reject watermarked third-party hosts (`photo_url_has_source_watermark()`).
- Colors: `normalize_device_colors()`, optional `data/color-overrides.json`. Swatch hex from `color_swatch_hex()` - **never** hash labels to random colors. Wash modes: `color_wash_mode()` (`dark|ink|light|bleach|metal|recolor|color`).

## Pricing

`Pricing` converts catalog USD to the visitor region.

- Regions and currencies in `Pricing::REGIONS` (US, MM, GB, EU, Asia, etc.).
- Auto geo: cookie `cm_geo_hint` beats CDN country headers (shared hosts often lie).
- Myanmar: FX from hellolinker / CBM fallback; CEIR Paid ≈ Unpaid × `ceir_mm_tax_factor` (1.12).
- Apple: `AppleOfficialPrices` when mapped; `noAppleStore` includes MM and BD.
- UI: `[data-region-select]`, `window.CM_PRICING`. All prices are estimates - keep the disclaimer.
- Endpoints: `GET /api/pricing`, `GET|POST /api/geo`.

## Recommend

`Recommend::SCENARIOS` (everyday, gaming, photography, video, battery, value, compact, business, media, fitness, …). Weighted score from catalog features. Uses **catalog** devices (scored), not empty live stubs. API: `GET|POST /api/recommend`. Page: `views/pages/recommend.php`.

## Compare

2-4 devices. `Compare::compare($ids, $priorities)` builds scorecard + spec rows + recommendation.

- Public URL uses **human names**: `compare_devices_url($devices)` → `/compare?devices=Name+One,Name+Two`.
- Incoming tokens resolved by `resolve_compare_ref()` (name, then live search, then slug).
- Do not AI-generate during compare table render (`applyTo(..., false)`).

## Search

`Search::searchDevices(['query','category','brand','sort'])` over local analysis cache. Live search via `LiveCatalog::liveSearch`. API `GET /api/search`.

## News

RSS in `env.news_feeds` (The Verge, Android Authority, 9to5Google, Engadget, GSMArena). `News::listArticles()`. Fallback image: `news_fallback_asset()`.

## AI / reviewer take

- Device pages: `DeviceReviewCopy::forDevice()` (Gemini if `gemini_api_key` / `ai_api_*` set, else editorial from specs). Cache TTL `review_cache_ttl`.
- Structured AI: `AiClient::summarize` / `compare` - only verified facts; output must list `used_source_ids`; reject unknown ids.
- Badge: `review_api_badge($device)` → Gemini or ChatGPT artwork.
- Disclosure pages: `/ai-disclosure`, `/editorial-policy`.

## Admin

`/admin` UI + `/api/admin/import` + `/api/admin/verify` with Bearer token. Import should store raw payload + hash when persisting.
