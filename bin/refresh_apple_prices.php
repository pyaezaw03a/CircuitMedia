#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Refresh cached Apple Store official prices.
 *
 * Usage:
 *   php bin/refresh_apple_prices.php
 *   php bin/refresh_apple_prices.php --regions=US,GB,IN,SG
 *   php bin/refresh_apple_prices.php --seed-only
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';

use App\Services\AppleOfficialPrices;

$regions = null;
$seedOnly = false;
$quick = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--seed-only') {
        $seedOnly = true;
        continue;
    }
    if ($arg === '--quick') {
        $quick = true;
        continue;
    }
    if (str_starts_with($arg, '--regions=')) {
        $list = substr($arg, strlen('--regions='));
        $regions = array_values(array_filter(array_map(
            static fn ($c) => strtoupper(trim($c)),
            explode(',', $list)
        )));
    }
}

if ($seedOnly) {
    $data = AppleOfficialPrices::seedFallback();
    fwrite(STDOUT, 'Seeded US fallback prices. Products: ' . count($data['products']) . PHP_EOL);
    exit(0);
}

fwrite(STDOUT, 'Refreshing Apple Store prices' . ($quick ? ' (quick)' : '') . "…\n");
AppleOfficialPrices::seedFallback();
$data = AppleOfficialPrices::refresh($regions, $quick);
$stats = $data['stats'] ?? [];
fwrite(STDOUT, sprintf(
    "Done. products=%d fetched=%d priced=%d failed=%d updatedAt=%s\n",
    count($data['products'] ?? []),
    (int) ($stats['fetched'] ?? 0),
    (int) ($stats['priced'] ?? 0),
    (int) ($stats['failed'] ?? 0),
    (string) ($data['updatedAt'] ?? '')
));
