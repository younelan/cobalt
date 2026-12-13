<?php

declare(strict_types=1);

namespace Cobalt\I18n;

/**
 * Message lookup with a fallback (English). Keys are English source strings.
 */
final class Translator
{
    /**
     * @param array<string, string> $messages
     * @param array<string, string> $fallback
     */
    public function __construct(
        private readonly array $messages,
        private readonly array $fallback = [],
    ) {
    }

    public static function fromFile(string $file): self
    {
        return new self(self::load($file));
    }

    public static function fromDirectory(string $directory, string $locale): self
    {
        $english = self::load($directory . '/en.php');

        // Only English is guaranteed; missing keys fall back to it.
        return $locale === 'en'
            ? new self($english)
            : new self(self::load($directory . '/' . $locale . '.php'), $english);
    }

    /**
     * @param array<string, string|int> $vars
     */
    public function t(string $key, array $vars = []): string
    {
        $message = $this->messages[$key] ?? $this->fallback[$key] ?? $key;

        foreach ($vars as $name => $value) {
            $message = str_replace('{' . $name . '}', (string) $value, $message);
        }

        return $message;
    }

    /**
     * @return array<string, string>
     */
    private static function load(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        /** @var array<string, string> $messages */
        $messages = require $file;

        return is_array($messages) ? $messages : [];
    }
}
