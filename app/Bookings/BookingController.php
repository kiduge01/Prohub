<?php

declare(strict_types=1);

namespace Hub\Bookings;

use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\HttpError;
use Hub\Core\RuleError;
use Hub\Core\Session;
use Hub\Payments\Ledger;
use Hub\Payments\Payments;

final class BookingController
{
    public static function form(string $serviceId, ?RuleError $error = null): void
    {
        $user = Session::requireUser();
        $style = Db::value('SELECT booking_style FROM services WHERE id = ?', [(int) $serviceId]) ?? throw new HttpError(404);
        try {
            $service = BookingService::bookable($user, (int) $serviceId, $style);
        } catch (RuleError $no) {
            Session::flash($no->getMessage(), 'error');
            Http::redirect('/p/' . Db::value('SELECT p.slug FROM services s JOIN pro_profiles p ON p.id = s.pro_id WHERE s.id = ?', [(int) $serviceId]));
        }
        Http::view("bookings/$style", [
            'title' => $service['title'],
            'service' => $service,
            'days' => $style === 'slot' ? Slots::free($service['pro_id'], $service['duration_minutes'], $service['timezone']) : [],
            'today' => local_time(utc_now(), $service['timezone'], 'Y-m-d'),
            'values' => $error ? array_filter($_POST, is_string(...)) : [],
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function create(string $serviceId): void
    {
        $user = Session::requireUser();
        $style = Db::value('SELECT booking_style FROM services WHERE id = ?', [(int) $serviceId]) ?? throw new HttpError(404);
        try {
            $reference = $style === 'slot'
                ? BookingService::bookSlot($user, (int) $serviceId, input($_POST, 'starts_at'), input($_POST, 'details'), input($_POST, 'pay_method'))
                : BookingService::requestQuote($user, (int) $serviceId, $_POST);
        } catch (RuleError $error) {
            self::form($serviceId, $error);
            return;
        }
        Session::flash($style === 'slot' ? t('Your booking is confirmed.') : t('Your request is sent.'));
        self::next($user, $reference);
    }

    public static function mine(): void
    {
        $user = Session::requireUser();
        self::list(t('Your bookings'), Db::all(
            'SELECT b.*, p.display_name AS other_name FROM bookings b JOIN pro_profiles p ON p.id = b.pro_id
             WHERE b.client_id = ? ORDER BY b.updated_at DESC LIMIT 100',
            [$user['id']]
        ), 'client');
    }

    public static function forPro(): void
    {
        $user = Session::requirePro();
        self::list(t('Bookings from clients'), Db::all(
            'SELECT b.*, u.name AS other_name FROM bookings b JOIN users u ON u.id = b.client_id
             WHERE b.pro_id = ? ORDER BY b.updated_at DESC LIMIT 100',
            [$user['pro_id'] ?? 0]
        ), 'pro');
    }

    public static function show(string $reference, ?RuleError $error = null): void
    {
        $user = Session::requireUser();
        $booking = BookingService::find($user, $reference);
        Http::view('bookings/show', [
            'title' => $booking['service_title'],
            'booking' => $booking,
            'isPro' => $isPro = $booking['pro_user_id'] === $user['id'],
            'menuAddress' => $isPro ? '/pro/bookings' : '/bookings',
            'quote' => $quote = BookingService::currentQuote($booking['id']),
            'percent' => $quote ? Db::value('SELECT deposit_percent FROM services WHERE id = ?', [$booking['service_id']]) : 0,
            'held' => Ledger::held($booking['id']),
            'due' => Payments::due($booking),
            'paid' => Payments::paidFor($booking['id']),
            'review' => BookingService::reviewOf($booking['id']),
            'problem' => Db::one('SELECT * FROM disputes WHERE booking_id = ? ORDER BY id DESC LIMIT 1', [$booking['id']]),
            'values' => $error ? array_filter($_POST, is_string(...)) : [],
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function sendQuote(string $reference): void
    {
        self::act($reference, fn ($user) => BookingService::sendQuote($user, $reference, $_POST), t('Price sent.'));
    }

    public static function acceptQuote(string $reference): void
    {
        self::act(
            $reference,
            fn ($user) => BookingService::acceptQuote($user, $reference, whole_number(input($_POST, 'quote_id')) ?? 0, input($_POST, 'pay_method')),
            t('Price accepted. The booking is confirmed.')
        );
    }

    public static function cancel(string $reference): void
    {
        self::act($reference, fn ($user) => BookingService::cancel($user, $reference, input($_POST, 'reason')), t('Booking cancelled.'));
    }

    public static function finish(string $reference): void
    {
        self::act($reference, fn ($user) => BookingService::finish($user, $reference, !empty($_POST['rest_in_cash'])), t('Marked as finished. Show the client your code.'));
    }

    public static function confirmDone(string $reference): void
    {
        $code = isset($_POST['code']) ? input($_POST, 'code') : null;
        self::act($reference, fn ($user) => BookingService::confirmDone($user, $reference, $code), t('Thank you. The job is complete.'));
    }

    public static function reportProblem(string $reference): void
    {
        self::act($reference, fn ($user) => BookingService::reportProblem($user, $reference, input($_POST, 'problem')), t('Reported. The money for this job is on hold while we look into it.'));
    }

    public static function review(string $reference): void
    {
        self::act($reference, fn ($user) => BookingService::review($user, $reference, whole_number(input($_POST, 'stars')), input($_POST, 'comment')), t('Your review is published.'));
    }

    /** Opened from an SMS, without signing in. Looking changes nothing; the button does. */
    public static function doneLink(string $token): void
    {
        Http::view('bookings/done-link', ['title' => t('Is the job done?'), 'booking' => BookingService::findByToken($token), 'token' => $token]);
    }

    public static function confirmDoneLink(string $token): void
    {
        BookingService::confirmDoneByToken($token);
        Http::redirect("/done/$token");
    }

    /** To the pay page if something is due first, otherwise to the booking. */
    private static function next(array $user, string $reference): never
    {
        if (BookingService::find($user, $reference)['status'] === 'awaiting_payment') {
            Session::takeFlash();
            Http::redirect("/bookings/$reference/pay");
        }
        Http::redirect("/bookings/$reference");
    }

    private static function act(string $reference, callable $work, string $success): void
    {
        $user = Session::requireUser();
        try {
            $work($user);
        } catch (RuleError $error) {
            self::show($reference, $error);
            return;
        }
        Session::flash($success);
        self::next($user, $reference);
    }

    private static function list(string $title, array $bookings, string $side): void
    {
        Http::view('bookings/list', ['title' => $title, 'bookings' => $bookings, 'side' => $side]);
    }
}
