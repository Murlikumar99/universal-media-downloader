<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
$providersConfig = require __DIR__ . '/../config/providers.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/layout.php';

send_security_headers(false);
$csrfToken = get_csrf_token($config['security']['csrf_secret']);

$key = strtolower((string) ($_GET['p'] ?? 'youtube'));
$platform = $providersConfig['platforms'][$key] ?? null;

if (!$platform) {
    http_response_code(404);
    $key = 'youtube';
    $platform = $providersConfig['platforms']['youtube'];
}

$name = $platform['name'];
$formats = implode(', ', $platform['formats'] ?? ['MP4']);
$baseUrl = rtrim($config['app']['url'] ?? '', '/');

render_header([
    'title'       => "{$name} Downloader — {$config['app']['name']}",
    'description' => "Download authorized {$name} media ({$formats}) directly from the provider. Fast, lightweight, and mobile-friendly.",
    'canonical'   => "{$baseUrl}/{$key}-downloader",
], $config, $csrfToken);
?>

<section class="hero">
  <h1><?= e($name) ?> Downloader</h1>
  <p>Supported formats: <?= e($formats) ?>. Paste a public <?= e($name) ?> URL below.</p>
</section>

<section class="card" aria-label="<?= e($name) ?> URL Downloader">
  <form id="fetch-form" novalidate>
    <div class="input-row">
      <div class="url-input-wrap">
        <input
          type="url"
          id="url-input"
          class="url-input"
          placeholder="Paste <?= e($name) ?> URL here..."
          autocomplete="off"
          spellcheck="false"
          aria-label="<?= e($name) ?> URL"
          required
        >
        <div class="input-actions">
          <button type="button" id="paste-btn" class="mini-btn">Paste</button>
          <button type="button" id="clear-btn" class="mini-btn">Clear</button>
        </div>
      </div>
      <button type="submit" id="fetch-btn" class="primary-btn">Fetch Media</button>
    </div>
    <div class="meta-bar">
      <span>Only download content you have permission to save.</span>
      <span id="platform-badge" class="platform-badge" hidden></span>
    </div>
  </form>
  <div id="status-box" class="status-box" role="status" aria-live="polite"></div>
  <?php render_cookies_panel(); ?>
</section>

<section id="result-card" class="card result-card" aria-live="polite"></section>

<?php
render_footer($config);
