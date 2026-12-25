<?php

declare(strict_types=1);

use Hub\Core\Lang;
use Hub\Core\Session;

/** Escape text for HTML. Every value printed in a view goes through this. */
function e(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Translate screen text. The English text is the key; see lang/README.md. */
function t(string $text, array $values = []): string
{
    return Lang::get($text, $values);
}

function money(int|string|null $amount, string $currency): string
{
    return $currency . ' ' . number_format((int) $amount);
}

function utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Show a stored UTC time in the given time zone. */
function local_time(string $utc, string $timezone, string $format = 'D j M Y, H:i'): string
{
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone($timezone))
        ->format($format);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Session::token()) . '">';
}

/** One trimmed text value from a form or query string; arrays and bad UTF-8 become ''. */
function input(array $source, string $key): string
{
    $value = $source[$key] ?? '';
    return is_string($value) && mb_check_encoding($value) ? trim($value) : '';
}

/** Whole positive number from what a person typed, e.g. "15,000". Null if it is not one. */
function whole_number(string $value): ?int
{
    $digits = str_replace([',', ' '], '', $value);
    return preg_match('/^\d{1,12}$/', $digits) ? (int) $digits : null;
}

function price_label(array $service): string
{
    return match ($service['pricing']) {
        'fixed' => money($service['price'], $service['currency']),
        'from' => t('From {price}', ['price' => money($service['price'], $service['currency'])]),
        default => t('Price on request'),
    };
}

/** A Streamline icon from public/assets/icons.svg. Decorative: always keep words next to it. */
function icon(string $name): string
{
    return '<svg class="icon" aria-hidden="true"><use href="/assets/icons.svg#' . e($name) . '"></use></svg>';
}

function status_label(string $status): string
{
    return match ($status) {
        'requested' => t('Waiting for a price'),
        'quoted' => t('Price sent'),
        'awaiting_payment' => t('Waiting for payment'),
        'confirmed' => t('Confirmed'),
        'done' => t('Finished, waiting for the client'),
        'completed' => t('Completed'),
        'cancelled' => t('Cancelled'),
        'disputed' => t('Problem reported'),
    };
}

/** A code people can read out: no 0, O, 1, I or L. $table comes from code, never from user input. */
function new_reference(string $table): string
{
    do {
        $reference = '';
        for ($i = 0; $i < 8; $i++) {
            $reference .= '23456789ABCDEFGHJKMNPQRSTUVWXYZ'[random_int(0, 30)];
        }
    } while (Hub\Core\Db::value("SELECT id FROM $table WHERE reference = ?", [$reference]) !== null);
    return $reference;
}
