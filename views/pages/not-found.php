<main class="shell status-page status-page-mascot">
  <?= mascot('not-found', "The page you're looking for can't be found.", ['size' => 'lg']) ?>
  <h1>Page not found</h1>
  <p>That route does not exist — or the link is out of date.</p>
  <a class="primary-button" href="<?= e(url('/')) ?>">Back home</a>
</main>
