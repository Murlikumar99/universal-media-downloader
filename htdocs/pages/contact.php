<?php
declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/layout.php';

send_security_headers(false);
$csrfToken = get_csrf_token($config['security']['csrf_secret']);
$baseUrl = rtrim($config['app']['url'] ?? '', '/');

render_header([
    'title'       => "Contact — {$config['app']['name']}",
    'description' => "Contact {$config['app']['name']} support or report an issue.",
    'canonical'   => "{$baseUrl}/contact",
], $config, $csrfToken);
?>
<section class="hero">
  <h1>Contact Us</h1>
  <p>Questions, bug reports, or takedown requests.</p>
</section>
<article class="card">
  <p>For general inquiries, technical support, or copyright/DMCA notices, please email us at:</p>
  <p><strong><a href="mailto:<?= e($config['app']['contact_email']) ?>"><?= e($config['app']['contact_email']) ?></a></strong></p>
</article>
<?php
render_footer($config);
