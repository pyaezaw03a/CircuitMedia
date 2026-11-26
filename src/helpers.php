<?php

declare(strict_types=1);

/**
 * Global helpers available after bootstrap.
 */

function app_config(?string $key = null, mixed $default = null): mixed
{
    $config = $GLOBALS['app_config'] ?? [];
    if ($key === null) {
        return $config;
    }
    $parts = explode('.', $key);
    $cursor = $config;
    foreach ($parts as $part) {
        if (!is_array($cursor) || !array_key_exists($part, $cursor)) {
            return $default;
        }
        $cursor = $cursor[$part];
    }
    return $cursor;
}

function base_path(): string
{
    return rtrim((string) app_config('env.base_path', ''), '/');
}

function url(string $path = '/'): string
{
    $path = '/' . ltrim($path, '/');
    if ($path === '//') {
        $path = '/';
    }
    return base_path() . ($path === '/' ? '/' : rtrim($path, '/'));
}

function asset(string $path): string
{
    return url('/' . ltrim($path, '/'));
}

/**
 * Gemini or ChatGPT badge for the reviewer's-take card.
 *
 * @param array<string, mixed> $device
 * @return array{id:string,label:string,src:string,note:string}
 */
function review_api_badge(array $device = []): array
{
    $voice = strtolower(trim((string) ($device['reviewVoice'] ?? '')));
    $model = strtolower(trim((string) app_config('env.ai_model', '')));
    $url = strtolower(trim((string) app_config('env.ai_api_url', '')));
    $geminiKey = trim((string) app_config('env.gemini_api_key', ''));
    $aiKey = trim((string) app_config('env.ai_api_key', ''));

    $fromGpt = in_array($voice, ['gpt', 'openai', 'chatgpt'], true)
        || str_contains($model, 'gpt')
        || str_contains($url, 'openai')
        || str_contains($url, 'chatgpt');
    $fromGemini = $voice === 'gemini'
        || $geminiKey !== ''
        || str_contains($model, 'gemini')
        || str_contains($url, 'generativelanguage')
        || str_contains($url, 'gemini')
        || ($aiKey !== '' && !$fromGpt);

    if ($fromGpt && $voice !== 'gemini') {
        return [
            'id' => 'openai',
            'label' => 'ChatGPT',
            'src' => asset('assets/img/openai.svg'),
            'note' => 'Powered by ChatGPT',
        ];
    }

    if ($fromGemini || !$fromGpt) {
        return [
            'id' => 'gemini',
            'label' => 'Gemini',
            'src' => asset('assets/img/gemini.png'),
            'note' => 'Powered by Gemini',
        ];
    }

    return [
        'id' => 'openai',
        'label' => 'ChatGPT',
        'src' => asset('assets/img/openai.svg'),
        'note' => 'Powered by ChatGPT',
    ];
}

/**
 * Absolute public URL (needed for Open Graph, JSON-LD, sitemaps, Google logo).
 */
function absolute_url(string $path = '/'): string
{
    $siteUrl = rtrim((string) app_config('env.site_url', ''), '/');
    if ($siteUrl === '') {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $siteUrl = ($https ? 'https://' : 'http://') . $host;
    }
    $path = '/' . ltrim($path, '/');
    // If site_url already includes base_path, don't double-prefix.
    $base = base_path();
    if ($base !== '' && str_ends_with($siteUrl, $base)) {
        return $siteUrl . ($path === '/' ? '/' : rtrim($path, '/'));
    }
    $relative = url($path);
    return $siteUrl . ($relative === '/' ? '/' : $relative);
}

function absolute_asset(string $path): string
{
    return absolute_url('/' . ltrim($path, '/'));
}

/**
 * Device photo URL with GSMArena watermarks cropped out (via local media proxy).
 */
function device_photo_url(?string $url): string
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (\App\Services\ColorStills::isStillUrl($url)) {
        return $url;
    }
    if (\App\Services\FinishMedia::isFinishPhoto($url)) {
        return \App\Services\FinishMedia::publicUrl($url);
    }
    if (!\App\Services\PhotoClean::isGsmArenaPhoto($url)) {
        return $url;
    }
    \App\Services\PhotoClean::remember($url);
    return \App\Services\PhotoClean::publicUrl($url);
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function view(string $name, array $data = []): void
{
    $file = dirname(__DIR__) . '/views/' . $name . '.php';
    if (!is_file($file)) {
        http_response_code(500);
        echo 'View not found: ' . e($name);
        return;
    }
    extract($data, EXTR_SKIP);
    $site = app_config('site');
    $title = $data['title'] ?? ($site['name'] ?? 'Circuit Media');
    $description = $data['description'] ?? ($site['description'] ?? '');
    ob_start();
    require $file;
    $content = ob_get_clean();
    require dirname(__DIR__) . '/views/layouts/main.php';
}

function partial(string $name, array $data = []): void
{
    $file = dirname(__DIR__) . '/views/partials/' . $name . '.php';
    if (!is_file($file)) {
        return;
    }
    extract($data, EXTR_SKIP);
    require $file;
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'item';
}

/**
 * Human device title for UI — never show raw URL slugs like apple-iphone-18-pro-max-14716.
 */
function device_display_title(string $brand, string $model, string $name = '', string $slug = ''): string
{
    $looksLikeSlug = static function (string $value): bool {
        $value = trim($value);
        if ($value === '') {
            return true;
        }
        // slug-ish: mostly lowercase/hyphenated, often ends with digits
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)+-\d{3,}$/', $value)) {
            return true;
        }
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+){3,}$/', $value) && !preg_match('/[A-Z]|\s/', $value)) {
            return true;
        }
        return false;
    };

    $clean = static function (string $value) use ($looksLikeSlug): string {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
        return $looksLikeSlug($value) ? '' : $value;
    };

    $model = $clean($model);
    $name = $clean($name);
    $brand = trim($brand);

    if ($model !== '') {
        // Avoid "Apple Apple iPhone…" when model already includes brand
        if ($brand !== '' && strncasecmp($model, $brand . ' ', strlen($brand) + 1) === 0) {
            return $model;
        }
        return $model;
    }
    if ($name !== '') {
        return $name;
    }
    if ($brand !== '') {
        return $brand;
    }

    // Last resort: humanize the slug
    $slug = trim($slug);
    if ($slug !== '') {
        $slug = preg_replace('/-\d{3,}$/', '', $slug) ?? $slug;
        $parts = array_values(array_filter(explode('-', strtolower($slug))));
        $parts = array_map(static fn ($p) => strlen($p) <= 3 && ctype_alnum($p) ? strtoupper($p) : ucfirst($p), $parts);
        return trim(implode(' ', $parts));
    }
    return 'Device';
}

