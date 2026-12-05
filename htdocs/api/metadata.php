<?php
/**
 * POST /api/metadata.php
 *
 * Validates submitted URL, enforces CSRF & rate limiting, checks cache,
 * and fetches media metadata + direct download links from authorized providers.
 */

declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
$providersConfig = require __DIR__ . '/../config/providers.php';

require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/cache.php';
require_once __DIR__ . '/../includes/rate-limit.php';
require_once __DIR__ . '/../includes/cookies.php';
require_once __DIR__ . '/../providers/base.php';

send_security_headers(true);
enforce_cors($config['security']['allowed_origins'] ?? []);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

// Verify CSRF token
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!verify_csrf_token($csrfToken, $config['security']['csrf_secret'])) {
    json_response(['ok' => false, 'error' => 'Invalid or expired security token. Please refresh the page.'], 403);
}

// Enforce IP rate limit
$ip = get_client_ip();
$rl = check_rate_limit($ip, $config['security']['rate_limit'], $config['cache']['dir']);
header('X-RateLimit-Remaining: ' . $rl['remaining']);
if (!$rl['allowed']) {
    header('Retry-After: ' . $rl['reset_in']);
    json_response([
        'ok'    => false,
        'error' => "Rate limit exceeded. Please wait {$rl['reset_in']} seconds before trying again.",
    ], 429);
}

// Parse JSON body
$rawBody = file_get_contents('php://input');
$input = $rawBody ? json_decode($rawBody, true) : null;
$rawUrl = is_array($input) ? (string) ($input['url'] ?? '') : '';

// Validate URL & SSRF protection
$url = validate_public_url($rawUrl);
if ($url === null) {
    json_response(['ok' => false, 'error' => 'Please enter a valid public HTTP or HTTPS URL.'], 400);
}

// Detect platform & enforce hostname allowlist
$platform = detect_platform($url, $providersConfig['platforms']);
if ($platform === null) {
    json_response(['ok' => false, 'error' => 'Unsupported platform or unrecognized direct media URL.'], 400);
}

$useSharedCache = !($platform === 'direct' && (get_session_cookies_summary()['count'] > 0));

// Check short-lived metadata cache
$cacheKey = $platform . ':' . $url;
if ($useSharedCache) {
    $cached = cache_get($cacheKey, $config['cache']);
    if ($cached !== null) {
        $cached['cached'] = true;
        json_response(['ok' => true, 'data' => $cached]);
    }
}

// Load platform provider
$providerFile = __DIR__ . "/../providers/{$platform}.php";
if (!is_file($providerFile)) {
    json_response(['ok' => false, 'error' => 'Provider module not found.'], 500);
}
require_once $providerFile;

$fn = "provider_{$platform}_fetch";
if (!function_exists($fn)) {
    json_response(['ok' => false, 'error' => 'Provider handler not available.'], 500);
}

$result = $fn($url, $providersConfig, $config['curl']);
if (!$result['ok']) {
    json_response([
        'ok'    => false,
        'error' => $result['error'] ?? 'Unable to retrieve media metadata.',
    ], 422);
}

$data = $result['data'];
$data['duration_formatted'] = format_duration($data['duration'] ?? null);
$data['cached'] = false;

if ($useSharedCache) {
    cache_set($cacheKey, $data, $config['cache']);
}

json_response(['ok' => true, 'data' => $data]);
