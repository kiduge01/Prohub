<?php

declare(strict_types=1);

namespace Hub\Payments;

use Hub\Accounts\Phone;
use Hub\Bookings\BookingService;
use Hub\Core\Config;
use Hub\Core\Db;
use Hub\Core\RuleError;
use RuntimeException;

/** Money coming in: from clients for bookings, and from pros topping up their wallet. */
final class Payments
{
    /** A mobile money prompt runs out after 10 minutes. */
    private const PROMPT_MINUTES = 10;

    /** Null when online payment is not set up: the site then takes cash bookings only. */
    public static function gateway(): ?PaymentGateway
    {
        $driver = Config::get('PAYMENT_DRIVER');
        return match (true) {
            $driver === '' => null,
            $driver === 'test' && Config::isLocal() => new TestGateway(),
            $driver === 'snippe' && Config::get('SNIPPE_API_KEY') !== '' && Config::get('SNIPPE_WEBHOOK_SECRET') !== '' => new SnippeGateway(),
            default => throw new RuntimeException("PAYMENT_DRIVER=$driver is not set up for this environment"),
        };
    }

    /**
     * What has to be paid online before a booking is confirmed.
     * Online: the deposit, or the full price if there is none. Cash: the deposit only.
     */
    public static function dueFirst(int $price, int $depositPercent, string $method): int
    {
        $gateway = self::gateway();
        if ($gateway === null) {
            return 0;
        }
        $deposit = intdiv($price * $depositPercent, 100);
        if ($deposit === 0) {
            return $method === 'online' ? $price : 0;
        }
        // Neither part may be smaller than the provider can collect.
        $deposit = min($price, max($deposit, $gateway->minCollect()));
        $rest = $price - $deposit;
        return $method === 'online' && $rest < $gateway->minCollect() ? $price : $deposit;
    }

    public static function canPayOnline(int $price): bool
    {
        $gateway = self::gateway();
        return $gateway !== null && $price >= $gateway->minCollect();
    }

    public static function paidFor(int $bookingId): int
    {
        return (int) Db::value("SELECT SUM(amount) FROM payments WHERE booking_id = ? AND status = 'paid'", [$bookingId]);
    }

    /** What the client can pay online now, or 0. */
    public static function due(array $booking): int
    {
        $paid = self::paidFor($booking['id']);
        return match ($booking['status']) {
            'awaiting_payment' => max(0, $booking['deposit_amount'] - $paid),
            'confirmed' => $booking['pay_method'] === 'online' ? max(0, $booking['agreed_price'] - $paid) : 0,
            default => 0,
        };
    }

    public static function waiting(string $column, int $id): ?array
    {
        return Db::one(
            "SELECT * FROM payments WHERE $column = ? AND status = 'pending' AND created_at > ? ORDER BY id DESC LIMIT 1",
            [$id, gmdate('Y-m-d H:i:s', time() - self::PROMPT_MINUTES * 60)]
        );
    }

    public static function payBooking(array $user, string $reference, string $typedPhone): void
    {
        $phone = self::phone($typedPhone);
        $paymentId = Db::transaction(function () use ($user, $reference, $phone): ?int {
            $booking = BookingService::locked($user, $reference, 'client', ['awaiting_payment', 'confirmed']);
            // One prompt at a time, so a client cannot approve the same amount twice.
            if (self::waiting('booking_id', $booking['id'])) {
                return null;
            }
            $amount = self::due($booking);
            if ($amount === 0) {
                throw new RuleError(t('There is nothing to pay for this booking.'));
            }
            if ($booking['status'] === 'awaiting_payment') {
                // Keep the time slot at least until this prompt has run out.
                $until = gmdate('Y-m-d H:i:s', time() + (self::PROMPT_MINUTES + 2) * 60);
                Db::update('bookings', $booking['id'], ['pay_by' => max($booking['pay_by'], $until)]);
            }
            return self::insert($user['id'], ['booking_id' => $booking['id']], $amount, $booking['currency'], $phone);
        });
        if ($paymentId !== null) {
            self::prompt($paymentId, $user);
        }
    }

    public static function topUp(array $user, string $typedPhone, ?int $amount): void
    {
        $phone = self::phone($typedPhone);
        $gateway = self::gateway() ?? throw new RuleError(t('Online payment is not open yet.'));
        if ($amount === null || $amount < $gateway->minCollect()) {
            throw new RuleError(t('Enter at least {price}.', ['price' => money($gateway->minCollect(), $user['currency'])]));
        }
        $paymentId = Db::transaction(function () use ($user, $phone, $amount): ?int {
            Db::run('SELECT id FROM pro_profiles WHERE id = ? FOR UPDATE', [$user['pro_id']]);
            return self::waiting('top_up_pro_id', $user['pro_id'])
                ? null
                : self::insert($user['id'], ['top_up_pro_id' => $user['pro_id']], $amount, $user['currency'], $phone);
        });
        if ($paymentId !== null) {
            self::prompt($paymentId, $user);
        }
    }

