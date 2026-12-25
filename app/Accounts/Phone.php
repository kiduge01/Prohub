<?php

declare(strict_types=1);

namespace Hub\Accounts;

final class Phone
{
    /** Tanzanian mobile numbers only for now: 0712 345 678, +255 712 345 678 and so on become 255712345678. */
    public static function normalize(string $typed): ?string
    {
        $digits = preg_replace('/[\s().+-]/', '', $typed);
        return preg_match('/^(?:255|0)?([67]\d{8})$/D', $digits, $m) ? '255' . $m[1] : null;
    }

    public static function pretty(string $phone): string
    {
        return preg_replace('/^255(\d{3})(\d{3})(\d{3})$/', '+255 $1 $2 $3', $phone);
    }
}
