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
        $this->stream = null;
    }

    /** @var callable|null */
    private $stream;

    public static function json(mixed $data, int $status = 200): self
    {
        try {
            $body = json_encode(
                $data,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
            );
        } catch (\JsonException $failed) {
            // Never let an AJAX endpoint fall through to the HTML error page: the client would
            // only report an unhelpful "Unexpected response from the server".
            $body = json_encode([
                'ok' => false,
                'message' => 'The response could not be encoded: ' . $failed->getMessage(),
            ], JSON_INVALID_UTF8_SUBSTITUTE) ?: '{"ok":false,"message":"Response encoding failed."}';
            $status = 500;
        }

        return new self($body, $status, ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Streams the body from a writer callback, for exports that must not be buffered.
     */
    public static function stream(callable $writer, array $headers = []): self
    {
        $response = new self('', 200, $headers);
        $response->stream = $writer;

        return $response;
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
        // Persist session changes before the response leaves; otherwise a fast follow-up
        // request can read the old session (login redirects, DDL pending tokens, schema choice).
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                // Multiple Set-Cookie headers must not replace each other (the session cookie
                // is emitted by PHP itself, outside this map).
                header($name . ': ' . $value, strcasecmp($name, 'Set-Cookie') !== 0);
            }
        }

        if (is_callable($this->stream)) {
            ($this->stream)();

            return;
        }

        echo $this->body;
    }
}
