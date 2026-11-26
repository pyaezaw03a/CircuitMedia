<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;

final class LiveCatalog
{
    public static function resolveLiveDevice(string $slugOrId): ?array
    {
        // Recycled GSMArena IDs (e.g. old S25 Ultra -13620 → vivo page).
        if (preg_match('/(?:^|[-_])13620$/', $slugOrId) || str_contains($slugOrId, 's25-ultra-13620') || str_contains($slugOrId, 's25_ultra-13620')) {
            $slugOrId = 'samsung_galaxy_s25_ultra-13322';
        }
        $local = Catalog::getDevice($slugOrId);
        // Prefer a fully scored local catalog record when it already has specs.
        if (is_array($local)
            && is_array($local['specifications'] ?? null)
            && count($local['specifications']) >= 3
            && Catalog::featuresOf($local) !== null) {
            return Catalog::refreshSummary(self::repairResolvedDevice($local));
        }
        $sourceSlug = (string) ($local['sourceSlug'] ?? Catalog::guessSourceSlug($slugOrId));
        try {
            $seed = GsmArena::getGsmDevice($sourceSlug);
            $device = Catalog::toDevice($seed);
            Catalog::rememberFeatures($device, $seed);
            // Persist newly seen live devices so recommend/search keep them.
            if ($local === null) {
                Catalog::upsertSeed($seed);
            }
            return $device;
        } catch (Throwable) {
            // Keep any local match (including fuzzy id) even when live lookup fails.
            return is_array($local) ? Catalog::refreshSummary(self::repairResolvedDevice($local)) : null;
        }
    }

    /** @param array<string, mixed> $device */
    private static function repairResolvedDevice(array $device): array
    {
        $slug = (string) ($device['sourceSlug'] ?? $device['slug'] ?? $device['id'] ?? '');
        $seed = GsmArena::repairDeviceIdentity([
            'slug' => $slug,
            'brand' => (string) ($device['brand'] ?? ''),
            'name' => trim((string) (($device['brand'] ?? '') . ' ' . ($device['model'] ?? ''))),
        ], $slug);
        $brand = (string) ($seed['brand'] ?? $device['brand'] ?? '');
        $name = (string) ($seed['name'] ?? '');
        $model = str_starts_with(strtolower($name), strtolower($brand))
            ? trim(substr($name, strlen($brand)))
            : (string) ($device['model'] ?? '');
        if ($brand !== '') {
            $device['brand'] = $brand;
        }
        if ($model !== '' && !GsmArena::looksLikeDeviceSlug($model)) {
            $device['model'] = $model;
        }
        $summary = (string) ($device['summary'] ?? '');
        if ($summary !== '' && (GsmArena::looksLikeDeviceSlug(strtok($summary, ' ') ?: '') || preg_match('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+\-\d{2,}\s/', $summary))) {
            $summary = preg_replace('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+\-\d{2,}\s+/', '', $summary) ?? $summary;
            $device['summary'] = trim($summary);
        }
        if (preg_match('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+\-\d{2,}\b/', (string) ($device['summary'] ?? ''))) {
            $nice = trim($brand . ' ' . ($device['model'] ?? ''));
            $device['summary'] = preg_replace('/^[^\s]+(?:\s+[^\s]+)*?\s+(?=is an? )/i', $nice . ' ', (string) $device['summary'], 1) ?? $device['summary'];
        }
        return $device;
    }

