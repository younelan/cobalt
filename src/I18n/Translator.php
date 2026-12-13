<?php

declare(strict_types=1);

namespace Cobalt\I18n;

final class Translator
{
    /**
     * @param array<string, string> $messages
     */
    public function __construct(private readonly array $messages)
    {
    }

    public static function fromFile(string $file): self
    {
        /** @var array<string, string> $messages */
        $messages = is_file($file) ? require $file : [];

        return new self($messages);
    }

    /**
     * @param array<string, string|int> $vars
     */
    public function t(string $key, array $vars = []): string
    {
        $message = $this->messages[$key] ?? $key;

        foreach ($vars as $name => $value) {
            $message = str_replace('{' . $name . '}', (string) $value, $message);
        }

        return $message;
    }
}
