<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Cached Apple Store starting prices by region (official apple.com shop pages).
 */
final class AppleOfficialPrices
{
    private const CACHE_REL = '/data/cache/apple-official-prices.json';

    /**
     * Region code => Apple.com locale path segment (empty = US root).
     * Null = no Apple Online Store for that region.
     *
     * @var array<string, ?string>
     */
    private const LOCALES = [
        'US' => '',
        'GB' => 'uk',
        'EU' => 'ie',
        'IN' => 'in',
        'SG' => 'sg',
        'TH' => 'th',
        'MY' => 'my',
        'ID' => 'id',
        'PH' => 'ph',
        'VN' => 'vn',
        'JP' => 'jp',
        'KR' => 'kr',
        'CN' => 'cn',
        'AU' => 'au',
        'CA' => 'ca',
        'AE' => 'ae',
        'SA' => 'sa',
        'DE' => 'de',
        'FR' => 'fr',
        'MM' => null,
        'BD' => null,
    ];

    /** @var array{updatedAt:?string,products:array<string,mixed>}|null */
    private static ?array $cache = null;

    /** @return array<string, ?string> */
    public static function locales(): array
    {
        return self::LOCALES;
    }

    public static function hasStore(string $region): bool
    {
        $region = strtoupper($region);
        return array_key_exists($region, self::LOCALES) && self::LOCALES[$region] !== null;
    }

    /**
     * Normalize a catalog device into an Apple shop product key, or '' if not Apple.
     *
     * @param array<string, mixed> $device
     */
    public static function productKey(array $device): string
    {
        $brand = strtolower(trim((string) ($device['brand'] ?? '')));
        $model = trim((string) ($device['model'] ?? $device['name'] ?? ''));
        $category = strtolower(trim((string) ($device['category'] ?? 'phone')));
        if ($brand !== 'apple' && !str_contains(strtolower($model), 'iphone') && !str_contains(strtolower($model), 'ipad') && !str_contains(strtolower($model), 'watch')) {
            return '';
        }
        return self::normalizeKey($model, $category);
    }

    public static function normalizeKey(string $model, string $category = 'phone'): string
    {
        $model = strtolower(trim($model));
        $model = preg_replace('/\bapple\b/', '', $model) ?? $model;
        $model = trim(preg_replace('/[^a-z0-9]+/', '-', $model) ?? '', '-');
        if ($model === '') {
            return '';
        }

        // Watch Series / SE / Ultra
        if (str_starts_with($model, 'watch') || str_contains($model, 'watch-')) {
            if (preg_match('/(apple-)?watch-(ultra(?:-\d+)?|se(?:-\d+)?|series-\d+)/', $model, $m)) {
                return 'watch-' . $m[2];
            }
            if (preg_match('/^watch-(.+)$/', $model, $m)) {
                return 'watch-' . $m[1];
            }
            return $model;
        }

        // iPad family
        if (str_starts_with($model, 'ipad')) {
            // ipad-air-11-2025 → ipad-air
            if (preg_match('/^(ipad-air)/', $model, $m)) {
                return $m[1];
            }
            if (preg_match('/^(ipad-pro)/', $model, $m)) {
                return $m[1];
            }
            if (preg_match('/^(ipad-mini)/', $model, $m)) {
                return $m[1];
            }
            if (preg_match('/^(ipad)(?:-\d|$)/', $model, $m)) {
                return 'ipad';
            }
            return $model;
        }

        // iPhone: keep full model (iphone-16-pro-max, iphone-air, iphone-16e)
        if (preg_match('/^(iphone-\d+e(?:-pro(?:-max)?)?|iphone-\d+(?:-pro(?:-max)?|-plus)?|iphone-air)/', $model, $m)) {
            return $m[1];
        }
        if (str_starts_with($model, 'iphone-')) {
            return $model;
        }

        return $category === 'phone' ? $model : $model;
    }

