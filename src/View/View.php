<?php

declare(strict_types=1);

namespace Cobalt\View;

use Twig\Environment;

final class View
{
    public function __construct(private readonly Environment $twig)
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        return $this->twig->render($template, $data);
    }
}
