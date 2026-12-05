<?php
declare(strict_types=1);
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'pinterest.php') { http_response_code(403); exit('Forbidden'); }

function provider_pinterest_fetch(string $url, array $providersConfig, array $curlConfig): array
{
    return resolve_media_with_providers('pinterest', $url, $providersConfig, $curlConfig);
}