function cuid(): string
{
    return 'c' . bin2hex(random_bytes(12));
}

function sanitize_text(?string $text, int $max = 500): string
{
    $text = trim(strip_tags((string) $text));
    if (mb_strlen($text) > $max) {
        return mb_substr($text, 0, $max);
    }
    return $text;
}

function device_source_attribution(array $device): array
{
    $sources = is_array($device['sources'] ?? null) ? $device['sources'] : [];
    $first = is_array($sources[0] ?? null) ? $sources[0] : [];
    $image = is_array($device['image'] ?? null) ? $device['image'] : [];

    $url = trim((string) ($first['url'] ?? $device['sourceUrl'] ?? $image['sourceUrl'] ?? ''));
    $provider = trim((string) ($first['provider'] ?? $image['provider'] ?? ''));
    $imageUrl = (string) (($image['remoteUrl'] ?? $image['url'] ?? '') ?: '');
    $slug = trim((string) ($device['sourceSlug'] ?? ''));
    if ($slug === '' || !preg_match('/-\d{2,}$/', str_replace('_', '-', $slug))) {
        $alt = trim((string) ($device['slug'] ?? ''));
        if (preg_match('/-\d{2,}$/', str_replace('_', '-', $alt))) {
            $slug = $alt;
        }
    }

    $blob = strtolower($url . ' ' . $imageUrl . ' ' . $provider);
    $isGsm = str_contains($blob, 'gsmarena')
        || \App\Services\GsmArena::looksLikeDeviceSlug(str_replace('_', '-', $slug));

    if ($isGsm) {
        $pageUrl = $url;
        if (!preg_match('#^https?://#i', $pageUrl) || !str_contains(strtolower($pageUrl), 'gsmarena.com')) {
            $pageUrl = $slug !== ''
                ? 'https://www.gsmarena.com/' . $slug . '.php'
                : 'https://www.gsmarena.com/';
        }
        return ['label' => 'GSMArena', 'url' => $pageUrl, 'kind' => 'external'];
    }

    if (preg_match('#^https?://#i', $url) === 1) {
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $label = ($provider !== '' && !preg_match('/^circuit\s*media$/i', $provider))
            ? $provider
            : ($host !== '' ? $host : 'External source');
        return ['label' => $label, 'url' => $url, 'kind' => 'external'];
    }

    $label = $provider !== '' ? $provider : 'Circuit Media catalog';
    return ['label' => $label, 'url' => '', 'kind' => 'catalog'];
}

function device_path(array $device): string
{
    $category = $device['category'] ?? 'phone';
    $plural = match ($category) {
        'tablet' => 'tablets',
        'watch' => 'watches',
        default => 'phones',
    };
    return url('/' . $plural . '/' . ($device['slug'] ?? ''));
}

/** Human-readable compare label, e.g. "Samsung Galaxy S26 Ultra". */
function compare_device_label(array $device): string
{
    $brand = trim((string) ($device['brand'] ?? ''));
    $model = trim((string) ($device['model'] ?? ''));
    // Some live stubs put the GSM slug into brand (e.g. "Xiaomi-12-11285").
    if ($brand !== '' && preg_match('/-\d{3,5}$/', $brand)) {
        $brand = '';
    }
    if ($brand !== '' && $model !== '') {
        if (stripos($model, $brand) === 0) {
            return $model;
        }
        return $brand . ' ' . $model;
    }
    return $model !== '' ? $model : ($brand !== '' ? $brand : (string) ($device['id'] ?? ''));
}

/**
 * Build /compare?devices=Name+One,Name+Two from device records.
 *
 * @param list<array<string, mixed>> $devices
 */
function compare_devices_url(array $devices): string
{
    $names = [];
    foreach ($devices as $device) {
        if (!is_array($device)) {
            continue;
        }
        $label = compare_device_label($device);
        if ($label !== '') {
            $names[] = $label;
        }
    }
    $names = array_values(array_unique($names));
    if ($names === []) {
        return url('/compare');
    }
    // Keep spaces as "+" so the address bar stays readable.
    $encoded = array_map(static function (string $name): string {
        return str_replace('%20', '+', rawurlencode($name));
    }, $names);
    return url('/compare?devices=' . implode(',', $encoded));
}

/**
 * Resolve a compare URL token (device name or legacy slug/id) to a device.
 *
 * @return array<string, mixed>|null
 */
