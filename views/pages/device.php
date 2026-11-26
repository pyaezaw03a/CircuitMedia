<?php
/** @var array $device */
/** @var array|null $review */
/** @var list<array>|null $related */
$img = $device['image']['url'] ?? null;
$photos = is_array($device['photos'] ?? null) ? $device['photos'] : [];
$scores = is_array($device['componentScores'] ?? null) ? $device['componentScores'] : [];
$features = \App\Services\Catalog::featuresOf($device);
$name = trim(($device['brand'] ?? '') . ' ' . ($device['model'] ?? ''));
$brand = (string) ($device['brand'] ?? '');
$model = (string) ($device['model'] ?? '');
$category = (string) ($device['category'] ?? 'phone');
$accent = (string) ($device['accent'] ?? '#ff7a3d');
$availability = (string) ($device['availability'] ?? 'Check retailers');
if ($availability === '' || preg_match('/see\s+source|not\s+confirmed/i', $availability)) {
    $availability = 'Check retailers';
}
$categoryPath = $category === 'tablet' ? 'tablets' : ($category === 'watch' ? 'watches' : 'phones');
$score = (float) ($device['score'] ?? 0);
$updated = (string) ($device['lastUpdated'] ?? '');
$updatedLabel = $updated !== '' ? date('M j, Y', strtotime($updated) ?: time()) : '—';
$related = is_array($related ?? null) ? $related : [];
$scoreLabels = [
    'performance' => 'Performance',
    'display' => 'Display',
    'camera' => 'Camera',
    'battery' => 'Battery',
    'build' => 'Build',
];
$pros = is_array($device['pros'] ?? null) ? $device['pros'] : [];
$cons = is_array($device['cons'] ?? null) ? $device['cons'] : [];
if ($pros === []) {
    $pros = ['Open the full specification table for details'];
}
if ($cons === []) {
    $cons = ['No notable tradeoffs detected yet'];
}
$gallery = [];
if ($img) {
    $gallery[] = $img;
}
foreach ($photos as $photo) {
    if (!is_array($photo)) {
        continue;
    }
    $url = (string) ($photo['url'] ?? '');
    if ($url === '' || ($img && $url === $img)) {
        continue;
    }
    $gallery[] = $url;
}
$gallery = array_values(array_unique(array_slice($gallery, 0, 6)));

$listedColors = normalize_device_colors(is_array($device['colors'] ?? null) ? $device['colors'] : []);

// Hero “first pics”: prefer multi-color lineup (interactive color chips swap finishes).
$lineupCandidate = device_color_lineup_photo_url($img, $photos);
$singleCandidate = device_single_product_photo_url($img, $photos);
$heroSource = $lineupCandidate !== '' ? $lineupCandidate : $singleCandidate;
if ($heroSource === '') {
    $heroSource = is_string($img) && $img !== '' ? $img : '';
}
$heroPhoto = $heroSource !== '' ? device_photo_url($heroSource) : '';

$finishMap = \App\Services\ColorPhotos::finishImages($device);
$hasOfficialFinishes = $finishMap !== [];
$officialWashBase = $hasOfficialFinishes ? official_finish_wash_base($finishMap) : '';
// Wash base for missing finishes: prefer a single packshot (not the multi-color lineup).
$singleWashBase = $singleCandidate !== '' ? device_photo_url($singleCandidate) : '';
$washBasePhoto = $officialWashBase !== '' ? $officialWashBase : ($singleWashBase !== '' ? $singleWashBase : $heroPhoto);

