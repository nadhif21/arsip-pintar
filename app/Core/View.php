<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class View
{
    /**
     * @param array<string, mixed> $data
     */
    public static function render(string $view, array $data = [], ?string $layout = null): string
    {
        $content = self::renderFile($view, $data);

        if ($layout === null) {
            return $content;
        }

        return self::renderFile($layout, array_merge($data, ['content' => $content]));
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function component(string $name, array $data = []): string
    {
        return self::renderFile('components/' . $name, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function include(string $view, array $data = []): void
    {
        echo self::renderFile($view, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function renderFile(string $view, array $data): string
    {
        $path = resource_path('views/' . str_replace('.', '/', $view) . '.php');

        if (!is_file($path)) {
            throw new RuntimeException('View tidak ditemukan: ' . $view);
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $path;

        return (string) ob_get_clean();
    }
}
