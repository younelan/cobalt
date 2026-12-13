<?php

declare(strict_types=1);

define('COBALT', true);

// Where public assets live relative to the document root. The repository-root entry
// point overrides this with 'public/assets'.
defined('COBALT_ASSETS') || define('COBALT_ASSETS', 'assets');

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var array<string, mixed> $config */
$config = require dirname(__DIR__) . '/config/config.php';

defined('COBALT_POSTGRES_WEB') || define('COBALT_POSTGRES_WEB', (bool) ($config['postgres_in_web'] ?? false));

$request = \Cobalt\Http\Request::fromGlobals(
    $config['base_path'] ?? null,
    (bool) ($config['pretty_urls'] ?? false),
);

/** @var \Cobalt\App $app */
$app = (require dirname(__DIR__) . '/src/bootstrap.php')($request, $config);

$app->handle($request)->send();