    /**
     * Official prices for a catalog device (empty prices if unknown).
     *
     * @param array<string, mixed> $device
     * @return array{key:string,updatedAt:?string,prices:array<string,array{amount:float,currency:string,url:string,label:string}>}
     */
    public static function forDevice(array $device): array
    {
        $key = self::productKey($device);
        $cache = self::load();
        $product = ($key !== '' && isset($cache['products'][$key]) && is_array($cache['products'][$key]))
            ? $cache['products'][$key]
            : null;
        $parentKey = '';
        if ($key !== '' && str_ends_with($key, '-pro-max')) {
            $parentKey = substr($key, 0, -4); // strip "-max"
        } elseif ($key !== '' && str_ends_with($key, '-plus')) {
            $parentKey = preg_replace('/-plus$/', '', $key) ?? '';
        }
        $parent = ($parentKey !== '' && isset($cache['products'][$parentKey]) && is_array($cache['products'][$parentKey]))
            ? $cache['products'][$parentKey]
            : null;

        $rawPrices = [];
        if (is_array($product['prices'] ?? null)) {
            foreach ($product['prices'] as $region => $row) {
                $rawPrices[strtoupper((string) $region)] = $row;
            }
        }
        if (is_array($parent['prices'] ?? null)) {
            foreach ($parent['prices'] as $region => $row) {
                $region = strtoupper((string) $region);
                if (!isset($rawPrices[$region])) {
                    $rawPrices[$region] = $row;
                    $rawPrices[$region]['_fromParent'] = true;
                }
            }
        }

        $prices = [];
        foreach ($rawPrices as $region => $row) {
            if (!is_array($row) || !isset($row['amount'], $row['currency'])) {
                continue;
            }
            $meta = Pricing::regions()[$region] ?? null;
            $symbol = $meta['symbol'] ?? (string) ($row['currency'] ?? '');
            $amount = (float) $row['amount'];
            $currency = strtoupper((string) $row['currency']);
            if (!empty($row['_fromParent']) && str_ends_with($key, '-pro-max')) {
                $amount = self::estimateProMaxAmount($amount, $currency);
            }
            $label = self::formatLabel($amount, $currency, $symbol);
            $url = (string) ($row['url'] ?? '');
            if ($url === '' && is_array($parent['prices'][$region] ?? null)) {
                $url = (string) ($parent['prices'][$region]['url'] ?? '');
            }
            $prices[$region] = [
                'amount' => $amount,
                'currency' => $currency,
                'url' => $url,
                'label' => $label,
            ];
        }

        return [
            'key' => $key,
            'updatedAt' => $cache['updatedAt'] ?? null,
            'prices' => $prices,
        ];
    }

    /** Rough next-tier bump when Pro Max shares the Pro storefront page. */
    private static function estimateProMaxAmount(float $proAmount, string $currency): float
    {
        $bump = match ($currency) {
            'USD', 'CAD', 'AUD', 'SGD', 'EUR', 'GBP' => 100.0,
            'INR' => 20000.0,
            'JPY' => 20000.0,
            'KRW' => 150000.0,
            'CNY' => 800.0,
            'AED' => 400.0,
            'SAR' => 400.0,
            'MYR' => 500.0,
            'THB' => 4000.0,
            'IDR' => 2000000.0,
            'PHP' => 5000.0,
            'VND' => 3000000.0,
            default => $proAmount * 0.09,
        };
        return round($proAmount + $bump, in_array($currency, ['JPY', 'KRW', 'VND', 'IDR'], true) ? 0 : 2);
    }

    /**
     * @return array{updatedAt:?string,products:array<string,mixed>}
     */
    public static function load(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $path = self::cachePath();
        if (!is_file($path)) {
            self::$cache = ['updatedAt' => null, 'products' => []];
            return self::$cache;
        }
        $raw = json_decode((string) file_get_contents($path), true);
        if (!is_array($raw)) {
            self::$cache = ['updatedAt' => null, 'products' => []];
            return self::$cache;
        }
        self::$cache = [
            'updatedAt' => isset($raw['updatedAt']) ? (string) $raw['updatedAt'] : null,
            'products' => is_array($raw['products'] ?? null) ? $raw['products'] : [],
        ];
        return self::$cache;
    }

    /**
     * @param array{updatedAt:?string,products:array<string,mixed>} $data
     */
    public static function save(array $data): void
    {
        $path = self::cachePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = [
            'updatedAt' => $data['updatedAt'] ?? gmdate('c'),
            'products' => $data['products'] ?? [],
        ];
        @file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        self::$cache = $payload;
    }

    public static function cachePath(): string
    {
        return dirname(__DIR__, 2) . self::CACHE_REL;
    }

