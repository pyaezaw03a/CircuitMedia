<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Region-aware display pricing with live FX rates and Myanmar CEIR Paid/Unpaid estimates.
 */
final class Pricing
{
    public const COOKIE = 'cm_region';
    public const MODE_COOKIE = 'cm_region_mode';
    public const MODE_AUTO = 'auto';
    public const MODE_MANUAL = 'manual';

    /** @var array<string, array{currency:string,locale:string,symbol:string,name:string}> */
    private const REGIONS = [
        'US' => ['currency' => 'USD', 'locale' => 'en-US', 'symbol' => '$', 'name' => 'United States'],
        'MM' => ['currency' => 'MMK', 'locale' => 'en-MM', 'symbol' => 'Ks', 'name' => 'Myanmar'],
        'GB' => ['currency' => 'GBP', 'locale' => 'en-GB', 'symbol' => '£', 'name' => 'United Kingdom'],
        'EU' => ['currency' => 'EUR', 'locale' => 'en-IE', 'symbol' => '€', 'name' => 'Eurozone'],
        'IN' => ['currency' => 'INR', 'locale' => 'en-IN', 'symbol' => '₹', 'name' => 'India'],
        'SG' => ['currency' => 'SGD', 'locale' => 'en-SG', 'symbol' => 'S$', 'name' => 'Singapore'],
        'TH' => ['currency' => 'THB', 'locale' => 'en-TH', 'symbol' => '฿', 'name' => 'Thailand'],
        'MY' => ['currency' => 'MYR', 'locale' => 'en-MY', 'symbol' => 'RM', 'name' => 'Malaysia'],
        'ID' => ['currency' => 'IDR', 'locale' => 'id-ID', 'symbol' => 'Rp', 'name' => 'Indonesia'],
        'PH' => ['currency' => 'PHP', 'locale' => 'en-PH', 'symbol' => '₱', 'name' => 'Philippines'],
        'VN' => ['currency' => 'VND', 'locale' => 'vi-VN', 'symbol' => '₫', 'name' => 'Vietnam'],
        'JP' => ['currency' => 'JPY', 'locale' => 'ja-JP', 'symbol' => '¥', 'name' => 'Japan'],
        'KR' => ['currency' => 'KRW', 'locale' => 'ko-KR', 'symbol' => '₩', 'name' => 'South Korea'],
        'CN' => ['currency' => 'CNY', 'locale' => 'zh-CN', 'symbol' => '¥', 'name' => 'China'],
        'AU' => ['currency' => 'AUD', 'locale' => 'en-AU', 'symbol' => 'A$', 'name' => 'Australia'],
        'CA' => ['currency' => 'CAD', 'locale' => 'en-CA', 'symbol' => 'C$', 'name' => 'Canada'],
        'AE' => ['currency' => 'AED', 'locale' => 'en-AE', 'symbol' => 'AED', 'name' => 'UAE'],
        'SA' => ['currency' => 'SAR', 'locale' => 'en-SA', 'symbol' => 'SAR', 'name' => 'Saudi Arabia'],
        'DE' => ['currency' => 'EUR', 'locale' => 'de-DE', 'symbol' => '€', 'name' => 'Germany'],
        'FR' => ['currency' => 'EUR', 'locale' => 'fr-FR', 'symbol' => '€', 'name' => 'France'],
        'BD' => ['currency' => 'BDT', 'locale' => 'en-BD', 'symbol' => '৳', 'name' => 'Bangladesh'],
    ];

    /** Eurozone country codes that map to region EU when detected. */
    private const EUROZONE = [
        'AT', 'BE', 'CY', 'EE', 'FI', 'FR', 'DE', 'GR', 'IE', 'IT',
        'LV', 'LT', 'LU', 'MT', 'NL', 'PT', 'SK', 'SI', 'ES',
    ];

    /** @var array{mode:string,region:string,detected:string,rates:array<string,float>,fetchedAt:?string}|null */
    private static ?array $runtime = null;

    public static function clearRuntime(): void
    {
        self::$runtime = null;
    }

    /** @return array<string, array{currency:string,locale:string,symbol:string,name:string}> */
    public static function regions(): array
    {
        return self::REGIONS;
    }

    public static function isValidRegion(string $code): bool
    {
        return isset(self::REGIONS[strtoupper($code)]);
    }

