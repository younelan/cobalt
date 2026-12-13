<?php

declare(strict_types=1);

defined('COBALT') || exit;

return [
    'name' => 'Cobalt',
    'version' => '0.1.0',

    // Show exception details. Turn off in production.
    'debug' => true,

    // null = detect from the front controller path. Set explicitly when mounted in a
    // subdirectory behind a proxy, e.g. '/cobalt'.
    'base_path' => null,

    // false = portable URLs such as /cobalt/index.php/databases, which need no rewrite rules.
    // true = /cobalt/databases, requires the server to route everything to public/index.php.
    'pretty_urls' => false,

    // 'direct' = database credentials only (default). 'account' = cobalt users with saved
    // connections; requires config/app_key.php (php bin/cobalt key:generate).
    'auth_mode' => 'direct',

    'session_name' => 'cobalt_ssid',

    // PostgreSQL from the web server is off by default: on some builds pdo_pgsql crashes PHP
    // on connect, which cannot be caught. CLI and tests are unaffected.
    'postgres_in_web' => false,
];