    /**
     * Discover current product paths from Apple landing pages and scrape regional prices.
     *
     * @param list<string>|null $regionFilter
     * @param bool $quick When true, only scrape the known default model keys (faster).
     * @return array{updatedAt:string,products:array<string,mixed>,stats:array<string,int>}
     */
    public static function refresh(?array $regionFilter = null, bool $quick = false): array
    {
        $products = self::load()['products'] ?? [];
        if (!is_array($products)) {
            $products = [];
        }
        $stats = ['fetched' => 0, 'priced' => 0, 'failed' => 0];

        $models = $quick ? self::defaultModels() : self::discoverModels();
        foreach ($models as $item) {
            $key = $item['key'];
            $category = $item['category'];
            $shopSegment = $item['shop'];
            if (!isset($products[$key]) || !is_array($products[$key])) {
                $products[$key] = [
                    'category' => $category,
                    'name' => $item['name'],
                    'prices' => [],
                ];
            } else {
                $products[$key]['category'] = $category;
                $products[$key]['name'] = $item['name'];
                if (!isset($products[$key]['prices']) || !is_array($products[$key]['prices'])) {
                    $products[$key]['prices'] = [];
                }
            }
            foreach (self::LOCALES as $region => $locale) {
                if ($locale === null) {
                    continue;
                }
                if ($regionFilter !== null && !in_array($region, $regionFilter, true)) {
                    continue;
                }
                $url = self::storeUrl($locale, $shopSegment, $key);
                $stats['fetched']++;
                $price = self::fetchStartingPrice($url, $region);
                if ($price === null) {
                    $stats['failed']++;
                    usleep(120000);
                    continue;
                }
                $products[$key]['prices'][$region] = [
                    'amount' => $price['amount'],
                    'currency' => $price['currency'],
                    'url' => $url,
                ];
                $stats['priced']++;
                usleep(150000);
            }
            // Checkpoint after each product so a long run is not lost.
            self::save(['updatedAt' => gmdate('c'), 'products' => $products]);
        }

        $data = [
            'updatedAt' => gmdate('c'),
            'products' => $products,
            'stats' => $stats,
        ];
        self::save($data);
        return $data;
    }

    /**
     * @return list<array{key:string,category:string,shop:string,name:string}>
     */
    public static function defaultModels(): array
    {
        $defaults = [
            ['iphone-16', 'phone', 'buy-iphone'],
            ['iphone-16-plus', 'phone', 'buy-iphone'],
            ['iphone-16-pro', 'phone', 'buy-iphone'],
            ['iphone-16-pro-max', 'phone', 'buy-iphone'],
            ['iphone-16e', 'phone', 'buy-iphone'],
            ['iphone-17', 'phone', 'buy-iphone'],
            ['iphone-17-pro', 'phone', 'buy-iphone'],
            ['iphone-17-pro-max', 'phone', 'buy-iphone'],
            ['iphone-17e', 'phone', 'buy-iphone'],
            ['iphone-air', 'phone', 'buy-iphone'],
            ['ipad', 'tablet', 'buy-ipad'],
            ['ipad-air', 'tablet', 'buy-ipad'],
            ['ipad-pro', 'tablet', 'buy-ipad'],
            ['ipad-mini', 'tablet', 'buy-ipad'],
            ['watch-series-11', 'watch', 'buy-watch'],
            ['watch-se', 'watch', 'buy-watch'],
            ['watch-ultra-2', 'watch', 'buy-watch'],
        ];
        $out = [];
        foreach ($defaults as [$key, $category, $shop]) {
            $out[] = ['key' => $key, 'category' => $category, 'shop' => $shop, 'name' => $key];
        }
        return $out;
    }

