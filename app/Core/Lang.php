<?php

declare(strict_types=1);

namespace Hub\Core;

final class Lang
{
    private static ?array $messages = null;

    public static function get(string $text, array $values = []): string
    {
        if (self::$messages === null) {
            $file = ROOT . '/lang/' . self::current() . '.php';
            self::$messages = is_file($file) ? require $file : [];
        }
        $text = self::$messages[$text] ?? $text;
        foreach ($values as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }
        return $text;
    }

    public static function current(): string
    {
        return 'en';
    }
}
