<?php

declare(strict_types=1);

namespace Ghca\Platforms\Core;

use RuntimeException;

final class View
{
    /**
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        $viewFile = dirname(__DIR__, 2) . '/templates/' . $template . '.php';
        if (!is_file($viewFile)) {
            throw new RuntimeException("View not found: {$template}");
        }
        require $viewFile;
    }
}
