<?php
/**
 * Shared HTML Layout Renderer
 *
 * Renders SEO-friendly <head>, Open Graph, Canonical URL, JSON-LD,
 * accessible navigation, and footer.
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'layout.php') {
    http_response_code(403);
    exit('Forbidden');
}

function render_header(array $meta, array $config, string $csrfToken): void
{
    $appName = $config['app']['name'] ?? 'OmniFetch';
    $baseUrl = rtrim($config['app']['url'] ?? '', '/');
    $title = $meta['title'] ?? "{$appName} — Universal Media Downloader";
    $description = $meta['description'] ?? 'Download authorized videos, audio, and images from YouTube, Instagram, TikTok, Twitter/X, Facebook, Pinterest, Vimeo, Dailymotion, and direct URLs.';
    $canonical = $meta['canonical'] ?? ($baseUrl . '/');
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?></title>
  <meta name="description" content="<?= e($description) ?>">
  <meta name="csrf-token" content="<?= e($csrfToken) ?>">
  <link rel="canonical" href="<?= e($canonical) ?>">

  <meta property="og:type" content="website">
  <meta property="og:title" content="<?= e($title) ?>">
  <meta property="og:description" content="<?= e($description) ?>">
  <meta property="og:url" content="<?= e($canonical) ?>">
  <meta property="og:site_name" content="<?= e($appName) ?>">
  <meta name="twitter:card" content="summary">
  <meta name="twitter:title" content="<?= e($title) ?>">
  <meta name="twitter:description" content="<?= e($description) ?>">

  <link rel="stylesheet" href="/assets/css/style.css">
  <script type="application/ld+json">
  <?= json_encode([
      '@context' => 'https://schema.org',
      '@type' => 'WebApplication',
      'name' => $appName,
      'url' => $baseUrl . '/',
      'description' => $description,
      'applicationCategory' => 'MultimediaApplication',
      'operatingSystem' => 'All',
  ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
  </script>
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a href="/" class="brand">
        <span class="brand-dot" aria-hidden="true"></span>
        <span><?= e($appName) ?></span>
      </a>
      <nav class="nav-links" aria-label="Main navigation">
        <a href="/youtube-downloader">YouTube</a>
        <a href="/instagram-downloader">Instagram</a>
        <a href="/tiktok-downloader">TikTok</a>
        <a href="/twitter-downloader">Twitter / X</a>
        <a href="/about">About</a>
      </nav>
      <button type="button" id="theme-toggle" class="icon-btn" aria-label="Toggle color theme">Light</button>
    </div>
  </header>
  <main class="container">
<?php
}

function render_cookies_panel(): void
{
    ?>
<details class="cookies-panel" id="cookies-panel">
  <summary class="cookies-summary">
    <span>Session Cookies (<code>cookies.txt</code>)</span>
    <span id="cookies-badge" class="cookies-badge">None loaded</span>
  </summary>
  <div class="cookies-body">
    <p class="cookies-note">
      Upload a Netscape <code>cookies.txt</code> file (max 64 KB) for authorized direct media URLs. Cookies stay isolated in your temporary server session and are never shared with other users or third-party APIs.
    </p>
    <div class="cookies-controls">
      <input type="file" id="cookies-file" class="cookies-file" accept=".txt,text/plain" aria-label="Upload cookies.txt file">
      <button type="button" id="cookies-upload-btn" class="mini-btn">Upload Cookies</button>
      <button type="button" id="cookies-clear-btn" class="mini-btn" hidden>Clear Cookies</button>
    </div>
    <div id="cookies-status" class="cookies-status" role="status" aria-live="polite"></div>
  </div>
</details>
<?php
}

function render_footer(array $config): void
{
    $appName = $config['app']['name'] ?? 'OmniFetch';
    $year = date('Y');
    ?>
  </main>
  <footer class="site-footer">
    <div class="container footer-inner">
      <span>&copy; <?= e($year) ?> <?= e($appName) ?>. For authorized &amp; permitted downloads only.</span>
      <nav class="footer-links" aria-label="Footer navigation">
        <a href="/about">About</a>
        <a href="/contact">Contact</a>
        <a href="/privacy">Privacy</a>
        <a href="/terms">Terms</a>
        <a href="/dmca">Copyright / DMCA</a>
      </nav>
    </div>
  </footer>
  <script src="/assets/js/app.js" defer></script>
</body>
</html>
<?php
}
