<?php
/**
 * OmniFetch — Universal Media Downloader
 * Main entry point.
 */

declare(strict_types=1);

$config = require __DIR__ . '/config/config.php';
$providersConfig = require __DIR__ . '/config/providers.php';

require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/layout.php';

send_security_headers(false);
$csrfToken = get_csrf_token($config['security']['csrf_secret']);

$baseUrl = rtrim($config['app']['url'] ?? '', '/');
render_header([
    'title'       => $config['app']['name'] . ' — Universal Media Downloader',
    'description' => 'Fast, lightweight, and secure media downloader for YouTube, Instagram, TikTok, Twitter/X, Facebook, Pinterest, Vimeo, Dailymotion, and direct media URLs.',
    'canonical'   => $baseUrl . '/',
], $config, $csrfToken);
?>

<section class="hero">
  <h1>Universal Media Downloader</h1>
  <p>Paste a public media link to inspect available formats and download directly from the provider.</p>
</section>

<section class="card" aria-label="Media URL Downloader">
  <form id="fetch-form" novalidate>
    <div class="input-row">
      <div class="url-input-wrap">
        <input
          type="url"
          id="url-input"
          class="url-input"
          placeholder="https://www.youtube.com/watch?v=..."
          autocomplete="off"
          spellcheck="false"
          aria-label="Media URL"
          required
        >
        <div class="input-actions">
          <button type="button" id="paste-btn" class="mini-btn" aria-label="Paste URL from clipboard">Paste</button>
          <button type="button" id="clear-btn" class="mini-btn" aria-label="Clear URL">Clear</button>
        </div>
      </div>
      <button type="submit" id="fetch-btn" class="primary-btn">Fetch Media</button>
    </div>
    <div class="meta-bar">
      <span>Only download media you have permission to save.</span>
      <span id="platform-badge" class="platform-badge" hidden></span>
    </div>
  </form>

  <div id="status-box" class="status-box" role="status" aria-live="polite"></div>
  <?php render_cookies_panel(); ?>
</section>

<section id="result-card" class="card result-card" aria-live="polite"></section>

<div class="ad-slot" aria-label="Advertisement">
  <!-- Optional policy-compliant ad placement -->
  <span>Advertisement Space (728x90 / Responsive)</span>
</div>

<section aria-label="Recent Downloads">
  <div class="section-title">
    <span>Recent History</span>
    <button type="button" id="clear-history-btn" class="mini-btn">Clear</button>
  </div>
  <div id="history-list" class="history-list"></div>
</section>

<section aria-label="Supported Platforms">
  <div class="section-title">
    <span>Supported Platforms</span>
  </div>
  <div class="platforms-pills">
    <?php foreach ($providersConfig['platforms'] as $key => $info): ?>
      <a class="pill-link" href="/<?= e($key) ?>-downloader"><?= e($info['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>

<?php
render_footer($config);
