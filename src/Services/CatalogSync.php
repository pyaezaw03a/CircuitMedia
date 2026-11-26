<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;

/**
 * Discover newly published GSMArena devices and merge them into the local catalog overlay.
 */
final class CatalogSync
{
    private const LOCK_REL = '/data/cache/catalog-sync.lock';
    private const LATEST_CACHE_REL = '/data/cache/gsm-latest-slugs.json';
    private const AUTO_TTL = 3600;
    private const MAX_NEW_PER_RUN = 12;

    /**
     * Rate-limited auto sync for web requests (homepage / search / devices).
     *
     * @return array{ran:bool,added:int,checked:int,slugs:list<string>,error:?string}
     */
    public static function maybeAutoSync(): array
    {
        $lockPath = dirname(__DIR__, 2) . self::LOCK_REL;
        $dir = dirname($lockPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (is_file($lockPath) && filemtime($lockPath) > time() - self::AUTO_TTL) {
            return ['ran' => false, 'added' => 0, 'checked' => 0, 'slugs' => [], 'error' => null];
        }
        @file_put_contents($lockPath, gmdate('c'));
        try {
            return self::syncLatest(['limit' => self::MAX_NEW_PER_RUN]);
        } catch (Throwable $e) {
            return ['ran' => true, 'added' => 0, 'checked' => 0, 'slugs' => [], 'error' => $e->getMessage()];
        }
    }

    /**
     * @param array{limit?:int,force?:bool} $options
     * @return array{ran:bool,added:int,checked:int,slugs:list<string>,error:?string}
     */
    public static function syncLatest(array $options = []): array
    {
        $limit = max(1, min(40, (int) ($options['limit'] ?? self::MAX_NEW_PER_RUN)));
        $known = self::knownSourceSlugs();
        $candidates = self::discoverLatestSlugs();
        $checked = 0;
        $added = 0;
        $addedSlugs = [];

        foreach ($candidates as $slug) {
            if ($checked >= $limit) {
                break;
            }
            $slug = strtolower(trim($slug));
            if ($slug === '' || isset($known[$slug])) {
                continue;
            }
            $checked++;
            try {
                $seed = GsmArena::getGsmDevice($slug);
                if (Catalog::upsertSeed($seed)) {
                    $added++;
                    $addedSlugs[] = $slug;
                    $known[$slug] = true;
                }
            } catch (Throwable) {
                continue;
            }
            usleep(120000);
        }

        return [
            'ran' => true,
            'added' => $added,
            'checked' => $checked,
            'slugs' => $addedSlugs,
            'error' => null,
        ];
    }

    /**
     * Ingest one GSMArena device by slug or full URL.
     *
     * @return array<string, mixed>|null scored device
     */
    public static function ingestSlug(string $slugOrUrl): ?array
    {
        $slug = self::normalizeSlug($slugOrUrl);
        if ($slug === '') {
            return null;
        }
        try {
            $seed = GsmArena::getGsmDevice($slug);
            Catalog::upsertSeed($seed);
            $device = Catalog::toDevice($seed);
            Catalog::rememberFeatures($device, $seed);
            return $device;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return list<string>
     */
    public static function discoverLatestSlugs(): array
    {
        $cachePath = dirname(__DIR__, 2) . self::LATEST_CACHE_REL;
        if (is_file($cachePath) && filemtime($cachePath) > time() - 900) {
            $cached = json_decode((string) file_get_contents($cachePath), true);
            if (is_array($cached['slugs'] ?? null)) {
                return array_values(array_filter(array_map('strval', $cached['slugs'])));
            }
        }

        $html = self::fetchHtml('https://www.gsmarena.com/');
        $slugs = [];
        if (is_string($html) && $html !== '') {
            if (preg_match_all('/href="([a-z0-9_()+.-]+-\d{3,5})\.php"/i', $html, $matches)) {
                foreach ($matches[1] as $slug) {
                    $slug = strtolower($slug);
                    // Skip non-device utility pages.
                    if (str_contains($slug, 'compare') || str_contains($slug, 'network') || str_contains($slug, 'glossary')) {
                        continue;
                    }
                    $slugs[$slug] = true;
                }
            }
        }

        // Also peek top interest list from the specs API (often includes brand-new models).
        try {
            foreach (GsmArena::topGsmByInterest() as $item) {
                $slug = strtolower(trim((string) ($item['slug'] ?? '')));
                if ($slug !== '') {
                    $slugs[$slug] = true;
                }
            }
        } catch (Throwable) {
            // optional
        }

        $list = array_keys($slugs);
        $dir = dirname($cachePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($cachePath, json_encode(['updatedAt' => gmdate('c'), 'slugs' => $list], JSON_UNESCAPED_SLASHES));
        return $list;
    }

    public static function normalizeSlug(string $slugOrUrl): string
    {
        $raw = trim($slugOrUrl);
        if ($raw === '') {
            return '';
        }
        if (preg_match('/([a-z0-9_()+.-]+-\d{3,5})(?:\.php)?/i', $raw, $m)) {
            return strtolower($m[1]);
        }
        return strtolower(preg_replace('/\.php$/i', '', $raw) ?? $raw);
    }

    /** @return array<string, true> */
    private static function knownSourceSlugs(): array
    {
        $known = [];
        foreach (Catalog::allDevices() as $device) {
            foreach (['sourceSlug', 'slug', 'id'] as $key) {
                $value = strtolower(trim((string) ($device[$key] ?? '')));
                if ($value !== '') {
                    $known[$value] = true;
                }
            }
        }
        foreach (Catalog::overlaySeeds() as $seed) {
            $slug = strtolower(trim((string) ($seed['slug'] ?? '')));
            if ($slug !== '') {
                $known[$slug] = true;
            }
        }
        return $known;
    }

    private static function fetchHtml(string $url): ?string
    {
        $curl = curl_init($url);
        if ($curl === false) {
            return null;
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 18,
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml',
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept-Language: en-US,en;q=0.9',
            ],
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if (!is_string($body) || $body === '' || $status < 200 || $status >= 400) {
            return null;
        }
        return $body;
    }
}
