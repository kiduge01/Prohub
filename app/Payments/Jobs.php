<?php

declare(strict_types=1);

namespace Hub\Payments;

use Hub\Bookings\BookingService;
use Hub\Core\Db;
use Throwable;

/** Timed work, run by bin/worker.php. Each step can run again and again without harm. */
final class Jobs
{
    public static function run(): void
    {
        foreach ([
            BookingService::cancelUnpaid(...),
            BookingService::releaseOverdue(...),
            Payouts::sendQueued(...),
            self::checkWaiting(...),
        ] as $job) {
            try {
                $job();
            } catch (Throwable $error) {
                error_log((string) $error);
            }
        }
    }

    /** Asks the provider about payments and payouts whose webhook never came. */
    private static function checkWaiting(): void
    {
        $gateway = Payments::gateway();
        if ($gateway === null) {
            return;
        }
        // Between 2 minutes and a day old, and looked at no more than every 2 minutes.
        $window = [gmdate('Y-m-d H:i:s', time() - 86400), gmdate('Y-m-d H:i:s', time() - 120)];
        foreach (Db::all("SELECT * FROM payments WHERE status = 'pending' AND created_at > ? AND updated_at < ? LIMIT 50", $window) as $payment) {
            Db::update('payments', $payment['id'], ['updated_at' => utc_now()]);
            $state = $payment['provider_reference'] === null
                ? GatewayResult::WAITING
                : self::ask(fn () => $gateway->paymentStatus($payment['provider_reference']));
            if ($state === GatewayResult::DONE) {
                Payments::markPaid($payment['id'], $payment['amount'], $payment['currency']);
            } elseif ($state === GatewayResult::FAILED || $payment['created_at'] < gmdate('Y-m-d H:i:s', time() - 3600)) {
                Payments::markFailed($payment['id']);
            }
        }
        foreach (Db::all("SELECT * FROM payouts WHERE status = 'sent' AND created_at > ? AND updated_at < ? LIMIT 50", $window) as $payout) {
            Db::update('payouts', $payout['id'], ['updated_at' => utc_now()]);
            Payouts::apply($payout['id'], self::ask(fn () => $gateway->payoutStatus($payout['provider_reference'])));
        }
    }

    private static function ask(callable $question): string
    {
        try {
            return $question()->state;
        } catch (GatewayRejected | GatewayUnavailable $error) {
            error_log($error->getMessage());
            return GatewayResult::WAITING;
        }
    }
}
