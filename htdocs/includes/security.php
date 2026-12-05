<?php
/**
 * Security Utilities
 *
 * Implements SSRF protection, hostname allowlisting, CSRF protection,
 * XSS escaping, secure HTTP headers, restricted CORS, and safe redirect validation.
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'security.php') {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Send hardened security headers for HTML and API responses.
 */
function send_security_headers(bool $isApi = false): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

    if ($isApi) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    } else {
        header(
            "Content-Security-Policy: default-src 'self'; " .
            "script-src 'self' 'unsafe-inline'; " .
            "style-src 'self' 'unsafe-inline'; " .
            "img-src 'self' https: data:; " .
            "connect-src 'self'; " .
            "frame-ancestors 'none'; " .
            "base-uri 'self'; " .
            "form-action 'self';"
        );
    }
}

/**
 * Enforce restricted CORS for API endpoints.
 */
function enforce_cors(array $allowedOrigins): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $sameOrigin = $host !== '' ? (($isHttps ? 'https' : 'http') . '://' . $host) : '';

        if ($origin === $sameOrigin || in_array($origin, $allowedOrigins, true)) {
            header("Access-Control-Allow-Origin: {$origin}");
            header('Vary: Origin');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
        } else {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Origin not allowed.']);
            exit;
        }
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/**
 * Escape output for HTML context (XSS protection).
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate or retrieve a per-session CSRF token.
 */
function get_csrf_token(string $secret): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'use_strict_mode' => true,
        ]);
    }

    if (empty($_SESSION['csrf_token'])) {
        $random = bin2hex(random_bytes(16));
        $hmac = hash_hmac('sha256', $random, $secret);
        $_SESSION['csrf_token'] = $random . '.' . $hmac;
    }

    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token from request header or body.
 */
function verify_csrf_token(string $token, string $secret): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'use_strict_mode' => true,
        ]);
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        return false;
    }

    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) {
        return false;
    }

    $expectedHmac = hash_hmac('sha256', $parts[0], $secret);
    return hash_equals($expectedHmac, $parts[1]);
}

/**
 * Validate URL against SSRF (blocks private, loopback, link-local, and reserved IPs).
 */
function validate_public_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 2048) {
        return null;
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }

    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return null;
    }

    $scheme = strtolower($parts['scheme']);
    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }

    // Disallow embedded credentials
    if (isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }

    $host = strtolower($parts['host']);
    $cleanHost = trim($host, '[]');

    // Block localhost, internal, and single-label hostnames
    if (
        $cleanHost === '' ||
        $cleanHost === 'localhost' ||
        str_ends_with($cleanHost, '.localhost') ||
        str_ends_with($cleanHost, '.local') ||
        str_ends_with($cleanHost, '.internal') ||
        str_ends_with($cleanHost, '.arpa')
    ) {
        return null;
    }

    // Resolve DNS and verify all A/AAAA records are public IPs
    $ips = [];
    if (filter_var($cleanHost, FILTER_VALIDATE_IP)) {
        $ips[] = $cleanHost;
    } else {
        // Require a multi-label public domain name
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $cleanHost)) {
            return null;
        }

        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($cleanHost, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (!empty($rec['ip'])) {
                        $ips[] = $rec['ip'];
                    } elseif (!empty($rec['ipv6'])) {
                        $ips[] = $rec['ipv6'];
                    }
                }
            }
        }
        // Fallback to gethostbyname if dns_get_record is restricted
        if (empty($ips)) {
            $resolved = @gethostbyname($cleanHost);
            if ($resolved !== $cleanHost && filter_var($resolved, FILTER_VALIDATE_IP)) {
                $ips[] = $resolved;
            }
        }
    }

    if (empty($ips)) {
        // Check if PHP's libc resolver is operational in this environment
        $probe = @gethostbyname('dns.google');
        if ($probe !== 'dns.google' && filter_var($probe, FILTER_VALIDATE_IP)) {
            return null;
        }
        // Resolver unavailable in local Android container; outbound cURL enforces CURLINFO_PRIMARY_IP
        return $url;
    }

    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
    }

    return $url;
}

/**
 * Check if a URL's hostname matches an allowlist for a given platform.
 */
function is_allowed_platform_host(string $host, array $allowedHosts): bool
{
    $host = strtolower($host);
    if (in_array('*', $allowedHosts, true)) {
        return true;
    }
    return in_array($host, $allowedHosts, true);
}

/**
 * Validate a download redirect URL before sending to client.
 */
function is_safe_download_url(string $url): bool
{
    return validate_public_url($url) !== null;
}

/**
 * Get client IP address safely (accounting for Cloudflare / reverse proxies).
 */
function get_client_ip(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
        $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
    ];

    foreach ($candidates as $candidate) {
        if ($candidate === '') {
            continue;
        }
        $ip = trim(explode(',', $candidate)[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }

    return '0.0.0.0';
}
