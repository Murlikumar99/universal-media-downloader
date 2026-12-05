<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/layout.php';

send_security_headers(false);
$csrfToken = get_csrf_token($config['security']['csrf_secret']);
$baseUrl = rtrim($config['app']['url'] ?? '', '/');

render_header([
    'title'       => "Copyright & DMCA — {$config['app']['name']}",
    'description' => "Copyright and takedown policy for {$config['app']['name']}.",
    'canonical'   => "{$baseUrl}/dmca",
], $config, $csrfToken);
?>
<section class="hero">
  <h1>Copyright &amp; Takedown Policy</h1>
  <p>Respecting intellectual property rights.</p>
</section>
<article class="card">
  <p><?= e($config['app']['name']) ?> does not host, store, or distribute any media files. If you believe a third-party URL or integration is facilitating unauthorized access to your copyrighted work, please contact us at <a href="mailto:<?= e($config['app']['contact_email']) ?>"><?= e($config['app']['contact_email']) ?></a> with the specific URLs and proof of ownership.</p>
</article>
<?php
render_footer($config);
