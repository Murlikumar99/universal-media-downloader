<?php
/**
 * Base Provider Adapter & Fallback Resolver
 *
 * Routes media extraction requests through configured authorized external APIs
 * (TikWM, FxTwitter, Piped, Cobalt, RapidAPI, Direct) with automatic fallback handling.
 * Never proxies or stores large media files on InfinityFree.
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'base.php') {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Resolve media metadata and direct download links using configured provider chain.
 *
 * @return array{ok: bool, data?: array, error?: string}
 */
function resolve_media_with_providers(
    string $platform,
    string $url,
    array $providersConfig,
    array $curlConfig
): array {
    $platformCfg = $providersConfig['platforms'][$platform] ?? null;
    if (!$platformCfg) {
        return ['ok' => false, 'error' => 'Unsupported platform.'];
    }

    $providerKeys = $platformCfg['providers'] ?? [];
    $apis = $providersConfig['apis'] ?? [];
    $lastError = 'No enabled API providers available for this platform.';
    $hasSpecificError = false;

    foreach ($providerKeys as $providerKey) {
        if ($providerKey === 'direct') {
            $res = call_direct_provider($url, $curlConfig);
            if ($res['ok']) {
                return $res;
            }
            $lastError = $res['error'] ?? $lastError;
            continue;
        }

        $apiCfg = $apis[$providerKey] ?? null;
        if (!$apiCfg || empty($apiCfg['enabled'])) {
            continue;
        }

        $type = $apiCfg['type'] ?? '';
        $res = match ($type) {
            'tikwm'     => call_tikwm_provider($apiCfg, $url, $curlConfig),
            'fxtwitter' => call_fxtwitter_provider($apiCfg, $url, $curlConfig),
            'piped'     => call_piped_provider($apiCfg, $url, $curlConfig),
            'cobalt'    => call_cobalt_provider($apiCfg, $url, $curlConfig),
            'rapidapi'  => call_rapidapi_provider($apiCfg, $url, $curlConfig),
            default     => ['ok' => false, 'error' => "Unknown provider type: {$type}"],
        };

        if ($res['ok']) {
            $res['data']['platform'] = $platform;
            $res['data']['platform_name'] = $platformCfg['name'] ?? ucfirst($platform);
            return $res;
        }

        $err = (string) ($res['error'] ?? '');
        if ($err !== '') {
            $isAuthErr = str_contains($err, 'requires an authenticated API key') || str_contains($err, 'not configured');
            if (!$hasSpecificError || !$isAuthErr) {
                $lastError = $err;
                if (!$isAuthErr) {
                    $hasSpecificError = true;
                }
            }
        }
    }

    return ['ok' => false, 'error' => $lastError];
}

/**
 * TikWM public API adapter for TikTok.
 *
 * @return array{ok: bool, data?: array, error?: string}
 */
