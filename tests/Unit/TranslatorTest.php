<?php

declare(strict_types=1);

namespace Cobalt\Tests\Unit;

use Cobalt\I18n\Translator;
use PHPUnit\Framework\TestCase;

final class TranslatorTest extends TestCase
{
    public function testFallsBackToEnglishAndInterpolates(): void
    {
        $translator = new Translator(
            ['Hello {name}' => 'Bonjour {name}'],
            ['Hello {name}' => 'Hello {name}', 'Only English' => 'Only English'],
        );

        self::assertSame('Bonjour Ada', $translator->t('Hello {name}', ['name' => 'Ada']));
        self::assertSame('Only English', $translator->t('Only English'));
        self::assertSame('Not translated', $translator->t('Not translated'));
    }

    public function testFrenchFileIsUsedWhenPresent(): void
    {
        $translator = Translator::fromDirectory(dirname(__DIR__, 2) . '/translations', 'fr');

        self::assertSame('Hôte', $translator->t('Host'));
        self::assertSame('Connexion', $translator->t('Sign in'));
    }

    public function testUnknownLocaleFallsBackToEnglish(): void
    {
        $translator = Translator::fromDirectory(dirname(__DIR__, 2) . '/translations', 'xx');

        self::assertSame('Host', $translator->t('Host'));
    }
}
