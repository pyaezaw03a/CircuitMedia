<?php
/** @var string $content */
/** @var string $title */
/** @var string $description */
/** @var array $site */
$site = $site ?? app_config('site');
$pageTitle = (string) ($title ?? $site['name']);
$pageDescription = (string) ($description ?? $site['description']);
$canonical = absolute_url($_SERVER['REQUEST_URI'] ?? '/');
// Strip query string from canonical
$canonicalPath = parse_url($canonical, PHP_URL_PATH) ?: '/';
$canonical = absolute_url($canonicalPath);
$logoUrl = absolute_asset($site['logo'] ?? 'assets/img/circuit-media-mark.png');
$ogImage = absolute_asset('assets/img/og.png');
$homeUrl = absolute_url('/');
$orgJson = [
    '@context' => 'https://schema.org',
    '@type' => 'Organization',
    'name' => 'Circuit Media',
    'alternateName' => ['CM', 'CircuitMedia'],
    'url' => $homeUrl,
    'logo' => [
        '@type' => 'ImageObject',
        'url' => $logoUrl,
        'width' => 512,
        'height' => 512,
    ],
    'image' => $logoUrl,
    'description' => $site['description'] ?? '',
    'email' => $site['contactEmail'] ?? '',
    'telephone' => $site['contactPhone'] ?? '',
    'sameAs' => [
        'https://github.com/Circuit-bit/Circuit_Media_php',
    ],
];
$websiteJson = [
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => 'Circuit Media',
    'alternateName' => 'CM',
    'url' => $homeUrl,
    'description' => $site['description'] ?? '',
    'publisher' => [
        '@type' => 'Organization',
        'name' => 'Circuit Media',
        'logo' => [
            '@type' => 'ImageObject',
            'url' => $logoUrl,
        ],
    ],
    'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => absolute_url('/search') . '?q={search_term_string}',
        'query-input' => 'required name=search_term_string',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <meta name="color-scheme" content="light dark" />
  <meta name="theme-color" content="#F4F3FF" media="(prefers-color-scheme: light)" />
  <meta name="theme-color" content="#07070E" media="(prefers-color-scheme: dark)" />
  <meta name="theme-color" content="#2D5FFF" />
  <title><?= e($pageTitle) ?></title>
  <meta name="description" content="<?= e($pageDescription) ?>" />
  <meta name="application-name" content="Circuit Media" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-status-bar-style" content="default" />
  <meta name="apple-mobile-web-app-title" content="Circuit Media" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="author" content="Circuit Media" />
  <link rel="canonical" href="<?= e($canonical) ?>" />

  <link rel="icon" href="<?= e(url('/favicon.ico')) ?>?v=20261126ab" sizes="any" />
  <link rel="icon" type="image/png" sizes="192x192" href="<?= e(url('/icon-192.png')) ?>?v=20261126ab" />
  <link rel="icon" type="image/png" sizes="512x512" href="<?= e(url('/icon-512.png')) ?>?v=20261126ab" />
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('/apple-touch-icon.png')) ?>?v=20261126ab" />
  <link rel="manifest" href="<?= e(url('/manifest.webmanifest')) ?>" />
  <meta name="msapplication-TileImage" content="<?= e(url('/icon-512.png')) ?>?v=20261126ab" />
  <meta name="msapplication-TileColor" content="#050505" />

  <meta property="og:type" content="website" />
  <meta property="og:site_name" content="Circuit Media" />
  <meta property="og:locale" content="en_US" />
  <meta property="og:title" content="<?= e($pageTitle) ?>" />
  <meta property="og:description" content="<?= e($pageDescription) ?>" />
  <meta property="og:url" content="<?= e($canonical) ?>" />
  <meta property="og:image" content="<?= e($ogImage) ?>" />
  <meta property="og:image:alt" content="Circuit Media" />
  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="<?= e($pageTitle) ?>" />
  <meta name="twitter:description" content="<?= e($pageDescription) ?>" />
  <meta name="twitter:image" content="<?= e($ogImage) ?>" />

  <script type="application/ld+json"><?= json_encode($orgJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
  <script type="application/ld+json"><?= json_encode($websiteJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link rel="dns-prefetch" href="https://fonts.googleapis.com" />
  <link rel="preload" href="<?= e(asset('assets/css/app.css')) ?>?v=20261126ab" as="style" />
  <link
    rel="stylesheet"
    href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap"
    media="print"
    onload="this.media='all'"
  />
  <noscript>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet" />
  </noscript>
  <style>
    :root {
      --font-body: "Manrope", system-ui, sans-serif;
      --font-display: "Plus Jakarta Sans", system-ui, sans-serif;
      --font-geist-mono: ui-monospace, "SF Mono", Menlo, Consolas, monospace;
    }
    body { font-family: var(--font-body); }
    h1, h2, h3, .brand-wordmark { font-family: var(--font-display); font-weight: 700; letter-spacing: -0.03em; }
    /* Critical: prevent flash of unstyled bg before CSS loads */
    html { background: #F4F3FF; }
    html[data-theme="dark"],
    html.theme-dark { background: #07070E; }
  </style>
  <script>
    window.CM_BASE = <?= json_encode(base_path()) ?>;
    window.CM_PRICING = <?= json_encode(pricing_bootstrap(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script>
    (function () {
      try {
        var key = "cm-theme";
        var pref = localStorage.getItem(key) || "system";
        if (pref !== "light" && pref !== "dark" && pref !== "system") pref = "system";
        var systemDark = window.matchMedia("(prefers-color-scheme: dark)").matches;
        var dark = pref === "dark" || (pref === "system" && systemDark);
        var root = document.documentElement;
        root.dataset.theme = pref;
        root.classList.toggle("theme-dark", dark);
        root.style.colorScheme = dark ? "dark" : "light";

        var installed =
          window.matchMedia("(display-mode: standalone)").matches ||
          window.matchMedia("(display-mode: fullscreen)").matches ||
          window.matchMedia("(display-mode: minimal-ui)").matches ||
          window.matchMedia("(display-mode: window-controls-overlay)").matches ||
          window.navigator.standalone === true;
        // Only mark standalone from the real display mode - never from a stale
        // localStorage flag (that was hiding Install on desktop with no fallback).
        if (installed) {
          root.classList.add("cm-pwa-installed");
          root.classList.add("cm-pwa-standalone");
        }

        // Installed app chrome: match page surface - never brand orange.
        var color = dark ? "#07070E" : "#F4F3FF";
        var metas = document.querySelectorAll('meta[name="theme-color"]');
        if (metas.length) {
          metas.forEach(function (m) { m.setAttribute("content", color); });
        } else {
          var meta = document.createElement("meta");
          meta.name = "theme-color";
          meta.content = color;
          document.head.appendChild(meta);
        }
      } catch (e) {}

      // Capture install prompt early (mobile often fires before deferred app.js).
      window.CM_DEFERRED_PROMPT = null;
      window.addEventListener("beforeinstallprompt", function (event) {
        event.preventDefault();
        window.CM_DEFERRED_PROMPT = event;
        try {
          window.dispatchEvent(new CustomEvent("cm:beforeinstallprompt"));
        } catch (err) {}
      });

      // Register the service worker ASAP so Chrome can offer a real install prompt.
      if ("serviceWorker" in navigator) {
        navigator.serviceWorker
          .register((window.CM_BASE || "") + "/sw.js?v=6", { updateViaCache: "none" })
          .catch(function () {});
      }
    })();
  </script>
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>?v=20261126ab" />
</head>
<body>
  <div class="site-frame">
    <?php partial('header'); ?>
    <?= $content ?>
    <?php partial('footer'); ?>
  </div>
  <div class="pwa-install-banner" data-pwa-banner hidden>
    <div class="pwa-install-banner-inner">
      <img src="<?= e(asset('assets/img/circuit-media-mark.png')) ?>?v=20261126ab" alt="" width="44" height="44" />
      <div>
        <strong>Install Circuit Media</strong>
        <span>Add the app to your home screen for faster access.</span>
      </div>
      <button type="button" class="primary-button" data-pwa-install hidden>Install</button>
      <button type="button" class="ghost-button" data-pwa-dismiss aria-label="Dismiss">Not now</button>
    </div>
  </div>
  <div class="pwa-ios-sheet" data-pwa-ios hidden>
    <div class="pwa-ios-sheet-card" role="dialog" aria-modal="true" aria-labelledby="pwa-ios-title">
      <h2 id="pwa-ios-title" data-pwa-guide-title>Install Circuit Media</h2>
      <ol data-pwa-guide-list>
        <li>Open the browser menu <strong>⋮</strong> or share sheet</li>
        <li>Choose <strong>Install app</strong> or <strong>Add to Home screen</strong></li>
        <li>Confirm <strong>Install</strong></li>
      </ol>
      <button type="button" class="primary-button" data-pwa-ios-close>Got it</button>
    </div>
  </div>
  <script src="<?= e(asset('assets/js/app.js')) ?>?v=20261126ab" defer></script>
</body>
</html>