function call_tikwm_provider(array $apiCfg, string $url, array $curlConfig): array
{
    $endpoint = rtrim((string) ($apiCfg['endpoint'] ?? ''), '/');
    if ($endpoint === '') {
        return ['ok' => false, 'error' => 'TikWM endpoint is not configured.'];
    }

    $queryUrl = $endpoint . '/?url=' . rawurlencode($url) . '&hd=1';
    $res = http_request($queryUrl, 'GET', ['Accept: application/json'], null, $curlConfig);

    if (!$res['ok']) {
        return ['ok' => false, 'error' => 'TikWM API request failed (' . ($res['status'] ?: 'network') . ').'];
    }

    $json = json_decode($res['body'], true);
    if (!is_array($json) || ($json['code'] ?? -1) !== 0 || empty($json['data'])) {
        return ['ok' => false, 'error' => (string) ($json['msg'] ?? 'TikTok video unavailable or private.')];
    }

    $d = $json['data'];
    $formats = [];

    if (!empty($d['hdplay']) && is_safe_download_url((string) $d['hdplay'])) {
        $formats[] = [
            'format'   => 'MP4',
            'quality'  => 'HD (No Watermark)',
            'type'     => 'video',
            'size'     => format_bytes(isset($d['hd_size']) ? (int) $d['hd_size'] : null),
            'url'      => (string) $d['hdplay'],
            'filename' => 'tiktok_hd.mp4',
        ];
    }

    if (!empty($d['play']) && is_safe_download_url((string) $d['play'])) {
        $formats[] = [
            'format'   => 'MP4',
            'quality'  => 'Standard (No Watermark)',
            'type'     => 'video',
            'size'     => format_bytes(isset($d['size']) ? (int) $d['size'] : null),
            'url'      => (string) $d['play'],
            'filename' => 'tiktok.mp4',
        ];
    }

    if (!empty($d['wmplay']) && is_safe_download_url((string) $d['wmplay'])) {
        $formats[] = [
            'format'   => 'MP4',
            'quality'  => 'Watermarked',
            'type'     => 'video',
            'size'     => format_bytes(isset($d['wm_size']) ? (int) $d['wm_size'] : null),
            'url'      => (string) $d['wmplay'],
            'filename' => 'tiktok_wm.mp4',
        ];
    }

    if (!empty($d['music']) && is_safe_download_url((string) $d['music'])) {
        $formats[] = [
            'format'   => 'MP3',
            'quality'  => 'Audio Only',
            'type'     => 'audio',
            'size'     => '',
            'url'      => (string) $d['music'],
            'filename' => 'tiktok_audio.mp3',
        ];
    }

    if (!empty($d['images']) && is_array($d['images'])) {
        foreach ($d['images'] as $idx => $imgUrl) {
            if (is_string($imgUrl) && is_safe_download_url($imgUrl)) {
                $formats[] = [
                    'format'   => 'JPG',
                    'quality'  => 'Image ' . ($idx + 1),
                    'type'     => 'image',
                    'size'     => '',
                    'url'      => $imgUrl,
                    'filename' => 'tiktok_' . ($idx + 1) . '.jpg',
                ];
            }
        }
    }

    if (empty($formats)) {
        return ['ok' => false, 'error' => 'No downloadable formats found for this TikTok URL.'];
    }

    $thumb = (string) ($d['cover'] ?? ($d['origin_cover'] ?? ''));
    if ($thumb !== '' && !is_safe_download_url($thumb)) {
        $thumb = '';
    }

    return [
        'ok'   => true,
        'data' => [
            'title'     => trim((string) ($d['title'] ?? '')) ?: 'TikTok Media',
            'thumbnail' => $thumb,
            'duration'  => isset($d['duration']) ? (int) $d['duration'] : null,
            'formats'   => $formats,
        ],
    ];
}

/**
 * FxTwitter public API adapter for Twitter / X.
 *
 * @return array{ok: bool, data?: array, error?: string}
 */
function call_fxtwitter_provider(array $apiCfg, string $url, array $curlConfig): array
{
    $endpoint = rtrim((string) ($apiCfg['endpoint'] ?? ''), '/');
    $path = (string) parse_url($url, PHP_URL_PATH);
    if (!preg_match('#^/(?:([A-Za-z0-9_]{1,32})/)?status/(\d+)#', $path, $m)) {
        return ['ok' => false, 'error' => 'Invalid Twitter/X status URL.'];
    }

    $user = $m[1] !== '' ? $m[1] : 'i';
    $statusId = $m[2];
    $apiUrl = "{$endpoint}/{$user}/status/{$statusId}";

    $res = http_request($apiUrl, 'GET', ['Accept: application/json'], null, $curlConfig);
    $json = json_decode($res['body'], true);

    if (!$res['ok'] || !is_array($json) || ($json['code'] ?? 0) !== 200 || empty($json['tweet'])) {
        return ['ok' => false, 'error' => (string) ($json['message'] ?? 'Tweet not found or private.')];
    }

    $tweet = $json['tweet'];
    $media = $tweet['media'] ?? [];
    $formats = [];
    $thumb = '';

    foreach ($media['videos'] ?? [] as $idx => $vid) {
        $vUrl = (string) ($vid['url'] ?? '');
        if ($vUrl === '' || !is_safe_download_url($vUrl)) {
            continue;
        }
        $resLabel = (!empty($vid['width']) && !empty($vid['height']))
            ? "{$vid['width']}x{$vid['height']}"
            : ('Video ' . ($idx + 1));
        $formats[] = [
            'format'   => 'MP4',
            'quality'  => $resLabel,
            'type'     => 'video',
            'size'     => '',
            'url'      => $vUrl,
            'filename' => "x_video_{$statusId}_" . ($idx + 1) . '.mp4',
        ];
        if ($thumb === '' && !empty($vid['thumbnail_url']) && is_safe_download_url((string) $vid['thumbnail_url'])) {
            $thumb = (string) $vid['thumbnail_url'];
        }
    }

    foreach ($media['photos'] ?? [] as $idx => $photo) {
        $pUrl = (string) ($photo['url'] ?? '');
        if ($pUrl === '' || !is_safe_download_url($pUrl)) {
            continue;
        }
        $resLabel = (!empty($photo['width']) && !empty($photo['height']))
            ? "{$photo['width']}x{$photo['height']}"
            : ('Photo ' . ($idx + 1));
        $formats[] = [
            'format'   => 'JPG',
            'quality'  => $resLabel,
            'type'     => 'image',
            'size'     => '',
            'url'      => $pUrl,
            'filename' => "x_photo_{$statusId}_" . ($idx + 1) . '.jpg',
        ];
        if ($thumb === '') {
            $thumb = $pUrl;
        }
    }

    if (empty($formats)) {
        return ['ok' => false, 'error' => 'No downloadable video or image attachments found in this post.'];
    }

    $duration = isset($media['videos'][0]['duration']) ? (int) round((float) $media['videos'][0]['duration']) : null;
    $title = trim((string) ($tweet['text'] ?? ''));
    if ($title === '') {
        $title = "Twitter / X Post #{$statusId}";
    } elseif (strlen($title) > 100) {
        $title = substr($title, 0, 97) . '...';
    }

    return [
        'ok'   => true,
        'data' => [
            'title'     => $title,
            'thumbnail' => $thumb,
            'duration'  => $duration,
            'formats'   => $formats,
        ],
    ];
}

