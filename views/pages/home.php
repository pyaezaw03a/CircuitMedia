<?php
/** @var array $popular */
/** @var array $latest */
/** @var array $compareDefaults */
/** @var array $reviews */
/** @var int|string $totalDevices */
/** @var int|string $brandCount */
$popular = $popular ?? [];
$latest = $latest ?? [];
$compareDefaults = $compareDefaults ?? array_slice($popular, 0, 2);
$reviews = $reviews ?? [];
$updated = array_slice($popular, 0, 4);
?>
<main>
  <section class="hero shell">
    <div class="hero-copy">
      <p class="hero-eyebrow">Smartphone · Tech Review · Community</p>
      <h1>
        Circuit Media
        <span>Real context for smarter tech choices.</span>
      </h1>
      <p>
        Live specs and photos for <?= e(number_format((int) $totalDevices)) ?> phones, tablets and watches across <?= e((string) $brandCount) ?> brands —
        with recommendations you can audit.
      </p>
      <div class="hero-actions">
        <a class="primary-button" href="<?= e(url('/recommend')) ?>">Get started →</a>
        <a class="soft-button" href="<?= e(url('/compare')) ?>">How compare works</a>
      </div>
      <a class="hero-video-link" href="<?= e(url('/search')) ?>"><span aria-hidden="true">▶</span> Search the live catalog</a>
      <form class="search-box" action="<?= e(url('/search')) ?>" method="get">
        <span aria-hidden="true">⌕</span>
        <input type="search" name="q" placeholder="Search phones, tablets, watches…" aria-label="Search catalog" />
        <button type="submit" class="primary-button">Search</button>
      </form>
    </div>
    <div class="hero-visual">
      <div class="hero-visual-frame">
        <picture>
          <source srcset="<?= e(asset('assets/img/hero-device.webp')) ?>" type="image/webp" />
          <img src="<?= e(asset('assets/img/hero-device.png')) ?>" alt="Flagship phones from Apple, OnePlus, vivo, Samsung, and Google" width="1001" height="496" decoding="async" fetchpriority="high" />
        </picture>
      </div>
      <div class="hero-float-card">
        <strong><?= e((string) $brandCount) ?>+ brands</strong>
        <span><?= e(number_format((int) $totalDevices)) ?> live devices sourced</span>
      </div>
    </div>
  </section>

  <section class="quick-categories shell" aria-label="Browse categories">
    <a href="<?= e(url('/devices')) ?>"><span class="category-glyph phone-glyph">▦</span><div><strong>Devices</strong><small>Phones, tablets &amp; watches</small></div><b>↗</b></a>
    <a href="<?= e(url('/phones')) ?>"><span class="category-glyph phone-glyph">▯</span><div><strong>Phones</strong><small>Live smartphones catalog</small></div><b>↗</b></a>
    <a href="<?= e(url('/brands')) ?>"><span class="category-glyph tablet-glyph">▦</span><div><strong>Brands</strong><small><?= e((string) $brandCount) ?> manufacturers covered</small></div><b>↗</b></a>
    <a href="<?= e(url('/recommend')) ?>"><span class="category-glyph watch-glyph">◉</span><div><strong>Recommend</strong><small>Match a device to your use</small></div><b>↗</b></a>
  </section>

  <section class="content-section shell">
    <div class="section-heading">
      <div>
        <span class="section-kicker">Trending now</span>
        <h2>What people are researching</h2>
      </div>
      <a class="outline-button" href="<?= e(url('/search?sort=popular')) ?>">See all</a>
    </div>
    <div class="device-grid four">
      <?php foreach (array_slice($popular, 0, 4) as $device): ?>
        <?php partial('device-card', ['device' => $device]); ?>
      <?php endforeach; ?>
    </div>
  </section>

  <?php
    $budgetBoot = pricing_bootstrap();
    $budgetRegion = ((string) ($budgetBoot['mode'] ?? 'auto') === 'auto')
      ? (string) ($budgetBoot['detected'] ?? $budgetBoot['region'] ?? 'US')
      : (string) ($budgetBoot['region'] ?? 'US');
    $budgetMeta = $budgetBoot['regions'][$budgetRegion] ?? ['currency' => 'USD', 'symbol' => '$', 'locale' => 'en-US'];
    $budgetRate = ($budgetMeta['currency'] ?? 'USD') === 'USD'
      ? 1.0
      : (float) (($budgetBoot['rates'][$budgetMeta['currency']] ?? 1) ?: 1);
    $formatBudgetBandPhp = static function (float $usd) use ($budgetMeta, $budgetRate): string {
        $currency = (string) ($budgetMeta['currency'] ?? 'USD');
        $symbol = (string) ($budgetMeta['symbol'] ?? '$');
        $amount = $usd * $budgetRate;
        $whole = in_array($currency, ['JPY', 'KRW', 'VND', 'IDR', 'MMK', 'BDT'], true);
        if ($whole) {
            if ($amount >= 100000) {
                $amount = round($amount / 5000) * 5000;
            } elseif ($amount >= 10000) {
                $amount = round($amount / 500) * 500;
            } else {
                $amount = round($amount / 50) * 50;
            }
        } else {
            $amount = $amount >= 1000 ? round($amount / 50) * 50 : round($amount / 10) * 10;
        }
        if ($currency === 'USD' && $amount >= 1000) {
            $k = $amount / 1000;
            return '$' . (fmod($k, 1.0) === 0.0 ? (string) (int) $k : rtrim(rtrim(number_format($k, 1, '.', ''), '0'), '.')) . 'K';
        }
        $formatted = number_format($amount, 0, '.', ',');
        if ($currency === 'MMK') {
            return 'Ks ' . $formatted;
        }
        if (in_array($symbol, ['$', '£', '€', '¥', '₩', '₹', '฿', '₱', '₫', '৳'], true)) {
            return $symbol . $formatted;
        }
        return $symbol . ' ' . $formatted;
    };
  ?>

  <section class="compare-band">
    <div class="shell compare-band-inner">
      <div class="compare-copy">
        <span class="section-kicker">Decision engine</span>
        <h2>Tell us how you use it.<br />We'll shortlist it.</h2>
        <p>Pick a use case—gaming, photography, battery, budget—set your budget, and get ranked recommendations with the exact spec evidence behind each pick.</p>
        <a class="primary-button" href="<?= e(url('/recommend')) ?>">Get my recommendation <span>↗</span></a>
      </div>
      <div class="comparison-preview">
        <div class="preview-heading"><span>AI recommendation</span><span data-budget-label data-budget-usd="1100" data-budget-prefix="Photography · under ">Photography · under <?= e($formatBudgetBandPhp(1100)) ?></span></div>
        <div class="preview-products">
          <?php foreach ($compareDefaults as $index => $device): ?>
            <?php if ($index === 1): ?><div class="versus">VS</div><?php endif; ?>
            <div>
              <strong><?= e(trim(($device['brand'] ?? '') . ' ' . ($device['model'] ?? ''))) ?></strong>
              <small>Ranked pick</small>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="preview-row"><span>Why</span><b>Weighted spec scoring</b><b class="winner">Explainable facts</b></div>
        <div class="preview-row"><span>Fit</span><b>Use-case match</b><b>Budget aware</b></div>
        <small class="preview-disclaimer">Rankings change with your priorities — and we show the math.</small>
      </div>
    </div>
  </section>

  <?php if ($reviews !== []): ?>
  <section class="editorial-grid shell">
    <div class="editorial-lead">
      <span class="section-kicker">From the lab</span>
      <h2>Reviews with a method,<br />not just a verdict.</h2>
      <p>Editorial verdicts, automated spec analysis, and external reviews stay clearly separated.</p>
      <a class="ghost-button" href="<?= e(url('/reviews')) ?>">Read all reviews ↗</a>
    </div>
    <div class="review-list">
      <?php foreach (array_slice($reviews, 0, 3) as $index => $review): ?>
        <?php
          $deviceId = (string) ($review['deviceId'] ?? '');
          $device = null;
          foreach (array_merge($popular, $latest) as $candidate) {
              if (($candidate['id'] ?? '') === $deviceId) {
                  $device = $candidate;
                  break;
              }
          }
          $path = (string) ($review['url'] ?? '');
          if ($path === '' || !str_starts_with($path, '/')) {
              $path = '/reviews/' . rawurlencode((string) ($review['deviceSlug'] ?? $deviceId));
          }
          $href = url($path);
          $published = !empty($review['publishedAt']) ? date('M j', strtotime((string) $review['publishedAt'])) : '';
        ?>
        <a href="<?= e($href) ?>" class="review-row">
          <span class="review-index index-<?= e((string) ($index + 1)) ?>">0<?= e((string) ($index + 1)) ?></span>
          <div>
            <small><?= e(($review['outlet'] ?? 'Circuit Media Lab') . ($published !== '' ? ' · ' . $published : '')) ?></small>
            <h3><?= e((string) ($review['title'] ?? 'Lab analysis')) ?></h3>
            <p>
              <?php if ($device): ?>
                <?= e(trim(($device['brand'] ?? '') . ' ' . ($device['model'] ?? ''))) ?> —
              <?php endif; ?>
              <?= e((string) ($review['excerpt'] ?? '')) ?>
            </p>
          </div>
          <strong><?= e(number_format((float) ($review['score'] ?? 0), 1)) ?></strong>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="budget-section shell">
    <div class="section-heading">
      <div>
        <span class="section-kicker">Buy smarter</span>
        <h2>Best by budget</h2>
        <p>Browse devices by price band — regional pricing varies.</p>
      </div>
    </div>
    <div class="budget-grid">
      <a href="<?= e(url('/search?maxPrice=300')) ?>"><span>Under</span><strong data-budget-label data-budget-usd="300" data-budget-compact="1"><?= e($formatBudgetBandPhp(300)) ?></strong><small>Everyday essentials</small><b>↗</b></a>
      <a href="<?= e(url('/search?maxPrice=600')) ?>"><span>Under</span><strong data-budget-label data-budget-usd="600" data-budget-compact="1"><?= e($formatBudgetBandPhp(600)) ?></strong><small>Upper mid-range</small><b>↗</b></a>
      <a href="<?= e(url('/search?maxPrice=1000')) ?>"><span>Under</span><strong data-budget-label data-budget-usd="1000" data-budget-compact="1"><?= e($formatBudgetBandPhp(1000)) ?></strong><small>Flagship territory</small><b>↗</b></a>
      <a href="<?= e(url('/brands')) ?>"><span>Browse</span><strong>Brands</strong><small>All <?= e((string) $brandCount) ?> manufacturers</small><b>↗</b></a>
    </div>
  </section>

  <section class="update-section shell">
    <div class="section-heading">
      <div>
        <span class="section-kicker">Live feed</span>
        <h2>Currently trending</h2>
      </div>
      <a class="outline-button" href="<?= e(url('/search?sort=popular')) ?>">View all</a>
    </div>
    <ul class="update-table" aria-label="Trending devices">
      <?php foreach ($updated as $device): ?>
        <li>
          <a href="<?= e(device_path($device)) ?>">
            <span class="update-status" aria-hidden="true">✓</span>
            <strong><?= e(trim(($device['brand'] ?? '') . ' ' . ($device['model'] ?? ''))) ?></strong>
            <span>Trending</span>
            <span><?= e((string) ($device['brand'] ?? '')) ?></span>
            <time datetime="<?= e(date('Y-m-d')) ?>">Now</time>
            <b aria-hidden="true">↗</b>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="newsletter shell">
    <div>
      <span class="section-kicker">Signal, not noise</span>
      <h2>One smart device briefing.<br />Every Friday.</h2>
    </div>
    <form action="<?= e(url('/contact')) ?>" method="get">
      <label class="sr-only" for="newsletter-email">Email address</label>
      <input id="newsletter-email" type="email" name="email" placeholder="you@example.com" />
      <button type="submit">Join the briefing ↗</button>
    </form>
  </section>
</main>
