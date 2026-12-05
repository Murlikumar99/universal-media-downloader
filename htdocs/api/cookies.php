<?php
/**
 * /api/cookies.php
 *
 * Manages per-session Netscape cookies.txt upload, status summary, and removal.
 * Requires CSRF token on POST and DELETE. Never exposes cookie values or shares across users.
 */

declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';

require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/cookies.php';

send_security_headers(true);
enforce_cors($config['security']['allowed_origins'] ?? []);

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    json_response([
        'ok'      => true,
        'summary' => get_session_cookies_summary(),
    ]);
}

// Verify CSRF token for state-changing requests
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!verify_csrf_token($csrfToken, $config['security']['csrf_secret'])) {
    json_response(['ok' => false, 'error' => 'Invalid or expired security token. Please refresh the page.'], 403);
}

if ($method === 'DELETE') {
    clear_session_cookies();
    json_response([
        'ok'      => true,
        'summary' => get_session_cookies_summary(),
    ]);
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$rawContent = '';

if (!empty($_FILES['cookies_file']) && is_array($_FILES['cookies_file'])) {
    $file = $_FILES['cookies_file'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        json_response(['ok' => false, 'error' => 'Failed to upload cookie file.'], 400);
    }
    if ((int) ($file['size'] ?? 0) > MAX_COOKIE_FILE_BYTES) {
        json_response(['ok' => false, 'error' => 'Cookie file exceeds 64 KB limit.'], 400);
    }
    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        json_response(['ok' => false, 'error' => 'Invalid file upload.'], 400);
    }
    $rawContent = (string) file_get_contents($tmpPath);
} else {
    $rawBody = file_get_contents('php://input');
    $json = $rawBody ? json_decode($rawBody, true) : null;
    if (is_array($json) && isset($json['content'])) {
        $rawContent = (string) $json['content'];
    }
}

$parsed = parse_netscape_cookies($rawContent);
if (!$parsed['ok']) {
    json_response(['ok' => false, 'error' => $parsed['error'] ?? 'Invalid cookie file.'], 400);
}

set_session_cookies($parsed['cookies']);

json_response([
    'ok'      => true,
    'summary' => get_session_cookies_summary(),
]);
