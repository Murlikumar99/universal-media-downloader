<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/layout.php';

send_security_headers(false);
$csrfToken = get_csrf_token($config['security']['csrf_secret']);
$baseUrl = rtrim($config['app']['url'] ?? '', '/');

render_header([
    'title'       => "Privacy Policy — {$config['app']['name']}",
    'description' => "Privacy Policy for {$config['app']['name']}.",
    'canonical'   => "{$baseUrl}/privacy",
], $config, $csrfToken);
?>
<section class="hero">
  <h1>Privacy Policy</h1>
  <p>How we handle your data.</p>
</section>
<article class="card">
  <p><strong>No Media Storage:</strong> We do not store downloaded media files on our servers. All downloads occur directly between your browser and the authorized media provider.</p>
  <p><strong>Local History:</strong> Recent download history is stored locally in your browser's <code>localStorage</code> and never leaves your device.</p>
  <p><strong>Rate Limiting &amp; Security:</strong> IP addresses are temporarily processed in short-lived server cache files solely to enforce rate limits and prevent abuse.</p>
</article>
<?php
render_footer($config);
