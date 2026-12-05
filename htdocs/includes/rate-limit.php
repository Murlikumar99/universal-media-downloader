<?php
/**
 * Lightweight File-Based IP Rate Limiter
 *
 * Prevents API abuse without requiring MySQL queries on every request.
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'rate-limit.php') {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Check and increment rate limit for a client IP.
 *
 * @return array{allowed: bool, remaining: int, reset_in: int}
 */
function check_rate_limit(string $ip, array $rateConfig, string $cacheDir): array
{
    if (empty($rateConfig['enabled'])) {
        return ['allowed' => true, 'remaining' => 999, 'reset_in' => 0];
    }

    $maxRequests = (int) ($rateConfig['max_requests'] ?? 15);
    $windowSec = (int) ($rateConfig['window_sec'] ?? 60);

    $rlDir = rtrim($cacheDir, '/') . '/ratelimit';
    if (!is_dir($rlDir)) {
        @mkdir($rlDir, 0750, true);
    }

    $file = $rlDir . '/' . hash('sha256', $ip) . '.json';
    $now = time();
    $windowStart = $now;
    $count = 0;

    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $data = $raw ? json_decode($raw, true) : null;
        if (is_array($data) && isset($data['window_start'], $data['count'])) {
            if (($now - (int) $data['window_start']) < $windowSec) {
                $windowStart = (int) $data['window_start'];
                $count = (int) $data['count'];
            }
        }
    }

    $count++;
    $resetIn = max(1, $windowSec - ($now - $windowStart));

    @file_put_contents($file, json_encode([
        'window_start' => $windowStart,
        'count'        => $count,
    ]), LOCK_EX);

    if ($count > $maxRequests) {
        return [
            'allowed'   => false,
            'remaining' => 0,
            'reset_in'  => $resetIn,
        ];
    }

    return [
        'allowed'   => true,
        'remaining' => max(0, $maxRequests - $count),
        'reset_in'  => $resetIn,
    ];
}
