<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Resolve official per-finish product stills (Samsung / Apple / Xiaomi / Google / Nothing)
 * so color swatches can show a real device photo instead of inventing a tint.
 */
final class ColorPhotos
{
    private const CACHE_TTL = 604800; // 7 days

    /**
     * @param array<string, mixed> $device
     * @return array<string, string> map of lowercased color label => image URL
     */
    public static function finishImages(array $device): array
    {
        $slug = (string) ($device['slug'] ?? $device['id'] ?? '');
        $brand = strtolower((string) ($device['brand'] ?? ''));
        $model = trim((string) ($device['model'] ?? ''));
        $name = trim((string) (($device['brand'] ?? '') . ' ' . $model));
        if ($name === '' || $name === $brand) {
            $name = trim((string) ($device['name'] ?? $name));
        }
        if ($slug === '' && $model === '' && $name === '') {
            return [];
        }

        $cacheKey = sha1(strtolower($brand . '|' . $model . '|' . $slug . '|v5-cdn-fallback'));
        $cached = self::readCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        /** @var list<string> $listedColors */
        $listedColors = [];
        foreach (is_array($device['colors'] ?? null) ? $device['colors'] : [] as $color) {
            $label = trim((string) $color);
            if ($label !== '') {
                $listedColors[] = $label;
            }
        }

        $query = $model !== '' ? $model : $name;
        // Prefer a Galaxy product slug from the URL when the catalog model was poisoned.
        if (
            (str_contains($brand, 'samsung') || str_contains(strtolower($slug), 'samsung'))
            && preg_match('/(galaxy-[a-z0-9]+(?:-[a-z0-9]+)*?)(?:-\d{3,5})?$/', strtolower(str_replace('_', '-', $slug)), $slugHit)
        ) {
            $query = $slugHit[1];
        }
        $map = [];
        if (str_contains($brand, 'samsung') || str_contains(strtolower($slug), 'samsung')) {
            $map = self::samsungFinishImages($query);
        } elseif (
            str_contains($brand, 'apple')
            || str_contains(strtolower($slug), 'apple')
            || str_contains(strtolower($name), 'iphone')
            || str_contains(strtolower($name), 'ipad')
        ) {
            $map = self::appleFinishImages($query, $listedColors);
        } elseif (
            str_contains($brand, 'xiaomi')
            || str_contains($brand, 'redmi')
            || str_contains($brand, 'poco')
            || str_contains(strtolower($slug), 'xiaomi')
            || str_contains(strtolower($slug), 'redmi')
            || str_contains(strtolower($slug), 'poco')
        ) {
            $map = self::xiaomiFinishImages($brand, $query, $listedColors);
        } elseif (
            str_contains($brand, 'google')
            || str_contains(strtolower($slug), 'google')
            || str_contains(strtolower($name), 'pixel')
        ) {
            $map = self::googleFinishImages($query);
        } elseif (
            str_contains($brand, 'nothing')
            || str_contains(strtolower($slug), 'nothing')
        ) {
            $map = self::nothingFinishImages($query);
        }

        // Drop unusable manufacturer chips. Do NOT invent finishes by slicing
        // GSMArena color lineups - those crops look worse than a shared hero.
        $map = self::filterUsableFinishes($map);

        // Never cache empty maps for a week - scrape failures would lock devices out.
        if ($map !== []) {
            self::writeCache($cacheKey, $map);
        }
        return $map;
    }

    /**
     * @param array<string, string> $map
     * @return array<string, string>
     */
    private static function filterUsableFinishes(array $map): array
    {
        $out = [];
        foreach ($map as $label => $url) {
            $url = trim((string) $url);
            if ($url === '') {
                continue;
            }
            if (ColorStills::isStillUrl($url)) {
                $out[$label] = $url;
                continue;
            }
            if (!\finish_still_looks_usable($url)) {
                continue;
            }
            if (FinishMedia::isFinishPhoto($url) && !FinishMedia::isUsableRemote($url)) {
                continue;
            }
            $out[$label] = $url;
        }
        return $out;
    }

    /**
     * True when this finish should only be shown with a real photo (never invented via wash).
     */
    public static function requiresRealPhoto(string $label): bool
    {
        $key = strtolower(trim($label));
        return (bool) preg_match(
            '/\bblack\b|\bobsidian\b|\bjet\s*black\b|\bspace\s*black\b|\bphantom\s*black\b/',
            $key
        );
    }