function resolve_compare_ref(string $ref): ?array
{
    // $_GET already turns URL "+" spacers into spaces and "%2B" into "+".
    $ref = trim(rawurldecode($ref));
    $ref = preg_replace('/\s+/', ' ', $ref) ?? $ref;
    if ($ref === '') {
        return null;
    }

    $looksLikeSlug = (bool) preg_match('/^[a-z0-9][a-z0-9._()-]*(?:-[a-z0-9._()-]+)+$/i', $ref)
        && (preg_match('/\d{3,5}$/', $ref) || substr_count($ref, '-') >= 2);

    if ($looksLikeSlug) {
        $byId = \App\Services\LiveCatalog::resolveLiveDevice($ref)
            ?? \App\Services\Catalog::getDevice($ref);
        if (is_array($byId)) {
            return $byId;
        }
    }

    $norm = strtolower($ref);
    $exact = null;
    foreach (\App\Services\Catalog::allDevices() as $device) {
        $label = strtolower(compare_device_label($device));
        $model = strtolower(trim((string) ($device['model'] ?? '')));
        $brandModel = strtolower(trim((string) ($device['brand'] ?? '') . ' ' . (string) ($device['model'] ?? '')));
        if ($label === $norm || $brandModel === $norm || $model === $norm) {
            $exact = $device;
            break;
        }
    }
    if (is_array($exact)) {
        $id = (string) ($exact['id'] ?? '');
        return $id !== ''
            ? (\App\Services\LiveCatalog::resolveLiveDevice($id) ?? $exact)
            : $exact;
    }

    // Live GSMArena search — better for older / uncached names like "Xiaomi 12".
    try {
        $live = \App\Services\LiveCatalog::liveSearch($ref, 1, 12);
        $devices = is_array($live['devices'] ?? null) ? $live['devices'] : [];
        // "Xiaomi 12" → search Xiaomi brand catalog for remainder "12".
        if (preg_match('/^([A-Za-z][A-Za-z0-9+]*)\s+(.+)$/', $ref, $parts)) {
            $brandLive = \App\Services\LiveCatalog::liveSearch($parts[2], 1, 24, 'all', $parts[1]);
            $extra = is_array($brandLive['devices'] ?? null) ? $brandLive['devices'] : [];
            $devices = array_merge($extra, $devices);
        }
        foreach ($devices as $device) {
            if (!is_array($device)) {
                continue;
            }
            $label = strtolower(compare_device_label($device));
            $model = strtolower(trim((string) ($device['model'] ?? '')));
            $brand = strtolower(trim((string) ($device['brand'] ?? '')));
            if (preg_match('/-\d{3,5}$/', $brand)) {
                $brand = '';
            }
            $expectModel = $norm;
            if ($brand !== '' && str_starts_with($norm, $brand . ' ')) {
                $expectModel = trim(substr($norm, strlen($brand) + 1));
            }
            // Strict: label match, or model equals the query / query without brand.
            if ($label === $norm || $model === $norm || ($expectModel !== '' && $model === $expectModel)) {
                return $device;
            }
        }
    } catch (\Throwable) {
        // ignore
    }

    $hits = \App\Services\Search::searchDevices([
        'query' => $ref,
        'sort' => 'popular',
    ]);
    foreach ($hits as $device) {
        $label = strtolower(compare_device_label($device));
        $model = strtolower(trim((string) ($device['model'] ?? '')));
        if ($label === $norm || $model === $norm) {
            return \App\Services\LiveCatalog::resolveLiveDevice((string) ($device['id'] ?? '')) ?? $device;
        }
    }
    // Weak catalog fallback: every token (including numbers) must appear in the name,
    // and the model must equal the query without the brand (avoids Xiaomi 12 → Redmi 12).
    foreach ($hits as $device) {
        $label = strtolower(compare_device_label($device));
        $model = strtolower(trim((string) ($device['model'] ?? '')));
        $brand = strtolower(trim((string) ($device['brand'] ?? '')));
        if (preg_match('/-\d{3,5}$/', $brand)) {
            $brand = '';
        }
        $expectModel = $norm;
        if ($brand !== '' && str_starts_with($norm, $brand . ' ')) {
            $expectModel = trim(substr($norm, strlen($brand) + 1));
        }
        if ($expectModel === '' || $model !== $expectModel) {
            continue;
        }
        $tokens = array_values(array_filter(explode(' ', $norm)));
        $ok = $tokens !== [];
        foreach ($tokens as $token) {
            if ($token !== '' && !str_contains($label, $token)) {
                $ok = false;
                break;
            }
        }
        if ($ok) {
            return \App\Services\LiveCatalog::resolveLiveDevice((string) ($device['id'] ?? '')) ?? $device;
        }
    }

    // Last resort: treat as legacy slug even if it didn't look like one.
    return \App\Services\LiveCatalog::resolveLiveDevice($ref)
        ?? \App\Services\Catalog::getDevice($ref);
}

/**
 * Mascot illustration used when a catalog photo is missing.
 */
function device_showcase_asset(string $category = 'phone'): string
{
    return mascot_asset('empty');
}

/**
 * Known Circuit Media mascot states → asset file stem.
 *
 * @return array<string, string>
 */
function mascot_states(): array
{
    return [
        'welcome' => 'welcome',
        'loading' => 'loading',
        'please-wait' => 'please-wait',
        'thinking' => 'thinking',
        'searching' => 'searching',
        'success' => 'success',
        'error' => 'error',
        'warning' => 'warning',
        'empty' => 'empty',
        'offline' => 'offline',
        'not-found' => 'not-found',
        '404' => 'not-found',
        'server-error' => 'server-error',
        '500' => 'server-error',
        'uploading' => 'uploading',
        'downloading' => 'downloading',
        'processing-ai' => 'processing-ai',
        'ai' => 'processing-ai',
        'setting-up' => 'setting-up',
        'tutorial' => 'tutorial',
        'assistant' => 'assistant',
    ];
}

/**
 * Default visible message for a mascot state.
 */
function mascot_default_message(string $state): string
{
    return match (strtolower(trim($state))) {
        'welcome' => 'Welcome to Circuit Media!',
        'loading', 'please-wait' => 'Loading, please wait…',
        'thinking' => 'Processing your request…',
        'searching' => 'Finding the best results…',
        'success' => 'Your action was completed successfully!',
        'error' => 'Something went wrong. Please try again.',
        'warning' => 'Please check and try again.',
        'empty' => "We couldn't find anything. Try another search!",
        'offline' => "You're offline. Please check your internet.",
        'not-found', '404' => "The page you're looking for can't be found.",
        'server-error', '500' => 'Our server is having an issue. Please try again later.',
        'uploading' => 'Uploading your file…',
        'downloading' => 'Downloading…',
        'processing-ai', 'ai' => 'Analyzing with AI…',
        'setting-up' => 'Preparing everything…',
        'tutorial' => 'Learn how to use Circuit Media.',
        'assistant' => 'Hi! How can I help you?',
        default => 'Circuit Media',
    };
}

