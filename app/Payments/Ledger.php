<?php

declare(strict_types=1);

namespace Hub\Payments;

use Hub\Core\Db;

/**
 * The Hub Wallet. Rows are only added, never changed, and a balance is the sum of its rows.
 * Call the writing methods inside a transaction that has locked the booking or the pro.
 */
final class Ledger
{
    public const NEW_PRO_WAIT_HOURS = 24;

    public static function add(int $proId, ?int $bookingId, string $pot, string $type, int $amount, string $currency): void
    {
        if ($amount !== 0) {
            Db::insert('ledger_entries', [
                'pro_id' => $proId, 'booking_id' => $bookingId, 'pot' => $pot, 'type' => $type,
                'amount' => $amount, 'currency' => $currency, 'created_at' => utc_now(),
            ]);
        }
    }

    /** Client money still held for one booking. */
    public static function held(int $bookingId): int
    {
        return (int) Db::value("SELECT SUM(amount) FROM ledger_entries WHERE booking_id = ? AND pot = 'held'", [$bookingId]);
    }

    /** Moves held money to the pro and takes the commission on it. */
    public static function release(array $booking, int $amount): void
    {
        $add = fn (string $pot, string $type, int $value) => self::add($booking['pro_id'], $booking['id'], $pot, $type, $value, $booking['currency']);
        $add('held', 'released', -$amount);
        $add('available', 'released', $amount);
        $add('available', 'commission', -self::commission($amount, $booking['commission_bps']));
    }

    /** Rounded down, in the pro's favour. */
    public static function commission(int $amount, int $bps): int
    {
        return intdiv($amount * $bps, 10000);
    }

    /** The rate that applies to a pro today. Zero until a rate is decided. */
    public static function rate(int $proId): int
    {
        $pro = Db::one('SELECT p.trust_level, u.country_code FROM pro_profiles p JOIN users u ON u.id = p.user_id WHERE p.id = ?', [$proId]);
        return (int) Db::setting($pro['country_code'], 'commission_bps_' . $pro['trust_level']);
    }

    /** ['held', 'available', 'withdrawable']: a new pro's earnings can leave 24 hours after each release. */
    public static function balances(int $proId): array
    {
        $since = gmdate('Y-m-d H:i:s', time() - self::NEW_PRO_WAIT_HOURS * 3600);
        $row = Db::one(
            "SELECT p.trust_level,
                COALESCE(SUM(IF(l.pot = 'held', l.amount, 0)), 0) AS held,
                COALESCE(SUM(IF(l.pot = 'available', l.amount, 0)), 0) AS available,
                COALESCE(SUM(IF(l.pot = 'available' AND l.type IN ('released', 'commission') AND l.created_at > ?, l.amount, 0)), 0) AS recent
             FROM pro_profiles p LEFT JOIN ledger_entries l ON l.pro_id = p.id
             WHERE p.id = ? GROUP BY p.id, p.trust_level",
            [$since, $proId]
        );
        $available = (int) $row['available'];
        $waiting = $row['trust_level'] === 'verified' ? 0 : (int) $row['recent'];
        return [
            'held' => (int) $row['held'],
            'available' => $available,
            'withdrawable' => max(0, $available - $waiting),
        ];
    }

    /** True when unpaid cash-job commission has passed the limit, so no new bookings are allowed. */
    public static function overDebtLimit(int $proId, string $country): bool
    {
        $limit = Db::setting($country, 'wallet_debt_limit');
        return $limit !== null && self::balances($proId)['available'] < -(int) $limit;
    }
}
