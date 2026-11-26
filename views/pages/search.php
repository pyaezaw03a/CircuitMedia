<main class="shell content-section">
  <div class="section-heading">
    <span class="section-kicker">Search</span>
    <h1>Find a device</h1>
  </div>
  <form class="search-box" method="get" action="<?= e(url('/search')) ?>">
    <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="e.g. Galaxy S24, iPad, Pixel Watch" autofocus />
    <select name="category">
      <?php foreach (['all' => 'All', 'phone' => 'Phones', 'tablet' => 'Tablets', 'watch' => 'Watches'] as $key => $label): ?>
        <option value="<?= e($key) ?>" <?= ($category ?? 'all') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="primary-button" type="submit">Search</button>
  </form>
  <?php if (($q ?? '') !== ''): ?>
    <?php
      $total = (int) ($result['total'] ?? 0);
      $devices = is_array($result['devices'] ?? null) ? $result['devices'] : [];
    ?>
    <p><?= e(number_format($total)) ?> results</p>
    <?php if ($devices === []): ?>
      <div class="empty-state">
        <?= mascot('searching', "We couldn't find anything. Try another search!", ['size' => 'md']) ?>
      </div>
    <?php else: ?>
      <div class="device-grid four">
        <?php foreach ($devices as $device): ?>
          <?php partial('device-card', ['device' => $device]); ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php else: ?>
    <div class="empty-state search-welcome">
      <?= mascot('searching', 'Search phones, tablets, and watches.', ['size' => 'md']) ?>
    </div>
  <?php endif; ?>
</main>