    public static function liveBrands(): array
    {
        try {
            $brands = GsmArena::listGsmBrands();
            return ['brands' => $brands, 'totalDevices' => GsmArena::totalGsmDeviceCount($brands)];
        } catch (Throwable) {
            $grouped = [];
            foreach (Catalog::allDevices() as $device) {
                $name = (string) ($device['brand'] ?? 'Unknown');
                $grouped[$name] = ($grouped[$name] ?? 0) + 1;
            }
            ksort($grouped, SORT_NATURAL | SORT_FLAG_CASE);
            $brands = [];
            $index = 1;
            foreach ($grouped as $name => $count) {
                $slug = \slugify($name);
                $brands[] = [
                    'name' => $name,
                    'brandId' => $index++,
                    'brandSlug' => $slug,
                    'deviceCount' => $count,
                    'detailUrl' => '/brands/' . $slug,
                ];
            }
            return ['brands' => $brands, 'totalDevices' => count(Catalog::allDevices())];
        }
    }

    public static function liveBrandPage(
        string $brand,
        int $page = 1,
        int $limit = 24,
        string $category = 'all'
    ): array {
        return self::liveList([
            'brand' => $brand,
            'page' => $page,
            'limit' => $limit,
            'category' => $category,
        ]);
    }

    public static function liveSearch(
        string $query,
        int $page = 1,
        int $limit = 24,
        string $category = 'all',
        ?string $brand = null
    ): array {
        return self::liveList([
            'query' => $query,
            'page' => $page,
            'limit' => $limit,
            'category' => $category,
            'brand' => $brand,
        ]);
    }

