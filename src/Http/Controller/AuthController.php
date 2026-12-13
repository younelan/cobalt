<?php

declare(strict_types=1);

namespace Cobalt\Http\Controller;

use Cobalt\Db\ConnectionFailed;
use Cobalt\Db\Credentials;
use Cobalt\Db\ServerConnection;
use Cobalt\Http\Auth;
use Cobalt\Http\Request;
use Cobalt\Http\Response;
use Cobalt\View\View;

final class AuthController
{
    /**
     * Query-string reasons we are willing to show. Anything else is ignored rather than
     * reflected into the page.
     */
    private const REASON_KEYS = [
        ConnectionFailed::INVALID_CREDENTIALS => 'Access denied. Check the user name and password.',
        ConnectionFailed::UNREACHABLE => 'Cannot reach the server. Check the host and port.',
        ConnectionFailed::HOST_NOT_ALLOWED => 'This host is not allowed to connect.',
        ConnectionFailed::UNKNOWN => 'Connection failed.',
        ConnectionFailed::SUSPENDED => 'PostgreSQL was disabled after crashing PHP on connect. Use MySQL, fix PHP (reinstall or php-fpm), then retry.',
        ConnectionFailed::WEB_DISABLED => 'PostgreSQL connections are disabled in the browser. Use MySQL, or fix PHP and enable postgres_in_web.',
    ];

    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
    ) {
    }

    public function show(Request $request): Response
    {
        $stored = $_COOKIE['cobalt_login_driver'] ?? null;

        return Response::html($this->view->render('login.html.twig', [
            'error' => $this->errorFromQuery($request),
            'account_mode' => $this->auth->accountMode(),
            'driver' => is_string($stored) && in_array($stored, ['mysql', 'pgsql'], true) ? $stored : 'mysql',
        ]));
    }

    public function login(Request $request): Response
    {
        if ($this->auth->accountMode()) {
            $username = trim((string) ($request->post['username'] ?? ''));
            $password = (string) ($request->post['password'] ?? '');

            if ($this->auth->loginAccount($username, $password)) {
                return Response::redirect($request->url('/connections'));
            }

            return Response::html($this->view->render('login.html.twig', [
                'error' => 'Those credentials were not accepted.',
                'account_mode' => true,
                'username' => $username,
            ]), 422);
        }

        $credentials = Credentials::fromInput($request->post);

        if ($credentials === null) {
            return $this->failed('Host and username are required.', $request->post, null, $request);
        }

        try {
            ServerConnection::open($credentials);
        } catch (ConnectionFailed $failed) {
            return $this->failed($failed->messageKey(), $request->post, $credentials, $request);
        }

        $this->auth->login($credentials);

        return Response::redirect($request->url('/'))->withCookie(
            'cobalt_login_driver',
            $credentials->driver,
            time() + 60 * 60 * 24 * 365,
            $request->basePath === '' ? '/' : $request->basePath,
        );
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();

        return Response::redirect($request->url('/login'));
    }

    private function errorFromQuery(Request $request): ?string
    {
        $reason = $request->query['error'] ?? null;

        return is_string($reason) ? (self::REASON_KEYS[$reason] ?? null) : null;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function failed(string $messageKey, array $input, ?Credentials $credentials, Request $request): Response
    {
        $driver = (string) ($input['driver'] ?? 'mysql');
        $driver = in_array($driver, ['mysql', 'pgsql'], true) ? $driver : 'mysql';
        $label = $credentials?->driver === 'pgsql' ? 'PostgreSQL' : 'MySQL';
        $attempt = $credentials !== null
            ? sprintf('%s at %s:%d', $label, $credentials->host, $credentials->port)
            : null;

        return Response::html($this->view->render('login.html.twig', [
            'error' => $messageKey,
            'host' => (string) ($input['host'] ?? ''),
            'username' => (string) ($input['username'] ?? ''),
            'database' => (string) ($input['database'] ?? ''),
            'driver' => $driver,
            'attempt' => $attempt,
            'account_mode' => false,
        ]), 422)->withCookie(
            'cobalt_login_driver',
            $driver,
            time() + 60 * 60 * 24 * 365,
            $request->basePath === '' ? '/' : $request->basePath,
        );
    }
}