    /**
     * @return array<string, string>
     */
    private static function samsungFinishImages(string $model): array
    {
        $slug = self::samsungProductSlug($model);
        if ($slug === '') {
            return [];
        }
        $slugs = [$slug];
        if (!str_ends_with($slug, '-5g')) {
            $slugs[] = $slug . '-5g';
        }
        $urls = [];
        foreach ($slugs as $s) {
            $urls[] = "https://www.samsung.com/us/smartphones/{$s}/buy/";
            $urls[] = "https://www.samsung.com/us/smartphones/{$s}/";
            $urls[] = "https://www.samsung.com/uk/smartphones/{$s}/buy/";
            // Some A-series PDP paths nest under /galaxy-a/.
            if (preg_match('/^galaxy-a\d/', $s)) {
                $urls[] = "https://www.samsung.com/us/smartphones/galaxy-a/{$s}/buy/";
                $urls[] = "https://www.samsung.com/us/smartphones/galaxy-a/{$s}/";
            }
        }
        foreach ($urls as $url) {
            $html = self::fetchHtml($url, 28);
            if ($html === null || $html === '') {
                continue;
            }
            $map = self::parseSamsungFinishHtml($html);
            if ($map !== []) {
                return $map;
            }
        }
        return [];
    }

    /**
     * Extract color → gallery image without loading the full Next.js JSON
     * (pages can exceed PCRE backtrack limits).
     *
     * @return array<string, string>
     */
    private static function parseSamsungFinishHtml(string $html): array
    {
        $map = [];
        // NEXT_DATA embeds plain https:// URLs (not always JSON-escaped).
        if (preg_match_all(
            '/"defaultImage"\s*:\s*"(https:\/\/images\.samsung\.com[^"]+)"\s*,\s*"defaultMobileImage"\s*:\s*"[^"]*"\s*,\s*"whatsInTheBoxImageUrl"\s*:\s*"[^"]*"\s*,\s*"defaultImageDesc"\s*:\s*"([^"]+)"/',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $match) {
                $img = stripcslashes($match[1]);
                $desc = trim($match[2]);
                $label = self::samsungColorFromDesc($desc);
                if ($label === '') {
                    continue;
                }
                self::storeSamsungFinish($map, $label, $img);
            }
        }
        if ($map !== []) {
            return $map;
        }

        // Fallback: each Front desc → nearest gallery URL behind it.
        if (!preg_match_all('/"defaultImageDesc"\s*:\s*"([^"]*Front[^"]*)"/', $html, $descMatches, PREG_OFFSET_CAPTURE)) {
            return [];
        }
        foreach ($descMatches[1] as $descHit) {
            $desc = trim($descHit[0]);
            $pos = (int) $descHit[1];
            $label = self::samsungColorFromDesc($desc);
            if ($label === '') {
                continue;
            }
            $window = substr($html, max(0, $pos - 1200), 1200);
            if (!preg_match_all('/https:\/\/images\.samsung\.com\/is\/image\/samsung\/[^"\\]+/', $window, $imgs)) {
                continue;
            }
            $candidate = '';
            foreach ($imgs[0] as $raw) {
                $url = stripcslashes($raw);
                if (str_contains($url, '/gallery/') && !str_contains($url, '/wib/')) {
                    $candidate = $url;
                }
            }
            if ($candidate === '') {
                continue;
            }
            self::storeSamsungFinish($map, $label, $candidate);
        }
        return $map;
    }

    /**
     * @param array<string, string> $map
     */
    private static function storeSamsungFinish(array &$map, string $label, string $img): void
    {
        $url = self::samsungRasterUrl($img);
        $label = trim($label);
        if ($label === '') {
            return;
        }
        if (!isset($map[$label])) {
            $map[$label] = $url;
        }
        // Catalog colors often omit Samsung's "Awesome" prefix (Navy vs Awesome Navy).
        $stripped = preg_replace('/^awesome\s+/i', '', $label) ?? $label;
        $stripped = trim($stripped);
        if ($stripped !== '' && $stripped !== $label && !isset($map[$stripped])) {
            $map[$stripped] = $url;
        }
    }