/**
 * Circuit Media status mascot image URL (welcome, empty, error, 404, loading, …).
 */
function mascot_asset(string $name): string
{
    $map = mascot_states();
    $key = strtolower(trim($name));
    $file = $map[$key] ?? 'assistant';
    return asset('assets/img/mascots/' . $file . '.png') . '?v=20261126m4';
}

/**
 * Render an interactive mascot block (PHP equivalent of `<Mascot state message />`).
 *
 * Usage:
 *   <?= mascot('loading', 'Loading your page...') ?>
 *   <?= mascot('empty') ?>
 *   <?php mascot('error', 'Something went wrong.', ['echo' => true]); ?>
 *
 * @param array{class?:string,size?:string,echo?:bool,alt?:string,silent?:bool} $options
 */
function mascot(string $state, string|false|null $message = null, array $options = []): string
{
    $map = mascot_states();
    $key = strtolower(trim($state));
    if (!isset($map[$key])) {
        $key = 'assistant';
    }
    // Pass false (or options['silent']) to render art only — no caption.
    if (array_key_exists('silent', $options) && $options['silent']) {
        $message = '';
    } elseif ($message === false) {
        $message = '';
    } else {
        $message = trim((string) ($message ?? ''));
        if ($message === '') {
            $message = mascot_default_message($key);
        }
    }
    $class = trim((string) ($options['class'] ?? ''));
    $size = trim((string) ($options['size'] ?? 'md'));
    if (!in_array($size, ['sm', 'md', 'lg'], true)) {
        $size = 'md';
    }
    $alt = trim((string) ($options['alt'] ?? ''));
    if ($alt === '') {
        $alt = '';
    }

    ob_start();
    partial('mascot', [
        'state' => $key,
        'message' => $message,
        'src' => mascot_asset($key),
        'class' => $class,
        'size' => $size,
        'alt' => $alt,
    ]);
    $html = (string) ob_get_clean();

    if (!empty($options['echo'])) {
        echo $html;
    }
    return $html;
}

/**
 * First real catalog photo for cards / compact “small banner” media.
 * Uses the same proxy helpers as the hero — never invents images.
 *
 * @param list<array<string,mixed>|string> $photos
 */
function device_first_photo_url(?string $primary, array $photos = []): string
{
    $candidates = [];
    if (is_string($primary) && trim($primary) !== '') {
        $candidates[] = trim($primary);
    }
    foreach ($photos as $photo) {
        if (is_string($photo) && trim($photo) !== '') {
            $candidates[] = trim($photo);
            continue;
        }
        if (!is_array($photo)) {
            continue;
        }
        $url = trim((string) ($photo['url'] ?? ''));
        if ($url !== '') {
            $candidates[] = $url;
        }
    }
    foreach ($candidates as $url) {
        if ($url === '' || photo_url_has_source_watermark($url)) {
            continue;
        }
        return device_photo_url($url);
    }
    return '';
}

/**
 * Brand artwork used when a news story has no photo (or the remote photo fails).
 */
function news_fallback_asset(): string
{
    return mascot_asset('empty');
}

/**
 * Optional authoritative color lists when GSMArena Misc.Colors lags official finishes.
 *
 * @param list<string> $colors
 * @return list<string>
 */
function apply_color_overrides(string $slug, array $colors): array
{
    $slug = strtolower(trim($slug));
    if ($slug === '') {
        return normalize_device_colors($colors);
    }
    static $map = null;
    if ($map === null) {
        $map = [];
        $path = dirname(__DIR__) . '/data/color-overrides.json';
        if (is_file($path)) {
            $raw = json_decode((string) file_get_contents($path), true);
            if (is_array($raw)) {
                foreach ($raw as $key => $list) {
                    if (!is_string($key) || !is_array($list)) {
                        continue;
                    }
                    $map[strtolower(trim($key))] = array_values(array_map('strval', $list));
                }
            }
        }
    }
    if (isset($map[$slug])) {
        return normalize_device_colors($map[$slug]);
    }
    return normalize_device_colors($colors);
}

/**
 * Normalize a finish label for matching (strip Pantone prefixes, split compounds).
 */
function normalize_color_label(string $label): string
{
    $key = strtolower(trim($label));
    $key = preg_replace('/^pantone:\s*/i', '', $key) ?? $key;
    $key = str_replace(['_', '-'], ' ', $key);
    $key = preg_replace('/\s+/', ' ', $key) ?? $key;
    // jetblack / icyblue / spacegray / graygreen → spaced tokens
    $key = preg_replace(
        '/\b(jet|space|phantom|icy|ice|sky|deep|light|mist|midnight|cosmic|soft|pink|rose|cobalt|star|gray|grey|ultra|sand|polar|orient|sporting|authentic|passion|infinite|triumph|alpine|canary|chicory|mountain|lily|blue)\s*(black|blue|gray|grey|green|violet|orange|white|navy|storm|beige|red|knight|silver|hour|glacier|surf|view|coffee)\b/',
        '$1 $2',
        $key
    ) ?? $key;
    return trim($key);
}

/**
 * Deduplicate official color labels (GSMArena often repeats e.g. "White, White").
 *
 * @param list<mixed> $colors
 * @return list<string>
 */
function normalize_device_colors(array $colors): array
{
    $out = [];
    $seen = [];
    foreach ($colors as $color) {
        $label = trim((string) $color);
        if ($label === '') {
            continue;
        }
        $key = normalize_color_label($label);
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = $label;
    }
    return $out;
}

/**
 * @return array<string, string>
 */
