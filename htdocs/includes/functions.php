<?php
/**
 * Core Helper Functions
 *
 * Lightweight utilities for platform detection, cURL requests, and JSON responses.
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'functions.php') {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Send a JSON response and terminate.
 */
function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Detect platform key from a validated URL.
 */
function detect_platform(string $url, array $platformsConfig): ?string
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($host === '') {
        return null;
    }

    foreach ($platformsConfig as $key => $info) {
        if ($key === 'direct') {
            continue;
        }
        if (in_array($host, $info['hosts'] ?? [], true)) {
            return $key;
        }
    }

    // Check if URL path looks like a direct media file
    $path = strtolower((string) parse_url($url, PHP_URL_PATH));
    $mediaExtensions = ['.mp4', '.webm', '.mp3', '.m4a', '.jpg', '.jpeg', '.png', '.webp'];
    foreach ($mediaExtensions as $ext) {
        if (str_ends_with($path, $ext)) {
            return 'direct';
        }
    }

    return null;
}

/**
 * Execute an HTTP request using PHP cURL with short timeouts for InfinityFree.
 *
 * @return array{ok: bool, status: int, body: string, headers: array<string, string>, error: string}
 */
function http_request(
    string $url,
    string $method = 'GET',
    array $headers = [],
    ?string $body = null,
    array $curlConfig = [],
    bool $useSessionCookies = false
): array {
    if (!function_exists('curl_init')) {
        return [
            'ok'      => false,
            'status'  => 0,
            'body'    => '',
            'headers' => [],
            'error'   => 'PHP cURL extension is not enabled.',
        ];
    }

    $timeout = (int) ($curlConfig['timeout_sec'] ?? 10);
    $connectTimeout = (int) ($curlConfig['connect_timeout_sec'] ?? 5);
    $maxRedirects = (int) ($curlConfig['max_redirects'] ?? 3);
    $userAgent = (string) ($curlConfig['user_agent'] ?? 'OmniFetch/1.0');

    $currentUrl = $url;
    $upperMethod = strtoupper($method);
    $caBundle = getenv('CURL_CA_BUNDLE') ?: '';

    for ($hop = 0; $hop <= $maxRedirects; $hop++) {
        $ch = curl_init();
        $responseHeaders = [];

        $opts = [
            CURLOPT_URL            => $currentUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_USERAGENT      => $userAgent,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ];

        if ($caBundle !== '' && is_file($caBundle) && empty(ini_get('curl.cainfo'))) {
            $opts[CURLOPT_CAINFO] = $caBundle;
        }

        curl_setopt_array($ch, $opts);

        if ($upperMethod === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
        } elseif ($upperMethod === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
        }

        $hopHeaders = $headers;
        if ($useSessionCookies && function_exists('build_cookie_header_for_url')) {
            $cookieHeader = build_cookie_header_for_url($currentUrl);
            if ($cookieHeader !== '') {
                $hopHeaders[] = 'Cookie: ' . $cookieHeader;
            }
        }

        if (!empty($hopHeaders)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $hopHeaders);
        }

        $responseBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $primaryIp = (string) curl_getinfo($ch, CURLINFO_PRIMARY_IP);
        $curlError = curl_error($ch);
        unset($ch);

        if ($responseBody === false) {
            return [
                'ok'      => false,
                'status'  => $httpCode,
                'body'    => '',
                'headers' => $responseHeaders,
                'error'   => $curlError !== '' ? $curlError : 'Network request failed.',
            ];
        }

        if ($primaryIp !== '' && !filter_var($primaryIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return [
                'ok'      => false,
                'status'  => 403,
                'body'    => '',
                'headers' => [],
                'error'   => 'Blocked connection to non-public IP address.',
            ];
        }

        if ($httpCode >= 300 && $httpCode < 400 && !empty($responseHeaders['location'])) {
            $nextUrl = $responseHeaders['location'];
            if (function_exists('validate_public_url') && validate_public_url($nextUrl) === null) {
                return [
                    'ok'      => false,
                    'status'  => 403,
                    'body'    => '',
                    'headers' => [],
                    'error'   => 'Blocked unsafe redirect target.',
                ];
            }
            $currentUrl = $nextUrl;
            continue;
        }

        return [
            'ok'      => $httpCode >= 200 && $httpCode < 400,
            'status'  => $httpCode,
            'body'    => (string) $responseBody,
            'headers' => $responseHeaders,
            'error'   => '',
        ];
    }

    return [
        'ok'      => false,
        'status'  => 0,
        'body'    => '',
        'headers' => [],
        'error'   => 'Too many redirects.',
    ];
}

/**
 * Format seconds into HH:MM:SS or MM:SS.
 */
function format_duration(?int $seconds): string
{
    if ($seconds === null || $seconds <= 0) {
        return 'Unknown';
    }
    $hours = intdiv($seconds, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $secs = $seconds % 60;

    if ($hours > 0) {
        return sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
    }
    return sprintf('%d:%02d', $minutes, $secs);
}

/**
 * Format bytes into human-readable size.
 */
function format_bytes(?int $bytes): string
{
    if ($bytes === null || $bytes <= 0) {
        return '';
    }
    $units = ['B', 'KB', 'MB', 'GB'];
    $pow = (int) floor(log($bytes, 1024));
    $pow = min($pow, count($units) - 1);
    return round($bytes / (1024 ** $pow), 1) . ' ' . $units[$pow];
}