/**
 * Piped public API adapter for YouTube.
 *
 * @return array{ok: bool, data?: array, error?: string}
 */
function call_piped_provider(array $apiCfg, string $url, array $curlConfig): array
{
    $endpoint = rtrim((string) ($apiCfg['endpoint'] ?? ''), '/');
    if ($endpoint === '') {
        return ['ok' => false, 'error' => 'Piped endpoint is not configured.'];
    }

    $videoId = extract_youtube_id($url);
    if ($videoId === null) {
        return ['ok' => false, 'error' => 'Could not extract YouTube video ID from URL.'];
    }

    $res = http_request("{$endpoint}/streams/{$videoId}", 'GET', ['Accept: application/json'], null, $curlConfig);
    $json = json_decode($res['body'], true);

    if (!$res['ok'] || !is_array($json) || !empty($json['error']) || !empty($json['message'])) {
        $msg = (string) ($json['message'] ?? ($json['error'] ?? 'YouTube stream lookup failed.'));
        return ['ok' => false, 'error' => $msg];
    }

    $formats = [];
    foreach ($json['videoStreams'] ?? [] as $stream) {
        if (!empty($stream['videoOnly'])) {
            continue; // Only direct muxed streams without requiring FFmpeg merging
        }
        $sUrl = (string) ($stream['url'] ?? '');
        $fmt = strtoupper((string) ($stream['format'] ?? 'MP4'));
        if ($sUrl === '' || $fmt === 'HLS' || !is_safe_download_url($sUrl)) {
            continue;
        }
        $formats[] = [
            'format'   => $fmt,
            'quality'  => (string) ($stream['quality'] ?? 'Standard'),
            'type'     => 'video',
            'size'     => (isset($stream['contentLength']) && (int) $stream['contentLength'] > 0)
                ? format_bytes((int) $stream['contentLength'])
                : '',
            'url'      => $sUrl,
            'filename' => "youtube_{$videoId}." . strtolower($fmt),
        ];
    }

    foreach ($json['audioStreams'] ?? [] as $stream) {
        $sUrl = (string) ($stream['url'] ?? '');
        if ($sUrl === '' || !is_safe_download_url($sUrl)) {
            continue;
        }
        $fmt = strtoupper((string) ($stream['format'] ?? 'M4A'));
        $formats[] = [
            'format'   => $fmt,
            'quality'  => (string) ($stream['quality'] ?? 'Audio'),
            'type'     => 'audio',
            'size'     => (isset($stream['contentLength']) && (int) $stream['contentLength'] > 0)
                ? format_bytes((int) $stream['contentLength'])
                : '',
            'url'      => $sUrl,
            'filename' => "youtube_{$videoId}." . strtolower($fmt),
        ];
    }

    if (empty($formats)) {
        return ['ok' => false, 'error' => 'No direct muxed formats returned by Piped for this video.'];
    }

    $thumb = (string) ($json['thumbnailUrl'] ?? '');
    if ($thumb !== '' && !is_safe_download_url($thumb)) {
        $thumb = '';
    }

    return [
        'ok'   => true,
        'data' => [
            'title'     => (string) ($json['title'] ?? 'YouTube Video'),
            'thumbnail' => $thumb,
            'duration'  => isset($json['duration']) ? (int) $json['duration'] : null,
            'formats'   => $formats,
        ],
    ];
}