function color_swatch_map(): array
{
    return [
        'black' => '#1a1a1a',
        'authentic black' => '#141414',
        'infinite black' => '#121212',
        'midnight' => '#1c2430',
        'space black' => '#1a1c1e',
        'jet black' => '#111111',
        'phantom black' => '#161616',
        'obsidian' => '#1b1b1f',
        'charcoal' => '#3a3d42',
        'charkoal' => '#3a3d42',
        'carbon' => '#2a2c2e',
        'silhouette' => '#2c3036',
        'dark knight' => '#1a1a1e',
        'white' => '#f4f4f0',
        'lily white' => '#f5f4f0',
        'ivory' => '#f3efe4',
        'cream' => '#f2e8d5',
        'pearl' => '#ece6dc',
        'porcelain' => '#f2eee8',
        'starlight' => '#f0ebe3',
        'frost' => '#e8eef2',
        'snow' => '#f5f7fa',
        'silver' => '#c9cdd3',
        'silver shadow' => '#b7bcc6',
        'triumph silver' => '#c5cad1',
        'natural titanium' => '#9d968a',
        'natural' => '#9d968a',
        'titanium' => '#8f8b84',
        'titan' => '#8f8b84',
        'gray' => '#7a7f86',
        'grey' => '#7a7f86',
        'space gray' => '#5c5f66',
        'space grey' => '#5c5f66',
        'graphite' => '#4a4d52',
        'slate' => '#5b6570',
        'fog' => '#c5c8ce',
        'blue' => '#3b6ea8',
        'deep blue' => '#32374a',
        'navy' => '#1f3a63',
        'orient blue' => '#2a4f8f',
        'indigo' => '#3f4a8a',
        'light blue' => '#8bb7d9',
        'sky blue' => '#8fb4d6',
        'mist blue' => '#8aa7c4',
        'midnight blue' => '#1f3a63',
        'icy blue' => '#9ec7e6',
        'icyblue' => '#9ec7e6',
        'ice blue' => '#9ec7e6',
        'iceblue' => '#9ec7e6',
        'blue surf' => '#5b9bb8',
        'cyan' => '#4db7c7',
        'green' => '#3f7a4e',
        'sporting green' => '#3a6b48',
        'forest' => '#2f5b3a',
        'deep forest' => '#24462e',
        'mint' => '#8fbfa5',
        'mint green' => '#7fbf9a',
        'olive' => '#6f7a45',
        'martini olive' => '#6a7348',
        'sage' => '#8f9b7a',
        'sage mist' => '#9aab9a',
        'gray green' => '#6a7f6e',
        'grey green' => '#6a7f6e',
        'graygreen' => '#6a7f6e',
        'lemongrass' => '#c5c99a',
        'mountain view' => '#5f6b58',
        'red' => '#c0392b',
        'passion red' => '#b8322f',
        'burgundy' => '#6e2432',
        'coffee brown' => '#6b4a3a',
        'coffee' => '#6b4a3a',
        'maroon' => '#6b2b36',
        'cabernet' => '#6e2432',
        'cabernet red' => '#6e2432',
        'zinfandel' => '#7a2f45',
        'berry' => '#8b3a5c',
        'pink' => '#e39ab5',
        'pink gold' => '#e0c2b4',
        'soft pink' => '#e7b7c8',
        'rose' => '#d9899a',
        'rose gold' => '#c9a07a',
        'purple' => '#6d5a9c',
        'violet' => '#6a4c93',
        'ultra violet' => '#5c4a8a',
        'light violet' => '#b7a7d9',
        'cobalt violet' => '#8a7aaf',
        'lavender' => '#b7a7d9',
        'lilac' => '#c5a6d4',
        'orange' => '#e57a35',
        'cosmic orange' => '#f77e2d',
        'canyon orange' => '#e36a2f',
        'coral' => '#e07a5f',
        'gold' => '#c6a15b',
        'golden hour' => '#d4a85a',
        'yellow' => '#e2c35a',
        'canary yellow' => '#e6d25a',
        'lemon yellow' => '#e6d25a',
        'bronze' => '#8c6a3f',
        'copper' => '#b87333',
        'brown' => '#6b4f3a',
        'cocoa' => '#6b4a3a',
        'chicory coffee' => '#5a3f32',
        'umber' => '#5c4033',
        'tundra umber' => '#5c4033',
        'sand' => '#cbb89a',
        'sand beige' => '#d2c3a8',
        'sandalwood brown' => '#8b6b4f',
        'sand storm' => '#c4a882',
        'dune glow' => '#d8c09a',
        'tea' => '#b7a87a',
        'moonstone' => '#9bb8b0',
        'jade' => '#5f9e78',
        'glacier' => '#d8e4ea',
        'polar glacier' => '#d8e4ea',
    ];
}

/**
 * Approximate CSS hex for a device color label (used by color swatches).
 * Never invent random hash colors — unknowns fall back to neutral gray.
 */
function color_swatch_hex(string $label): string
{
    $raw = strtolower(trim($label));
    $key = normalize_color_label($label);
    $map = color_swatch_map();

    foreach ([$key, $raw] as $candidate) {
        if ($candidate !== '' && isset($map[$candidate])) {
            return $map[$candidate];
        }
    }

    $darkTokens = ['black', 'midnight', 'space black', 'jet black', 'phantom black', 'obsidian', 'carbon', 'silhouette', 'dark knight'];
    $hasHue = (bool) preg_match(
        '/\b(blue|green|red|pink|purple|violet|orange|yellow|gold|navy|lilac|mint|sage|lavender|coral|cyan|rose|indigo|berry|zinfandel)\b/',
        $key
    );
    $hasBlackWord = (bool) preg_match('/\bblack\b/', $key);

    $names = array_keys($map);
    usort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
    foreach ($names as $name) {
        if (!preg_match('/\b' . preg_quote($name, '/') . '\b/', $key)) {
            continue;
        }
        // Don't paint Midnight Blue / Phantom Navy as a black swatch.
        if ($hasHue && !$hasBlackWord && in_array($name, $darkTokens, true)) {
            continue;
        }
        return $map[$name];
    }

    // Keyword heuristics for fancy marketing names (never hash — hashes looked like red/green noise).
    if (preg_match('/\b(noir|shadow|phantom|onyx|eclipse)\b/', $key)) {
        return '#1a1a1a';
    }
    if (preg_match('/\b(snow|porcelain|ceramic|cloud|frost|starlight)\b/', $key)) {
        return '#f0ebe3';
    }
    if (preg_match('/\b(sand|dune|beige|champagne|desert)\b/', $key)) {
        return '#d2c3a8';
    }
    if (preg_match('/\b(coffee|mocha|espresso|cocoa|umber|brown)\b/', $key)) {
        return '#6b4a3a';
    }
    if (preg_match('/\b(wine|cabernet|bordeaux|crimson|scarlet)\b/', $key)) {
        return '#6e2432';
    }
    return '#9aa0a6';
}

