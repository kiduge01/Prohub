<?php

declare(strict_types=1);

namespace Hub\Bookings;

use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\HttpError;
use Hub\Core\RuleError;
use Hub\Core\Session;

final class BookingController
{
    public static function form(string $serviceId, ?RuleError $error = null): void
    {
        $user = Session::requireUser();
        $style = Db::value('SELECT booking_style FROM services WHERE id = ?', [(int) $serviceId]) ?? throw new HttpError(404);
        try {
            $service = BookingService::bookable($user, (int) $serviceId, $style);
        } catch (RuleError $own) {
            Session::flash($own->getMessage(), 'error');
            Http::redirect('/pro/services');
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
                ? BookingService::bookSlot($user, (int) $serviceId, input($_POST, 'starts_at'), input($_POST, 'details'))
                : BookingService::requestQuote($user, (int) $serviceId, $_POST);
        } catch (RuleError $error) {
            self::form($serviceId, $error);
            return;
        }
        Session::flash($style === 'slot' ? t('Your booking is confirmed.') : t('Your request is sent.'));
        Http::redirect("/bookings/$reference");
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
            'isPro' => $booking['pro_user_id'] === $user['id'],
            'quote' => BookingService::currentQuote($booking['id']),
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
            fn ($user) => BookingService::acceptQuote($user, $reference, whole_number(input($_POST, 'quote_id')) ?? 0),
            t('Price accepted. The booking is confirmed.')
        );
    }

    public static function cancel(string $reference): void
    {
        self::act($reference, fn ($user) => BookingService::cancel($user, $reference, input($_POST, 'reason')), t('Booking cancelled.'));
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
        Http::redirect("/bookings/$reference");
    }

    private static function list(string $title, array $bookings, string $side): void
    {
        Http::view('bookings/list', ['title' => $title, 'bookings' => $bookings, 'side' => $side]);
    }
}
