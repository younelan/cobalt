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
    ];

    public function __construct(
        private readonly Auth $auth,
        private readonly View $view,
    ) {
    }

    public function show(Request $request): Response
    {
        return Response::html($this->view->render('login.html.twig', [
            'error' => $this->errorFromQuery($request),
        ]));
    }

    public function login(Request $request): Response
    {
        $credentials = Credentials::fromInput($request->post);

        if ($credentials === null) {
            return $this->failed('Host and username are required.', $request->post);
        }

        try {
            ServerConnection::open($credentials);
        } catch (ConnectionFailed $failed) {
            return $this->failed($failed->messageKey(), $request->post);
        }

        $this->auth->login($credentials);

        return Response::redirect($request->url('/databases'));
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
    private function failed(string $messageKey, array $input): Response
    {
        return Response::html($this->view->render('login.html.twig', [
            'error' => $messageKey,
            'host' => (string) ($input['host'] ?? ''),
            'username' => (string) ($input['username'] ?? ''),
        ]), 422);
    }
}
