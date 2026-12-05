<?php
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'facebook.php') { http_response_code(403); exit('Forbidden'); }

function provider_facebook_fetch(string $url, array $providersConfig, array $curlConfig): array
{
    return resolve_media_with_providers('facebook', $url, $providersConfig, $curlConfig);
}