$colorOptions = [];
foreach ($listedColors as $colorName) {
    $label = trim((string) $colorName);
    if ($label === '') {
        continue;
    }
    $matchedUrl = '';
    $hasRealPhoto = false;

    // 1) Official manufacturer finish still.
    $finishUrl = lookup_finish_image($finishMap, $label);
    if ($finishUrl !== '') {
        $matchedUrl = $finishUrl;
        $hasRealPhoto = true;
    }

    // 2) GSMArena photo labeled with this color — only when no manufacturer finish set.
    if ($matchedUrl === '' && !$hasOfficialFinishes) {
        foreach ($photos as $photo) {
            if (!is_array($photo)) {
                continue;
            }
            $photoColor = trim((string) ($photo['color'] ?? ''));
            $photoUrl = (string) ($photo['url'] ?? '');
            if ($photoUrl === '' || $photoColor === '' || strcasecmp($photoColor, 'Default') === 0) {
                continue;
            }
            if (strcasecmp($photoColor, $label) === 0 || str_contains(strtolower($photoColor), strtolower($label))) {
                $matchedUrl = $photoUrl;
                $hasRealPhoto = true;
                break;
            }
        }
    }

    // 3) Black-like finishes need a real black still — never invent via tint.
    if ($matchedUrl === '' && !$hasOfficialFinishes && \App\Services\ColorPhotos::requiresRealPhoto($label)) {
        foreach ($photos as $photo) {
            if (!is_array($photo)) {
                continue;
            }
            $photoUrl = (string) ($photo['url'] ?? '');
            if ($photoUrl === '' || !\App\Services\PhotoClean::isGsmArenaPhoto($photoUrl)) {
                continue;
            }
            if (\App\Services\PhotoClean::dominantFamily($photoUrl) === 'black') {
                $matchedUrl = $photoUrl;
                $hasRealPhoto = true;
                break;
            }
        }
        if (!$hasRealPhoto) {
            continue;
        }
    }

    if ($matchedUrl === '' && $hasOfficialFinishes && \App\Services\ColorPhotos::requiresRealPhoto($label)) {
        continue;
    }

    $image = $hasRealPhoto ? device_photo_url($matchedUrl) : $washBasePhoto;

    $colorOptions[] = [
        'label' => $label,
        'hex' => color_swatch_hex($label),
        'image' => $image,
        'real' => $hasRealPhoto,
        'wash' => $hasRealPhoto ? 'off' : color_wash_mode($label, color_swatch_hex($label)),
    ];
}
$colorOptions = align_color_options_to_hero($colorOptions, $heroSource);

