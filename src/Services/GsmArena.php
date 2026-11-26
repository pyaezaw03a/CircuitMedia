<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class GsmArena
{
    public const BRAND_PAGE_SIZE = 50;
    private const DEFAULT_BASE = 'https://mobile-specs-api-sandy.vercel.app';
    private const BRAND_ALIASES = [
        'galaxy' => 'samsung', 'pixel' => 'google', 'iphone' => 'apple', 'ipad' => 'apple',
        'rog' => 'asus', 'zenfone' => 'asus', 'find' => 'oppo', 'reno' => 'oppo',
        'redmi' => 'xiaomi', 'poco' => 'xiaomi', 'mi' => 'xiaomi', 'moto' => 'motorola',
        'iqoo' => 'vivo',
    ];

    /** @var array<string, array{expires:int,value:mixed}> */
    private static array $memoryCache = [];

    public static function listGsmBrands(): array
    {
        return self::cached('brands', 1800, static function (): array {
            $payload = self::request('/brands');
            $data = self::record($payload['data'] ?? null);
            $brands = [];
            foreach ($data as $name => $value) {
                $entry = self::record($value);
                $slug = self::text($entry['brand_slug'] ?? null);
                if ($slug === '') {
                    continue;
                }
                $brands[] = [
                    'name' => (string) $name,
                    'brandId' => (int) ($entry['brand_id'] ?? 0),
                    'brandSlug' => $slug,
                    'deviceCount' => (int) ($entry['device_count'] ?? 0),
                    'detailUrl' => self::text($entry['detail_url'] ?? null) ?: '/brands/' . $slug,
                ];
            }
            usort($brands, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
            return $brands;
        });
    }

    public static function listGsmBrandDevices(string $brandSlug, int $page = 1): array
    {
        $page = max(1, $page);
        $key = 'brand:' . strtolower($brandSlug) . ':' . $page;
        return self::cached($key, 600, static function () use ($brandSlug, $page): array {
            $brand = self::findGsmBrand($brandSlug);
            $resolvedSlug = (string) ($brand['brandSlug'] ?? $brandSlug);
            $brandName = (string) ($brand['name'] ?? self::brandFromSlug($resolvedSlug));
            $payload = self::request('/brands/' . rawurlencode(self::brandPageSlug($resolvedSlug, $page)));
            $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $devices = [];
            foreach ($rows as $row) {
                $item = self::normalizeListItem($row, $brandName);
                if ($item !== null) {
                    $devices[] = $item;
                }
            }
            return [
                'devices' => $devices,
                'page' => $page,
                'pageSize' => self::BRAND_PAGE_SIZE,
                'hasNext' => count($devices) >= self::BRAND_PAGE_SIZE,
            ];
        });
    }

    public static function searchGsmDevices(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        return self::cached('search:' . strtolower($query), 300, static function () use ($query): array {
            $tokens = self::searchTokens($query);
            $devices = self::rawSearch($query);
            if ($devices === [] && count($tokens) > 1) {
                $devices = array_values(array_filter(
                    self::rawSearch($tokens[0]),
                    static fn (array $item): bool => self::matchesTokens($item, $tokens)
                ));
            }
            if ($devices === []) {
                $match = self::matchBrand($query);
                if ($match !== null) {
                    $devices = self::searchBrandCatalog($match['brand'], $match['remainder']);
                }
            }
            // Specs API search often lags GSMArena homepage - match latest slugs by tokens.
            if ($devices === []) {
                $devices = self::searchLatestSlugFallback($query, $tokens);
            }
            // Direct GSMArena URL / slug paste.
            $direct = CatalogSync::normalizeSlug($query);
            if ($direct !== '' && preg_match('/-\d{3,5}$/', $direct)) {
                try {
                    $detail = self::getGsmDevice($direct);
                    $devices[] = [
                        'name' => (string) ($detail['name'] ?? $direct),
                        'brand' => (string) ($detail['brand'] ?? self::brandFromSlug($direct)),
                        'slug' => $direct,
                        'category' => (string) ($detail['category'] ?? 'phone'),
                        'image' => $detail['image'] ?? null,
                    ];
                    Catalog::upsertSeed($detail);
                } catch (\Throwable) {
                    // ignore
                }
            }
            return self::dedupe($devices);
        });
    }

    /**
     * @param list<string> $tokens
     * @return list<array<string, mixed>>
     */
    private static function searchLatestSlugFallback(string $query, array $tokens): array
    {
        $needle = strtolower(preg_replace('/[^a-z0-9]+/i', ' ', $query) ?? $query);
        $hits = [];
        try {
            foreach (CatalogSync::discoverLatestSlugs() as $slug) {
                $slugNorm = str_replace(['_', '-'], ' ', $slug);
                $slugNorm = preg_replace('/\s+\d{3,5}$/', '', $slugNorm) ?? $slugNorm;
                if ($needle !== '' && str_contains($slugNorm, trim($needle))) {
                    $hits[] = $slug;
                    continue;
                }
                if ($tokens === []) {
                    continue;
                }
                $ok = true;
                foreach ($tokens as $token) {
                    if ($token === '' || !str_contains($slugNorm, $token)) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) {
                    $hits[] = $slug;
                }
            }
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach (array_slice($hits, 0, 8) as $slug) {
            try {
                $detail = self::getGsmDevice($slug);
                Catalog::upsertSeed($detail);
                $out[] = [
                    'name' => (string) ($detail['name'] ?? $slug),
                    'brand' => (string) ($detail['brand'] ?? self::brandFromSlug($slug)),
                    'slug' => $slug,
                    'category' => (string) ($detail['category'] ?? 'phone'),
                    'image' => $detail['image'] ?? null,
                ];
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }

    public static function topGsmByInterest(): array
    {
        return self::topList('/top-by-interest', 'top-interest');
    }

    public static function topGsmByFans(): array
    {
        return self::topList('/top-by-fans', 'top-fans');
    }

    public static function getGsmDevice(string $slug): array
    {
        $slug = trim($slug);
        if ($slug === '') {
            throw new RuntimeException('Missing device slug', 400);
        }
        $device = self::cached('detail:' . strtolower($slug), 3600, static function () use ($slug): array {
            $device = self::normalizeGsmDetail(
                $slug,
                self::brandFromSlug($slug),
                null,
                self::request('/' . rawurlencode($slug))
            );
            if (($device['specifications'] ?? []) === []) {
                throw new RuntimeException("No specifications returned for {$slug}", 404);
            }
            return $device;
        });
        return self::repairDeviceIdentity(is_array($device) ? $device : [], $slug);
    }

    /** @return array<string, mixed>|null */
    public static function peekCachedDetail(string $slug): ?array
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return null;
        }
        $cached = self::readCache('detail:' . $slug, 3600);
        return is_array($cached) ? self::repairDeviceIdentity($cached, $slug) : null;
    }

    /**
     * Resolve full GSMArena detail records for many slugs (cache + parallel fetch).
     *
     * @param list<string> $slugs
     * @return array<string, array<string, mixed>> lowercase slug => normalized detail seed
     */
    public static function fetchDeviceDetails(array $slugs): array
    {
        $unique = [];
        foreach ($slugs as $slug) {
            $slug = strtolower(trim((string) $slug));
            if ($slug !== '') {
                $unique[$slug] = true;
            }
        }
        $wanted = array_keys($unique);
        if ($wanted === []) {
            return [];
        }

        $found = [];
        $missing = [];
        foreach ($wanted as $slug) {
            $cached = self::peekCachedDetail($slug);
            if (is_array($cached) && ($cached['specifications'] ?? []) !== []) {
                $found[$slug] = $cached;
                continue;
            }
            $missing[] = $slug;
        }

        if ($missing === []) {
            return $found;
        }

        @set_time_limit(90);
        $base = rtrim((string) \app_config('env.specs_api_url', self::DEFAULT_BASE), '/');
        $chunkSize = 6;
        foreach (array_chunk($missing, $chunkSize) as $chunk) {
            $multi = curl_multi_init();
            if ($multi === false) {
                break;
            }
            /** @var array<int, array{slug:string, handle:\CurlHandle}> $handles */
            $handles = [];
            foreach ($chunk as $slug) {
                $curl = curl_init($base . '/' . rawurlencode($slug));
                if ($curl === false) {
                    continue;
                }
                curl_setopt_array($curl, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_TIMEOUT => 10,
                    CURLOPT_HTTPHEADER => [
                        'Accept: application/json',
                        'User-Agent: CircuitMedia/2.0 (+https://circuit-media.com)',
                    ],
                ]);
                curl_multi_add_handle($multi, $curl);
                $handles[] = ['slug' => $slug, 'handle' => $curl];
            }

            $running = null;
            do {
                $status = curl_multi_exec($multi, $running);
                if ($running) {
                    curl_multi_select($multi, 1.0);
                }
            } while ($running && $status === CURLM_OK);

            foreach ($handles as $entry) {
                $slug = $entry['slug'];
                $curl = $entry['handle'];
                $body = curl_multi_getcontent($curl);
                $http = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                curl_multi_remove_handle($multi, $curl);
                curl_close($curl);
                if (!is_string($body) || $http < 200 || $http >= 300) {
                    continue;
                }
                $payload = json_decode($body, true);
                if (!is_array($payload) || ($payload['status'] ?? true) === false) {
                    continue;
                }
                try {
                    $device = self::normalizeGsmDetail($slug, self::brandFromSlug($slug), null, $payload);
                } catch (\Throwable) {
                    continue;
                }
                if (($device['specifications'] ?? []) === []) {
                    continue;
                }
                $found[$slug] = $device;
                self::writeCache('detail:' . $slug, $device, 3600);
                $url = self::text($device['imageUrl'] ?? null) ?: self::text($device['thumbUrl'] ?? null);
                if ($url === '' && is_array($device['deviceImages'][0] ?? null)) {
                    $url = self::text($device['deviceImages'][0]['url'] ?? null);
                }
                if ($url !== '') {
                    self::writeCache('image:' . $slug, ['url' => $url], 86400);
                }
            }
            curl_multi_close($multi);
        }

        return $found;
    }

    /**
     * Resolve catalog thumbnail URLs for many GSMArena slugs (cache + parallel fetch).
     *
     * @param list<string> $slugs
     * @return array<string, string> lowercase slug => https image URL
     */
    public static function fetchDeviceImageUrls(array $slugs): array
    {
        $details = self::fetchDeviceDetails($slugs);
        $found = [];
        foreach ($details as $slug => $device) {
            $url = self::text($device['imageUrl'] ?? null) ?: self::text($device['thumbUrl'] ?? null);
            if ($url === '' && is_array($device['deviceImages'][0] ?? null)) {
                $url = self::text($device['deviceImages'][0]['url'] ?? null);
            }
            if ($url !== '') {
                $found[$slug] = $url;
            }
        }

        // Preserve previous behavior for image-only cache hits without full detail.
        foreach ($slugs as $slug) {
            $slug = strtolower(trim((string) $slug));
            if ($slug === '' || isset($found[$slug])) {
                continue;
            }
            $cached = self::readCache('image:' . $slug, 86400);
            if (is_array($cached) && is_string($cached['url'] ?? null) && $cached['url'] !== '') {
                $found[$slug] = $cached['url'];
            }
        }

        return $found;
    }

    public static function findGsmBrand(string $nameOrSlug): ?array
    {
        $needle = strtolower(trim($nameOrSlug));
        foreach (self::listGsmBrands() as $brand) {
            $name = strtolower((string) $brand['name']);
            $slug = strtolower((string) $brand['brandSlug']);
            if ($name === $needle || $slug === $needle || str_starts_with($slug, $needle . '-phones-')) {
                return $brand;
            }
        }
        return null;
    }

    public static function detectCategory(string $name, string $slug = ''): string
    {
        $haystack = strtolower($name . ' ' . $slug);
        if (preg_match('/\b(watch|band|fit\d|fit|fit2|loop)\b|smartwatch|_watch|_band|_fit/', $haystack)) {
            return 'watch';
        }
        if (preg_match('/\bipad|matepad|\btab\b|_tab_|\bpad\b|_pad|tablet|pad_\d|pad\s/', $haystack)) {
            return 'tablet';
        }
        return 'phone';
    }

    public static function brandFromSlug(string $deviceSlug): string
    {
        $slug = strtolower(trim(str_replace('_', '-', $deviceSlug)));
        $slug = preg_replace('/\.(php|html?)$/', '', $slug) ?? $slug;
        $first = explode('-', $slug)[0] ?: 'unknown';
        $known = [
            'apple' => 'Apple',
            'samsung' => 'Samsung',
            'oneplus' => 'OnePlus',
            'google' => 'Google',
            'xiaomi' => 'Xiaomi',
            'huawei' => 'Huawei',
            'sony' => 'Sony',
            'motorola' => 'Motorola',
            'nokia' => 'Nokia',
            'asus' => 'Asus',
            'realme' => 'Realme',
            'oppo' => 'Oppo',
            'vivo' => 'Vivo',
            'honor' => 'Honor',
            'nothing' => 'Nothing',
            'tecno' => 'Tecno',
            'infinix' => 'Infinix',
            'zte' => 'ZTE',
            'lg' => 'LG',
            'htc' => 'HTC',
            'lenovo' => 'Lenovo',
            'microsoft' => 'Microsoft',
            'blackberry' => 'BlackBerry',
            'fairphone' => 'Fairphone',
            'cmf' => 'CMF',
        ];
        return $known[$first] ?? ucfirst($first);
    }

    /** True when a label looks like a GSMArena device slug, not a human name. */
    public static function looksLikeDeviceSlug(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return false;
        }
        $lower = strtolower($value);
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)+-\d{2,}$/', $lower)) {
            return true;
        }
        // Brand mistakenly set to full slug without relying on trailing id
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+){3,}$/', $lower) && !preg_match('/\s/', $value)) {
            return true;
        }
        return false;
    }

    /**
     * Repair brand/name when older caches stored the raw slug as the brand.
     *
     * @param array<string, mixed> $device
     * @return array<string, mixed>
     */
    public static function repairDeviceIdentity(array $device, string $slug = ''): array
    {
        $slug = strtolower(trim($slug !== '' ? $slug : (string) ($device['slug'] ?? '')));
        $brand = trim((string) ($device['brand'] ?? ''));
        $name = trim((string) ($device['name'] ?? ''));

        if ($slug !== '' && (self::looksLikeDeviceSlug($brand) || strcasecmp($brand, $slug) === 0)) {
            $brand = self::brandFromSlug($slug);
            $device['brand'] = $brand;
        }

        // Strip leading slug tokens from the display name.
        if ($slug !== '' && $name !== '') {
            $name = preg_replace('/^' . preg_quote($slug, '/') . '\s+/i', '', $name) ?? $name;
            $name = preg_replace('/^' . preg_quote(str_replace('-', ' ', $slug), '/') . '\s+/i', '', $name) ?? $name;
        }
        if (self::looksLikeDeviceSlug($name)) {
            $name = '';
        }
        // Drop a leading brand-slug fragment like "Apple-iphone-18-pro-max-14716 "
        $name = preg_replace('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+\-\d{2,}\s+/', '', $name) ?? $name;
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);

        if ($name === '' && $brand !== '' && $slug !== '') {
            // Humanize slug after brand token: apple-iphone-18-pro-max-14716 → iPhone 18 Pro Max
            $rest = preg_replace('/^' . preg_quote(strtolower(explode('-', str_replace('_', '-', $slug))[0]), '/') . '-?/i', '', $slug) ?? $slug;
            $rest = preg_replace('/-\d{2,}$/', '', $rest) ?? $rest;
            $parts = array_values(array_filter(explode('-', $rest)));
            $parts = array_map(static function (string $p): string {
                $lower = strtolower($p);
                if (in_array($lower, ['iphone', 'ipad', 'ipod', 'watch'], true)) {
                    return 'i' . ucfirst(substr($p, 1));
                }
                if (in_array($lower, ['pro', 'max', 'plus', 'ultra', 'mini', 'lite', 'fe', 'se'], true)) {
                    return ucfirst($lower);
                }
                return ctype_digit($p) ? $p : ucfirst($lower);
            }, $parts);
            $name = trim($brand . ' ' . implode(' ', $parts));
        }

        if ($name !== '' && $brand !== '' && !str_starts_with(strtolower($name), strtolower($brand))) {
            $name = trim($brand . ' ' . $name);
        }
        if ($name !== '') {
            $device['name'] = $name;
        }
        if ($brand !== '') {
            $device['brand'] = $brand;
        }
        return $device;
    }

    public static function totalGsmDeviceCount(array $brands): int
    {
        return array_reduce($brands, static fn (int $sum, array $brand): int =>
            $sum + (int) ($brand['deviceCount'] ?? 0), 0);
    }

    public static function normalizeGsmDetail(
        string $slug,
        string $brandName,
        ?array $listHint,
        mixed $detail
    ): array {
        $raw = self::record($detail);
        $rawData = self::record($raw['data'] ?? null);
        $source = $rawData !== [] ? $rawData : $raw;
        $name = self::text($source['model'] ?? null)
            ?: self::text($source['name'] ?? null)
            ?: (string) ($listHint['name'] ?? '');
        $brand = $brandName ?: self::text($source['brand'] ?? null) ?: self::brandFromSlug($slug);
        if (self::looksLikeDeviceSlug($brand)) {
            $brand = self::brandFromSlug($slug);
        }
        if (self::looksLikeDeviceSlug($name) || $name === '') {
            $name = (string) ($listHint['name'] ?? '');
        }
        // Never prefix the human title with the raw GSMArena slug.
        if ($slug !== '' && str_starts_with(strtolower($name), strtolower($slug))) {
            $name = trim(substr($name, strlen($slug)));
        }
        $name = preg_replace('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+\-\d{2,}\s+/', '', $name) ?? $name;
        $name = trim($name);
        if ($name === '') {
            $repaired = self::repairDeviceIdentity(['slug' => $slug, 'brand' => $brand, 'name' => ''], $slug);
            $name = (string) ($repaired['name'] ?? $brand);
            $brand = (string) ($repaired['brand'] ?? $brand);
        }
        $fullName = str_starts_with(strtolower($name), strtolower($brand)) ? $name : trim($brand . ' ' . $name);
        $fullName = trim(preg_replace('/\s+/', ' ', $fullName) ?? $fullName);
        $images = [];
        $seenUrls = [];
        $addImage = static function (string $url, string $color) use (&$images, &$seenUrls): void {
            $url = trim($url);
            if ($url === '' || isset($seenUrls[$url])) {
                return;
            }
            $seenUrls[$url] = true;
            $images[] = ['color' => $color !== '' ? $color : 'Default', 'url' => $url];
        };

        foreach (is_array($source['device_images'] ?? null) ? $source['device_images'] : [] as $entry) {
            if (is_string($entry) && $entry !== '') {
                $addImage($entry, 'Default');
                continue;
            }
            $image = self::record($entry);
            $url = self::text($image['url'] ?? null) ?: self::text($image['image_url'] ?? null);
            if ($url !== '') {
                $addImage($url, self::text($image['color'] ?? null) ?: 'Default');
            }
        }

        $pictures = self::record($source['picturesPageData'] ?? null);
        foreach (is_array($pictures['colorVariants'] ?? null) ? $pictures['colorVariants'] : [] as $variant) {
            if (is_string($variant) && $variant !== '') {
                $addImage($variant, 'Default');
                continue;
            }
            $row = self::record($variant);
            $color = self::text($row['color'] ?? null) ?: self::text($row['name'] ?? null) ?: 'Default';
            $urls = [];
            if (is_string($row['url'] ?? null)) {
                $urls[] = (string) $row['url'];
            }
            if (is_string($row['imageUrl'] ?? null)) {
                $urls[] = (string) $row['imageUrl'];
            }
            if (is_array($row['images'] ?? null)) {
                foreach ($row['images'] as $imgEntry) {
                    if (is_string($imgEntry) && $imgEntry !== '') {
                        $urls[] = $imgEntry;
                    } elseif (is_array($imgEntry)) {
                        $candidate = self::text($imgEntry['url'] ?? null) ?: self::text($imgEntry['imageUrl'] ?? null);
                        if ($candidate !== '') {
                            $urls[] = $candidate;
                        }
                    }
                }
            }
            foreach ($urls as $url) {
                $addImage($url, $color);
            }
        }
        foreach (is_array($pictures['officialImages'] ?? null) ? $pictures['officialImages'] : [] as $official) {
            if (is_string($official) && $official !== '') {
                $addImage($official, 'Default');
            }
        }

        $imageUrl = self::text($source['imageUrl'] ?? null)
            ?: self::text($source['image_url'] ?? null)
            ?: (string) ($listHint['imageUrl'] ?? '')
            ?: (string) ($images[0]['url'] ?? '');
        return [
            'slug' => $slug,
            'brand' => $brand,
            'name' => $fullName,
            'category' => self::detectCategory($fullName, $slug),
            'imageUrl' => $imageUrl !== '' ? $imageUrl : null,
            'thumbUrl' => $listHint['thumbUrl'] ?? ($imageUrl !== '' ? $imageUrl : null),
            'deviceImages' => $images,
            'reviewUrl' => self::text($source['review_url'] ?? null) ?: null,
            'releaseDate' => self::text($source['release_date'] ?? null),
            'dimensions' => self::text($source['dimensions'] ?? null),
            'os' => self::text($source['os'] ?? null),
            'storage' => self::text($source['storage'] ?? null),
            'specifications' => self::record($source['specifications'] ?? null),
            'sourceUrl' => "https://www.gsmarena.com/{$slug}.php",
            'fetchedAt' => date('Y-m-d'),
        ];
    }

    private static function request(string $path): array
    {
        $base = rtrim((string) \app_config('env.specs_api_url', self::DEFAULT_BASE), '/');
        $url = $base . '/' . ltrim($path, '/');
        $lastError = 'GSMArena request failed';
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $curl = curl_init($url);
            if ($curl === false) {
                throw new RuntimeException('Unable to initialize cURL');
            }
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: CircuitMedia/2.0 (+https://circuit-media.com)'],
            ]);
            $body = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $error = curl_error($curl);
            curl_close($curl);
            if (is_string($body) && $status >= 200 && $status < 300) {
                $payload = json_decode($body, true);
                if (!is_array($payload)) {
                    throw new RuntimeException('GSMArena API returned invalid JSON', 502);
                }
                if (($payload['status'] ?? true) === false) {
                    throw new RuntimeException((string) ($payload['message'] ?? 'GSMArena API error'), 502);
                }
                return $payload;
            }
            $lastError = $error !== '' ? $error : "GSMArena API returned {$status}";
            if ($attempt < 3 && ($status === 0 || $status >= 500)) {
                usleep(400000 * $attempt);
                continue;
            }
            break;
        }
        throw new RuntimeException($lastError, 502);
    }

    private static function rawSearch(string $query): array
    {
        $payload = self::request('/search?query=' . rawurlencode($query));
        $devices = [];
        foreach (is_array($payload['data'] ?? null) ? $payload['data'] : [] as $row) {
            $item = self::normalizeListItem($row);
            if ($item !== null) {
                $devices[] = $item;
            }
        }
        return $devices;
    }

    private static function topList(string $path, string $key): array
    {
        return self::cached($key, 600, static function () use ($path): array {
            $payload = self::request($path);
            $devices = [];
            foreach (is_array($payload['data'] ?? null) ? $payload['data'] : [] as $row) {
                $item = self::normalizeListItem($row);
                if ($item !== null) {
                    $devices[] = $item;
                }
            }
            return $devices;
        });
    }

    private static function normalizeListItem(mixed $entry, string $brandHint = ''): ?array
    {
        $raw = self::record($entry);
        $slug = self::text($raw['slug'] ?? null);
        if ($slug === '') {
            return null;
        }
        $name = self::text($raw['name'] ?? null) ?: $slug;
        $image = self::text($raw['imageUrl'] ?? null) ?: self::text($raw['image_url'] ?? null);
        $thumb = self::text($raw['thumbUrl'] ?? null) ?: self::text($raw['thumb_url'] ?? null) ?: $image;
        return [
            'name' => $name,
            'slug' => $slug,
            'imageUrl' => $image !== '' ? $image : null,
            'thumbUrl' => $thumb !== '' ? $thumb : null,
            'brand' => $brandHint ?: self::brandFromSlug($slug),
            'category' => self::detectCategory($name, $slug),
        ];
    }

    private static function matchBrand(string $query): ?array
    {
        $brands = self::listGsmBrands();
        $lower = strtolower(trim($query));
        $matches = array_values(array_filter($brands, static function (array $brand) use ($lower): bool {
            $name = strtolower((string) $brand['name']);
            return $lower === $name || str_starts_with($lower, $name . ' ')
                || str_contains($lower, ' ' . $name . ' ') || str_ends_with($lower, ' ' . $name);
        }));
        usort($matches, static fn (array $a, array $b): int => strlen($b['name']) <=> strlen($a['name']));
        if ($matches !== []) {
            $brand = $matches[0];
            return ['brand' => $brand, 'remainder' => trim(preg_replace(
                '/' . preg_quote((string) $brand['name'], '/') . '/i',
                ' ',
                $query,
                1
            ) ?? '')];
        }
        $tokens = self::searchTokens($query);
        foreach ($tokens as $token) {
            $alias = self::BRAND_ALIASES[$token] ?? null;
            if ($alias === null) {
                continue;
            }
            foreach ($brands as $brand) {
                if (strtolower($brand['name']) === $alias
                    || str_starts_with(strtolower($brand['brandSlug']), $alias . '-phones-')) {
                    $remaining = array_filter($tokens, static fn (string $item): bool =>
                        $item !== $token && (self::BRAND_ALIASES[$item] ?? null) !== $alias);
                    return ['brand' => $brand, 'remainder' => implode(' ', $remaining)];
                }
            }
        }
        $first = $tokens[0] ?? '';
        if (strlen($first) < 2) {
            return null;
        }
        foreach ($brands as $brand) {
            $name = strtolower((string) $brand['name']);
            $slug = strtolower((string) $brand['brandSlug']);
            if ($name === $first || str_starts_with($slug, $first . '-phones-')
                || str_replace(' ', '', $name) === $first) {
                return ['brand' => $brand, 'remainder' => trim(preg_replace(
                    '/' . preg_quote($first, '/') . '/i',
                    ' ',
                    $query,
                    1
                ) ?? '')];
            }
        }
        return null;
    }

    private static function searchBrandCatalog(array $brand, string $remainder): array
    {
        $tokens = self::searchTokens($remainder);
        $collected = [];
        for ($page = 1; $page <= 3; $page++) {
            $result = self::listGsmBrandDevices((string) $brand['brandSlug'], $page);
            foreach ($result['devices'] as $item) {
                if ($tokens === [] || self::matchesTokens($item, $tokens)) {
                    $collected[] = $item;
                }
            }
            if (!$result['hasNext'] || $tokens === [] || count($collected) >= 24) {
                break;
            }
        }
        return $collected;
    }

    private static function searchTokens(string $query): array
    {
        $normalized = preg_replace('/[^a-z0-9.+]+/', ' ', strtolower($query)) ?? '';
        $stop = ['the', 'a', 'an', 'and', 'or', 'with', 'for'];
        return array_values(array_filter(
            preg_split('/\s+/', trim($normalized)) ?: [],
            static fn (string $token): bool => $token !== '' && !in_array($token, $stop, true)
        ));
    }

    private static function matchesTokens(array $item, array $tokens): bool
    {
        $haystack = preg_replace('/[^a-z0-9.+]+/', ' ', strtolower(
            (string) ($item['brand'] ?? '') . ' ' . (string) ($item['name'] ?? '')
        )) ?? '';
        $compact = preg_replace('/\s+/', '', $haystack) ?? '';
        foreach ($tokens as $token) {
            if (!str_contains($haystack, $token) && !str_contains($compact, str_replace(' ', '', $token))) {
                return false;
            }
        }
        return true;
    }

    private static function dedupe(array $items): array
    {
        $seen = [];
        return array_values(array_filter($items, static function (array $item) use (&$seen): bool {
            $slug = (string) ($item['slug'] ?? '');
            if ($slug === '' || isset($seen[$slug])) {
                return false;
            }
            $seen[$slug] = true;
            return true;
        }));
    }

    private static function brandPageSlug(string $brandSlug, int $page): string
    {
        if ($page <= 1 || !preg_match('/^(.*)-phones-(\d+)$/i', $brandSlug, $match)) {
            return $brandSlug;
        }
        return "{$match[1]}-phones-f-{$match[2]}-0-p{$page}";
    }

    private static function cacheFile(string $key): string
    {
        return dirname(__DIR__, 2) . '/data/cache/gsm-' . hash('sha256', $key) . '.json';
    }

    private static function readCache(string $key, int $ttl): mixed
    {
        $now = time();
        if (isset(self::$memoryCache[$key]) && self::$memoryCache[$key]['expires'] >= $now) {
            return self::$memoryCache[$key]['value'];
        }
        $file = self::cacheFile($key);
        if (is_file($file) && filemtime($file) !== false && filemtime($file) + $ttl >= $now) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded)) {
                self::$memoryCache[$key] = ['expires' => $now + $ttl, 'value' => $decoded];
                return $decoded;
            }
        }
        return null;
    }

    private static function writeCache(string $key, mixed $value, int $ttl): void
    {
        self::$memoryCache[$key] = ['expires' => time() + $ttl, 'value' => $value];
        $directory = dirname(__DIR__, 2) . '/data/cache';
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        if (is_dir($directory) && is_writable($directory)) {
            @file_put_contents(self::cacheFile($key), json_encode($value, JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
        if (count(self::$memoryCache) > 500) {
            array_shift(self::$memoryCache);
        }
    }

    private static function cached(string $key, int $ttl, callable $loader): mixed
    {
        $cached = self::readCache($key, $ttl);
        if ($cached !== null) {
            return $cached;
        }
        $value = $loader();
        self::writeCache($key, $value, $ttl);
        return $value;
    }

    private static function record(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : (is_int($value) || is_float($value) ? (string) $value : '');
    }
}
