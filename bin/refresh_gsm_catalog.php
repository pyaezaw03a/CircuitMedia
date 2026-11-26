#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Ingest newly published GSMArena devices into data/catalog-overlay.json.
 *
 * Usage:
 *   php bin/refresh_gsm_catalog.php
 *   php bin/refresh_gsm_catalog.php --limit=20
 *   php bin/refresh_gsm_catalog.php --slug=xiaomi_redmi_k100_pro_5g-14715
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';

use App\Services\Catalog;
use App\Services\CatalogSync;

$limit = 12;
$slug = '';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--limit=')) {
        $limit = max(1, (int) substr($arg, 8));
    }
    if (str_starts_with($arg, '--slug=')) {
        $slug = substr($arg, 7);
    }
    if (str_starts_with($arg, '--url=')) {
        $slug = substr($arg, 6);
    }
}

if ($slug !== '') {
    $device = CatalogSync::ingestSlug($slug);
    if ($device === null) {
        fwrite(STDERR, "Failed to ingest: {$slug}\n");
        exit(1);
    }
    fwrite(STDOUT, 'Ingested ' . trim(($device['brand'] ?? '') . ' ' . ($device['model'] ?? '')) . ' (' . ($device['sourceSlug'] ?? '') . ")\n");
    fwrite(STDOUT, 'Catalog size: ' . count(Catalog::allDevices()) . "\n");
    exit(0);
}

fwrite(STDOUT, "Syncing latest GSMArena devices…\n");
$result = CatalogSync::syncLatest(['limit' => $limit]);
fwrite(STDOUT, sprintf(
    "checked=%d added=%d total=%d\n",
    $result['checked'],
    $result['added'],
    count(Catalog::allDevices())
));
foreach ($result['slugs'] as $s) {
    fwrite(STDOUT, " + {$s}\n");
}
if (!empty($result['error'])) {
    fwrite(STDERR, 'error: ' . $result['error'] . "\n");
    exit(1);
}
