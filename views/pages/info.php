<?php
/** @var string $heading */
/** @var string $kicker */
/** @var list<array<string, mixed>> $sections */
$heading = $heading ?? 'Info';
$kicker = $kicker ?? '';
$sections = is_array($sections ?? null) ? $sections : [];
?>
<main>
  <section class="policy-hero">
    <div class="shell">
      <?php if ($kicker !== ''): ?>
        <span class="section-kicker lime"><?= e($kicker) ?></span>
      <?php endif; ?>
      <h1><?= e($heading) ?></h1>
    </div>
  </section>

  <div class="shell policy-content info-page-content" lang="my">
    <?php foreach ($sections as $index => $section): ?>
      <?php
        $sectionHeading = trim((string) ($section['heading'] ?? ''));
        $paragraphs = is_array($section['paragraphs'] ?? null) ? $section['paragraphs'] : [];
        $paragraphsAfter = is_array($section['paragraphsAfter'] ?? null) ? $section['paragraphsAfter'] : [];
        $bullets = is_array($section['bullets'] ?? null) ? $section['bullets'] : [];
        $contacts = is_array($section['contacts'] ?? null) ? $section['contacts'] : [];
        $num = str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
      ?>
      <section>
        <span><?= e($num) ?></span>
        <div>
          <?php if ($sectionHeading !== ''): ?>
            <h2><?= e($sectionHeading) ?></h2>
          <?php endif; ?>
          <?php foreach ($paragraphs as $paragraph): ?>
            <p><?= e((string) $paragraph) ?></p>
          <?php endforeach; ?>
          <?php if ($contacts !== []): ?>
            <ul class="info-contact-list">
              <?php foreach ($contacts as $contact): ?>
                <?php
                  $label = trim((string) ($contact['label'] ?? ''));
                  $value = trim((string) ($contact['value'] ?? ''));
                  $href = trim((string) ($contact['href'] ?? ''));
                ?>
                <li>
                  <strong><?= e($label) ?>:</strong>
                  <?php if ($href !== ''): ?>
                    <a href="<?= e($href) ?>"><?= e($value) ?></a>
                  <?php else: ?>
                    <?= e($value) ?>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if ($bullets !== []): ?>
            <ul class="info-bullet-list">
              <?php foreach ($bullets as $bullet): ?>
                <li><?= e((string) $bullet) ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php foreach ($paragraphsAfter as $paragraph): ?>
            <p><?= e((string) $paragraph) ?></p>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
</main>
