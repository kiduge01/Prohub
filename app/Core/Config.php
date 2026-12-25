<?php

declare(strict_types=1);

namespace Hub\Core;

/** Settings from .env. Real environment variables win over the file. */
final class Config
{
    private static array $values = [];

    public static function load(string $file): void
    {
        foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [] as $line) {
            if (preg_match('/^\s*([A-Z_]+)\s*=\s*(.*?)\s*$/', $line, $m)) {
                self::$values[$m[1]] = trim($m[2], '"\'');
            }
        }
    }

    public static function get(string $name, string $default = ''): string
    {
        $env = getenv($name);
        return $env !== false ? $env : (self::$values[$name] ?? $default);
    }

    public static function isLocal(): bool
    {
        return self::get('APP_ENV', 'production') === 'local';
    }
}
