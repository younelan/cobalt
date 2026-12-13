<?php

declare(strict_types=1);

namespace Cobalt\Http;

final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly string $body = '',
        private readonly int $status = 200,
        private readonly array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location]);
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->body, $this->status, [...$this->headers, $name => $value]);
    }

    public function withCookie(
        string $name,
        string $value,
        int $expires,
        string $path = '/',
        bool $httpOnly = true,
        string $sameSite = 'Lax',
    ): self {
        $cookie = sprintf(
            '%s=%s; Expires=%s; Path=%s; SameSite=%s%s',
            $name,
            rawurlencode($value),
            gmdate('D, d M Y H:i:s \G\M\T', $expires),
            $path,
            $sameSite,
            $httpOnly ? '; HttpOnly' : '',
        );

        return $this->withHeader('Set-Cookie', $cookie);
    }

    public function body(): string
    {
        return $this->body;
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $this->body;
    }
}
