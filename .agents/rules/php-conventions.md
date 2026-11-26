---
activation: always_on
description: PHP 8.2 conventions, routing, views, APIs, and config for Circuit Media
---

# PHP conventions

## Style

- PHP 8.2+, `declare(strict_types=1);` on every PHP file.
- Namespace `App\` autoloaded from `src/` (see `src/bootstrap.php`). No Composer.
- Controllers and services are `final class` with **static** methods.
- Type everything. Use PHPDoc for `array<string, mixed>` device records and `list<>` collections.
- Match existing indentation, naming, and early-return style. Do not introduce Laravel, Symfony, or Next.js patterns.

## Request path

1. Apache rewrite → `index.php`
2. Strip `base_path()` from the URI
3. `App\Router` matches `{param}` segments
4. Handler calls `view()` or `JsonResponse`

Adding a page: register in `index.php`, add a `PageController` method, add `views/pages/{name}.php`.  
Adding an API: register in `index.php`, add `ApiController` method, use `JsonResponse::send($data, 200, $meta)` or `JsonResponse::error()`. Apply `RateLimiter` on public APIs.

## Views

```php
view('pages/home', ['title' => '...', 'description' => '...', 'popular' => $popular]);
partial('device-card', ['device' => $device]);
```

- `view()` extracts `$data`, captures the page, then wraps `views/layouts/main.php`.
- Always escape: `<?= e($value) ?>`.
- Links: `url('/phones/slug')`, `asset('assets/css/app.css')`, `absolute_url()` for canonical/OG/JSON-LD.
- Device hrefs: `device_path($device)` - `/phones|tablets|watches/{slug}`.

## Config

- `app_config('site.name')`, `app_config('env.specs_api_url')`.
- Secrets only in `config/env.php` (copy of `config/env.example.php`). Never commit real keys.
- `base_path` and `.htaccess` `RewriteBase` must match the public subdirectory (`/Circut_Media_Review_Website_php` locally).
- Site branding lives in `config/config.php` → `site` (name, logo, nav, accent, contact).

## HTTP helpers

- `App\Http\Request` - query, JSON body, IP, request id
- `App\Http\JsonResponse` - `{data, meta}` success envelope
- `App\Http\RateLimiter` - file-backed, `data/rate_limits/`
- `App\Http\AdminAuth` - Bearer `admin_api_token` for `/api/admin/*`

## Database

- `App\Database::available()` then `::pdo()`. If MySQL is down, Catalog falls back to JSON. Never assume PDO is connected.
- Schema: `sql/schema.sql`. Devices store a full `device_json` blob plus scored columns.
- Seed: `sql/seed_from_json.php`. Widen IDs: `sql/migrate_widen_device_id.sql`.

## CLI

- `php bin/refresh_gsm_catalog.php` (`--limit=N`, `--slug=...`)
- `php bin/refresh_apple_prices.php`

## Do not

- Add a framework, npm app, or TypeScript frontend.
- Put business logic in views - keep it in `src/Services`.
- Echo JSON from page controllers; use `JsonResponse`.
- Hardcode the XAMPP subdirectory in templates.
