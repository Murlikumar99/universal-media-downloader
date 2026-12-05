<?php
/**
 * GET /api/download.php
 *
 * Validates a direct media URL and redirects the browser directly to the
 * authorized media provider. Never proxies or stores media files on InfinityFree.
 */

declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/functions.php';

send_security_headers(false);

$targetUrl = (string) ($_GET['url'] ?? '');
$validated = validate_public_url($targetUrl);

if ($validated === null) {
    http_response_code(400);
    echo 'Invalid or unsafe download URL.';
    exit;
}

header('Location: ' . $validated, true, 302);
exit;