    public static function detectCountryCode(): string
    {
        // Browser-verified hint (Cloudflare/client geo) wins over host CDN headers.
        // Shared hosts often attach a proxy/datacenter country (e.g. SA) that is not the visitor.
        $hint = strtoupper(trim((string) ($_COOKIE['cm_geo_hint'] ?? '')));
        if (self::isCountryCode($hint)) {
            return $hint;
        }

        $candidates = [
            $_SERVER['HTTP_CF_IPCOUNTRY'] ?? '',
            $_SERVER['HTTP_CLOUDFRONT_VIEWER_COUNTRY'] ?? '',
            $_SERVER['HTTP_X_COUNTRY_CODE'] ?? '',
            $_SERVER['HTTP_X_APPENGINE_COUNTRY'] ?? '',
            $_SERVER['GEOIP_COUNTRY_CODE'] ?? '',
        ];
        foreach ($candidates as $raw) {
            $code = strtoupper(trim((string) $raw));
            if (self::isCountryCode($code)) {
                return $code;
            }
        }

        $ip = self::clientIp();
        if ($ip !== '' && !self::isPrivateIp($ip)) {
            $fromIp = self::lookupCountryByIp($ip);
            if (self::isCountryCode($fromIp)) {
                return $fromIp;
            }
        }

        return 'US';
    }

    public static function isCountryCode(string $code): bool
    {
        $code = strtoupper(trim($code));
        return $code !== '' && $code !== 'XX' && $code !== 'T1' && (bool) preg_match('/^[A-Z]{2}$/', $code);
    }

    public static function clientIp(): string
    {
        $candidates = [
            $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
            $_SERVER['HTTP_TRUE_CLIENT_IP'] ?? '',
            $_SERVER['HTTP_X_REAL_IP'] ?? '',
            $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
            $_SERVER['REMOTE_ADDR'] ?? '',
        ];
        foreach ($candidates as $raw) {
            $raw = trim((string) $raw);
            if ($raw === '') {
                continue;
            }
            // X-Forwarded-For may be a list: client, proxy1, proxy2
            if (str_contains($raw, ',')) {
                $raw = trim(explode(',', $raw, 2)[0]);
            }
            if (filter_var($raw, FILTER_VALIDATE_IP)) {
                return $raw;
            }
        }
        return '';
    }

