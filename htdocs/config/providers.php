<?php
/**
 * API Providers Configuration
 *
 * Configure authorized external media extraction APIs and fallback chains.
 * Never expose API keys to the frontend.
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'providers.php') {
    http_response_code(403);
    exit('Forbidden');
}

return [
    /**
     * Primary / Fallback External API Providers
     *
     * Supported provider types:
     * - 'tikwm': Public TikWM API for TikTok (no key required)
     * - 'fxtwitter': Public FxTwitter API for Twitter/X (no key required)
     * - 'piped': Public Piped API for YouTube (subject to instance IP blocks)
     * - 'cobalt': Self-hosted or authenticated Cobalt API instance
     * - 'rapidapi': RapidAPI-hosted media APIs (requires X-RapidAPI-Key)
     * - 'direct': Direct media URL inspection via HTTP HEAD
     */
    'apis' => [
        'tikwm_public' => [
            'enabled'  => true,
            'type'     => 'tikwm',
            'endpoint' => 'https://www.tikwm.com/api/',
            'timeout'  => 10,
        ],
        'fxtwitter_public' => [
            'enabled'  => true,
            'type'     => 'fxtwitter',
            'endpoint' => 'https://api.fxtwitter.com',
            'timeout'  => 10,
        ],
        'piped_public' => [
            'enabled'  => true,
            'type'     => 'piped',
            'endpoint' => 'https://api.piped.private.coffee',
            'timeout'  => 10,
        ],
        'cobalt_primary' => [
            'enabled'  => true,
            'type'     => 'cobalt',
            'endpoint' => 'https://api.cobalt.tools/', // Replace with your self-hosted or authenticated Cobalt URL
            'api_key'  => '', // Required by public api.cobalt.tools (Api-Key / JWT)
            'timeout'  => 10,
        ],
        'rapidapi_social' => [
            'enabled'  => false, // Set true and add your RapidAPI key to enable
            'type'     => 'rapidapi',
            'endpoint' => 'https://social-download-all-in-one.p.rapidapi.com/v1/social/autolink',
            'host'     => 'social-download-all-in-one.p.rapidapi.com',
            'api_key'  => '', // Your RapidAPI Key
            'timeout'  => 10,
        ],
    ],

    /**
     * Platform definitions, hostname allowlists, and provider fallback order.
     */
    'platforms' => [
        'youtube' => [
            'name'      => 'YouTube',
            'hosts'     => ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'music.youtube.com'],
            'providers' => ['piped_public', 'rapidapi_social', 'cobalt_primary'],
            'formats'   => ['MP4', 'WebM', 'M4A'],
        ],
        'instagram' => [
            'name'      => 'Instagram',
            'hosts'     => ['instagram.com', 'www.instagram.com', 'instagr.am'],
            'providers' => ['rapidapi_social', 'cobalt_primary'],
            'formats'   => ['MP4', 'JPG', 'WebP'],
        ],
        'facebook' => [
            'name'      => 'Facebook',
            'hosts'     => ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'fb.watch', 'web.facebook.com'],
            'providers' => ['rapidapi_social', 'cobalt_primary'],
            'formats'   => ['MP4'],
        ],
        'twitter' => [
            'name'      => 'Twitter / X',
            'hosts'     => ['twitter.com', 'www.twitter.com', 'mobile.twitter.com', 'x.com', 'www.x.com'],
            'providers' => ['fxtwitter_public', 'rapidapi_social', 'cobalt_primary'],
            'formats'   => ['MP4', 'JPG', 'PNG'],
        ],
        'tiktok' => [
            'name'      => 'TikTok',
            'hosts'     => ['tiktok.com', 'www.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com', 'm.tiktok.com'],
            'providers' => ['tikwm_public', 'rapidapi_social', 'cobalt_primary'],
            'formats'   => ['MP4', 'MP3'],
        ],
        'pinterest' => [
            'name'      => 'Pinterest',
            'hosts'     => ['pinterest.com', 'www.pinterest.com', 'pin.it'],
            'providers' => ['rapidapi_social', 'cobalt_primary'],
            'formats'   => ['MP4', 'JPG', 'PNG', 'WebP'],
        ],
        'vimeo' => [
            'name'      => 'Vimeo',
            'hosts'     => ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'],
            'providers' => ['rapidapi_social', 'cobalt_primary'],
            'formats'   => ['MP4'],
        ],
        'dailymotion' => [
            'name'      => 'Dailymotion',
            'hosts'     => ['dailymotion.com', 'www.dailymotion.com', 'dai.ly'],
            'providers' => ['rapidapi_social', 'cobalt_primary'],
            'formats'   => ['MP4'],
        ],
        'direct' => [
            'name'      => 'Direct Media URL',
            'hosts'     => ['*'], // Validated via SSRF & Content-Type allowlist
            'providers' => ['direct'],
            'formats'   => ['MP4', 'WebM', 'MP3', 'M4A', 'JPG', 'PNG', 'WebP'],
        ],
    ],
];
