<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/layout.php';

send_security_headers(false);
$csrfToken = get_csrf_token($config['security']['csrf_secret']);
$baseUrl = rtrim($config['app']['url'] ?? '', '/');

render_header([
    'title'       => "Terms & Conditions — {$config['app']['name']}",
    'description' => "Terms and Conditions for using {$config['app']['name']}.",
    'canonical'   => "{$baseUrl}/terms",
], $config, $csrfToken);
?>
<section class="hero">
  <h1>Terms &amp; Conditions</h1>
  <p>Acceptable use and user responsibilities.</p>
</section>
<article class="card">
  <p>By using <?= e($config['app']['name']) ?>, you agree to only download media that you own, have explicit permission to download, or that is permitted by the source platform's terms of service.</p>
  <p>You may not use this service to bypass DRM, authentication, paywalls, or private-content restrictions, nor to infringe upon any third-party intellectual property rights.</p>
</article>
<?php
render_footer($config);