    public static function isPrivateIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }

    /**
     * Apply a browser-supplied country hint (e.g. Cloudflare trace loc=MM) for Auto mode.
     */
    public static function applyGeoHint(string $country): array
    {
        $country = strtoupper(trim($country));
        if (!self::isCountryCode($country)) {
            return self::bootstrap();
        }

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
        setcookie('cm_geo_hint', $country, [
            'expires' => time() + 60 * 60 * 24,
            'path' => '/',
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['cm_geo_hint'] = $country;

        // Force re-resolve with the new hint.
        self::clearRuntime();
        $detected = self::mapCountryToRegion($country);
        $mode = strtolower(trim((string) ($_COOKIE[self::MODE_COOKIE] ?? self::MODE_AUTO)));
        if ($mode !== self::MODE_MANUAL) {
            self::persist(self::MODE_AUTO, $detected);
        }
        return self::bootstrap();
    }

    private static function lookupCountryByIp(string $ip): string
    {
        $cacheDir = dirname(__DIR__, 2) . '/data/cache/geo-ip';
        $cacheFile = $cacheDir . '/' . hash('sha256', $ip) . '.json';
        if (is_file($cacheFile) && filemtime($cacheFile) > time() - 86400) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            $code = strtoupper(trim((string) ($cached['country'] ?? '')));
            if (self::isCountryCode($code)) {
                return $code;
            }
        }

        $url = 'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode';
        $curl = curl_init($url);
        if ($curl === false) {
            return '';
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($curl);
        curl_close($curl);
        if (!is_string($body) || $body === '') {
            return '';
        }
        $data = json_decode($body, true);
        if (!is_array($data) || ($data['status'] ?? '') !== 'success') {
            return '';
        }
        $code = strtoupper(trim((string) ($data['countryCode'] ?? '')));
        if (!self::isCountryCode($code)) {
            return '';
        }
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        @file_put_contents($cacheFile, json_encode(['country' => $code, 'ip' => $ip, 'at' => gmdate('c')]));
        return $code;
    }

    public static function mapCountryToRegion(string $country): string
    {
        $country = strtoupper(trim($country));
        if ($country === '' || $country === 'XX') {
            return 'US';
        }
        if (isset(self::REGIONS[$country])) {
            return $country;
        }
        if (in_array($country, self::EUROZONE, true)) {
            return 'EU';
        }
        return 'US';
    }

    /**
     * Resolve active region from query / cookie / IP auto-detect.
     *
     * @return array{mode:string,region:string,detected:string}
     */
    public static function resolve(): array
    {
        $detectedCountry = self::detectCountryCode();
        $detected = self::mapCountryToRegion($detectedCountry);

        $queryRegion = strtoupper(trim((string) ($_GET['region'] ?? '')));
        $queryMode = strtolower(trim((string) ($_GET['region_mode'] ?? '')));
        $cookieRegion = strtoupper(trim((string) ($_COOKIE[self::COOKIE] ?? '')));
        $cookieMode = strtolower(trim((string) ($_COOKIE[self::MODE_COOKIE] ?? self::MODE_AUTO)));

        if ($queryRegion === 'AUTO' || $queryMode === self::MODE_AUTO) {
            self::persist(self::MODE_AUTO, $detected);
            return ['mode' => self::MODE_AUTO, 'region' => $detected, 'detected' => $detected];
        }

        if ($queryRegion !== '' && self::isValidRegion($queryRegion)) {
            self::persist(self::MODE_MANUAL, $queryRegion);
            return ['mode' => self::MODE_MANUAL, 'region' => $queryRegion, 'detected' => $detected];
        }

        if ($cookieMode === self::MODE_MANUAL && self::isValidRegion($cookieRegion)) {
            return ['mode' => self::MODE_MANUAL, 'region' => $cookieRegion, 'detected' => $detected];
        }

        return ['mode' => self::MODE_AUTO, 'region' => $detected, 'detected' => $detected];
    }

    public static function persist(string $mode, string $region): void
    {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443');
        $opts = [
            'expires' => time() + 60 * 60 * 24 * 365,
            'path' => '/',
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ];
        setcookie(self::MODE_COOKIE, $mode === self::MODE_MANUAL ? self::MODE_MANUAL : self::MODE_AUTO, $opts);
        setcookie(self::COOKIE, strtoupper($region), $opts);
        $_COOKIE[self::MODE_COOKIE] = $mode === self::MODE_MANUAL ? self::MODE_MANUAL : self::MODE_AUTO;
        $_COOKIE[self::COOKIE] = strtoupper($region);
    }

    /**
     * @return array<string, float> currency => rate from USD
     */
    public static function getRates(): array
    {
        $cached = self::readCache();
        if ($cached !== null) {
            return $cached['rates'];
        }

        $rates = self::fetchRates();
        self::writeCache($rates);
        return $rates;
    }

    /**
     * Full bootstrap payload for layout / API / JS.
     *
     * @return array{
     *   mode:string,
     *   region:string,
     *   detected:string,
     *   currency:string,
     *   rates:array<string,float>,
     *   fetchedAt:?string,
     *   regions:array<string,array{currency:string,locale:string,symbol:string,name:string}>,
     *   ceir:array{taxFactor:float,url:string}
     * }
     */
    public static function bootstrap(): array
    {
        if (self::$runtime !== null) {
            $resolved = [
                'mode' => self::$runtime['mode'],
                'region' => self::$runtime['region'],
                'detected' => self::$runtime['detected'],
            ];
            $rates = self::$runtime['rates'];
            $fetchedAt = self::$runtime['fetchedAt'];
        } else {
            $resolved = self::resolve();
            $cache = self::readCache();
            $rates = $cache['rates'] ?? self::getRates();
            $fetchedAt = $cache['fetchedAt'] ?? gmdate('c');
            if ($cache === null) {
                $rates = self::getRates();
                $cache = self::readCache();
                $fetchedAt = $cache['fetchedAt'] ?? gmdate('c');
            }
            self::$runtime = [
                'mode' => $resolved['mode'],
                'region' => $resolved['region'],
                'detected' => $resolved['detected'],
                'rates' => $rates,
                'fetchedAt' => $fetchedAt,
            ];
        }

        $region = $resolved['region'];
        $meta = self::REGIONS[$region] ?? self::REGIONS['US'];

        return [
            'mode' => $resolved['mode'],
            'region' => $region,
            'detected' => $resolved['detected'],
            'currency' => $meta['currency'],
            'rates' => $rates,
            'fetchedAt' => $fetchedAt,
            'regions' => self::REGIONS,
            'ceir' => [
                'taxFactor' => self::ceirTaxFactor(),
                'url' => self::ceirUrl(),
            ],
            'disclaimer' => self::disclaimer(),
            'noAppleStore' => array_keys(array_filter(
                AppleOfficialPrices::locales(),
                static fn ($locale) => $locale === null
            )),
        ];
    }

    /** Shared accuracy notice shown for every region. */
    public static function disclaimer(): string
    {
        return 'Prices may not be accurate. Regional taxes, import duties, retailer margins, promotions, shipping, and other local conditions can change the final amount you pay. Treat all figures as estimates only.';
    }

    public static function ceirTaxFactor(): float
    {
        $factor = (float) \app_config('env.ceir_mm_tax_factor', 1.12);
        return $factor > 1 ? $factor : 1.12;
    }

    public static function ceirUrl(): string
    {
        $url = trim((string) \app_config('env.ceir_mm_url', 'https://ceir.gov.mm'));
        return $url !== '' ? $url : 'https://ceir.gov.mm';
    }

    /**
     * Structured display price for a catalog USD amount.
     *
     * @param array<string, mixed>|null $device Optional device for Apple Store official pricing.
     * @return array<string, mixed>
     */
    public static function formatDevicePrice(mixed $usd, ?string $region = null, ?array $device = null): array
    {
        $boot = self::bootstrap();
        $region = $region !== null && self::isValidRegion($region) ? strtoupper($region) : $boot['region'];
        $meta = self::REGIONS[$region] ?? self::REGIONS['US'];
        $currency = $meta['currency'];
        $symbol = $meta['symbol'];

        $officialPack = $device ? AppleOfficialPrices::forDevice($device) : ['key' => '', 'prices' => [], 'updatedAt' => null];
        $officialByRegion = is_array($officialPack['prices'] ?? null) ? $officialPack['prices'] : [];
        $officialHit = $officialByRegion[$region] ?? null;

        // Apple Store MSRP for regions that sell on apple.com (not MM/BD).
        if (is_array($officialHit) && !empty($officialHit['amount']) && AppleOfficialPrices::hasStore($region)) {
            $amount = (float) $officialHit['amount'];
            $currency = strtoupper((string) ($officialHit['currency'] ?? $currency));
            $symbol = (self::REGIONS[$region]['symbol'] ?? $symbol);
            $display = (string) ($officialHit['label'] ?? self::formatMoney($amount, $currency, $meta['locale'], $symbol));
            $from = 'From ' . $display;
            return [
                'available' => true,
                'region' => $region,
                'currency' => $currency,
                'symbol' => $symbol,
                'amount' => $amount,
                'label' => $from,
                'display' => $display,
                'html' => htmlspecialchars($display, ENT_QUOTES, 'UTF-8'),
                'card' => $from,
                'myanmar' => false,
                'unpaid' => null,
                'paid' => null,
                'unpaidLabel' => null,
                'paidLabel' => null,
                'note' => null,
                'ceirUrl' => null,
                'disclaimer' => self::disclaimer(),
                'source' => 'apple_store',
                'sourceLabel' => 'Apple Store',
                'sourceUrl' => (string) ($officialHit['url'] ?? ''),
                'officialByRegion' => $officialByRegion,
                'appleKey' => (string) ($officialPack['key'] ?? ''),
            ];
        }

        if (!is_numeric($usd) || (float) $usd <= 0) {
            return [
                'available' => false,
                'region' => $region,
                'currency' => $currency,
                'symbol' => $symbol,
                'amount' => null,
                'label' => 'Price varies by region',
                'display' => 'Varies by region',
                'html' => 'Price varies by region',
                'card' => 'Price varies by region',
                'myanmar' => $region === 'MM',
                'unpaid' => null,
                'paid' => null,
                'unpaidLabel' => null,
                'paidLabel' => null,
                'note' => null,
                'ceirUrl' => null,
                'disclaimer' => self::disclaimer(),
                'source' => 'estimate',
                'sourceLabel' => 'Listed price',
                'sourceUrl' => '',
                'officialByRegion' => $officialByRegion,
                'appleKey' => (string) ($officialPack['key'] ?? ''),
            ];
        }

        $usd = (float) $usd;
        $rate = self::rateForCurrency($currency, $boot['rates']);
        $amount = $usd * $rate;

        if ($region === 'MM') {
            $unpaid = self::roundMoney($amount, 'MMK');
            $paid = self::roundMoney($unpaid * self::ceirTaxFactor(), 'MMK');
            $unpaidLabel = self::formatMoney($unpaid, 'MMK', $meta['locale'], $symbol);
            $paidLabel = self::formatMoney($paid, 'MMK', $meta['locale'], $symbol);
            $note = 'Estimate: CEIR Paid includes ~12% (5% customs + 5% commercial tax + 2% advanced income tax). Penalties may apply. Official assessment: ceir.gov.mm';
            $html = '<div class="price-ceir">'
                . '<div class="price-ceir-row"><span>CEIR Unpaid</span><strong>' . htmlspecialchars($unpaidLabel, ENT_QUOTES, 'UTF-8') . '</strong></div>'
                . '<div class="price-ceir-row"><span>CEIR Paid (est.)</span><strong>' . htmlspecialchars($paidLabel, ENT_QUOTES, 'UTF-8') . '</strong></div>'
                . '<p class="price-ceir-note">Live FX + ~12% CEIR tax stack. Penalties may apply.'
                . ' <a href="' . htmlspecialchars(self::ceirUrl(), ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">ceir.gov.mm</a></p>'
                . '</div>';
            // Short card label - full CEIR unpaid/paid lives in html / device pages.
            $card = $unpaidLabel;

            return [
                'available' => true,
                'region' => $region,
                'currency' => 'MMK',
                'symbol' => $symbol,
                'amount' => $unpaid,
                'label' => 'Unpaid ' . $unpaidLabel . ' · Paid est. ' . $paidLabel,
                'display' => $paidLabel,
                'html' => $html,
                'card' => $card,
                'myanmar' => true,
                'unpaid' => $unpaid,
                'paid' => $paid,
                'unpaidLabel' => $unpaidLabel,
                'paidLabel' => $paidLabel,
                'note' => $note,
                'ceirUrl' => self::ceirUrl(),
                'disclaimer' => self::disclaimer(),
                'source' => 'estimate',
                'sourceLabel' => 'Estimate',
                'sourceUrl' => '',
                'officialByRegion' => $officialByRegion,
                'appleKey' => (string) ($officialPack['key'] ?? ''),
            ];
        }

        $rounded = self::roundMoney($amount, $currency);
        $display = self::formatMoney($rounded, $currency, $meta['locale'], $symbol);
        $from = 'From ' . $display;

        return [
            'available' => true,
            'region' => $region,
            'currency' => $currency,
            'symbol' => $symbol,
            'amount' => $rounded,
            'label' => $from,
            'display' => $display,
            'html' => htmlspecialchars($display, ENT_QUOTES, 'UTF-8'),
            'card' => $from,
            'myanmar' => false,
            'unpaid' => null,
            'paid' => null,
            'unpaidLabel' => null,
            'paidLabel' => null,
            'note' => null,
            'ceirUrl' => null,
            'disclaimer' => self::disclaimer(),
            'source' => 'estimate',
            'sourceLabel' => 'Listed price',
            'sourceUrl' => '',
            'officialByRegion' => $officialByRegion,
            'appleKey' => (string) ($officialPack['key'] ?? ''),
        ];
    }

    /** @param array<string, float> $rates */
    private static function rateForCurrency(string $currency, array $rates): float
    {
        $currency = strtoupper($currency);
        if ($currency === 'USD') {
            return 1.0;
        }
        $rate = $rates[$currency] ?? null;
        if (is_numeric($rate) && (float) $rate > 0) {
            return (float) $rate;
        }
        // Conservative fallbacks if API omits a currency.
        // MMK uses the street/market band, never the official ~2,100 CBM reference.
        $fallback = [
            'MMK' => 4300.0,
            'EUR' => 0.92,
            'GBP' => 0.79,
            'INR' => 83.0,
            'SGD' => 1.34,
            'THB' => 35.0,
            'MYR' => 4.7,
            'IDR' => 15800.0,
            'PHP' => 58.0,
            'VND' => 25400.0,
            'JPY' => 150.0,
            'KRW' => 1350.0,
            'CNY' => 7.2,
            'AUD' => 1.52,
            'CAD' => 1.36,
            'AED' => 3.67,
            'SAR' => 3.75,
            'BDT' => 110.0,
        ];
        return $fallback[$currency] ?? 1.0;
    }

    private static function roundMoney(float $amount, string $currency): float
    {
        $currency = strtoupper($currency);
        if (in_array($currency, ['JPY', 'KRW', 'VND', 'IDR', 'MMK', 'BDT'], true)) {
            return (float) round($amount);
        }
        return round($amount, 2);
    }

    private static function formatMoney(float $amount, string $currency, string $locale, string $symbol): string
    {
        $currency = strtoupper($currency);
        $decimals = in_array($currency, ['JPY', 'KRW', 'VND', 'IDR', 'MMK', 'BDT'], true) ? 0 : 2;
        $formatted = number_format($amount, $decimals, '.', ',');
        if ($currency === 'MMK') {
            return 'Ks ' . $formatted;
        }
        if (in_array($symbol, ['$', '£', '€', '¥', '₩', '₹', '฿', '₱', '₫', '৳'], true)) {
            return $symbol . $formatted;
        }
        return $symbol . ' ' . $formatted;
    }

    /**
     * @return array{rates:array<string,float>,fetchedAt:string}|null
     */
    private static function readCache(): ?array
    {
        $path = self::cachePath();
        if (!is_file($path)) {
            return null;
        }
        $ttl = (int) \app_config('env.fx_cache_ttl', 43200);
        if ($ttl < 300) {
            $ttl = 43200;
        }
        if (filemtime($path) !== false && (time() - (int) filemtime($path)) > $ttl) {
            return null;
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !is_array($decoded['rates'] ?? null)) {
            return null;
        }
        $rates = [];
        foreach ($decoded['rates'] as $code => $value) {
            if (is_string($code) && is_numeric($value) && (float) $value > 0) {
                $rates[strtoupper($code)] = (float) $value;
            }
        }
        $rates['USD'] = 1.0;
        if ($rates === [] || count($rates) < 5) {
            return null;
        }
        // Official CBM/ER-API MMK (~2,100) is not a street rate - force a refresh.
        $mmk = $rates['MMK'] ?? 0.0;
        if ($mmk <= 0 || self::isOfficialMmk($mmk)) {
            return null;
        }
        return [
            'rates' => $rates,
            'fetchedAt' => (string) ($decoded['fetchedAt'] ?? gmdate('c', (int) filemtime($path))),
        ];
    }

    /** @param array<string, float> $rates */
    private static function writeCache(array $rates): void
    {
        $dir = dirname(self::cachePath());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $payload = json_encode([
            'fetchedAt' => gmdate('c'),
            'rates' => $rates,
        ], JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return;
        }
        @file_put_contents(self::cachePath(), $payload, LOCK_EX);
    }

    private static function cachePath(): string
    {
        return dirname(__DIR__, 2) . '/data/cache/fx-rates.json';
    }

    /** Official CBM/international feeds still quote ~2,100 MMK per USD. */
    private static function isOfficialMmk(float $rate): bool
    {
        return $rate >= 1800.0 && $rate <= 2300.0;
    }

    private static function isStreetMmk(float $rate): bool
    {
        return $rate >= 2500.0 && $rate <= 20000.0;
    }

    /** @return array<string, float> */
    private static function fetchRates(): array
    {
        $url = trim((string) \app_config('env.fx_api_url', 'https://open.er-api.com/v6/latest/USD'));
        if ($url === '') {
            $url = 'https://open.er-api.com/v6/latest/USD';
        }

        $json = self::httpGetJson($url);
        $rates = [];
        if (is_array($json)) {
            $map = $json['rates'] ?? null;
            if (is_array($map)) {
                foreach ($map as $code => $value) {
                    if (is_string($code) && is_numeric($value) && (float) $value > 0) {
                        $rates[strtoupper($code)] = (float) $value;
                    }
                }
            }
        }

        // Secondary source for international currencies if the primary feed failed.
        if ($rates === []) {
            $alt = self::httpGetJson('https://api.frankfurter.app/latest?from=USD');
            if (is_array($alt) && is_array($alt['rates'] ?? null)) {
                foreach ($alt['rates'] as $code => $value) {
                    if (is_string($code) && is_numeric($value) && (float) $value > 0) {
                        $rates[strtoupper($code)] = (float) $value;
                    }
                }
            }
        }

        $rates['USD'] = 1.0;
        // ER-API / Frankfurter quote the official ~2,100 CBM reference for MMK.
        // Street kyat always comes from Hello Linker, then CBM market trading rate.
        unset($rates['MMK']);
        $mmk = self::fetchMmkStreetRate();
        if ($mmk === null) {
            $mmk = self::lastKnownStreetMmk();
        }
        $rates['MMK'] = $mmk ?? 4300.0;
        return $rates;
    }

    private static function fetchMmkStreetRate(): ?float
    {
        $helloUrl = trim((string) \app_config(
            'env.fx_mmk_url',
            'https://hellolinker.net/rates/exchange-price'
        ));
        if ($helloUrl === '') {
            $helloUrl = 'https://hellolinker.net/rates/exchange-price';
        }
        $helloHtml = self::httpGet($helloUrl, 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8', 12);
        $fromHello = is_string($helloHtml) ? self::parseHelloLinkerUsdBuy($helloHtml) : null;
        if ($fromHello !== null) {
            return $fromHello;
        }

        $cbmUrl = trim((string) \app_config(
            'env.fx_mmk_fallback_url',
            'https://forex.cbm.gov.mm/index.php/fxrate'
        ));
        if ($cbmUrl === '') {
            $cbmUrl = 'https://forex.cbm.gov.mm/index.php/fxrate';
        }
        $cbmHtml = self::httpGet($cbmUrl, 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8', 12);
        if (is_string($cbmHtml)) {
            return self::parseCbmMarketUsd($cbmHtml);
        }
        return null;
    }

    private static function parseHelloLinkerUsdBuy(string $html): ?float
    {
        $pos = stripos($html, 'alt="usd"');
        if ($pos === false) {
            $pos = stripos($html, "alt='usd'");
        }
        if ($pos === false) {
            return null;
        }
        $chunk = substr($html, $pos, 1600);
        if (!preg_match_all('/>\s*(\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d+\.\d{2})\s*</', $chunk, $nums)) {
            return null;
        }
        foreach ($nums[1] as $raw) {
            $value = (float) str_replace(',', '', $raw);
            if (self::isStreetMmk($value)) {
                return $value;
            }
        }
        return null;
    }

    private static function parseCbmMarketUsd(string $html): ?float
    {
        if (!preg_match(
            '/<td[^>]*>\s*USD\s*<\/td>\s*<td[^>]*>[\s\S]*?<\/td>\s*<td[^>]*>\s*([\d,.]+)\s*<\/td>\s*<td[^>]*>\s*([\d,.]+)\s*<\/td>/i',
            $html,
            $match
        )) {
            return null;
        }
        $market = (float) str_replace(',', '', $match[2]);
        return self::isStreetMmk($market) ? $market : null;
    }

    private static function lastKnownStreetMmk(): ?float
    {
        $path = self::cachePath();
        if (!is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) @file_get_contents($path), true);
        if (!is_array($decoded) || !is_array($decoded['rates'] ?? null)) {
            return null;
        }
        $mmk = $decoded['rates']['MMK'] ?? $decoded['rates']['mmk'] ?? null;
        if (!is_numeric($mmk)) {
            return null;
        }
        $rate = (float) $mmk;
        return self::isStreetMmk($rate) ? $rate : null;
    }

    private static function httpGetJson(string $url): ?array
    {
        $body = self::httpGet($url, 'application/json', 8);
        if ($body === null) {
            return null;
        }
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : null;
    }

    private static function httpGet(string $url, string $accept, int $timeout): ?string
    {
        $timeout = max(4, $timeout);
        $ua = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                if ($ch === false) {
                    return null;
                }
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_CONNECTTIMEOUT => min(6, $timeout),
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_USERAGENT => $ua,
                    CURLOPT_HTTPHEADER => [
                        'Accept: ' . $accept,
                        'Accept-Language: en-US,en;q=0.9',
                    ],
                ]);
                $body = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if (!is_string($body) || $body === '' || $code >= 400) {
                    return null;
                }
                return $body;
            }

            $ctx = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => $timeout,
                    'header' => "Accept: {$accept}\r\nUser-Agent: {$ua}\r\nAccept-Language: en-US,en;q=0.9\r\n",
                ],
            ]);
            $body = @file_get_contents($url, false, $ctx);
            return is_string($body) && $body !== '' ? $body : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
