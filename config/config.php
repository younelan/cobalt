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

    // PostgreSQL in the web server. cobalt disables libpq's GSS negotiation, which crashes some
    // Homebrew/Apache builds; set this to false to refuse PostgreSQL in the browser entirely.
    'postgres_in_web' => true,
];
