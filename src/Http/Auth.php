<?php

declare(strict_types=1);

namespace Cobalt\Http;

use Cobalt\Db\Credentials;
use Cobalt\Store\AccountStore;
use Cobalt\Store\Crypto;

/**
 * Session login state for both modes: direct (database credentials only) and account (a cobalt
 * user with saved connections). Account credentials are decrypted per request; nothing sensitive
 * is kept in the session beyond identifiers.
 */
final class Auth
{
    private const CREDENTIALS = 'cobalt_credentials';
    private const USER = 'cobalt_user_id';
    private const CONNECTION = 'cobalt_connection_id';

    private ?Crypto $crypto = null;

    public function __construct(
        private readonly string $mode = 'direct',
        private readonly ?AccountStore $store = null,
        private readonly ?string $keyFile = null,
    ) {
    }

    public function accountMode(): bool
    {
        return $this->mode === 'account';
    }

    public function check(): bool
    {
        return $this->accountMode() ? $this->userId() !== null : $this->credentials() !== null;
    }

    public function userId(): ?int
    {
        $id = $_SESSION[self::USER] ?? null;

        return is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : null;
    }

    public function login(Credentials $credentials): void
    {
        $this->regenerate();
        $_SESSION[self::CREDENTIALS] = $credentials->toSession();
    }

    public function loginAccount(string $username, string $password): bool
    {
        $user = $this->store?->verify($username, $password);

        if ($user === null) {
            return false;
        }

        $this->regenerate();
        $_SESSION[self::USER] = (int) $user['id'];
        unset($_SESSION[self::CONNECTION], $_SESSION[self::CREDENTIALS]);

        return true;
    }

    public function logout(): void
    {
        unset($_SESSION[self::CREDENTIALS], $_SESSION[self::USER], $_SESSION[self::CONNECTION]);
        $this->regenerate();
    }

    public function credentials(): ?Credentials
    {
        if (!$this->accountMode()) {
            $data = $_SESSION[self::CREDENTIALS] ?? null;

            return is_array($data) ? Credentials::fromSession($data) : null;
        }

        $userId = $this->userId();
        $connectionId = $this->selectedConnectionId();

        if ($userId === null || $connectionId === null || $this->store === null || $this->keyFile === null) {
            return null;
        }

        $row = $this->store->connection($userId, $connectionId);

        if ($row === null) {
            return null;
        }

        $crypto = $this->crypto();

        if ($crypto === null) {
            return null;
        }

        $password = $crypto->decrypt((string) $row['password']);

        if ($password === null) {
            return null;
        }

        return new Credentials(
            (string) $row['host'],
            (int) $row['port'],
            (string) $row['username'],
            $password,
            (string) $row['driver'],
            $row['database_name'] !== null ? (string) $row['database_name'] : null,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function connections(): array
    {
        $userId = $this->userId();

        return $userId !== null && $this->store !== null ? $this->store->connections($userId) : [];
    }

    public function username(): ?string
    {
        $userId = $this->userId();
        $user = $userId !== null ? $this->store?->userById($userId) : null;

        return is_array($user) ? (string) $user['username'] : null;
    }

    public function clearConnection(): void
    {
        unset($_SESSION[self::CONNECTION]);
    }

    public function selectedConnectionId(): ?int
    {
        $id = $_SESSION[self::CONNECTION] ?? null;

        return is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : null;
    }

    public function selectConnection(int $id): bool
    {
        $userId = $this->userId();

        if ($userId === null || $this->store === null || $this->store->connection($userId, $id) === null) {
            return false;
        }

        $_SESSION[self::CONNECTION] = $id;

        return true;
    }

    public function accountStore(): ?AccountStore
    {
        return $this->store;
    }

    public function crypto(): ?Crypto
    {
        if ($this->keyFile === null) {
            return null;
        }

        return $this->crypto ??= Crypto::fromFile($this->keyFile);
    }

    private function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
