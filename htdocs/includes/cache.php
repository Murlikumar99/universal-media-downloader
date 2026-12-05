<?php
/**
 * Lightweight File-Based Metadata Cache
 *
 * Reduces duplicate external API requests and stays within InfinityFree limits.
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'cache.php') {
    http_response_code(403);
    exit('Forbidden');
}

function cache_get(string $key, array $cacheConfig): ?array
{
    if (empty($cacheConfig['enabled'])) {
        return null;
    }

    $dir = $cacheConfig['dir'] ?? (__DIR__ . '/../cache');
    $file = $dir . '/' . hash('sha256', $key) . '.json';

    if (!is_file($file)) {
        return null;
    }

    $raw = @file_get_contents($file);
    if ($raw === false) {
        return null;
    }

    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['expires_at'], $data['payload'])) {
        @unlink($file);
        return null;
    }

    if (time() > (int) $data['expires_at']) {
        @unlink($file);
        return null;
    }

    return $data['payload'];
}

function cache_set(string $key, array $payload, array $cacheConfig): void
{
    if (empty($cacheConfig['enabled'])) {
        return;
    }

    $dir = $cacheConfig['dir'] ?? (__DIR__ . '/../cache');
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }

    $ttl = (int) ($cacheConfig['ttl_sec'] ?? 300);
    $file = $dir . '/' . hash('sha256', $key) . '.json';

    $data = [
        'expires_at' => time() + $ttl,
        'payload'    => $payload,
    ];

    @file_put_contents($file, json_encode($data, JSON_UNESCAPED_SLASHES), LOCK_EX);
}
