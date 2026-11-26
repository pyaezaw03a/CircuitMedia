---
activation: glob
globs: views/**/*.php,assets/css/**/*.css,assets/js/**/*.js,sw.js,manifest.webmanifest,site.webmanifest
description: Layout, CSS, JS, and visual conventions when editing Circuit Media UI
---

# UI and frontend

## Brand

- Name: **Circuit Media**. Short: CM. Accent `#FF7A3D` (`--orange`, `--blue` aliases to the same orange).
- Logo: `assets/img/circuit-media-mark.png`. Wordmark in header.
- Do not put GSMArena, MobileAPI, or vendor names in chrome, titles, or buttons.

## Layout

`views/layouts/main.php` wraps every page:

- `.site-frame` - `width: min(1280px, 100%)`, `--page-inline` padding
- Header `views/partials/header.php`, footer `views/partials/footer.php`
- SEO: canonical, OG, JSON-LD Organization + WebSite
- Theme color light `#FFFFFF` / dark `#0B0B10`
- CSS `assets/css/app.css`, JS `assets/js/app.js` - bump `?v=` in the layout when changing either

Device grids use `views/partials/device-card.php`. Reuse it; do not fork card markup per page unless the design truly differs.

## CSS

- Tokens in `:root` and `:root[data-theme="dark"]`: `--bg --surface --surface-2 --ink --muted --line --orange --header-h --page-inline`.
- Source of truth for new rules: `assets/css/globals.source.css`. The served file is `assets/css/app.css` (synced/compiled). **Update both** or the live site will not change.
- Prefer existing classes (`.primary-button`, `.ghost-button`, `.icon-button`, device/hero/card classes) over new one-off CSS.
- Respect `overflow-x: clip` on html/body. Content must not hug the viewport - use `--page-inline`.
- Light and dark must both work. Do not hardcode `#fff` / `#000` for surfaces; use variables.

## JS

Vanilla IIFE in `assets/js/app.js`. Globals:

- `window.CM_BASE` - subdirectory prefix
- `window.CM_PRICING` - region, rates, CEIR, disclaimer
- `window.CM_DEFERRED_PROMPT` - PWA install

Hooks (data attributes, not IDs where possible):

- `[data-theme-toggle]`, `[data-menu-toggle]`
- `[data-region-select]`, `[data-region-label]`
- `[data-pwa-open]`, `[data-pwa-install]`, `[data-pwa-banner]`
- Compare / recommend / search fetch `${CM_BASE}/api/...`

Escape dynamic HTML with the local `esc()` helper. `fetch` via the `api()` wrapper (JSON, throws on `error`).

## Pages to keep consistent

| Page | View | Notes |
|------|------|--------|
| Home | `views/pages/home.php` | Popular + latest from live featured |
| Category | `category.php` | phones/tablets/watches/devices |
| Device | `device.php` | Hero, color chips, scores, reviewer take, spec groups |
| Compare | `compare.php` | 2-4 columns, query `devices=` |
| Recommend | `recommend.php` | Scenario wizard |
| Search | `search.php` | `q` query |
| News | `news.php`, `news-detail.php` | RSS cards |
| Brands | `brands.php`, `brand.php` | Live brand list |
| Info | `info.php` | Copy from `config/info-pages.php` (Burmese) |

## Photos in templates

```php
device_photo_url($url);
device_card_photo_url($device['image']['url'] ?? null, $device['photos'] ?? []);
device_hero_photo_url($device['image']['url'] ?? null, $device['photos'] ?? []);
```

Never output raw GSMArena URLs in `src` when `device_photo_url()` can proxy them.

## Accessibility / PWA

- Real `<button>` / `<a>` with labels. Menu: `aria-expanded` + `aria-controls="primary-nav"`.
- `sw.js` + `manifest.webmanifest`. Scope must include `base_path`.
- Verify desktop and a mobile viewport after layout changes.

## Browser check (required for UI work)

Open `http://localhost/Circut_Media_Review_Website_php/` and exercise the changed flow: navigate, click, type, submit. One screenshot is not enough. Also hit sibling pages that share the state you touched (theme, region, compare list).
