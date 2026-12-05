<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/layout.php';

send_security_headers(false);
$csrfToken = get_csrf_token($config['security']['csrf_secret']);
$baseUrl = rtrim($config['app']['url'] ?? '', '/');

render_header([
    'title'       => "About — {$config['app']['name']}",
    'description' => "Learn about {$config['app']['name']}, a lightweight universal media downloader.",
    'canonical'   => "{$baseUrl}/about",
], $config, $csrfToken);
?>
<section class="hero">
  <h1>About <?= e($config['app']['name']) ?></h1>
  <p>A lightweight, privacy-conscious media metadata and download link resolver.</p>
</section>
<article class="card">
  <p><?= e($config['app']['name']) ?> resolves publicly accessible media metadata through authorized external APIs and provides direct download links from the original media provider. We do not host, store, transcode, or redistribute copyrighted media files.</p>
  <p>This tool is intended strictly for personal, educational, and authorized use where the user has permission from the content owner or the platform permits downloading.</p>
</article>
<?php
render_footer($config);