/**
 * Whether a hero-photo finish family is a reasonable match for a catalog color family.
 */
function color_families_compatible(string $photoFamily, string $labelFamily): bool
{
    if ($photoFamily === $labelFamily) {
        return true;
    }
    $soft = [
        'cyan' => ['blue'],
        'blue' => ['cyan'],
        'orange' => ['yellow'],
        'yellow' => ['orange'],
        'red' => ['pink'],
        'pink' => ['red', 'purple'],
        'purple' => ['pink'],
        'silver' => ['white', 'black'],
        'white' => ['silver'],
        'black' => ['silver'],
    ];
    return in_array($labelFamily, $soft[$photoFamily] ?? [], true);
}

/**
 * How to tint the hero photo for a selected color when no per-color image exists.
 *
 * @param string|null $baseFamily Dominant family of the wash-base photo (PhotoClean), if known.
 */
function color_wash_mode(string $label, string $hex, ?string $baseFamily = null): string
{
    $key = normalize_color_label($label);
    $labelFamily = color_label_family($label);
    $conflicts = $baseFamily !== null
        && $baseFamily !== ''
        && !color_families_compatible($baseFamily, $labelFamily);

    // Only real black finishes get the dark wash — never invent a black look for
    // Midnight Blue, Phantom Navy, random dark hexes, etc.
    if (preg_match('/\bblack\b/', $key)
        || preg_match('/\b(obsidian|jet\s*black|space\s*black|phantom\s*black|carbon|silhouette|dark\s*knight)\b/', $key)
        || preg_match('/^midnight$/', $key)
    ) {
        // Multiplying a Cabernet/red still just looks like dark red. Ink retones it.
        return $conflicts ? 'ink' : 'dark';
    }
    if (preg_match('/\b(white|ivory|cream|pearl|snow|porcelain|starlight|frost)\b/', $key)) {
        // Soft-light / color-blend cannot lift a vivid red body into white.
        return $conflicts ? 'bleach' : 'light';
    }
    if (preg_match('/\b(silver|titanium|titan|gray|grey|slate|natural|shadow|graphite|charcoal|charkoal|fog)\b/', $key)) {
        return $conflicts ? 'recolor' : 'metal';
    }
    $hex = ltrim($hex, '#');
    if (strlen($hex) === 6 && ctype_xdigit($hex)) {
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        if ($max - $min < 18) {
            // Neutral unknown tones stay metal/light — never auto-promote to black.
            return $max > 200 ? ($conflicts ? 'recolor' : 'light') : 'metal';
        }
    }
    // Hue-blend on a conflicting base (e.g. red leak photo → Blue) looks wrong.
    return $conflicts ? 'recolor' : 'color';
}

/**
 * Map a color label to the same coarse family used by PhotoClean::dominantFamily().
 */
function color_label_family(string $label): string
{
    $key = normalize_color_label($label);
    if (preg_match('/\bblack\b|\bobsidian\b|\bgraphite\b|\bcharcoal\b|\bcharkoal\b|\bnoir\b|\bcarbon\b|\bsilhouette\b/', $key)) {
        return 'black';
    }
    if (preg_match('/\b(white|ivory|cream|pearl|snow|porcelain|starlight|frost)\b/', $key)) {
        return 'white';
    }
    if (preg_match('/\b(green|mint|sage|olive|jade|forest|lemongrass)\b/', $key)) {
        return 'green';
    }
    if (preg_match('/\b(silver|titanium|titan|gray|grey|slate|natural|shadow|steel|fog)\b/', $key)) {
        return 'silver';
    }
    if (preg_match('/\b(orange|copper|bronze|amber|coral|cocoa|umber|sand|coffee|mocha|espresso|brown)\b/', $key)) {
        return 'orange';
    }
    if (preg_match('/\b(yellow|gold)\b/', $key)) {
        return 'yellow';
    }
    if (preg_match('/\b(cyan|teal|icy|ice)\b/', $key)) {
        return 'cyan';
    }
    if (preg_match('/\b(blue|navy|azure|indigo|cobalt(?!\s*violet))\b/', $key)) {
        return 'blue';
    }
    if (preg_match('/\b(purple|violet|lavender|lilac|ultraviolet)\b/', $key)) {
        return 'purple';
    }
    if (preg_match('/\b(pink|rose|magenta|peony|berry)\b/', $key)) {
        return 'pink';
    }
    if (preg_match('/\b(red|burgundy|maroon|crimson|cabernet|zinfandel)\b/', $key)) {
        return 'red';
    }
    // Fall back to swatch hue family.
    $hex = ltrim(color_swatch_hex($label), '#');
    if (strlen($hex) === 6 && ctype_xdigit($hex)) {
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;
        if ($max > 0 && ($delta / $max) < 0.14) {
            $light = ($max + $min) / 2;
            return $light > 200 ? 'white' : ($light < 78 ? 'black' : 'silver');
        }
        if ($delta < 1) {
            return 'silver';
        }
        if ($max === $r) {
            $hue = 60 * fmod((($g - $b) / $delta), 6);
        } elseif ($max === $g) {
            $hue = 60 * ((($b - $r) / $delta) + 2);
        } else {
            $hue = 60 * ((($r - $g) / $delta) + 4);
        }
        if ($hue < 0) {
            $hue += 360;
        }
        if ($hue < 18 || $hue >= 345) {
            return 'red';
        }
        if ($hue < 45) {
            return 'orange';
        }
        if ($hue < 70) {
            return 'yellow';
        }
        if ($hue < 160) {
            return 'green';
        }
        if ($hue < 200) {
            return 'cyan';
        }
        if ($hue < 255) {
            return 'blue';
        }
        if ($hue < 295) {
            return 'purple';
        }
        return 'pink';
    }
    return 'silver';
}

