<?php
/** @var array $device */
/** @var bool $featured */
$featured = !empty($featured);
$href = device_path($device);
$brand = (string) ($device['brand'] ?? '');
$model = (string) ($device['model'] ?? '');
$category = (string) ($device['category'] ?? 'phone');
$name = trim($brand . ' ' . $model);
$score = isset($device['score']) ? (float) $device['score'] : 0.0;
$year = '';
if (!empty($device['releaseDate'])) {
    $year = substr((string) $device['releaseDate'], 0, 4);
}
$price = $device['startingPrice'] ?? null;
$priced = device_price($price, $device);
$priceLabel = (string) ($priced['card'] ?? 'Price varies by region');
$usdAttr = is_numeric($price) ? (string) (float) $price : '';
$officialJson = json_encode($priced['officialByRegion'] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
$compareHref = compare_devices_url([$device]);
$accent = (string) ($device['accent'] ?? '#ff7a3d');

// Packshot media (3rd-design style): single/packshot still via helpers - never invent.
$photos = is_array($device['photos'] ?? null) ? $device['photos'] : [];
$primary = (string) ($device['image']['url'] ?? '');
$cardHint = (string) ($device['image']['cardUrl'] ?? '');
$resolved = device_card_photo_url($primary !== '' ? $primary : null, $photos);
$photoSrc = $resolved !== '' ? device_photo_url($resolved) : '';
if ($photoSrc === '' && $cardHint !== '') {
    $photoSrc = device_photo_url($cardHint);
}
if ($photoSrc === '') {
    $photoSrc = device_first_photo_url($primary !== '' ? $primary : null, $photos);
}
$fallbackSrc = device_showcase_asset($category);
?>
<article class="device-card catalog-device-card<?= $featured ? ' featured' : '' ?>">
  <a href="<?= e($href) ?>" class="device-card-visual device-card-banner" aria-label="Open <?= e($name) ?>" style="--device-accent: <?= e($accent) ?>">
    <?php if ($photoSrc !== ''): ?>
      <img
        class="catalog-photo device-card-banner-photo"
        src="<?= e($photoSrc) ?>"
        alt="<?= e($name) ?>"
        loading="lazy"
        width="480"
        height="300"
        data-fallback="<?= e($fallbackSrc) ?>"
        onerror="if(this.dataset.fallback&&this.src!==this.dataset.fallback){this.src=this.dataset.fallback;this.classList.add('catalog-photo-showcase');this.onerror=null;}"
      />
    <?php else: ?>
      <img class="catalog-photo catalog-photo-showcase device-card-banner-photo" src="<?= e($fallbackSrc) ?>" alt="" aria-hidden="true" loading="lazy" width="480" height="300" />
    <?php endif; ?>
  </a>
  <div class="device-card-body">
    <div class="eyebrow-row">
      <span><?= e($brand) ?></span>
      <strong><?= $score > 0 ? e(number_format($score, 1)) : '-' ?></strong>
    </div>
    <h3><a href="<?= e($href) ?>"><?= e($model) ?></a></h3>
    <p><?= e((string) ($device['summary'] ?? ($name . ' - open for full specifications and photos.'))) ?></p>
    <div class="device-card-meta">
      <span
        class="js-price"
        data-price-usd="<?= e($usdAttr) ?>"
        data-price-mode="card"
        data-price-brand="<?= e($brand) ?>"
        data-apple-key="<?= e((string) ($priced['appleKey'] ?? '')) ?>"
        data-official-prices="<?= e($officialJson) ?>"
      ><?= e($priceLabel) ?></span>
      <span><?= e($year !== '' ? $year : '-') ?></span>
    </div>
    <div class="card-actions">
      <a class="text-link" href="<?= e($href) ?>">Specs &amp; photos <span>↗</span></a>
      <a class="compare-add" href="<?= e($compareHref) ?>">+ Compare</a>
    </div>
  </div>
</article>