function extract_youtube_id(string $url): ?string
{
    $parts = parse_url($url);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = (string) ($parts['path'] ?? '');
    $query = (string) ($parts['query'] ?? '');

    if ($host === 'youtu.be') {
        $id = trim($path, '/');
        return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }

    parse_str($query, $q);
    if (!empty($q['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $q['v'])) {
        return (string) $q['v'];
    }

    if (preg_match('#^/(?:shorts|embed|live)/([A-Za-z0-9_-]{11})#', $path, $m)) {
        return $m[1];
    }

    return null;
}

/**
 * Cobalt API v7/v10 adapter.
 *
 * @return array{ok: bool, data?: array, error?: string}
 */
function call_cobalt_provider(array $apiCfg, string $url, array $curlConfig): array
{
    $endpoint = rtrim((string) ($apiCfg['endpoint'] ?? ''), '/');
    if ($endpoint === '') {
        return ['ok' => false, 'error' => 'Cobalt endpoint is not configured.'];
    }

    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
    ];
    if (!empty($apiCfg['api_key'])) {
        $headers[] = 'Authorization: Api-Key ' . $apiCfg['api_key'];
    }

    $payload = json_encode(['url' => $url], JSON_UNESCAPED_SLASHES);
    $res = http_request($endpoint . '/', 'POST', $headers, $payload, $curlConfig);

    $json = json_decode($res['body'], true);
    if (!is_array($json)) {
        return ['ok' => false, 'error' => 'Upstream API request failed (' . ($res['status'] ?: 'network') . ').'];
    }

    $status = $json['status'] ?? '';
    if (!$res['ok'] || $status === 'error') {
        $code = (string) ($json['error']['code'] ?? ($json['text'] ?? ''));
        if (str_contains($code, 'auth.jwt.missing') || str_contains($code, 'auth')) {
            return [
                'ok'    => false,
                'error' => 'This platform requires an authenticated API key (Cobalt JWT/Api-Key or RapidAPI) in config/providers.php.',
            ];
        }
        return [
            'ok'    => false,
            'error' => $code !== '' ? "Provider error: {$code}" : 'Media unavailable or restricted.',
        ];
    }

    $formats = [];

    if ($status === 'tunnel' || $status === 'redirect') {
        $dlUrl = (string) ($json['url'] ?? '');
        if ($dlUrl !== '' && is_safe_download_url($dlUrl)) {
            $formats[] = [
                'format'   => 'MP4',
                'quality'  => 'Best Available',
                'type'     => 'video',
                'size'     => '',
                'url'      => $dlUrl,
                'filename' => (string) ($json['filename'] ?? 'media.mp4'),
            ];
        }
    } elseif ($status === 'picker' && !empty($json['picker']) && is_array($json['picker'])) {
        foreach ($json['picker'] as $idx => $item) {
            $dlUrl = (string) ($item['url'] ?? '');
            if ($dlUrl === '' || !is_safe_download_url($dlUrl)) {
                continue;
            }
            $itemType = (string) ($item['type'] ?? 'video');
            $ext = $itemType === 'photo' ? 'JPG' : 'MP4';
            $formats[] = [
                'format'   => $ext,
                'quality'  => 'Item ' . ($idx + 1),
                'type'     => $itemType === 'photo' ? 'image' : 'video',
                'size'     => '',
                'url'      => $dlUrl,
                'filename' => 'media_' . ($idx + 1) . '.' . strtolower($ext),
            ];
        }
    }

    if (empty($formats)) {
        return ['ok' => false, 'error' => 'No downloadable formats returned by provider.'];
    }

    return [
        'ok'   => true,
        'data' => [
            'title'     => (string) ($json['filename'] ?? 'Media Download'),
            'thumbnail' => '',
            'duration'  => null,
            'formats'   => $formats,
        ],
    ];
}

/**
 * RapidAPI Social Download All-in-One adapter.
 *
 * @return array{ok: bool, data?: array, error?: string}
 */
function call_rapidapi_provider(array $apiCfg, string $url, array $curlConfig): array
{
    $endpoint = (string) ($apiCfg['endpoint'] ?? '');
    $apiKey = (string) ($apiCfg['api_key'] ?? '');
    $host = (string) ($apiCfg['host'] ?? '');

    if ($endpoint === '' || $apiKey === '') {
        return ['ok' => false, 'error' => 'RapidAPI provider is not configured.'];
    }

    $headers = [
        'Content-Type: application/json',
        'X-RapidAPI-Key: ' . $apiKey,
        'X-RapidAPI-Host: ' . $host,
    ];

    $payload = json_encode(['url' => $url], JSON_UNESCAPED_SLASHES);
    $res = http_request($endpoint, 'POST', $headers, $payload, $curlConfig);

    if (!$res['ok']) {
        return ['ok' => false, 'error' => 'RapidAPI request failed (' . ($res['status'] ?: 'network') . ').'];
    }

    $json = json_decode($res['body'], true);
    if (!is_array($json) || !empty($json['error'])) {
        return ['ok' => false, 'error' => (string) ($json['message'] ?? 'Media unavailable or restricted.')];
    }

    $formats = [];
    $medias = $json['medias'] ?? [];
    if (is_array($medias)) {
        foreach ($medias as $m) {
            $dlUrl = (string) ($m['url'] ?? '');
            if ($dlUrl === '' || !is_safe_download_url($dlUrl)) {
                continue;
            }
            $ext = strtoupper((string) ($m['extension'] ?? 'MP4'));
            $quality = (string) ($m['quality'] ?? 'Standard');
            $type = match ($ext) {
                'MP3', 'M4A', 'AAC', 'OPUS' => 'audio',
                'JPG', 'JPEG', 'PNG', 'WEBP' => 'image',
                default => 'video',
            };
            $formats[] = [
                'format'   => $ext,
                'quality'  => $quality,
                'type'     => $type,
                'size'     => format_bytes(isset($m['data_size']) ? (int) $m['data_size'] : null),
                'url'      => $dlUrl,
                'filename' => 'download.' . strtolower($ext),
            ];
        }
    }

    if (empty($formats)) {
        return ['ok' => false, 'error' => 'No downloadable formats found.'];
    }

    return [
        'ok'   => true,
        'data' => [
            'title'     => (string) ($json['title'] ?? 'Media Download'),
            'thumbnail' => (string) ($json['thumbnail'] ?? ''),
            'duration'  => isset($json['duration']) ? (int) $json['duration'] : null,
            'formats'   => $formats,
        ],
    ];
}

/**
 * Direct Media URL inspector via HTTP HEAD.
 *
 * @return array{ok: bool, data?: array, error?: string}
 */
function call_direct_provider(string $url, array $curlConfig): array
{
    $res = http_request($url, 'HEAD', [], null, $curlConfig, true);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => 'Direct media URL is unreachable (' . ($res['status'] ?: 'network') . ').'];
    }

    $contentType = strtolower($res['headers']['content-type'] ?? '');
    $allowedTypes = [
        'video/mp4'  => ['MP4', 'video'],
        'video/webm' => ['WebM', 'video'],
        'audio/mpeg' => ['MP3', 'audio'],
        'audio/mp4'  => ['M4A', 'audio'],
        'image/jpeg' => ['JPG', 'image'],
        'image/png'  => ['PNG', 'image'],
        'image/webp' => ['WebP', 'image'],
    ];

    $matched = null;
    foreach ($allowedTypes as $mime => $meta) {
        if (str_contains($contentType, $mime)) {
            $matched = $meta;
            break;
        }
    }

    if ($matched === null) {
        return ['ok' => false, 'error' => 'Unsupported or non-media Content-Type.'];
    }

    $contentLength = isset($res['headers']['content-length']) ? (int) $res['headers']['content-length'] : null;
    $path = (string) parse_url($url, PHP_URL_PATH);
    $filename = basename($path) ?: ('media.' . strtolower($matched[0]));

    return [
        'ok'   => true,
        'data' => [
            'platform'      => 'direct',
            'platform_name' => 'Direct Media URL',
            'title'         => $filename,
            'thumbnail'     => $matched[1] === 'image' ? $url : '',
            'duration'      => null,
            'formats'       => [[
                'format'   => $matched[0],
                'quality'  => 'Original',
                'type'     => $matched[1],
                'size'     => format_bytes($contentLength),
                'url'      => $url,
                'filename' => $filename,
            ]],
        ],
    ];
}