    private static function samsungRasterUrl(string $url): string
    {
        $url = preg_replace('/\?\$[^$]+\$/', '', $url) ?? $url;
        return rtrim($url, '?') . '?$product-details-jpg$';
    }

    private static function samsungProductSlug(string $model): string
    {
        $model = strtolower($model);
        $model = preg_replace('/\b5g\b|\b4g\b|\(.*\)/', '', $model) ?? $model;
        $model = trim(preg_replace('/[^a-z0-9]+/', '-', $model) ?? '');
        $model = trim($model, '-');
        // "galaxy-s26-ultra" style
        if ($model === '') {
            return '';
        }
        if (!str_starts_with($model, 'galaxy-') && preg_match('/^s\d/', $model)) {
            $model = 'galaxy-' . $model;
        }
        if (!str_starts_with($model, 'galaxy-')) {
            return '';
        }
        return $model;
    }

    /**
     * Pull a usable finish label out of Samsung gallery alt/desc text.
     */
    private static function samsungColorFromDesc(string $desc): string
    {
        $desc = trim(html_entity_decode($desc, ENT_QUOTES | ENT_HTML5));
        if ($desc === '' || !preg_match('/\bFront\s+(.+)$/i', $desc, $m)) {
            return '';
        }
        $label = strtolower(trim($m[1]));
        // "Lockup Front Back side Titanium Jetblack" → "titanium jetblack"
        $label = preg_replace('/^back\s*sid(?:e|)\s*/i', '', $label) ?? $label;
        $label = trim(preg_replace('/\s+/', ' ', $label) ?? $label);
        if ($label === '' || $label === 'back side' || str_starts_with($label, 'lockup')) {
            return '';
        }
        return $label;
    }

    /**
     * @param list<string> $listedColors
     * @return array<string, string>
     */
    private static function appleFinishImages(string $model, array $listedColors = []): array
    {
        $path = self::appleShopPath($model);
        if ($path === '') {
            return self::appleFinishImagesFromCatalog($model, $listedColors);
        }

        $html = self::fetchHtml('https://www.apple.com/shop/buy-iphone/' . $path);
        $map = [];
        if (is_string($html) && $html !== '') {
            $map = self::parseAppleFinishHtml($html);
        }
        // Discontinued shop pages redirect away - build CDN URLs from catalog colors.
        if ($map === []) {
            $map = self::appleFinishImagesFromCatalog($model, $listedColors);
        }
        return $map;
    }

    /**
     * @return array<string, string>
     */
    private static function parseAppleFinishHtml(string $html): array
    {
        /** @var array<string, array{score:int,url:string}> $best */
        $best = [];

        // Classic: iphone-17-pro-finish-select-cosmicorange-202509
        if (preg_match_all(
            '#https://store\.storeimages\.cdn-apple\.com/1/as-images\.apple\.com/is/(iphone-[a-z0-9]+(?:-[a-z0-9]+)*?-finish-select-([a-z0-9]+)-\d{6}(?:_[A-Za-z0-9]+)*)(\?[^"\s]+)#i',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $match) {
                self::considerAppleFinish($best, $match[1], $match[2], $match[3]);
            }
        }

        // Newer size-token form: iphone-16-pro-finish-select-202409-6-3inch-blacktitanium
        if (preg_match_all(
            '#https://store\.storeimages\.cdn-apple\.com/1/as-images\.apple\.com/is/(iphone-[a-z0-9]+(?:-[a-z0-9]+)*?-finish-select-\d{6}-\d-\d+inch-([a-z0-9]+)(?:_[A-Za-z0-9]+)*)(\?[^"\s]+)#i',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $match) {
                self::considerAppleFinish($best, $match[1], $match[2], $match[3]);
            }
        }

        $map = [];
        foreach ($best as $label => $row) {
            $map[$label] = $row['url'];
        }
        return $map;
    }