    /**
     * Seed known current MSRPs when live scrape is unavailable.
     *
     * @return array{updatedAt:string,products:array<string,mixed>}
     */
    public static function seedFallback(): array
    {
        // Known current US Apple Store starting prices - other regions filled by refresh scrape only.
        $usd = [
            'iphone-16' => 799,
            'iphone-16-plus' => 899,
            'iphone-16-pro' => 999,
            'iphone-16-pro-max' => 1199,
            'iphone-16e' => 599,
            'iphone-17' => 799,
            'iphone-17-pro' => 1099,
            'iphone-17-pro-max' => 1199,
            'iphone-17e' => 599,
            'iphone-air' => 999,
            'ipad' => 349,
            'ipad-air' => 599,
            'ipad-pro' => 999,
            'ipad-mini' => 499,
            'watch-series-10' => 399,
            'watch-series-11' => 399,
            'watch-ultra-2' => 799,
            'watch-se' => 249,
        ];

        $prev = self::load();
        $products = is_array($prev['products'] ?? null) ? $prev['products'] : [];
        foreach ($usd as $key => $amount) {
            $category = str_starts_with($key, 'ipad') ? 'tablet' : (str_starts_with($key, 'watch') ? 'watch' : 'phone');
            $shop = $category === 'tablet' ? 'buy-ipad' : ($category === 'watch' ? 'buy-watch' : 'buy-iphone');
            if (!isset($products[$key]) || !is_array($products[$key])) {
                $products[$key] = ['category' => $category, 'name' => $key, 'prices' => []];
            }
            if (!isset($products[$key]['prices']['US'])) {
                $products[$key]['prices']['US'] = [
                    'amount' => (float) $amount,
                    'currency' => 'USD',
                    'url' => self::storeUrl('', $shop, $key),
                ];
            }
        }

        $data = ['updatedAt' => gmdate('c'), 'products' => $products];
        self::save($data);
        return $data;
    }

    /**
     * @return list<array{key:string,category:string,shop:string,name:string}>
     */
    public static function discoverModels(): array
    {
        $found = [];
        $pages = [
            ['url' => 'https://www.apple.com/shop/buy-iphone', 'category' => 'phone', 'shop' => 'buy-iphone', 'prefix' => 'iphone-'],
            ['url' => 'https://www.apple.com/shop/buy-ipad', 'category' => 'tablet', 'shop' => 'buy-ipad', 'prefix' => 'ipad'],
            ['url' => 'https://www.apple.com/shop/buy-watch', 'category' => 'watch', 'shop' => 'buy-watch', 'prefix' => 'watch'],
        ];
        foreach ($pages as $page) {
            $html = self::fetchHtml($page['url']);
            if ($html === null) {
                continue;
            }
            $pattern = '#/shop/' . preg_quote($page['shop'], '#') . '/([a-z0-9-]+)#i';
            if (!preg_match_all($pattern, $html, $matches)) {
                continue;
            }
            foreach ($matches[1] as $slug) {
                $slug = strtolower($slug);
                if ($slug === '' || str_contains($slug, 'attach') || str_contains($slug, 'accessories')) {
                    continue;
                }
                if ($page['category'] === 'phone' && !str_starts_with($slug, 'iphone')) {
                    continue;
                }
                if ($page['category'] === 'tablet' && !str_starts_with($slug, 'ipad')) {
                    continue;
                }
                if ($page['category'] === 'watch' && !str_starts_with($slug, 'apple-watch') && !str_starts_with($slug, 'watch')) {
                    continue;
                }
                // Normalize apple-watch-series-10 → watch-series-10
                $key = $slug;
                if (str_starts_with($key, 'apple-watch-')) {
                    $key = 'watch-' . substr($key, strlen('apple-watch-'));
                }
                $found[$key] = [
                    'key' => $key,
                    'category' => $page['category'],
                    'shop' => $page['shop'],
                    'name' => $slug,
                ];
            }
        }

        // Ensure common current keys exist even if discovery missed them.
        foreach (self::defaultModels() as $row) {
            $key = $row['key'];
            if (!isset($found[$key])) {
                $found[$key] = $row;
            }
        }

        return array_values($found);
    }

    public static function storeUrl(string $locale, string $shopSegment, string $productKey): string
    {
        $pathKey = $productKey;
        if (str_starts_with($productKey, 'watch-') && $shopSegment === 'buy-watch') {
            $pathKey = 'apple-' . $productKey; // apple-watch-series-10
            // Some locales use apple-watch-ultra-2 etc.
        }
        $prefix = $locale === '' ? '' : '/' . trim($locale, '/');
        return 'https://www.apple.com' . $prefix . '/shop/' . $shopSegment . '/' . rawurlencode($pathKey);
    }