    public static function liveList(array $options = []): array
    {
        $page = max(1, (int) ($options['page'] ?? 1));
        $pageSize = min(48, max(1, (int) ($options['limit'] ?? 24)));
        $category = (string) ($options['category'] ?? 'all');
        $brandName = trim((string) ($options['brand'] ?? ''));
        $query = trim((string) ($options['query'] ?? ''));

        try {
            if ($query !== '') {
                $hits = GsmArena::searchGsmDevices($query);
                $hits = array_values(array_filter($hits, static function (array $item) use ($category, $brandName): bool {
                    return ($category === 'all' || ($item['category'] ?? null) === $category)
                        && ($brandName === '' || strcasecmp((string) ($item['brand'] ?? ''), $brandName) === 0);
                }));
                $liveCards = [];
                foreach ($hits as $index => $item) {
                    $item['popularity'] = max(1, 100 - $index);
                    $liveCards[] = Catalog::listItemToDevice($item);
                }
                $localCards = Search::searchDevices([
                    'query' => $query,
                    'category' => $category,
                    'brand' => $brandName,
                ]);
                // Dedupe on cleaned route slug so underscore/hyphen sourceSlug variants collapse.
                $seen = [];
                $merged = [];
                foreach (array_merge($liveCards, $localCards) as $device) {
                    $key = self::dedupeKey($device);
                    if ($key === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $merged[] = $device;
                }
                $result = self::paginate($merged, $page, $pageSize);
                $result['devices'] = self::hydrateCardImages($result['devices']);
                $result['provider'] = 'live';
                return $result;
            }

            if ($brandName !== '') {
                $brand = GsmArena::findGsmBrand($brandName);
                if ($brand !== null) {
                    $result = GsmArena::listGsmBrandDevices((string) $brand['brandSlug'], $page);
                    $items = array_values(array_filter(
                        $result['devices'],
                        static fn (array $item): bool => $category === 'all' || ($item['category'] ?? null) === $category
                    ));
                    $devices = [];
                    foreach ($items as $index => $item) {
                        $item['popularity'] = max(1, 90 - $index);
                        $devices[] = Catalog::listItemToDevice($item);
                    }
                    $totalPages = max(1, (int) ceil((int) $brand['deviceCount'] / $result['pageSize']));
                    return [
                        'devices' => self::hydrateCardImages($devices),
                        'total' => (int) $brand['deviceCount'],
                        'page' => $page,
                        'pageSize' => (int) $result['pageSize'],
                        'totalPages' => $totalPages,
                        'hasNext' => (bool) $result['hasNext'] || $page < $totalPages,
                        'hasPrevious' => $page > 1,
                        'provider' => 'live',
                        'brand' => $brand,
                    ];
                }
            }

            $merged = self::dedupeList(array_merge(
                GsmArena::topGsmByInterest(),
                GsmArena::topGsmByFans()
            ));
            if ($category !== 'all') {
                $merged = array_values(array_filter(
                    $merged,
                    static fn (array $item): bool => ($item['category'] ?? null) === $category
                ));
            }
            $cards = [];
            $seen = [];
            foreach ($merged as $index => $item) {
                $item['popularity'] = max(1, 100 - $index);
                $cards[] = Catalog::listItemToDevice($item);
                $seen[(string) $item['slug']] = true;
            }
            foreach (Catalog::allDevices() as $device) {
                if (($category === 'all' || ($device['category'] ?? null) === $category)
                    && !isset($seen[(string) ($device['sourceSlug'] ?? '')])) {
                    $cards[] = $device;
                }
            }
            $result = self::paginate($cards, $page, $pageSize);
            $result['devices'] = self::hydrateCardImages($result['devices']);
            $result['provider'] = 'live';
            return $result;
        } catch (Throwable) {
            $result = self::paginate(Search::searchDevices([
                'query' => $query,
                'category' => $category,
                'brand' => $brandName,
            ]), $page, $pageSize);
            $result['devices'] = self::hydrateCardImages($result['devices']);
            return $result;
        }
    }

    public static function liveFeatured(): array
    {
        try {
            $brandData = self::liveBrands();
            $interest = GsmArena::topGsmByInterest();
            $fans = GsmArena::topGsmByFans();
            $popularItems = array_slice(self::dedupeList(array_merge($interest, $fans)), 0, 8);
            return [
                'popular' => self::itemsToCards($popularItems, 100),
                'latest' => self::itemsToCards(array_slice($interest, 0, 6), 95),
                'totalDevices' => $brandData['totalDevices'],
                'brandCount' => count($brandData['brands']),
            ];
        } catch (Throwable) {
            $devices = Catalog::allDevices();
            $latest = $devices;
            usort($latest, static fn (array $a, array $b): int =>
                strcmp((string) ($b['releaseDate'] ?? ''), (string) ($a['releaseDate'] ?? '')));
            return [
                'popular' => array_slice($devices, 0, 8),
                'latest' => array_slice($latest, 0, 6),
                'totalDevices' => count($devices),
                'brandCount' => count(array_unique(array_column($devices, 'brand'))),
            ];
        }
    }

    private static function paginate(array $items, int $page, int $pageSize): array
    {
        $total = count($items);
        $totalPages = max(1, (int) ceil($total / $pageSize));
        $safePage = min(max(1, $page), $totalPages);
        return [
            'devices' => array_slice($items, ($safePage - 1) * $pageSize, $pageSize),
            'total' => $total,
            'page' => $safePage,
            'pageSize' => $pageSize,
            'totalPages' => $totalPages,
            'hasNext' => $safePage < $totalPages,
            'hasPrevious' => $safePage > 1,
            'provider' => 'catalog',
        ];
    }

    private static function itemsToCards(array $items, int $startPopularity): array
    {
        $cards = [];
        foreach ($items as $index => $item) {
            $item['popularity'] = max(1, $startPopularity - $index);
            $cards[] = Catalog::listItemToDevice($item);
        }
        return self::hydrateCardImages($cards);
    }

    /**
     * Attach real GSMArena / local catalog photos and analysis scores to list cards.
     *
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    private static function hydrateCardImages(array $devices): array
    {
        $need = [];
        foreach ($devices as $index => $device) {
            $lookup = (string) ($device['sourceSlug'] ?? $device['slug'] ?? $device['id'] ?? '');
            $local = $lookup !== '' ? Catalog::getDevice($lookup) : null;
            if (is_array($local)) {
                $devices[$index] = self::mergeCardEnrichment($devices[$index], $local);
            }

            $url = $devices[$index]['image']['url'] ?? null;
            $score = (float) ($devices[$index]['score'] ?? 0);
            $hasImage = is_string($url) && $url !== '';
            $hasScore = $score > 0 && is_array($devices[$index]['componentScores'] ?? null);

            if ($hasImage && $hasScore) {
                continue;
            }

            $slug = (string) ($devices[$index]['sourceSlug'] ?? '');
            if ($slug === '' && $lookup !== '') {
                $slug = $lookup;
            }
            if ($slug === '') {
                continue;
            }

            // Prefer cached GSMArena detail (often already warmed by image hydrations).
            try {
                $cached = GsmArena::peekCachedDetail($slug);
                if (is_array($cached) && ($cached['specifications'] ?? []) !== []) {
                    $scored = Catalog::toDevice($cached);
                    Catalog::rememberFeatures($scored, $cached);
                    $devices[$index] = self::mergeCardEnrichment($devices[$index], $scored);
                    $url = $devices[$index]['image']['url'] ?? null;
                    $score = (float) ($devices[$index]['score'] ?? 0);
                    $hasImage = is_string($url) && $url !== '';
                    $hasScore = $score > 0 && is_array($devices[$index]['componentScores'] ?? null);
                    if ($hasImage && $hasScore) {
                        continue;
                    }
                }
            } catch (Throwable) {
                // Fall through to network fetch.
            }

            $need[$index] = $slug;
        }

        if ($need === []) {
            return self::ensureCardScores($devices);
        }

        try {
            $details = GsmArena::fetchDeviceDetails(array_values(array_unique(array_values($need))));
        } catch (Throwable) {
            try {
                $images = GsmArena::fetchDeviceImageUrls(array_values(array_unique(array_values($need))));
            } catch (Throwable) {
                return self::ensureCardScores($devices);
            }
            foreach ($need as $index => $slug) {
                $img = $images[strtolower($slug)] ?? null;
                if (!is_string($img) || $img === '') {
                    continue;
                }
                $devices[$index]['image']['url'] = $img;
                $devices[$index]['photos'] = [['color' => 'Default', 'url' => $img]];
                $devices[$index] = Catalog::withCleanedPhotos($devices[$index]);
            }
            return self::ensureCardScores($devices);
        }

        foreach ($need as $index => $slug) {
            $detail = $details[strtolower($slug)] ?? null;
            if (!is_array($detail)) {
                continue;
            }
            try {
                $scored = Catalog::toDevice($detail);
                Catalog::rememberFeatures($scored, $detail);
                $devices[$index] = self::mergeCardEnrichment($devices[$index], $scored);
            } catch (Throwable) {
                $img = (string) ($detail['imageUrl'] ?? $detail['thumbUrl'] ?? '');
                if ($img === '' && is_array($detail['deviceImages'][0] ?? null)) {
                    $img = (string) ($detail['deviceImages'][0]['url'] ?? '');
                }
                if ($img !== '') {
                    $devices[$index]['image']['url'] = $img;
                    $devices[$index]['photos'] = [['color' => 'Default', 'url' => $img]];
                    $devices[$index] = Catalog::withCleanedPhotos($devices[$index]);
                }
            }
        }

        return self::ensureCardScores(array_map(
            static fn (array $device): array => Catalog::withCleanedPhotos($device),
            $devices
        ));
    }

    /**
     * @param list<array<string, mixed>> $devices
     * @return list<array<string, mixed>>
     */
    private static function ensureCardScores(array $devices): array
    {
        foreach ($devices as $index => $device) {
            if ((float) ($device['score'] ?? 0) > 0) {
                continue;
            }
            $devices[$index]['score'] = self::provisionalScore((int) ($device['popularity'] ?? 50));
        }
        return $devices;
    }

    private static function provisionalScore(int $popularity): float
    {
        $popularity = max(1, min(100, $popularity));
        return round(5.0 + ($popularity / 100) * 4.5, 1);
    }

    /**
     * @param array<string, mixed> $card
     * @param array<string, mixed> $rich
     * @return array<string, mixed>
     */
    private static function mergeCardEnrichment(array $card, array $rich): array
    {
        $cardScore = (float) ($card['score'] ?? 0);
        $richScore = (float) ($rich['score'] ?? 0);
        if ($richScore > 0 && ($cardScore <= 0 || $richScore >= $cardScore)) {
            $card['score'] = $richScore;
            if (is_array($rich['componentScores'] ?? null)) {
                $card['componentScores'] = $rich['componentScores'];
            }
            if (!empty($rich['summary']) && is_string($rich['summary'])) {
                $stub = str_contains((string) ($card['summary'] ?? ''), 'open for full specifications');
                if ($stub || trim((string) ($card['summary'] ?? '')) === '') {
                    $card['summary'] = $rich['summary'];
                }
            }
            if (!empty($rich['startingPrice']) && empty($card['startingPrice'])) {
                $card['startingPrice'] = $rich['startingPrice'];
            }
            if (!empty($rich['releaseDate']) && (($card['releaseDate'] ?? '') === '2000-01-01' || empty($card['releaseDate']))) {
                $card['releaseDate'] = $rich['releaseDate'];
            }
        }

        $cardUrl = $card['image']['url'] ?? null;
        $richPhotos = is_array($rich['photos'] ?? null) ? $rich['photos'] : [];
        $richPrimary = is_string($rich['image']['url'] ?? null) ? (string) $rich['image']['url'] : null;
        $richCard = device_card_photo_url($richPrimary, $richPhotos);
        $cardLooksUneven = !is_string($cardUrl) || $cardUrl === ''
            || photo_url_has_source_watermark((string) $cardUrl)
            || device_url_looks_like_color_lineup((string) $cardUrl);
        if ($richPhotos !== []) {
            $card['photos'] = $richPhotos;
        }
        if ($richCard !== '' && $cardLooksUneven) {
            if (!isset($card['image']) || !is_array($card['image'])) {
                $card['image'] = is_array($rich['image'] ?? null) ? $rich['image'] : [];
            }
            $card['image']['url'] = $richCard;
            $card['image']['cardUrl'] = $richCard;
        }

        return $card;
    }

    private static function dedupeList(array $items): array
    {
        $seen = [];
        return array_values(array_filter($items, static function (array $item) use (&$seen): bool {
            $key = self::dedupeKey($item);
            if ($key === '' || isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;
            return true;
        }));
    }

    /**
     * Stable identity for search/list merges (underscore vs hyphen sourceSlug, trailing GSM ids).
     *
     * @param array<string, mixed> $item
     */
    private static function dedupeKey(array $item): string
    {
        $slug = (string) ($item['slug'] ?? '');
        if ($slug === '') {
            $slug = (string) ($item['sourceSlug'] ?? $item['id'] ?? '');
        }
        $slug = strtolower(preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '');
        $slug = trim($slug, '-');
        // Collapse trailing GSMArena numeric id + radio suffix so the same phone isn't listed twice
        // (e.g. …-5g-14845 vs …-14845).
        $slug = preg_replace('/-\d{3,5}$/', '', $slug) ?? $slug;
        $slug = preg_replace('/-(5g|4g)$/', '', $slug) ?? $slug;
        $slug = preg_replace('/-\d{3,5}$/', '', $slug) ?? $slug;
        if ($slug !== '') {
            return $slug;
        }
        $brand = strtolower(trim((string) ($item['brand'] ?? '')));
        $model = strtolower(trim((string) ($item['model'] ?? '')));
        $name = strtolower(trim((string) ($item['name'] ?? '')));
        $label = trim($brand . ' ' . ($model !== '' ? $model : $name));
        $label = preg_replace('/[^a-z0-9]+/', '-', $label) ?? '';
        return trim($label, '-');
    }
}
