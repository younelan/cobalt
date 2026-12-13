<?php

declare(strict_types=1);

/**
 * Fallback entry point for installs where the repository root is the document root,
 * e.g. http://localhost/cobalt/. The preferred deployment points the docroot at public/.
 */
defined('COBALT_ASSETS') || define('COBALT_ASSETS', 'public/assets');
defined('COBALT_LEGACY') || define('COBALT_LEGACY', 'public/welcome.php');

require __DIR__ . '/public/index.php';
