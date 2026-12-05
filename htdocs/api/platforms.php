<?php
/**
 * GET /api/platforms.php
 *
 * Returns supported platforms and their allowed formats.
 */

declare(strict_types=1);

$config = require __DIR__ . '/../config/config.php';
$providersConfig = require __DIR__ . '/../config/providers.php';

require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/functions.php';

send_security_headers(true);
enforce_cors($config['security']['allowed_origins'] ?? []);

$list = [];
foreach ($providersConfig['platforms'] as $key => $info) {
    $list[] = [
        'id'      => $key,
        'name'    => $info['name'],
        'formats' => $info['formats'],
    ];
}

json_response(['ok' => true, 'platforms' => $list]);
