<?php

declare(strict_types=1);

define('COBALT', true);

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var array<string, mixed> $config */
$config = require dirname(__DIR__) . '/config/config.php';

$request = \Cobalt\Http\Request::fromGlobals($config['base_path'] ?? null);

/** @var \Cobalt\App $app */
$app = (require dirname(__DIR__) . '/src/bootstrap.php')($request, $config);

$app->handle($request)->send();
