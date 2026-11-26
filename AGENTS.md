# Circuit Media - agent instructions

PHP 8.2 device-review site (XAMPP / shared hosting). Full project rules: @GEMINI.md

Antigravity also loads `.agents/rules/` and `.agents/workflows/`.

## Quick map

- Routes: `index.php`
- Pages: `src/Controllers/PageController.php` → `views/pages/`
- APIs: `src/Controllers/Api/ApiController.php`
- Domain: `src/Services/*`
- Helpers: `src/helpers.php`
- Config: `config/config.php` + `config/env.php` (gitignored)
- CSS served: `assets/css/app.css` (source: `assets/css/globals.source.css`)
- JS: `assets/js/app.js`
- `_reference_next/` is the old Next.js app - reference only

## Must follow

- `declare(strict_types=1);` final service classes; escape with `e()`; links via `url()` / `asset()`.
- Live GSM catalog for browse; local catalog for scores/recommend/fallback.
- Never show raw GSM slugs as titles. Never invent specs, photos, colors, or prices.
- Brand name in UI: **Circuit Media**. Accent `#FF7A3D`.
- Verify UI changes in the browser at `http://localhost/Circut_Media_Review_Website_php/`.
