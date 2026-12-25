<?php

declare(strict_types=1);

namespace Hub\Bookings;

use DateTimeImmutable;
use DateTimeZone;
use Hub\Core\Db;

/** Works out which times a client can still book. */
final class Slots
{
    public const DAYS_AHEAD = 21;
    private const NOTICE_HOURS = 2;

    /** Free start times as ['2026-12-28' => ['2026-12-28 06:00:00' (UTC), ...]], keyed by local date. */
    public static function free(int $proId, int $minutes, string $timezone, ?DateTimeImmutable $now = null): array
    {
        $utc = new DateTimeZone('UTC');
        $local = new DateTimeZone($timezone);
        $now ??= new DateTimeImmutable('now', $utc);
        $earliest = $now->modify('+' . self::NOTICE_HOURS . ' hours');
        $today = $now->setTimezone($local)->setTime(0, 0);

        $hours = array_column(Db::all('SELECT weekday, starts, ends FROM availability WHERE pro_id = ?', [$proId]), null, 'weekday');
        $blocked = array_column(Db::all('SELECT day FROM blocked_dates WHERE pro_id = ?', [$proId]), 'day');
        $busy = Db::all(
            "SELECT starts_at, ends_at FROM bookings
             WHERE pro_id = ? AND style = 'slot' AND status IN ('awaiting_payment', 'confirmed', 'done', 'disputed') AND ends_at > ?",
            [$proId, $now->format('Y-m-d H:i:s')]
        );

        $free = [];
        for ($i = 0; $i <= self::DAYS_AHEAD; $i++) {
            $day = $today->modify("+$i days");
            $date = $day->format('Y-m-d');
            $open = $hours[(int) $day->format('N')] ?? null;
            if ($open === null || in_array($date, $blocked, true)) {
                continue;
            }
            $closes = new DateTimeImmutable("$date {$open['ends']}", $local);
            $start = new DateTimeImmutable("$date {$open['starts']}", $local);
            while (($end = $start->modify("+$minutes minutes")) <= $closes) {
                $from = $start->setTimezone($utc)->format('Y-m-d H:i:s');
                $to = $end->setTimezone($utc)->format('Y-m-d H:i:s');
                $clash = array_filter($busy, fn ($b) => $b['starts_at'] < $to && $b['ends_at'] > $from);
                if ($start >= $earliest && $clash === []) {
                    $free[$date][] = $from;
                }
                $start = $end;
            }
        }
        return $free;
    }
}
