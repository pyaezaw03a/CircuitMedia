<?php
/** @var string $state */
/** @var string $message */
/** @var string $src */
/** @var string $class */
/** @var string $size */
/** @var string $alt */
$state = (string) ($state ?? 'assistant');
$message = (string) ($message ?? '');
$src = (string) ($src ?? mascot_asset($state));
$class = trim((string) ($class ?? ''));
$size = (string) ($size ?? 'md');
$alt = (string) ($alt ?? '');
$classes = trim('cm-mascot cm-mascot--' . $size . ($class !== '' ? ' ' . $class : ''));
?>
<figure class="<?= e($classes) ?>" data-mascot data-mascot-state="<?= e($state) ?>">
  <img
    class="cm-mascot-art"
    src="<?= e($src) ?>"
    alt="<?= e($alt) ?>"
    width="180"
    height="216"
    decoding="async"
    <?= $alt === '' ? 'aria-hidden="true"' : '' ?>
  />
  <?php if ($message !== ''): ?>
    <figcaption class="cm-mascot-message"><?= e($message) ?></figcaption>
  <?php endif; ?>
</figure>
