<?php

declare(strict_types=1);

defined('COBALT') || exit;

use Cobalt\App;
use Cobalt\Http\Auth;
use Cobalt\Store\AccountStore;
use Cobalt\Http\Controller\AuthController;
use Cobalt\Http\Controller\CompareController;
use Cobalt\Http\Controller\ConnectionsController;
use Cobalt\Http\Controller\BackupController;
use Cobalt\Http\Controller\BrowseController;
use Cobalt\Http\Controller\DatabaseController;
use Cobalt\Http\Controller\DdlController;
use Cobalt\Http\Controller\DiagramController;
use Cobalt\Http\Controller\QueryBuilderController;
use Cobalt\Http\Controller\DatabaseAdminController;
use Cobalt\Http\Controller\GridController;
use Cobalt\Http\Controller\ImportController;
use Cobalt\Http\Controller\UserController;
use Cobalt\Http\Controller\RowController;
use Cobalt\Http\Controller\ServerController;
use Cobalt\Http\Controller\ObjectEditorController;
use Cobalt\Http\Controller\ObjectsController;
use Cobalt\Http\Controller\SqlController;
use Cobalt\Http\Controller\SqlImportController;
use Cobalt\Http\Controller\SqliteImportController;
use Cobalt\Http\Controller\TableAdminController;
use Cobalt\Http\Controller\TableBulkController;
use Cobalt\Db\MetadataCache;
use Cobalt\Http\HttpException;
use Cobalt\Http\Middleware\AuthMiddleware;
use Cobalt\Http\Middleware\CsrfMiddleware;
use Cobalt\Http\Middleware\SessionMiddleware;
use Cobalt\Http\Middleware\ThemeMiddleware;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\Http\Router;
use Cobalt\Http\Middleware\LocaleMiddleware;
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

    $locale = new LocaleMiddleware($root . '/translations');

    $twig = new Environment(new FilesystemLoader($root . '/templates'), [
        'cache' => ($config['debug'] ?? false) ? false : $root . '/storage/cache/twig',
        'autoescape' => 'html',
        'strict_variables' => false,
    ]);

    $twig->addFunction(new TwigFunction('t', static fn (string $key, array $vars = []): string => $locale->translator()->t($key, $vars)));
    $twig->addFunction(new TwigFunction('locale', static fn (): string => $locale->current()));
    $twig->addFunction(new TwigFunction('languages', static fn (): array => LocaleMiddleware::languages()));
    $twig->addFunction(new TwigFunction('url', static fn (string $path = '/'): string => $request->url($path)));
    $twig->addGlobal('app', [
        'name' => $config['name'] ?? 'Cobalt',
        'version' => $config['version'] ?? '0.0.0',
    ]);
    $twig->addGlobal('base_path', $request->basePath === '' ? '/' : $request->basePath);

    $assetDir = defined('COBALT_ASSETS') ? COBALT_ASSETS : 'assets';
    $twig->addGlobal('assets', ($request->basePath === '' ? '' : $request->basePath) . '/' . trim($assetDir, '/'));
    $assetFiles = glob($root . '/public/assets/*') ?: [];
    $twig->addGlobal('assets_version', (string) max(array_map('filemtime', $assetFiles) ?: [time()]));
    $twig->addGlobal('runtime', [
        'php' => PHP_VERSION,
        'urls' => $request->prettyUrls ? 'pretty' : 'path-info',
    ]);

    $csrf = new CsrfMiddleware();
    $twig->addFunction(new TwigFunction('csrf_token', static fn (): string => $csrf->token()));
    $twig->addGlobal('csrf_field', $csrf->fieldName());

    $theme = new ThemeMiddleware();
    $twig->addFunction(new TwigFunction('theme', static fn (): ?string => $theme->current()));
    $twig->addFunction(new TwigFunction('palette', static fn (): string => $theme->palette()));
    $twig->addFunction(new TwigFunction('palettes', static fn (): array => ThemeMiddleware::palettes()));
    $twig->addGlobal('current_path', $request->path);

    $view = new View($twig);

    $mode = (string) ($config['auth_mode'] ?? 'direct');
    $auth = $mode === 'account'
        ? new Auth(
            'account',
            new AccountStore((string) ($config['account_store'] ?? $root . '/config/cobalt.sqlite')),
            (string) ($config['app_key_file'] ?? $root . '/config/app_key.php'),
        )
        : new Auth();
    $authController = new AuthController($auth, $view);
    $databaseController = new DatabaseController($auth, $view);
    $compareController = new CompareController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $browseController = new BrowseController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $backupController = new BackupController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $sqlImportController = new SqlImportController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $sqliteImportController = new SqliteImportController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $rowController = new RowController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $ddlController = new DdlController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $sqlController = new SqlController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $connectionsController = new ConnectionsController($auth, $view);
    $databaseAdminController = new DatabaseAdminController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $importController = new ImportController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $userController = new UserController($auth, $view);
    $gridController = new GridController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $tableAdminController = new TableAdminController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $tableBulkController = new TableBulkController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $diagramController = new DiagramController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $queryBuilderController = new QueryBuilderController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $serverController = new ServerController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $objectsController = new ObjectsController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));
    $objectEditorController = new ObjectEditorController($auth, $view, new MetadataCache($root . '/storage/cache/meta'));

    $router = new Router();
    $router->get('/', [$databaseController, 'home']);
    $router->get('/login', [$authController, 'show']);
    $router->post('/login', [$authController, 'login']);
    $router->post('/logout', [$authController, 'logout']);
    $router->get('/databases', [$databaseController, 'index']);
    $router->get('/sql/schema', [$sqlController, 'schema']);
    $router->post('/databases/favorite', [$databaseController, 'toggleFavorite']);
    $router->get('/server', [$serverController, 'index']);
    $router->get('/databases/new', [$databaseAdminController, 'createForm']);
    $router->get('/databases/{catalog}/diagram', [$diagramController, 'index']);
    $router->get('/query', [$queryBuilderController, 'start']);
    $router->get('/query/database', [$queryBuilderController, 'database']);
    $router->get('/databases/{catalog}/query', [$queryBuilderController, 'index']);
    $router->get('/databases/{catalog}/objects', [$objectsController, 'index']);
    $router->post('/databases/{catalog}/tables/bulk', [$tableBulkController, 'confirm']);
    $router->post('/databases/{catalog}/tables/bulk/apply', [$tableBulkController, 'apply']);
    $router->get('/databases/{catalog}/objects/new/{type}', [$objectEditorController, 'form']);
    $router->get('/databases/{catalog}/objects/{type}/{name}/edit', [$objectEditorController, 'form']);
    $router->post('/databases/{catalog}/query/action/preview', [$queryBuilderController, 'actionPreview']);
    $router->post('/databases/{catalog}/query/action/run', [$queryBuilderController, 'actionRun']);
    $router->post('/databases/{catalog}/query/build', [$queryBuilderController, 'build']);
    $router->post('/databases/{catalog}/query/check', [$queryBuilderController, 'check']);
    $router->post('/databases/{catalog}/query/run', [$queryBuilderController, 'run']);
    $router->post('/databases/{catalog}/query/run-sql', [$queryBuilderController, 'runSql']);
    $router->post('/databases/{catalog}/query/parse', [$queryBuilderController, 'parse']);
    $router->post('/databases/{catalog}/query/parse-action', [$queryBuilderController, 'parseAction']);
    $router->post('/databases/create', [$databaseAdminController, 'create']);
    $router->get('/databases/{catalog}/copy', [$databaseAdminController, 'copyForm']);
    $router->post('/databases/{catalog}/copy', [$databaseAdminController, 'copy']);
    $router->get('/databases/{catalog}/drop', [$databaseAdminController, 'confirmDrop']);
    $router->post('/databases/{catalog}/drop', [$databaseAdminController, 'drop']);
    $router->get('/databases/{catalog}/export.sql', [$backupController, 'database']);
    $router->get('/databases/{catalog}/export.csv', [$backupController, 'csv']);
    $router->get('/databases/{catalog}/export.sqlite', [$backupController, 'sqlite']);
    $router->get('/databases/{catalog}/import-sql', [$sqlImportController, 'form']);
    $router->post('/databases/{catalog}/import-sql/preview', [$sqlImportController, 'preview']);
    $router->post('/databases/{catalog}/import-sql/apply', [$sqlImportController, 'apply']);
    $router->get('/databases/{catalog}/import-sqlite', [$sqliteImportController, 'form']);
    $router->post('/databases/{catalog}/import-sqlite/preview', [$sqliteImportController, 'preview']);
    $router->post('/databases/{catalog}/import-sqlite/apply', [$sqliteImportController, 'apply']);
    $router->get('/databases/{catalog}', [$browseController, 'database']);
    $router->post('/databases/{catalog}/schema', [$browseController, 'selectSchema']);
    $router->get('/databases/{catalog}/{table}', [$browseController, 'table']);
    $router->post('/databases/{catalog}/{table}/cell', [$gridController, 'cell']);
    $router->post('/databases/{catalog}/{table}/rows/delete', [$gridController, 'bulkDelete']);
    $router->post('/databases/{catalog}/{table}/rows/duplicate', [$gridController, 'bulkDuplicate']);
    $router->get('/databases/{catalog}/{table}/export.csv', [$browseController, 'export']);
    $router->get('/databases/{catalog}/{table}/export.sql', [$backupController, 'table']);
    $router->get('/databases/{catalog}/{table}/export.sqlite', [$backupController, 'tableSqlite']);
    $router->get('/databases/{catalog}/{table}/import', [$importController, 'form']);
    $router->post('/databases/{catalog}/{table}/import', [$importController, 'run']);
    $router->get('/databases/{catalog}/{table}/structure', [$browseController, 'structure']);
    $router->get('/databases/{catalog}/{table}/rename', [$tableAdminController, 'renameForm']);
    $router->post('/databases/{catalog}/{table}/rename', [$tableAdminController, 'rename']);
    $router->get('/databases/{catalog}/{table}/truncate', [$tableAdminController, 'truncateForm']);
    $router->post('/databases/{catalog}/{table}/truncate', [$tableAdminController, 'truncate']);
    $router->get('/databases/{catalog}/{table}/drop', [$tableAdminController, 'dropForm']);
    $router->post('/databases/{catalog}/{table}/drop', [$tableAdminController, 'drop']);
    $router->post('/databases/{catalog}/{table}/maintain', [$tableAdminController, 'maintain']);
    $router->get('/databases/{catalog}/{table}/row/new', [$rowController, 'create']);
    $router->post('/databases/{catalog}/{table}/row', [$rowController, 'store']);
    $router->get('/databases/{catalog}/{table}/row/{key}', [$rowController, 'edit']);
    $router->post('/databases/{catalog}/{table}/row/{key}', [$rowController, 'update']);
    $router->post('/databases/{catalog}/{table}/row/{key}/duplicate', [$rowController, 'duplicate']);
    $router->get('/databases/{catalog}/{table}/row/{key}/delete', [$rowController, 'confirmDelete']);
    $router->post('/databases/{catalog}/{table}/row/{key}/delete', [$rowController, 'destroy']);
    $router->get('/databases/{catalog}/table/new', [$ddlController, 'createForm']);
    $router->get('/databases/{catalog}/{table}/ddl/column/add', [$ddlController, 'columnForm']);
    $router->get('/databases/{catalog}/{table}/ddl/columns/add', [$ddlController, 'columnsForm']);
    $router->get('/databases/{catalog}/{table}/ddl/column/{column}/edit', [$ddlController, 'columnForm']);
    $router->get('/databases/{catalog}/{table}/ddl/index/add', [$ddlController, 'indexForm']);
    $router->get('/databases/{catalog}/{table}/ddl/foreign-key/add', [$ddlController, 'foreignKeyForm']);
    $router->post('/databases/{catalog}/ddl/preview', [$ddlController, 'preview']);
    $router->post('/databases/{catalog}/ddl/apply', [$ddlController, 'apply']);
    $router->get('/sql', [$sqlController, 'index']);
    $router->post('/sql', [$sqlController, 'run']);
    $router->get('/connections', [$connectionsController, 'index']);
    $router->post('/connections', [$connectionsController, 'store']);
    $router->post('/connections/{id}/select', [$connectionsController, 'select']);
    $router->post('/connections/{id}/delete', [$connectionsController, 'delete']);
    $router->get('/users', [$userController, 'index']);
    $router->post('/users', [$userController, 'create']);
    $router->get('/users/{name}/delete', [$userController, 'confirmDrop']);
    $router->post('/users/{name}/drop', [$userController, 'drop']);
    $router->post('/users/{name}/rename', [$userController, 'rename']);
    $router->post('/users/{name}/privileges', [$userController, 'privileges']);
    $router->post('/users/{name}/account', [$userController, 'account']);
    $router->post('/users/{name}/password', [$userController, 'password']);
    $router->post('/users/{name}/roles', [$userController, 'roles']);
    $router->post('/users/{name}/settings', [$userController, 'settings']);
    $router->post('/users/{name}/defaults', [$userController, 'defaults']);
    $router->get('/users/{name}', [$userController, 'show']);
    $router->get('/compare', [$compareController, 'index']);
    $router->get('/compare/{left}/{right}', [$compareController, 'summary']);
    $router->get('/compare/{left}/{right}/results', [$compareController, 'results']);
    $router->get('/compare/{left}/{right}/{table}/row', [$compareController, 'row']);
    $router->get('/compare/{left}/{right}/{table}', [$compareController, 'detail']);
    $router->post('/compare/sql', [$compareController, 'sql']);
    $router->post('/compare/fix/preview', [$compareController, 'fixPreview']);
    $router->post('/compare/fix/apply', [$compareController, 'fixApply']);
    $router->post('/compare/apply', [$compareController, 'apply']);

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
        [new SessionMiddleware($config['session_name'] ?? 'cobalt_ssid'), $theme, $locale, $csrf, new AuthMiddleware($auth)],
        $errorHandler,
    );
};