/**
 * Put the finish that matches the hero photo first so it stays untinted.
 *
 * @param list<array{label:string,hex:string,image:string}> $colorOptions
 * @return list<array{label:string,hex:string,image:string}>
 */
function align_color_options_to_hero(array $colorOptions, string $heroSourceUrl): array
{
    if (count($colorOptions) < 2 || $heroSourceUrl === '') {
        return $colorOptions;
    }
    $family = \App\Services\PhotoClean::dominantFamily($heroSourceUrl);
    if ($family === null) {
        return $colorOptions;
    }
    $bestIndex = null;
    $bestScore = -1;
    foreach ($colorOptions as $index => $option) {
        $labelFamily = color_label_family((string) ($option['label'] ?? ''));
        $score = 0;
        if ($labelFamily === $family) {
            $score = 100;
        } elseif (
            ($family === 'cyan' && $labelFamily === 'blue')
            || ($family === 'blue' && $labelFamily === 'cyan')
            || ($family === 'orange' && $labelFamily === 'yellow')
            || ($family === 'yellow' && $labelFamily === 'orange')
            || ($family === 'red' && $labelFamily === 'orange')
            || ($family === 'pink' && $labelFamily === 'purple')
            || ($family === 'silver' && in_array($labelFamily, ['white', 'black'], true))
            || ($family === 'white' && $labelFamily === 'silver')
            || ($family === 'black' && $labelFamily === 'silver')
        ) {
            $score = 40;
        }
        if ($score > $bestScore) {
            $bestScore = $score;
            $bestIndex = $index;
        }
    }
    if ($bestIndex === null || $bestIndex === 0 || $bestScore < 40) {
        return $colorOptions;
    }
    $match = $colorOptions[$bestIndex];
    unset($colorOptions[$bestIndex]);
    return array_values(array_merge([$match], $colorOptions));
}

/**
 * Find an official finish still for a color label from ColorPhotos::finishImages().
 *
 * @param array<string, string> $finishMap
 */
function lookup_finish_image(array $finishMap, string $label): string
{
    if ($finishMap === []) {
        return '';
    }
    $key = strtolower(trim($label));
    if (isset($finishMap[$key])) {
        $url = $finishMap[$key];
        return finish_still_looks_usable($url) ? $url : '';
    }
    // Token variants: "Mist Blue" ↔ "mistblue", "Space Black" ↔ "space black"
    $compact = preg_replace('/\s+/', '', $key) ?? $key;
    $bestUrl = '';
    $bestScore = 0;
    // Short labels like "black"/"white" must not fuzzy-match unrelated tokens or swatches.
    $exactOnly = strlen($compact) <= 5;
    foreach ($finishMap as $name => $url) {
        $nameCompact = preg_replace('/\s+/', '', $name) ?? $name;
        if ($name === $key || $nameCompact === $compact) {
            return finish_still_looks_usable($url) ? $url : '';
        }
        if ($exactOnly) {
            continue;
        }
        $score = 0;
        if ($name === 'awesome ' . $key || (str_starts_with($name, 'awesome ') && substr($name, 8) === $key)) {
            $score = 90;
        } elseif (str_ends_with($name, ' ' . $key) || str_ends_with($key, ' ' . $name)) {
            $score = 80;
        } elseif (str_contains($name, $key) && strlen($key) >= 5) {
            $score = 50;
        } elseif (str_contains($key, $name) && strlen($name) >= 5) {
            $score = 40;
        }
        if ($score > $bestScore && finish_still_looks_usable($url)) {
            $bestScore = $score;
            $bestUrl = $url;
        }
        // Samsung titanium aliases: "Titanium Black" ↔ "Titanium Jetblack"
        if ($score < 70) {
            $aliasScore = 0;
            if (
                preg_match('/\btitanium\b/', $key) && preg_match('/\btitanium\b/', $name)
                && (
                    (str_contains($compact, 'black') && str_contains($nameCompact, 'black'))
                    || (str_contains($compact, 'silver') && str_contains($nameCompact, 'silver') && !str_contains($compact, 'white') && !str_contains($nameCompact, 'white'))
                    || (str_contains($compact, 'white') && str_contains($nameCompact, 'white'))
                    || (str_contains($compact, 'gray') && (str_contains($nameCompact, 'gray') || str_contains($nameCompact, 'grey')))
                    || (str_contains($compact, 'grey') && (str_contains($nameCompact, 'gray') || str_contains($nameCompact, 'grey')))
                    || (str_contains($compact, 'jade') && str_contains($nameCompact, 'jade'))
                    || (str_contains($compact, 'pink') && str_contains($nameCompact, 'pink'))
                    || (str_contains($compact, 'icy') && str_contains($nameCompact, 'icy'))
                )
            ) {
                $aliasScore = 75;
            }
            if ($aliasScore > $bestScore && finish_still_looks_usable($url)) {
                $bestScore = $aliasScore;
                $bestUrl = $url;
            }
        }
    }
    return $bestUrl;
}

/**
 * Reject color chips / icons that would upscale into a huge pixelated "black dot".
 */
