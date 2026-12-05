<?php
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'youtube.php') { http_response_code(403); exit('Forbidden'); }

function provider_youtube_fetch(string $url, array $providersConfig, array $curlConfig): array
{
    return resolve_media_with_providers('youtube', $url, $providersConfig, $curlConfig);
}
