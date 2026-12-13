<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class TranslationsTest extends TestCase
{
    public function testEveryLocaleContainsTheCompleteEnglishCatalog(): void
    {
        $english = $this->catalog('en');

        foreach (glob(__DIR__ . '/../../translations/*.php') ?: [] as $file) {
            $code = basename($file, '.php');

            if ($code === 'en') {
                continue;
            }

            $messages = $this->catalog($code);

            self::assertSame(
                [],
                array_keys(array_diff_key($english, $messages)),
                $code . ' is missing translation keys.',
            );
            self::assertSame(
                [],
                array_keys(array_diff_key($messages, $english)),
                $code . ' has translation keys that are not in the English catalog.',
            );
            self::assertSame([], array_keys(array_filter($messages, static fn (string $value): bool => trim($value) === '')), $code . ' has empty translations.');

            foreach ($english as $key => $source) {
                preg_match_all('/\{[A-Za-z0-9_]+\}|%s/', $source, $expected);
                preg_match_all('/\{[A-Za-z0-9_]+\}|%s/', $messages[$key], $actual);
                sort($expected[0]);
                sort($actual[0]);
                self::assertSame($expected[0], $actual[0], $code . ' lost a placeholder for: ' . $key);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function catalog(string $code): array
    {
        /** @var array<string, string> $messages */
        $messages = require __DIR__ . '/../../translations/' . $code . '.php';

        return $messages;
    }
}