    /**
     * @param array<string, array{score:int,url:string}> $best
     */
    private static function considerAppleFinish(array &$best, string $fullName, string $colorToken, string $query): void
    {
        if (str_contains(strtolower($fullName), '-peek') || str_contains(strtolower($fullName), '_peek')) {
            return;
        }
        $label = self::appleColorLabel($colorToken);
        if ($label === '') {
            return;
        }
        $lower = strtolower($fullName);
        if (preg_match('/_av\d+/', $lower)) {
            return;
        }
        $score = 50;
        if (!str_contains($fullName, '_')) {
            $score = 100;
        } elseif (str_contains($lower, '_geo')) {
            $score = 70;
        } elseif (!preg_match('/_av\d+/', $lower)) {
            $score = 60;
        }
        $url = 'https://store.storeimages.cdn-apple.com/1/as-images.apple.com/is/'
            . $fullName
            . html_entity_decode($query, ENT_QUOTES | ENT_HTML5);
        if (!isset($best[$label]) || $score > $best[$label]['score']) {
            $best[$label] = ['score' => $score, 'url' => $url];
        }
    }

    /**
     * Build Apple CDN finish URLs when the live shop page no longer hosts them.
     *
     * @param list<string> $listedColors
     * @return array<string, string>
     */
    private static function appleFinishImagesFromCatalog(string $model, array $listedColors): array
    {
        if ($listedColors === []) {
            return [];
        }
        $slug = strtolower(trim($model));
        $slug = preg_replace('/\bapple\b/', '', $slug) ?? $slug;
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '', '-');
        if ($slug === '' || !str_starts_with($slug, 'iphone-')) {
            return [];
        }

        $isProMax = str_contains($slug, 'pro-max');
        $isPlus = str_ends_with($slug, '-plus');
        $isPro = str_contains($slug, '-pro');
        // Pro Max assets share the "iphone-N-pro" stem with a 6-9inch size token.
        $assetBase = $slug;
        if ($isProMax && preg_match('/^(iphone-\d+-pro)/', $slug, $m)) {
            $assetBase = $m[1];
        } elseif ($isPlus && preg_match('/^(iphone-\d+)/', $slug, $m)) {
            $assetBase = $m[1];
        }

        $sizes = [];
        if ($isProMax) {
            $sizes = ['6-9inch', '6-7inch'];
        } elseif ($isPlus) {
            $sizes = ['6-7inch', '6-3inch'];
        } elseif ($isPro) {
            $sizes = ['6-3inch', '6-1inch', '6-9inch'];
        } else {
            $sizes = ['6-1inch', '6-3inch', '6-7inch'];
        }

        $year = 2024;
        if (preg_match('/iphone-(\d+)/', $slug, $ym)) {
            $n = (int) $ym[1];
            // iPhone 15 → 2023, 16 → 2024, 17 → 2025
            $year = 2008 + $n;
        }
        $dates = [];
        foreach ([$year, $year - 1, $year + 1] as $y) {
            $dates[] = sprintf('%04d09', $y);
            $dates[] = sprintf('%04d03', $y);
        }

