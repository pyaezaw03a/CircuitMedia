<?php
$site = app_config('site');
$pricing = pricing_bootstrap();
$regions = is_array($pricing['regions'] ?? null) ? $pricing['regions'] : [];
$activeRegion = (string) ($pricing['region'] ?? 'US');
$regionMode = (string) ($pricing['mode'] ?? 'auto');
$detectedRegion = (string) ($pricing['detected'] ?? 'US');
?>
<header class="site-header">
  <a class="brand brand-logo header-home-btn" href="<?= e(url('/')) ?>" aria-label="Circuit Media home">
    <img src="<?= e(asset($site['logo'])) ?>?v=20261126y" alt="" class="brand-logo-img" width="44" height="44" />
    <span class="brand-wordmark">Circuit Media</span>
  </a>
  <nav id="primary-nav" class="primary-nav" aria-label="Main navigation">
    <?php foreach ($site['navigation'] as $item): ?>
      <a href="<?= e(url($item['href'])) ?>"><?= e($item['label']) ?></a>
    <?php endforeach; ?>
    <a href="<?= e(url('/search')) ?>" class="mobile-search-link">Search</a>
    <label class="mobile-region-picker">
      <span>Region</span>
      <select data-region-select aria-label="Price region">
        <option value="auto" <?= $regionMode === 'auto' ? 'selected' : '' ?>>
          Auto (<?= e($detectedRegion) ?>)
        </option>
        <?php foreach ($regions as $code => $meta): ?>
          <option
            value="<?= e((string) $code) ?>"
            <?= $regionMode === 'manual' && $activeRegion === $code ? 'selected' : '' ?>
          >
            <?= e(($meta['name'] ?? $code) . ' · ' . ($meta['currency'] ?? '')) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <a class="mobile-open-app" data-pwa-open data-pwa-mobile-open hidden href="<?= e(url('/')) ?>">
      <img src="<?= e(asset($site['logo'])) ?>?v=20261126y" alt="" width="22" height="22" class="open-app-icon" />
      Open in app
    </a>
    <a href="<?= e(url('/recommend')) ?>" class="mobile-cta-link">Get started</a>
  </nav>
  <div class="header-actions">
    <button
      type="button"
      class="theme-toggle icon-button"
      data-theme-toggle
      data-mode="system"
      aria-label="Theme: matching your device. Click to change."
      title="Theme"
    >
      <span class="theme-icon theme-icon-system" aria-hidden="true">◐</span>
      <span class="theme-icon theme-icon-light" aria-hidden="true">☀</span>
      <span class="theme-icon theme-icon-dark" aria-hidden="true">☾</span>
    </button>
    <label class="region-picker header-region" title="Price region">
      <span class="region-picker-label" data-region-label>
        <?= e($regionMode === 'auto' ? 'Auto' : $activeRegion) ?>
      </span>
      <select data-region-select aria-label="Price region">
        <option value="auto" <?= $regionMode === 'auto' ? 'selected' : '' ?>>
          Auto (<?= e($detectedRegion) ?>)
        </option>
        <?php foreach ($regions as $code => $meta): ?>
          <option
            value="<?= e((string) $code) ?>"
            <?= $regionMode === 'manual' && $activeRegion === $code ? 'selected' : '' ?>
          >
            <?= e(($meta['name'] ?? $code) . ' · ' . ($meta['currency'] ?? '')) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <a class="ghost-button header-search" href="<?= e(url('/search')) ?>">Search</a>
    <a class="ghost-button header-open-app" data-pwa-open hidden href="<?= e(url('/')) ?>">
      <img src="<?= e(asset($site['logo'])) ?>?v=20261126y" alt="" width="22" height="22" class="open-app-icon" />
      Open in app
    </a>
    <a class="primary-button header-cta" href="<?= e(url('/recommend')) ?>">Get started</a>
    <button
      class="menu-button"
      type="button"
      aria-expanded="false"
      aria-controls="primary-nav"
      aria-label="Menu"
      data-menu-toggle
    >
      <span class="menu-icon menu-icon-open" aria-hidden="true">☰</span>
      <span class="menu-icon menu-icon-close" aria-hidden="true">✕</span>
      <span class="menu-button-text" data-menu-label>Menu</span>
    </button>
  </div>
  <button type="button" class="nav-backdrop" aria-label="Close menu" data-menu-close hidden></button>
</header>
