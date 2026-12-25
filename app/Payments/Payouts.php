<?php

declare(strict_types=1);

namespace Hub\Payments;

use Hub\Accounts\Phone;
use Hub\Core\Db;
use Hub\Core\RuleError;
use Hub\Notifications\Notifier;

/** Money going out: pros cashing out, and refunds to clients. The worker does the sending. */
final class Payouts
{
    /** The provider remembers a request for 24 hours. After that, a repeat could pay twice. */
    private const SAFE_RETRY_HOURS = 23;

    public static function cashOut(array $user, string $typedPhone, ?int $amount): void
    {
        $phone = Phone::normalize($typedPhone) ?? throw new RuleError(t('Enter a Tanzanian mobile number, like 0712 345 678.'));
        $gateway = Payments::gateway() ?? throw new RuleError(t('Online payment is not open yet.'));
        if ($amount === null || $amount < $gateway->minSend()) {
            throw new RuleError(t('Enter at least {price}.', ['price' => money($gateway->minSend(), $user['currency'])]));
        }
        $fee = (int) Db::setting($user['country_code'], 'cash_out_fee');
        Db::transaction(function () use ($user, $phone, $amount, $fee): void {
            // Locked, so two requests at once cannot spend the same money.
            Db::run('SELECT id FROM pro_profiles WHERE id = ? FOR UPDATE', [$user['pro_id']]);
            if ($amount + $fee > Ledger::balances($user['pro_id'])['withdrawable']) {
                throw new RuleError(t('That is more than you can cash out now.'));
            }
            Ledger::add($user['pro_id'], null, 'available', 'payout', -$amount, $user['currency']);
            Ledger::add($user['pro_id'], null, 'available', 'payout_fee', -$fee, $user['currency']);
            self::queue('cash_out', $user['id'], $user['pro_id'], null, $amount, $fee, $user['currency'], $phone);
        });
    }

    /** Sends held money back to the numbers it came from. Call with the booking locked. */
    public static function refund(array $booking, int $amount): void
    {
        $payments = Db::all("SELECT * FROM payments WHERE booking_id = ? AND status = 'paid' AND refunded < amount ORDER BY id DESC FOR UPDATE", [$booking['id']]);
        foreach ($payments as $payment) {
            $part = min($amount, $payment['amount'] - $payment['refunded']);
            if ($part === 0) {
                break;
            }
            Db::update('payments', $payment['id'], ['refunded' => $payment['refunded'] + $part]);
            Ledger::add($booking['pro_id'], $booking['id'], 'held', 'refund', -$part, $booking['currency']);
            self::queue('refund', $booking['client_id'], null, $booking['id'], $part, 0, $booking['currency'], $payment['phone']);
            $amount -= $part;
        }
        if ($amount > 0) {
            throw new \LogicException("Booking {$booking['reference']}: refund is $amount more than was paid");
        }
    }

    /** Worker step. The same payout id is used on every try, so the provider pays it once. */
    public static function sendQueued(): void
    {
        $gateway = Payments::gateway();
        if ($gateway === null) {
            return;
        }
        $rows = Db::all("SELECT p.*, u.name FROM payouts p JOIN users u ON u.id = p.user_id WHERE p.status IN ('pending', 'sending') AND p.next_try_at <= ? ORDER BY p.id LIMIT 50", [utc_now()]);
        foreach ($rows as $row) {
            $retryAt = gmdate('Y-m-d H:i:s', time() + 300);
            $claimed = Db::run(
                "UPDATE payouts SET status = 'sending', next_try_at = ?, updated_at = ? WHERE id = ? AND status = ? AND next_try_at = ?",
                [$retryAt, utc_now(), $row['id'], $row['status'], $row['next_try_at']]
            );
            if ($claimed->rowCount() === 0) {
                continue;
            }
            $tooSmall = $row['amount'] < $gateway->minSend();
            $tooOld = $row['status'] === 'sending' && $row['created_at'] < gmdate('Y-m-d H:i:s', time() - self::SAFE_RETRY_HOURS * 3600);
            if ($tooSmall || $tooOld) {
                Db::update('payouts', $row['id'], ['status' => 'manual', 'updated_at' => utc_now()]);
                continue;
            }
            try {
                $reason = $row['kind'] === 'refund' ? 'Professional Hub refund' : 'Professional Hub cash-out';
                $result = $gateway->send($row['id'], $row['amount'], $row['phone'], $row['name'], $reason);
                Db::run("UPDATE payouts SET status = 'sent', provider_reference = ?, updated_at = ? WHERE id = ? AND status = 'sending'", [$result->reference, utc_now(), $row['id']]);
                self::apply($row['id'], $result->state);
            } catch (GatewayRejected $error) {
                error_log($error->getMessage());
                self::markFailed($row['id']);
            } catch (GatewayUnavailable $error) {
                error_log($error->getMessage());
            }
        }
    }

    public static function apply(int $payoutId, string $state): void
    {
        match ($state) {
            GatewayResult::DONE => self::markPaid($payoutId),
            GatewayResult::FAILED => self::markFailed($payoutId),
            default => null,
        };
    }

    public static function markPaid(int $payoutId): void
    {
        Db::transaction(function () use ($payoutId): void {
            $payout = self::lock($payoutId);
            if (!in_array($payout['status'], ['sending', 'sent', 'manual'], true)) {
                return;
            }
            Db::update('payouts', $payoutId, ['status' => 'paid', 'updated_at' => utc_now()]);
            Notifier::queueSms($payout['user_id'], $payout['kind'] . '_paid', t(
                $payout['kind'] === 'refund' ? 'Your refund of {price} was sent to {phone}.' : 'Your cash-out of {price} was sent to {phone}.',
                ['price' => money($payout['amount'], $payout['currency']), 'phone' => Phone::pretty($payout['phone'])]
            ));
        });
    }

    /** Failed, or sent back later. A pro gets the money back in the wallet; a refund goes to an admin. */
    public static function markFailed(int $payoutId): void
    {
        Db::transaction(function () use ($payoutId): void {
            $payout = self::lock($payoutId);
            if (!in_array($payout['status'], ['sending', 'sent', 'paid'], true)) {
                return;
            }
            Db::update('payouts', $payoutId, ['status' => $payout['kind'] === 'refund' ? 'manual' : 'failed', 'updated_at' => utc_now()]);
            if ($payout['kind'] === 'cash_out') {
                Ledger::add($payout['pro_id'], null, 'available', 'payout_returned', $payout['amount'] + $payout['fee'], $payout['currency']);
                Notifier::queueSms($payout['user_id'], 'cash_out_failed', t(
                    'Your cash-out of {price} did not go through. The money is back in your wallet.',
                    ['price' => money($payout['amount'], $payout['currency'])]
                ));
            }
        });
    }

    private static function lock(int $payoutId): array
    {
        return Db::one('SELECT * FROM payouts WHERE id = ? FOR UPDATE', [$payoutId]) ?? throw new \RuntimeException("No payout $payoutId");
    }

    private static function queue(string $kind, int $userId, ?int $proId, ?int $bookingId, int $amount, int $fee, string $currency, string $phone): void
    {
        Db::insert('payouts', [
            'kind' => $kind, 'user_id' => $userId, 'pro_id' => $proId, 'booking_id' => $bookingId, 'amount' => $amount, 'fee' => $fee,
            'currency' => $currency, 'phone' => $phone, 'next_try_at' => utc_now(), 'created_at' => utc_now(), 'updated_at' => utc_now(),
        ]);
    }
}