    /** The provider says the money arrived. Safe to call any number of times. */
    public static function markPaid(int $paymentId, int $amount, string $currency): void
    {
        $known = Db::one('SELECT * FROM payments WHERE id = ?', [$paymentId]);
        if ($known === null || $known['amount'] !== $amount || $known['currency'] !== $currency) {
            throw new RuntimeException("Payment $paymentId does not match $currency $amount. Not credited; check it by hand.");
        }
        Db::transaction(function () use ($known): void {
            $booking = $known['booking_id'] ? BookingService::lockById($known['booking_id']) : null;
            $payment = Db::one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$known['id']]);
            // A payment we gave up on can still go through late, so 'failed' is accepted.
            if (!in_array($payment['status'], ['pending', 'failed'], true)) {
                return;
            }
            Db::update('payments', $payment['id'], ['status' => 'paid', 'updated_at' => utc_now()]);
            if ($booking === null) {
                Ledger::add($payment['top_up_pro_id'], null, 'available', 'top_up', $payment['amount'], $payment['currency']);
                return;
            }
            Ledger::add($booking['pro_id'], $booking['id'], 'held', 'held', $payment['amount'], $payment['currency']);
            BookingService::paymentArrived($booking);
        });
    }

    public static function markFailed(int $paymentId): void
    {
        Db::run("UPDATE payments SET status = 'failed', updated_at = ? WHERE id = ? AND status = 'pending'", [utc_now(), $paymentId]);
    }

    /** The mobile network took a finished payment back. An admin sorts out what happens to the job. */
    public static function markReversed(int $paymentId): void
    {
        $known = Db::one('SELECT * FROM payments WHERE id = ?', [$paymentId]);
        Db::transaction(function () use ($known): void {
            $booking = $known['booking_id'] ? BookingService::lockById($known['booking_id']) : null;
            $payment = Db::one('SELECT * FROM payments WHERE id = ? FOR UPDATE', [$known['id']]);
            if ($payment['status'] !== 'paid') {
                return;
            }
            Db::update('payments', $payment['id'], ['status' => 'reversed', 'updated_at' => utc_now()]);
            if ($booking === null) {
                Ledger::add($payment['top_up_pro_id'], null, 'available', 'reversal', -$payment['amount'], $payment['currency']);
                return;
            }
            // Money already released stays with the pro: it was not their doing.
            $stillHeld = min($payment['amount'], Ledger::held($booking['id']));
            Ledger::add($booking['pro_id'], $booking['id'], 'held', 'reversal', -$stillHeld, $payment['currency']);
            BookingService::openSystemDispute($booking, "The mobile network reversed payment {$payment['id']} of " . money($payment['amount'], $payment['currency']) . '.');
        });
    }

    private static function phone(string $typed): string
    {
        return Phone::normalize($typed) ?? throw new RuleError(t('Enter a Tanzanian mobile number, like 0712 345 678.'));
    }

    private static function insert(int $userId, array $for, int $amount, string $currency, string $phone): int
    {
        return Db::insert('payments', $for + [
            'user_id' => $userId, 'method' => 'mobile_money', 'phone' => $phone, 'amount' => $amount, 'currency' => $currency,
            'status' => 'pending', 'created_at' => utc_now(), 'updated_at' => utc_now(),
        ]);
    }

    /** Runs outside any transaction, so a slow provider never holds database locks. */
    private static function prompt(int $paymentId, array $user): void
    {
        $payment = Db::one('SELECT * FROM payments WHERE id = ?', [$paymentId]);
        try {
            $result = self::gateway()->collect($paymentId, $payment['amount'], $payment['currency'], $payment['phone'], $user['name'], $user['email'] ?? null);
            Db::update('payments', $paymentId, ['provider_reference' => $result->reference, 'updated_at' => utc_now()]);
        } catch (GatewayRejected $error) {
            error_log($error->getMessage());
            self::markFailed($paymentId);
            throw new RuleError(t('The payment could not start. Check the number and try again.'));
        } catch (GatewayUnavailable $error) {
            // It may still have gone through. Leave it waiting; the provider's message will settle it.
            error_log($error->getMessage());
        }
    }
}
