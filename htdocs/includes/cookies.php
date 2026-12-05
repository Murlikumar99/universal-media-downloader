<?php
/**
 * Per-Session Netscape Cookie Parser & Matcher
 *
 * Parses uploaded cookies.txt (Netscape HTTP Cookie File format) and stores
 * them strictly inside the user's PHP $_SESSION (never globally on disk).
 * Cookies are never returned to the frontend or forwarded to third-party APIs.
 */

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

const MAX_COOKIE_FILE_BYTES = 65536; // 64 KB
const MAX_COOKIE_ENTRIES = 500;

/**
 * Ensure PHP session is active with strict cookie flags.
 */
function ensure_cookie_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'use_strict_mode' => true,
        ]);
    }
}

/**
 * Parse and validate Netscape cookies.txt content.
 *
 * @return array{ok: bool, cookies?: array<int, array<string, mixed>>, error?: string}
 */
function parse_netscape_cookies(string $raw): array
{
    if ($raw === '') {
        return ['ok' => false, 'error' => 'Cookie file is empty.'];
    }
    if (strlen($raw) > MAX_COOKIE_FILE_BYTES) {
        return ['ok' => false, 'error' => 'Cookie file exceeds 64 KB limit.'];
    }
    if (str_contains($raw, "\0")) {
        return ['ok' => false, 'error' => 'Invalid binary content in cookie file.'];
    }

    $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
    $now = time();
    $cookies = [];

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '') {
            continue;
        }

        // Support #HttpOnly_ prefix used by Netscape/curl/yt-dlp exports
        $httpOnly = false;
        if (str_starts_with($trimmed, '#HttpOnly_')) {
            $httpOnly = true;
            $trimmed = substr($trimmed, strlen('#HttpOnly_'));
        } elseif (str_starts_with($trimmed, '#')) {
            continue;
        }

        $parts = explode("\t", $trimmed);
        if (count($parts) < 7) {
            continue;
        }

        [$domain, $includeSubdomains, $path, $secure, $expiry, $name, $value] = array_slice($parts, 0, 7);

        $domain = strtolower(trim($domain));
        $path = trim($path) !== '' ? trim($path) : '/';
        $name = trim($name);
        $value = trim($value);
        $expiryTs = (int) $expiry;

        // Reject invalid characters that could cause HTTP header injection
        if (
            $domain === '' ||
            $name === '' ||
            preg_match('/[\x00-\x1F\x7F;\s]/', $name) ||
            preg_match('/[\x00-\x1F\x7F]/', $value) ||
            preg_match('/[\x00-\x1F\x7F\s]/', $domain) ||
            preg_match('/[\x00-\x1F\x7F\s]/', $path)
        ) {
            continue;
        }

        // Skip expired cookies (0 means session cookie)
        if ($expiryTs > 0 && $expiryTs < $now) {
            continue;
        }

        $cookies[] = [
            'domain'             => $domain,
            'include_subdomains' => strtoupper(trim($includeSubdomains)) === 'TRUE',
            'path'               => $path,
            'secure'             => strtoupper(trim($secure)) === 'TRUE',
            'expires'            => $expiryTs,
            'http_only'          => $httpOnly,
            'name'               => $name,
            'value'              => $value,
        ];

        if (count($cookies) >= MAX_COOKIE_ENTRIES) {
            break;
        }
    }

    if (empty($cookies)) {
        return ['ok' => false, 'error' => 'No valid, non-expired Netscape cookies found in file.'];
    }

    return ['ok' => true, 'cookies' => $cookies];
}

/**
 * Save parsed cookies in the current user's session.
 */
function set_session_cookies(array $cookies): void
{
    ensure_cookie_session();
    $_SESSION['user_cookies'] = $cookies;
}

/**
 * Clear cookies from the current user's session.
 */
function clear_session_cookies(): void
{
    ensure_cookie_session();
    unset($_SESSION['user_cookies']);
}

/**
 * Return safe summary of session cookies (count + domain list only; never raw values).
 *
 * @return array{count: int, domains: string[]}
 */
function get_session_cookies_summary(): array
{
    ensure_cookie_session();
    $cookies = $_SESSION['user_cookies'] ?? [];
    if (!is_array($cookies) || empty($cookies)) {
        return ['count' => 0, 'domains' => []];
    }

    $domains = [];
    foreach ($cookies as $c) {
        if (!empty($c['domain'])) {
            $d = ltrim((string) $c['domain'], '.');
            $domains[$d] = true;
        }
    }

    $domainList = array_keys($domains);
    sort($domainList);

    return [
        'count'   => count($cookies),
        'domains' => array_slice($domainList, 0, 12),
    ];
}

/**
 * Build an HTTP Cookie header matching the exact URL host, path, and scheme.
 */
function build_cookie_header_for_url(string $url): string
{
    ensure_cookie_session();
    $cookies = $_SESSION['user_cookies'] ?? [];
    if (!is_array($cookies) || empty($cookies)) {
        return '';
    }

    $parts = parse_url($url);
    if (!$parts || empty($parts['host']) || empty($parts['scheme'])) {
        return '';
    }

    $scheme = strtolower($parts['scheme']);
    $host = strtolower($parts['host']);
    $path = $parts['path'] ?? '/';
    $now = time();
    $pairs = [];

    foreach ($cookies as $c) {
        if (!empty($c['expires']) && (int) $c['expires'] > 0 && (int) $c['expires'] < $now) {
            continue;
        }
        if (!empty($c['secure']) && $scheme !== 'https') {
            continue;
        }

        $cookieDomain = strtolower((string) ($c['domain'] ?? ''));
        if ($cookieDomain === '') {
            continue;
        }

        $trimmedDomain = ltrim($cookieDomain, '.');
        $domainMatches = ($host === $trimmedDomain)
            || (!empty($c['include_subdomains']) && str_ends_with($host, '.' . $trimmedDomain))
            || (str_starts_with($cookieDomain, '.') && str_ends_with($host, '.' . $trimmedDomain));

        if (!$domainMatches) {
            continue;
        }

        $cookiePath = (string) ($c['path'] ?? '/');
        $pathMatches = ($cookiePath === '/')
            || ($path === $cookiePath)
            || str_starts_with($path, rtrim($cookiePath, '/') . '/');

        if (!$pathMatches) {
            continue;
        }

        $pairs[] = $c['name'] . '=' . $c['value'];
    }

    return implode('; ', $pairs);
}
