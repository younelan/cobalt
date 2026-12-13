<?php

declare(strict_types=1);

defined('COBALT') || exit;

use Cobalt\App;
use Cobalt\Http\Auth;
use Cobalt\Http\Controller\AuthController;
use Cobalt\Http\Controller\DatabaseController;
use Cobalt\Http\HttpException;
use Cobalt\Http\Middleware\AuthMiddleware;
use Cobalt\Http\Middleware\CsrfMiddleware;
use Cobalt\Http\Middleware\SessionMiddleware;
use Cobalt\Http\Middleware\ThemeMiddleware;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\Http\Router;
use Cobalt\I18n\Translator;
use Cobalt\View\View;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/**
 * Builds the application for a given request. A closure is returned so the base path and
 * configuration are resolved once per request instead of through globals.
 *
 * @param array<string, mixed> $config
 */
return static function (Request $request, array $config): App {
    $root = dirname(__DIR__);

    $translator = Translator::fromFile($root . '/translations/en.php');

    $twig = new Environment(new FilesystemLoader($root . '/templates'), [
        'cache' => ($config['debug'] ?? false) ? false : $root . '/storage/cache/twig',
        'autoescape' => 'html',
        'strict_variables' => false,
    ]);

    $twig->addFunction(new TwigFunction('t', static fn (string $key): string => $translator->t($key)));
    $twig->addFunction(new TwigFunction('url', static fn (string $path = '/'): string => $request->url($path)));
    $twig->addGlobal('app', [
        'name' => $config['name'] ?? 'Cobalt',
        'version' => $config['version'] ?? '0.0.0',
    ]);
    $twig->addGlobal('base_path', $request->basePath === '' ? '/' : $request->basePath);

    $assetDir = defined('COBALT_ASSETS') ? COBALT_ASSETS : 'assets';
    $twig->addGlobal('assets', ($request->basePath === '' ? '' : $request->basePath) . '/' . trim($assetDir, '/'));

    $legacyDir = defined('COBALT_LEGACY') ? COBALT_LEGACY : 'public/welcome.php';
    $twig->addGlobal('legacy_url', $request->rawPath($legacyDir));
    $twig->addGlobal('runtime', [
        'php' => PHP_VERSION,
        'urls' => $request->prettyUrls ? 'pretty' : 'path-info',
    ]);

    $csrf = new CsrfMiddleware();
    $twig->addFunction(new TwigFunction('csrf_token', static fn (): string => $csrf->token()));
    $twig->addGlobal('csrf_field', $csrf->fieldName());

    $theme = new ThemeMiddleware();
    $twig->addFunction(new TwigFunction('theme', static fn (): ?string => $theme->current()));
    $twig->addGlobal('current_path', $request->path);

    $view = new View($twig);

    $auth = new Auth();
    $authController = new AuthController($auth, $view);
    $databaseController = new DatabaseController($auth, $view);

    $router = new Router();
    $router->get('/', static fn (Request $r): Response => Response::redirect($r->url('/databases')));
    $router->get('/login', [$authController, 'show']);
    $router->post('/login', [$authController, 'login']);
    $router->post('/logout', [$authController, 'logout']);
    $router->get('/databases', [$databaseController, 'index']);
    // Transitional entry to the pre-rewrite compare tool. Swapped for the ported screens
    // at M2.5 without changing this URL.
    $router->get('/compare', static fn (Request $r): Response => Response::redirect($r->rawPath(
        defined('COBALT_LEGACY') ? COBALT_LEGACY : 'public/welcome.php',
    )));

    $errorHandler = static function (\Throwable $e) use ($view, $config): Response {
        $status = $e instanceof HttpException ? $e->status : 500;
        $message = $e instanceof HttpException ? $e->getMessage() : 'Server error';
        $debug = (bool) ($config['debug'] ?? false);

        try {
            $body = $view->render('error.html.twig', [
                'status' => $status,
                'message' => $message,
                'debug' => $debug,
                'detail' => $debug ? $e->getMessage() : null,
                'trace' => $debug ? $e->getTraceAsString() : null,
            ]);
        } catch (\Throwable) {
            $body = $status . ' ' . $message;
        }

        return Response::html($body, $status);
    };

    return new App(
        $router,
        [new SessionMiddleware($config['session_name'] ?? 'cobalt_ssid'), $theme, $csrf, new AuthMiddleware($auth)],
        $errorHandler,
    );
};