        $map = [];
        foreach ($listedColors as $colorName) {
            $label = strtolower(trim($colorName));
            $token = preg_replace('/\s+/', '', $label) ?? $label;
            if ($token === '') {
                continue;
            }
            $found = '';
            foreach ($dates as $date) {
                foreach ($sizes as $size) {
                    $name = "{$assetBase}-finish-select-{$date}-{$size}-{$token}";
                    $url = 'https://store.storeimages.cdn-apple.com/1/as-images.apple.com/is/'
                        . $name
                        . '?wid=940&hei=1112&fmt=jpeg&qlt=90';
                    if (self::appleCdnExists($url)) {
                        $found = $url;
                        break 2;
                    }
                }
                // Refurbished stills (often still online after the buy page vanishes).
                $refurb = "refurb-{$assetBase}-{$token}-{$date}";
                $refurbUrl = 'https://store.storeimages.cdn-apple.com/1/as-images.apple.com/is/'
                    . $refurb
                    . '?wid=940&hei=1112&fmt=jpeg&qlt=90';
                if (self::appleCdnExists($refurbUrl)) {
                    $found = $refurbUrl;
                    break;
                }
            }
            if ($found !== '') {
                $map[$label] = $found;
            }
        }
        return $map;
    }

    private static function appleCdnExists(string $url): bool
    {
        $curl = curl_init($url);
        if ($curl === false) {
            return false;
        }
        curl_setopt_array($curl, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; CircuitMedia/1.0)',
        ]);
        curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        return $code >= 200 && $code < 400;
    }

    private static function appleShopPath(string $model): string
    {
        $model = strtolower(trim($model));
        $model = preg_replace('/\bapple\b/', '', $model) ?? $model;
        $model = trim(preg_replace('/[^a-z0-9]+/', '-', $model) ?? '', '-');
        // iphone-17-pro-max → iphone-17-pro (shop configurator stem)
        if (preg_match('/^(iphone-\d+(?:e)?(?:-pro)?)/', $model, $m)) {
            return $m[1];
        }
        return str_starts_with($model, 'iphone-') ? $model : '';
    }

    private static function appleColorLabel(string $token): string
    {
        $token = strtolower(str_replace('-', ' ', $token));
        $aliases = [
            'mistblue' => 'mist blue',
            'mist blue' => 'mist blue',
            'deepblue' => 'deep blue',
            'cosmicorange' => 'cosmic orange',
            'softpink' => 'soft pink',
            'spaceblack' => 'space black',
            'blacktitanium' => 'black titanium',
            'whitetitanium' => 'white titanium',
            'naturaltitanium' => 'natural titanium',
            'deserttitanium' => 'desert titanium',
            'bluetitanium' => 'blue titanium',
            'ultramarine' => 'ultramarine',
            'lightgold' => 'light gold',
            'cloudwhite' => 'cloud white',
            'skyblue' => 'sky blue',
        ];
        return $aliases[$token] ?? $token;
    }

    /**
     * Xiaomi / Redmi / POCO finish stills from mi.com product pages.
     *
     * @param list<string> $listedColors
     * @return array<string, string>
     */
    private static function xiaomiFinishImages(string $brand, string $model, array $listedColors): array
    {
        $slugs = self::xiaomiProductSlugs($brand, $model);
        if ($slugs === []) {
            return [];
        }
        $regions = ['global', 'uk', 'us'];
        foreach ($slugs as $productSlug) {
            foreach ($regions as $region) {
                $html = self::fetchHtml("https://www.mi.com/{$region}/product/{$productSlug}/");
                if ($html === null || $html === '') {
                    continue;
                }
                $map = self::parseXiaomiFinishHtml($html, $listedColors);
                if ($map !== []) {
                    return $map;
                }
            }
        }
        return [];
    }

    /**
     * @return list<string>
     */
    private static function xiaomiProductSlugs(string $brand, string $model): array
    {
        $raw = strtolower(trim($brand . ' ' . $model));
        $raw = preg_replace('/\b(5g|4g|china|global|nfc)\b/', '', $raw) ?? $raw;
        $raw = trim(preg_replace('/[^a-z0-9]+/', '-', $raw) ?? '', '-');
        if ($raw === '') {
            return [];
        }
        $candidates = [$raw];
        // "15" alone with Xiaomi brand → xiaomi-15
        if (!preg_match('/^(xiaomi|redmi|poco|mi)-/', $raw)) {
            $prefix = 'xiaomi';
            if (str_contains($brand, 'redmi') || str_starts_with($raw, 'note-') || str_starts_with($raw, 'note')) {
                $prefix = 'redmi';
            } elseif (str_contains($brand, 'poco')) {
                $prefix = 'poco';
            }
            $candidates[] = $prefix . '-' . $raw;
        }
        // Drop duplicate "xiaomi-xiaomi-15"
        $candidates = array_map(
            static fn (string $s): string => preg_replace('/^(xiaomi-){2,}/', 'xiaomi-', $s) ?? $s,
            $candidates
        );
        // mi.com often only publishes the base model page (xiaomi-15), not always -pro.
        $extra = [];
        foreach ($candidates as $slug) {
            if (preg_match('/^(.*)-(pro|ultra|max|plus|lite)$/', $slug, $m)) {
                $extra[] = $m[1];
            }
            // xiaomi-15pro → xiaomi-15-pro / xiaomi-15
            if (preg_match('/^(.*?)(pro|ultra|max|plus|lite)$/', $slug, $m) && !str_contains($slug, '-'.$m[2])) {
                $extra[] = $m[1] . '-' . $m[2];
                $extra[] = rtrim($m[1], '-');
            }
        }
        $slugs = [];
        foreach (array_merge($candidates, $extra) as $slug) {
            $slug = trim($slug, '-');
            if ($slug !== '' && !in_array($slug, $slugs, true)) {
                $slugs[] = $slug;
            }
        }
        return $slugs;
    }

    /**
     * @param list<string> $listedColors
     * @return array<string, string>
     */
    private static function parseXiaomiFinishHtml(string $html, array $listedColors): array
    {
        $map = [];
        // Named stills: black_out.png, green_out.png, … (product pages only - skip nav/icons).
        if (preg_match_all(
            '#https://i0[12]\.appmifile\.com/(?:mi-com-product|[^"\']*fly-birds)[^"\']+?/([a-z][a-z0-9_-]*)_out\.(?:png|jpe?g)#i',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $match) {
                $url = preg_replace('/\?.*$/', '', $match[0]) ?? $match[0];
                $token = strtolower(str_replace(['_', '-'], ' ', $match[1]));
                if ($token === '' || isset($map[$token]) || !self::xiaomiUrlLooksLikeStill($url)) {
                    continue;
                }
                $map[$token] = $url;
            }
        }

        // Marketing labels next to a product still (e.g. Liquid Silver).
        $labels = $listedColors !== [] ? $listedColors : [
            'Black', 'White', 'Green', 'Blue', 'Lilac', 'Pink', 'Gold', 'Silver',
            'Liquid Silver', 'Titanium', 'Gray', 'Grey', 'Purple',
        ];
        // Always try Liquid Silver - catalog often shortens it to "Silver".
        if (!in_array('Liquid Silver', $labels, true)) {
            $labels[] = 'Liquid Silver';
        }
        foreach ($labels as $label) {
            $key = strtolower(trim($label));
            if ($key === '' || isset($map[$key])) {
                continue;
            }
            $quoted = preg_quote($label, '/');
            if (!preg_match(
                '/data-src="(https:\/\/i0[12]\.appmifile\.com\/(?:mi-com-product|[^"]*fly-birds)[^"]+\.(?:png|jpe?g)(?:\?[^"]*)?)"[^>]*>[\s\S]{0,700}?>\s*'
                . $quoted
                . '\s*</i',
                $html,
                $m
            )) {
                continue;
            }
            $url = preg_replace('/\?.*$/', '', $m[1]) ?? $m[1];
            if (!self::xiaomiUrlLooksLikeStill($url)) {
                continue;
            }
            $map[$key] = $url;
            if ($key === 'liquid silver' && !isset($map['silver'])) {
                $map['silver'] = $url;
            }
        }

        return $map;
    }

    private static function xiaomiUrlLooksLikeStill(string $url): bool
    {
        $u = strtolower($url);
        if (preg_match('#/(nav|icon|icons|sprite|favicon|swatch)/#', $u)) {
            return false;
        }
        // Color chips are often tiny named assets; product stills live under fly-birds / mi-com-product.
        return str_contains($u, 'fly-birds') || str_contains($u, 'mi-com-product');
    }

    /**
     * Google Pixel finish stills from the US Google Store product page.
     *
     * @return array<string, string>
     */
    private static function googleFinishImages(string $model): array
    {
        $slug = self::googleProductSlug($model);
        if ($slug === '') {
            return [];
        }
        $urls = [
            "https://store.google.com/us/product/{$slug}?hl=en-US",
            "https://store.google.com/us/config/{$slug}?hl=en-US",
            "https://store.google.com/product/{$slug}?hl=en-US",
        ];
        foreach ($urls as $url) {
            $html = self::fetchHtml($url, 28);
            if ($html === null || $html === '') {
                continue;
            }
            $map = self::parseGoogleFinishHtml($html);
            if ($map !== []) {
                return $map;
            }
        }
        return [];
    }

    private static function googleProductSlug(string $model): string
    {
        $model = strtolower(trim($model));
        $model = preg_replace('/\b(google|5g|4g|unlocked)\b/', '', $model) ?? $model;
        $model = trim(preg_replace('/[^a-z0-9]+/', '_', $model) ?? '', '_');
        if ($model === '') {
            return '';
        }
        if (!str_starts_with($model, 'pixel')) {
            $model = 'pixel_' . $model;
        }
        // pixel_10_pro_xl stays; collapse accidental doubles
        return preg_replace('/_+/', '_', $model) ?? $model;
    }

    /**
     * @return array<string, string>
     */
    private static function parseGoogleFinishHtml(string $html): array
    {
        $map = [];
        // Structured color tiles: ["Obsidian","Color: Obsidian","#343434",null,[[["https://lh3..."
        if (preg_match_all(
            '/\["([^"]{2,40})","Color:\s*\1","(#[0-9A-Fa-f]{3,8})",null,\[\[\["(https:\/\/lh3\.googleusercontent\.com\/[^"]+)"/',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $match) {
                $label = strtolower(trim($match[1]));
                if ($label === '' || isset($map[$label])) {
                    continue;
                }
                $map[$label] = $match[3];
            }
        }
        // Newer Pixel Pro tiles: ["View color: Porcelain",[null,"Color: Porcelain"],"#EEEAE3",…[["porcelain-1",[[["https://lh3…
        if (preg_match_all(
            '/\["View color:\s*([^"]{2,40})",\[null,"Color:\s*\1"\],"(#[0-9A-Fa-f]{3,8})"[\s\S]{0,280}?\[\[\["(https:\/\/lh3\.googleusercontent\.com\/[^"]+)",\["lg-gt-only"\]/',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $match) {
                $label = strtolower(trim($match[1]));
                if ($label === '' || isset($map[$label])) {
                    continue;
                }
                $map[$label] = $match[3];
            }
        }
        return $map;
    }

    /**
     * Nothing Phone finish stills from nothing.tech product pages.
     *
     * @return array<string, string>
     */
    private static function nothingFinishImages(string $model): array
    {
        $slug = self::nothingProductSlug($model);
        if ($slug === '') {
            return [];
        }
        $html = self::fetchHtml('https://nothing.tech/products/' . $slug);
        if ($html === null || $html === '') {
            return [];
        }
        return self::parseNothingFinishHtml($html);
    }

    private static function nothingProductSlug(string $model): string
    {
        $model = strtolower(trim($model));
        $model = preg_replace('/\b(nothing|5g|4g)\b/', '', $model) ?? $model;
        $model = trim(preg_replace('/[^a-z0-9]+/', '-', $model) ?? '', '-');
        if ($model === '') {
            return '';
        }
        if (str_starts_with($model, 'cmf')) {
            return $model;
        }
        if (!str_starts_with($model, 'phone')) {
            $model = 'phone-' . $model;
        }
        return $model;
    }

    /**
     * @return array<string, string>
     */
    private static function parseNothingFinishHtml(string $html): array
    {
        $map = [];
        // CDN assets like …Phone-3-white.png / …Phone-3a-black.png (color is the final token).
        if (!preg_match_all(
            '#https://cdn\.shopify\.com/[^"\']*[Pp]hone-?[0-9a-z]*-([a-zA-Z]+)\.(?:png|jpe?g|webp)#',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            return [];
        }
        foreach ($matches as $match) {
            $token = strtolower($match[1]);
            if ($token === '' || isset($map[$token])) {
                continue;
            }
            // Skip non-color filename tails.
            if (!preg_match('/^(black|white|blue|grey|gray|red|yellow|orange|green|pink|purple)$/', $token)) {
                continue;
            }
            $map[$token] = $match[0];
            if ($token === 'grey' && !isset($map['gray'])) {
                $map['gray'] = $match[0];
            }
            if ($token === 'gray' && !isset($map['grey'])) {
                $map['grey'] = $match[0];
            }
        }
        return $map;
    }

    /**
     * @return array<string, string>|null
     */
    private static function readCache(string $key): ?array
    {
        $path = self::cachePath($key);
        if (!is_file($path)) {
            return null;
        }
        if (filemtime($path) < time() - self::CACHE_TTL) {
            return null;
        }
        $raw = json_decode((string) file_get_contents($path), true);
        return is_array($raw) ? array_map('strval', $raw) : null;
    }

    /**
     * @param array<string, string> $map
     */
    private static function writeCache(string $key, array $map): void
    {
        $path = self::cachePath($key);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($path, json_encode($map, JSON_UNESCAPED_SLASHES));
    }

    private static function cachePath(string $key): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/finish-photos/' . $key . '.json';
    }

    private static function fetchHtml(string $url, int $timeout = 18): ?string
    {
        $curl = curl_init($url);
        if ($curl === false) {
            return null;
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => max(8, $timeout),
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml',
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept-Language: en-US,en;q=0.9',
            ],
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if (!is_string($body) || $body === '' || $status < 200 || $status >= 300) {
            return null;
        }
        return $body;
    }
}