$gallery = array_values(array_filter(array_map('device_photo_url', $gallery)));
// Keep the lineup / first-pics hero as the default; chips swap when real finishes exist.
$activeColor = (string) ($colorOptions[0]['label'] ?? '');
$activeImage = $heroPhoto !== '' ? $heroPhoto : (($colorOptions[0]['image'] ?? '') ?: ($img ?: ''));
$activeWash = 'off';
$activeHex = (string) ($colorOptions[0]['hex'] ?? '#888888');
$displayTitle = device_display_title($brand, $model, $name, (string) ($device['slug'] ?? $device['sourceSlug'] ?? ''));
// Never show slug-like brand kickers (legacy bad caches).
if ($brand === '' || \App\Services\GsmArena::looksLikeDeviceSlug($brand) || strcasecmp($brand, (string) ($device['sourceSlug'] ?? '')) === 0) {
    $brand = \App\Services\GsmArena::brandFromSlug((string) ($device['sourceSlug'] ?? $device['slug'] ?? ''));
}
$summaryText = trim((string) ($device['summary'] ?? ''));
$summaryText = preg_replace('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+\-\d{2,}\s+/', '', $summaryText) ?? $summaryText;
$summaryText = trim(preg_replace('/\s+/', ' ', $summaryText) ?? $summaryText);
if ($summaryText !== '' && preg_match('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)+\-\d{2,}\b/', $summaryText)) {
    $summaryText = preg_replace('/^[^\.]+?\bis a\b/i', $displayTitle . ' is a', $summaryText, 1) ?? $summaryText;
}
// If summary still opens with a duplicated title blob, normalize the opening clause.
if (preg_match('/^(.+?)\s+\1\s+is a\b/i', $summaryText)) {
    $summaryText = preg_replace('/^(.+?)\s+\1\s+is a\b/i', '$1 is a', $summaryText, 1) ?? $summaryText;
}
$hasVariants = !empty($device['variants']) && is_array($device['variants']);
$hasColors = $colorOptions !== [];
?>
<main>
  <div class="shell">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(url('/')) ?>">Home</a>
      <span>/</span>
      <a href="<?= e(url('/' . $categoryPath)) ?>"><?= e(ucfirst($categoryPath)) ?></a>
      <span>/</span>
      <strong><?= e($displayTitle) ?></strong>
    </nav>
  </div>

  <section class="product-hero shell"<?= $hasColors ? ' data-color-picker' : '' ?>>
    <div class="product-visual-panel live-product-visual" style="--device-accent: <?= e($accent) ?>">
      <?php if ($activeImage !== ''): ?>
        <div class="product-photo-stage" data-color-stage data-wash="<?= e($activeWash !== '' ? $activeWash : 'off') ?>" style="--color-wash: <?= e($activeHex) ?>">
          <button type="button" class="product-photo-trigger" data-lightbox-src="<?= e($activeImage) ?>" data-lightbox-alt="<?= e($displayTitle) ?>" aria-label="Enlarge photo of <?= e($displayTitle) ?>">
            <span class="product-photo-frame">
              <img
                class="product-hero-photo"
                data-hero-photo
                src="<?= e($activeImage) ?>"
                alt="<?= e($displayTitle) ?>"
                loading="eager"
                decoding="async"
                onerror="this.onerror=null;this.src='<?= e(device_showcase_asset($category)) ?>';this.classList.add('catalog-photo-showcase');"
              />
              <span class="product-color-tint" data-color-tint aria-hidden="true"></span>
            </span>
          </button>
        </div>
      <?php else: ?>
        <div class="product-photo-stage product-showcase-stage" aria-hidden="true">
          <span class="product-photo-frame product-showcase-frame">
            <img class="product-hero-photo catalog-photo-showcase" src="<?= e(device_showcase_asset($category)) ?>" alt="" />
          </span>
        </div>
      <?php endif; ?>

      <?php if ($hasVariants || $hasColors): ?>
        <div class="product-visual-controls">
          <?php if ($hasVariants): ?>
            <div class="variant-row">
              <span>Variants</span>
              <?php foreach (array_slice($device['variants'], 0, 5) as $variant): ?>
                <b><?= e((string) $variant) ?></b>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if ($hasColors): ?>
            <div class="color-picker" role="radiogroup" aria-label="Choose a color">
              <div class="color-picker-label">
                <span>Color</span>
                <strong data-selected-color><?= e($activeColor) ?></strong>
              </div>
              <div class="color-swatches">
                <?php foreach ($colorOptions as $index => $option): ?>
                  <button
                    type="button"
                    class="color-swatch<?= $index === 0 ? ' is-active' : '' ?>"
                    role="radio"
                    aria-checked="<?= $index === 0 ? 'true' : 'false' ?>"
                    aria-label="<?= e($option['label']) ?>"
                    title="<?= e($option['label']) ?>"
                    data-color-name="<?= e($option['label']) ?>"
                    data-color-hex="<?= e($option['hex']) ?>"
                    data-color-image="<?= e($option['image']) ?>"
                    data-fallback-image="<?= e($activeImage) ?>"
                    data-wash-mode="<?= e((string) ($option['wash'] ?? 'off')) ?>"
                    data-real-photo="<?= !empty($option['real']) ? '1' : '0' ?>"
                    style="--swatch: <?= e($option['hex']) ?>"
                  ></button>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="product-intro">
      <div class="product-badges">
        <span class="verified-chip"><span class="verified-tick" aria-hidden="true">✓</span><span>Verified</span></span>
        <span class="availability-chip"><?= e($availability) ?></span>
        <span class="category-chip"><?= e(ucfirst($category)) ?></span>
      </div>
      <?php if ($brand !== ''): ?>
        <span class="section-kicker brand-kicker"><?= e($brand) ?></span>
      <?php endif; ?>
      <h1><?= e($displayTitle) ?></h1>
      <div class="score-price">
        <div class="score-price-score">
          <strong><?= $score > 0 ? e(number_format($score, 1)) : '—' ?></strong>
          <span>Analysis score</span>
        </div>
        <?php
          $listedUsd = $device['startingPrice'] ?? null;
          $listed = device_price($listedUsd, $device);
          $usdAttr = is_numeric($listedUsd) ? (string) (float) $listedUsd : '';
          $officialByRegion = is_array($listed['officialByRegion'] ?? null) ? $listed['officialByRegion'] : [];
          $isApple = strtolower((string) ($device['brand'] ?? '')) === 'apple' || $officialByRegion !== [];
          $sourceLabel = (string) ($listed['sourceLabel'] ?? 'Listed price');
        ?>
        <div
          class="js-price score-price-block"
          data-price-usd="<?= e($usdAttr) ?>"
          data-price-mode="detail"
          data-price-brand="<?= e((string) ($device['brand'] ?? '')) ?>"
          data-apple-key="<?= e((string) ($listed['appleKey'] ?? '')) ?>"
          data-official-prices="<?= e(json_encode($officialByRegion, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}') ?>"
        >
          <?php if (!empty($listed['myanmar']) && !empty($listed['available'])): ?>
            <div class="price-ceir">
              <div class="price-ceir-row">
                <span>CEIR Unpaid</span>
                <strong data-price-unpaid><?= e((string) ($listed['unpaidLabel'] ?? '')) ?></strong>
              </div>
              <div class="price-ceir-row">
                <span>CEIR Paid (est.)</span>
                <strong data-price-paid><?= e((string) ($listed['paidLabel'] ?? '')) ?></strong>
              </div>
              <p class="price-ceir-note">
                Live FX + ~12% CEIR tax stack. Penalties may apply.
                <a href="<?= e((string) ($listed['ceirUrl'] ?? 'https://ceir.gov.mm')) ?>" target="_blank" rel="noopener">ceir.gov.mm</a>
              </p>
            </div>
          <?php else: ?>
            <strong data-price-main><?= !empty($listed['available']) ? e((string) ($listed['display'] ?? $listed['label'] ?? '')) : 'Varies by region' ?></strong>
            <span data-price-source><?= e($sourceLabel) ?></span>
          <?php endif; ?>
        </div>
        <p class="price-disclaimer score-price-disclaimer"><?= e((string) ($listed['disclaimer'] ?? \App\Services\Pricing::disclaimer())) ?></p>
      </div>
      <?php if ($isApple): ?>
        <?php
          $regionMeta = \App\Services\Pricing::regions();
          $appleUpdated = \App\Services\AppleOfficialPrices::load()['updatedAt'] ?? null;
        ?>
        <details class="apple-official-prices">
          <summary>Official Apple Store prices by region</summary>
          <p class="apple-official-note">
            Starting configurations from Apple’s online store<?= $appleUpdated ? ' (updated ' . e(substr((string) $appleUpdated, 0, 10)) . ')' : '' ?>.
            Taxes and carrier deals may change what you pay.
          </p>
          <div class="apple-official-table-wrap">
            <table class="apple-official-table">
              <thead>
                <tr><th>Region</th><th>Price</th><th></th></tr>
              </thead>
              <tbody>
                <?php foreach ($regionMeta as $code => $meta): ?>
                  <?php
                    $row = $officialByRegion[$code] ?? null;
                    $hasStore = \App\Services\AppleOfficialPrices::hasStore($code);
                  ?>
                  <tr data-official-region="<?= e($code) ?>">
                    <td><?= e((string) ($meta['name'] ?? $code)) ?> <span class="muted">(<?= e($code) ?>)</span></td>
                    <td>
                      <?php if (is_array($row) && !empty($row['label'])): ?>
                        <?= e((string) $row['label']) ?>
                      <?php elseif (!$hasStore): ?>
                        Not sold on Apple Store
                      <?php else: ?>
                        —
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if (is_array($row) && !empty($row['url'])): ?>
                        <a href="<?= e((string) $row['url']) ?>" target="_blank" rel="noopener">Apple</a>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </details>
      <?php endif; ?>
      <div class="product-actions">
        <a class="lime-button" href="<?= e(compare_devices_url([$device])) ?>">Compare this device ↗</a>
        <a class="outline-button" href="<?= e(url('/recommend?category=' . rawurlencode($category))) ?>">Find alternatives</a>
      </div>
    </div>
  </section>

  <nav class="product-subnav" aria-label="On this page">
    <div class="shell">
      <a href="#overview">Overview</a>
      <a href="#specs">Specifications</a>
    </div>
  </nav>

  <section id="overview" class="product-overview shell">
    <div class="ai-summary">
      <div class="ai-label">
        <?php $reviewBadge = review_api_badge($device); ?>
        <span class="ai-provider ai-provider-<?= e($reviewBadge['id']) ?>">
          <img src="<?= e($reviewBadge['src']) ?>" alt="<?= e($reviewBadge['label']) ?>" width="22" height="22">
        </span>
        <strong>Reviewer's take</strong>
        <small><?= e($reviewBadge['note']) ?></small>
      </div>
      <h2>Who is it for?</h2>
      <p><?= e($summaryText) ?></p>
      <?php if (!empty($device['bestFor']) && is_array($device['bestFor'])): ?>
        <div class="best-for">
          <?php foreach ($device['bestFor'] as $item): ?>
            <span><?= e((string) $item) ?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($scores !== []): ?>
        <div class="score-bars">
          <?php foreach ($scoreLabels as $key => $label): ?>
            <?php if (!isset($scores[$key])) continue; ?>
            <div class="score-bar-row">
              <span><?= e($label) ?></span>
              <div class="score-bar-track"><i style="width: <?= e((string) min(100, max(0, (float) $scores[$key] * 10))) ?>%"></i></div>
              <b><?= e(number_format((float) $scores[$key], 1)) ?></b>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="pros-cons">
      <div>
        <span class="pros-icon">+</span>
        <h3>Strengths</h3>
        <ul><?php foreach ($pros as $item): ?><li><?= e((string) $item) ?></li><?php endforeach; ?></ul>
      </div>
      <div>
        <span class="cons-icon">−</span>
        <h3>Tradeoffs</h3>
        <ul><?php foreach ($cons as $item): ?><li><?= e((string) $item) ?></li><?php endforeach; ?></ul>
      </div>
    </div>
  </section>

  <section id="specs" class="spec-section shell">
    <div class="spec-heading">
      <span class="section-kicker">Details</span>
      <h2>Full specifications</h2>
      <p>Key hardware and software fields for this device.</p>
    </div>
    <?php if (!empty($device['specifications'])): ?>
      <div class="spec-groups">
        <?php foreach (array_values($device['specifications']) as $index => $group): ?>
          <details>
            <summary><span><?= e((string) ($group['name'] ?? 'Specs')) ?></span><b><?= e((string) count($group['items'] ?? [])) ?> fields</b></summary>
            <div>
              <?php foreach ($group['items'] ?? [] as $item): ?>
                <div class="spec-row">
                  <span><?= e((string) ($item['label'] ?? '')) ?></span>
                  <strong><?= e((string) ($item['value'] ?? '')) ?></strong>
                </div>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="catalog-error">
        <strong>Specifications loading</strong>
        <span>A full specification table is not available for this device yet.</span>
      </div>
    <?php endif; ?>
  </section>

  <?php if ($related !== []): ?>
  <section class="content-section shell related-section">
    <div class="section-heading">
      <div>
        <span class="section-kicker">Alternatives</span>
        <h2>Also worth a look</h2>
      </div>
    </div>
    <div class="device-grid three">
      <?php foreach ($related as $item): ?>
        <?php partial('device-card', ['device' => $item]); ?>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</main>
