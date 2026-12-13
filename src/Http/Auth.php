<?php

declare(strict_types=1);

namespace Cobalt\Http;

use Cobalt\Db\Credentials;

/**
 * Session-backed login state. Holds credentials for the life of the session only.
 */
final class Auth
{
    private const KEY = 'cobalt_credentials';

    public function check(): bool
    {
        return $this->credentials() !== null;
    }

    public function credentials(): ?Credentials
    {
        $data = $_SESSION[self::KEY] ?? null;

        return is_array($data) ? Credentials::fromSession($data) : null;
    }

    public function login(Credentials $credentials): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION[self::KEY] = $credentials->toSession();
    }

    public function logout(): void
    {
        unset($_SESSION[self::KEY]);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
