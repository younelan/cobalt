<?php

declare(strict_types=1);

/**
 * Fallback entry point for installs where the repository root is the document root,
 * e.g. http://localhost/cobalt/. The preferred deployment points the docroot at public/.
 */
require __DIR__ . '/public/index.php';
