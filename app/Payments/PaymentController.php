<?php

declare(strict_types=1);

namespace Hub\Payments;

use Hub\Bookings\BookingService;
use Hub\Core\Config;
use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\HttpError;
use Hub\Core\RuleError;
use Hub\Core\Session;

final class PaymentController
{
    public static function form(string $reference, ?RuleError $error = null): void
    {
        $user = Session::requireUser();
        $booking = BookingService::find($user, $reference);
        $waiting = Payments::waiting('booking_id', $booking['id']);
        $due = Payments::due($booking);
        if ($booking['client_id'] !== $user['id'] || ($due === 0 && $waiting === null)) {
            Http::redirect("/bookings/$reference");
        }
        Http::view('bookings/pay', [
            'title' => t('Pay'), 'booking' => $booking, 'due' => $due, 'waiting' => $waiting,
            'testMode' => Config::isLocal() && Payments::gateway() instanceof TestGateway,
            'phone' => $error ? input($_POST, 'phone') : $user['phone'],
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function pay(string $reference): void
    {
        $user = Session::requireUser();
        try {
            Payments::payBooking($user, $reference, input($_POST, 'phone'));
        } catch (RuleError $error) {
            self::form($reference, $error);
            return;
        }
        Http::redirect("/bookings/$reference/pay");
    }

    public static function wallet(?RuleError $error = null): void
    {
        $user = self::requireProfile();
        $limit = Db::setting($user['country_code'], 'wallet_debt_limit');
        Http::view('wallet/show', [
            'title' => t('Wallet'),
            'balances' => Ledger::balances($user['pro_id']),
            'verified' => Db::value('SELECT trust_level FROM pro_profiles WHERE id = ?', [$user['pro_id']]) === 'verified',
            'blocked' => Ledger::overDebtLimit($user['pro_id'], $user['country_code']),
            'limit' => $limit === null ? null : (int) $limit,
            'fee' => (int) Db::setting($user['country_code'], 'cash_out_fee'),
            'gateway' => Payments::gateway(),
            'testMode' => Config::isLocal() && Payments::gateway() instanceof TestGateway,
            'waiting' => Payments::waiting('top_up_pro_id', $user['pro_id']),
            'entries' => Db::all(
                "SELECT l.*, b.reference, b.service_title FROM ledger_entries l LEFT JOIN bookings b ON b.id = l.booking_id
                 WHERE l.pro_id = ? AND NOT (l.pot = 'held' AND l.type = 'released') ORDER BY l.id DESC LIMIT 60",
                [$user['pro_id']]
            ),
            'payouts' => Db::all("SELECT * FROM payouts WHERE pro_id = ? ORDER BY id DESC LIMIT 10", [$user['pro_id']]),
            'values' => $error ? array_filter($_POST, is_string(...)) : [],
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function cashOut(): void
    {
        self::change(
            fn (array $user) => Payouts::cashOut($user, input($_POST, 'phone'), whole_number(input($_POST, 'amount'))),
            t('Cash-out requested. We will send you an SMS when the money is on its way.')
        );
    }

    public static function topUp(): void
    {
        self::change(fn (array $user) => Payments::topUp($user, input($_POST, 'phone'), whole_number(input($_POST, 'amount'))), null);
    }

    /** Local only: plays the part of the mobile network on the pay page. */
    public static function testResult(string $id): void
    {
        $user = Session::requireUser();
        $payment = Db::one('SELECT * FROM payments WHERE id = ? AND user_id = ?', [(int) $id, $user['id']]);
        if ($payment === null || !Payments::gateway() instanceof TestGateway) {
            throw new HttpError(404);
        }
        input($_POST, 'result') === 'approve'
            ? Payments::markPaid($payment['id'], $payment['amount'], $payment['currency'])
            : Payments::markFailed($payment['id']);
        $reference = Db::value('SELECT reference FROM bookings WHERE id = ?', [$payment['booking_id'] ?? 0]);
        Http::redirect($reference ? "/bookings/$reference/pay" : '/pro/wallet');
    }

    private static function change(callable $work, ?string $success): void
    {
        $user = self::requireProfile();
        try {
            $work($user);
        } catch (RuleError $error) {
            self::wallet($error);
            return;
        }
        if ($success !== null) {
            Session::flash($success);
        }
        Http::redirect('/pro/wallet');
    }

    private static function requireProfile(): array
    {
        $user = Session::requirePro();
        if ($user['pro_id'] === null) {
            Http::redirect('/pro/profile');
        }
        return $user;
    }
}
