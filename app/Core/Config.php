<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Pemuat konfigurasi berbasis file PHP di direktori config/.
 */
final class Config
{
    /** @var array<string, mixed> */
    private static array $items = [];

    private static bool $loaded = false;

    public static function load(?string $directory = null): void
    {
        if (self::$loaded) {
            return;
        }

        $directory ??= base_path('config');
        $files = glob($directory . DIRECTORY_SEPARATOR . '*.php') ?: [];

        foreach ($files as $file) {
            $name = basename($file, '.php');
            $data = require $file;
            self::$items[$name] = is_array($data) ? $data : [];
        }

        self::$loaded = true;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();

        $segments = explode('.', $key);
        $value = self::$items;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        self::load();

        $segments = explode('.', $key);
        $cursor = &self::$items;

        foreach ($segments as $index => $segment) {
            if ($index === count($segments) - 1) {
                $cursor[$segment] = $value;
                return;
            }

            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }

            $cursor = &$cursor[$segment];
        }
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        self::load();

        return self::$items;
    }

    public static function reset(): void
    {
        self::$items = [];
        self::$loaded = false;
    }
}