function finish_still_looks_usable(string $url): bool
{
    $u = strtolower(trim($url));
    if ($u === '') {
        return false;
    }
    if (preg_match('#(swatch|colorchip|color-chip|favicon|icon[_-]|/nav/|sprite|1x1|pixel\.gif)#i', $u)) {
        return false;
    }
    if (\App\Services\ColorStills::isStillUrl($url)) {
        return true;
    }
    // Tiny path segments / obvious non-product assets.
    if (preg_match('/\/(ico|icons|emoji|badge|dot)s?\//i', $u)) {
        return false;
    }
    return true;
}

/**
 * Pick a manufacturer still to tint when a listed color has no official photo.
 * Prefer neutral finishes so the wash reads clearly.
 *
 * @param array<string, string> $finishMap
 */
function official_finish_wash_base(array $finishMap): string
{
    if ($finishMap === []) {
        return '';
    }
    $preferred = ['silver', 'gray', 'grey', 'white', 'natural', 'titanium'];
    foreach ($preferred as $needle) {
        foreach ($finishMap as $name => $url) {
            if (str_contains($name, $needle)) {
                return device_photo_url($url);
            }
        }
    }
    $first = reset($finishMap);
    return is_string($first) ? device_photo_url($first) : '';
}

/**
 * Active region pricing bootstrap (rates + CEIR config).
 *
 * @return array<string, mixed>
 */
function pricing_bootstrap(): array
{
    return \App\Services\Pricing::bootstrap();
}

/**
 * Structured region price for a catalog USD amount.
 *
 * @param array<string, mixed>|null $device
 * @return array<string, mixed>
 */
function device_price(mixed $usd, ?array $device = null): array
{
    return \App\Services\Pricing::formatDevicePrice($usd, null, $device);
}

/**
 * Prefer the multi-color lineup shot (all finishes in one frame).
 *
 * @param list<array<string,mixed>> $photos
 */
function device_color_lineup_photo_url(?string $primary, array $photos = []): string
{
    return device_pick_photo($primary, $photos, 'lineup');
}

/**
 * True when a URL is likely an all-colors lineup (not a single finish still).
 */
function device_url_looks_like_color_lineup(string $url): bool
{
    $u = strtolower(trim($url));
    if ($u === '') {
        return false;
    }
    if (preg_match('/(lineup|all-?colou?rs|color-family|finishes-row)/i', $u)) {
        return true;
    }
    // GSMArena often parks the multi-phone color row at *-2.jpg specifically.
    // Higher indices (e.g. -11) are usually alternate single-device angles.
    return (bool) preg_match('#/vv/pics/[^?]+\-2\.(jpe?g|png|webp)(\?|$)#', $u);
}

/**
 * Prefer a single-device product shot (for swappable finish heroes).
 *
 * @param list<array<string,mixed>> $photos
 */
function device_single_product_photo_url(?string $primary, array $photos = []): string
{
    return device_pick_photo($primary, $photos, 'single');
}

/**
 * @param list<array<string,mixed>> $photos
 * @param 'lineup'|'single' $mode
 */
function device_pick_photo(?string $primary, array $photos, string $mode): string
{
    $candidates = [];
    if (is_string($primary) && $primary !== '') {
        $candidates[] = $primary;
    }
    foreach ($photos as $photo) {
        if (!is_array($photo)) {
            continue;
        }
        $url = (string) ($photo['url'] ?? '');
        if ($url !== '') {
            $candidates[] = $url;
        }
    }
    $candidates = array_values(array_unique(array_filter(
        $candidates,
        static fn (string $url): bool => !photo_url_has_source_watermark($url)
    )));
    if ($candidates === []) {
        return is_string($primary) && $primary !== '' ? $primary : '';
    }

    $score = static function (string $url) use ($mode): int {
        $u = strtolower($url);
        $score = 0;
        if (str_contains($u, '/vv/pics/')) {
            $score += 40;
            if (preg_match('/-([0-9]+)\.(jpe?g|png|webp)(\?|$)/', $u, $m)) {
                $n = (int) $m[1];
                if ($mode === 'lineup') {
                    // Only *-2 is a strong lineup signal; higher indices are often angles.
                    $score += $n === 2 ? 80 : ($n === 1 ? 10 : 5);
                } else {
                    $score += $n <= 1 ? 40 : ($n === 2 ? -40 : -10);
                }
            }
        }
        if (preg_match('/(lineup|colors?|all-colou?rs|family)/i', $u)) {
            $score += $mode === 'lineup' ? 50 : -80;
        }
        if (str_contains($u, '/vv/bigpic/')) {
            $score += $mode === 'single' ? 70 : 15;
        }
        if (str_contains($u, 'lifestyle') || str_contains($u, '/reviews/')) {
            $score -= 40;
        }
        if (photo_url_has_source_watermark($url)) {
            $score -= 200;
        }
        return $score;
    };

    usort($candidates, static function (string $a, string $b) use ($score): int {
        return $score($b) <=> $score($a);
    });
    return $candidates[0];
}

/**
 * Prefer lineup when finishes aren't individually swappable; otherwise a single-device shot.
 *
 * @param list<array<string,mixed>> $photos
 */
function device_hero_photo_url(?string $primary, array $photos = []): string
{
    return device_color_lineup_photo_url($primary, $photos);
}

/**
 * Card / compare / recommend thumbnail — one device, not a color lineup.
 *
 * @param list<array<string,mixed>> $photos
 */
function device_card_photo_url(?string $primary, array $photos = []): string
{
    $single = device_single_product_photo_url($primary, $photos);
    if ($single !== '' && !device_url_looks_like_color_lineup($single)) {
        return $single;
    }
    if (is_string($primary) && $primary !== '' && !device_url_looks_like_color_lineup($primary)) {
        return $primary;
    }
    return $single !== '' ? $single : (string) ($primary ?? '');
}

/**
 * True when a photo URL is known to come from (or embed) a third-party source watermark.
 */
function photo_url_has_source_watermark(string $url): bool
{
    $u = strtolower($url);
    return (bool) preg_match(
        '/ytechb|smartprix|91mobiles|pricebaba|gadget\.?360|beebom|digit\.in|phonearena-wm|watermark/i',
        $u
    );
}
