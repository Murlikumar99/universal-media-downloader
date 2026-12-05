<?php
/**
 * Application Configuration
 *
 * Protected configuration file. Direct HTTP access is blocked via .htaccess.
 * Never expose this file or its values to frontend JavaScript.
 */

declare(strict_types=1);

// Prevent direct script execution
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'config.php') {
    http_response_code(403);
    exit('Forbidden');
}

return [
    'app' => [
        'name'        => 'OmniFetch',
        'tagline'     => 'Universal Media Downloader',
        'url'         => 'https://your-domain.infinityfreeapp.com', // Update with your InfinityFree domain
        'env'         => 'production', // 'production' or 'development'
        'timezone'    => 'UTC',
        'contact_email' => 'support@your-domain.infinityfreeapp.com',
    ],

    'security' => [
        // Change this to a random 64-character hex string in production
        'csrf_secret'     => 'change_this_to_a_random_64_char_secret_key_in_production_env',
        'allowed_origins' => [
            'https://your-domain.infinityfreeapp.com',
            'http://localhost',
            'http://127.0.0.1',
        ],
        'rate_limit' => [
            'enabled'      => true,
            'max_requests' => 15,   // Max API requests per window
            'window_sec'   => 60,   // Window in seconds
        ],
    ],

    'cache' => [
        'enabled' => true,
        'ttl_sec' => 300, // 5 minutes short-lived metadata cache
        'dir'     => __DIR__ . '/../cache',
    ],

    'curl' => [
        'timeout_sec'         => 10, // Short timeout for InfinityFree PHP execution limits
        'connect_timeout_sec' => 5,
        'max_redirects'       => 3,
        'user_agent'          => 'OmniFetch/1.0 (+https://your-domain.infinityfreeapp.com)',
    ],

    // Optional MySQL configuration (only needed if you enable DB logging/rate-limiting)
    'db' => [
        'enabled'  => false,
        'host'     => 'sqlXXX.infinityfree.com',
        'name'     => 'if0_XXXXXXXX_omnifetch',
        'user'     => 'if0_XXXXXXXX',
        'pass'     => '',
        'charset'  => 'utf8mb4',
    ],
];