    /**
     * @return array{amount:float,currency:string}|null
     */
    public static function fetchStartingPrice(string $url, string $region): ?array
    {
        $html = self::fetchHtml($url);
        if ($html === null || $html === '') {
            return null;
        }

        $meta = Pricing::regions()[$region] ?? Pricing::regions()['US'];
        $currency = $meta['currency'];
        $symbol = $meta['symbol'];

        $fullCandidates = [];
        if (preg_match_all('/"fullPrice"\s*:\s*(?P<amt>[0-9]+(?:\.[0-9]+)?)/i', $html, $m)) {
            foreach ($m['amt'] as $amt) {
                $n = (float) $amt;
                if ($n >= 199 && $n < 5000000) {
                    $fullCandidates[] = $n;
                }
            }
        }
        sort($fullCandidates);
        $minFull = $fullCandidates[0] ?? null;

        // Prefer embedded fullPrice (device configs). "From …" often includes other models / EMI.
        if ($minFull !== null) {
            return ['amount' => $minFull, 'currency' => $currency];
        }

        $fromPatterns = [
            'USD' => '/From\s*(?:US\$|\$)\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'GBP' => '/From\s*£\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'EUR' => '/From\s*€\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'INR' => '/From\s*₹\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'JPY' => '/From\s*¥\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'KRW' => '/From\s*₩\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'CNY' => '/From\s*¥\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'AUD' => '/From\s*A\$\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'CAD' => '/From\s*C\$\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'SGD' => '/From\s*S\$\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'MYR' => '/From\s*RM\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'THB' => '/From\s*฿\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'IDR' => '/From\s*Rp\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'PHP' => '/From\s*₱\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'VND' => '/From\s*₫\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'AED' => '/From\s*AED\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
            'SAR' => '/From\s*SAR\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i',
        ];
        $fromMatches = [];
        $pattern = $fromPatterns[$currency] ?? null;
        if ($pattern === null && $symbol !== '') {
            $pattern = '/From\s*' . preg_quote($symbol, '/') . '\s*([0-9][0-9,]*(?:\.[0-9]+)?)/i';
        }
        if ($pattern && preg_match_all($pattern, $html, $m)) {
            foreach ($m[1] as $amt) {
                $n = (float) str_replace(',', '', $amt);
                if ($n > 50) {
                    $fromMatches[] = $n;
                }
            }
        }
        if ($fromMatches !== []) {
            sort($fromMatches);
            // Largest "From" is less likely to be a cheap accessory/EMI teaser on mixed pages.
            return ['amount' => $fromMatches[count($fromMatches) - 1], 'currency' => $currency];
        }

        return null;
    }

    private static function fetchHtml(string $url): ?string
    {
        $curl = curl_init($url);
        if ($curl === false) {
            return null;
        }
        $referer = 'https://www.apple.com/shop/buy-iphone';
        if (preg_match('#https://www\.apple\.com(/[a-z]{2}(?:-[a-z]+)?)?/shop/(buy-[a-z]+)/#i', $url, $m)) {
            $referer = 'https://www.apple.com' . ($m[1] ?? '') . '/shop/' . $m[2];
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 22,
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml',
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept-Language: en-US,en;q=0.9',
                'Referer: ' . $referer,
            ],
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $final = (string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);
        curl_close($curl);
        if (!is_string($body) || $body === '' || $status < 200 || $status >= 400) {
            return null;
        }
        // Soft landing redirects (marketing /iphone/) are not shop config pages.
        if (str_contains($final, '/shop/buy-') === false && !str_contains($url, '/shop/buy-')) {
            return null;
        }
        if (preg_match('#apple\.com/(?:[a-z]{2}/)?iphone/?$#i', $final)) {
            return null;
        }
        return $body;
    }

    private static function formatLabel(float $amount, string $currency, string $symbol): string
    {
        $whole = in_array($currency, ['JPY', 'KRW', 'VND', 'IDR', 'MMK', 'BDT'], true);
        $formatted = number_format($amount, $whole ? 0 : 2, '.', ',');
        if ($currency === 'MMK') {
            return 'Ks ' . $formatted;
        }
        if (in_array($symbol, ['$', '£', '€', '¥', '₩', '₹', '฿', '₱', '₫', '৳'], true)) {
            return $symbol . $formatted;
        }
        return $symbol . ' ' . $formatted;
    }
}
