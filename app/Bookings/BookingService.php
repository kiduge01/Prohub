<?php

declare(strict_types=1);

namespace Hub\Bookings;

use Hub\Core\Db;
use Hub\Core\HttpError;
use Hub\Core\RuleError;
use Hub\Notifications\Notifier;
use Hub\Profiles\ProfileService;

/**
 * Every change to a booking happens here, inside a transaction that locks the booking,
 * so two people pressing buttons at the same moment cannot leave it half changed.
 *
 * Online payment is not connected yet, so every booking is a cash booking and no deposit
 * is taken. When it is, an online booking will wait for the payment before 'confirmed'.
 */
final class BookingService
{
    private const MAX_OPEN_REQUESTS = 10;

    /** Returns the booking reference. $startsAt is a UTC time from Slots::free(). */
    public static function bookSlot(array $client, int $serviceId, string $startsAt, string $details): string
    {
        return Db::transaction(function () use ($client, $serviceId, $startsAt, $details): string {
            // Lock the pro first: bookings for one pro are made one at a time.
            Db::run('SELECT p.id FROM pro_profiles p JOIN services s ON s.pro_id = p.id WHERE s.id = ? FOR UPDATE', [$serviceId]);
            $service = self::bookable($client, $serviceId, 'slot');
            self::checkText($details, 0, t('Keep the note under 2,000 characters.'));

            $free = Slots::free($service['pro_id'], $service['duration_minutes'], $service['timezone']);
            if (!in_array($startsAt, array_merge([], ...array_values($free)), true)) {
                throw new RuleError(t('That time is no longer free. Choose another one.'));
            }
            $reference = self::create($client, $service, [
                'status' => 'confirmed',
                'agreed_price' => $service['price'],
                'starts_at' => $startsAt,
                'ends_at' => gmdate('Y-m-d H:i:s', strtotime($startsAt . ' UTC') + $service['duration_minutes'] * 60),
                'details' => $details,
            ]);
            $when = local_time($startsAt, $service['timezone'], 'D j M, H:i');
            Notifier::queueSms($service['pro_user_id'], 'slot_booked_pro', t(
                'New booking {ref}: {name} booked {service} on {when}.',
                ['ref' => $reference, 'name' => $client['name'], 'service' => $service['title'], 'when' => $when]
            ));
            Notifier::queueSms($client['id'], 'slot_booked_client', t(
                'Booking {ref} is confirmed: {service} with {name} on {when}. Pay {price} in cash.',
                ['ref' => $reference, 'name' => $service['display_name'], 'service' => $service['title'], 'when' => $when, 'price' => money($service['price'], $service['currency'])]
            ));
            return $reference;
        });
    }

    public static function requestQuote(array $client, int $serviceId, array $form): string
    {
        $details = input($form, 'details');
        $location = input($form, 'location');
        $date = input($form, 'preferred_date');
        self::checkText($details, 10, t('Describe the job in a sentence or more, up to 2,000 characters.'));
        if (mb_strlen($location) > 190) {
            throw new RuleError(t('Keep the location under 190 characters.'));
        }
        return Db::transaction(function () use ($client, $serviceId, $details, $location, $date): string {
            // Lock the client, so the limit on open requests holds.
            Db::run('SELECT id FROM users WHERE id = ? FOR UPDATE', [$client['id']]);
            $service = self::bookable($client, $serviceId, 'quote');
            if ($date !== '') {
                $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                $today = local_time(utc_now(), $service['timezone'], 'Y-m-d');
                if (!$day || $day->format('Y-m-d') !== $date || $date < $today) {
                    throw new RuleError(t('Choose a date from today onwards.'));
                }
            }
            $open = Db::value("SELECT COUNT(*) FROM bookings WHERE client_id = ? AND status = 'requested'", [$client['id']]);
            if ($open >= self::MAX_OPEN_REQUESTS) {
                throw new RuleError(t('You already have {max} requests waiting for a price. Cancel one to send another.', ['max' => self::MAX_OPEN_REQUESTS]));
            }
            $reference = self::create($client, $service, [
                'status' => 'requested',
                'preferred_date' => $date ?: null,
                'location' => $location,
                'details' => $details,
            ]);
            Notifier::queueSms($service['pro_user_id'], 'quote_requested', t(
                'New request {ref}: {name} wants a price for {service}. Sign in to reply.',
                ['ref' => $reference, 'name' => $client['name'], 'service' => $service['title']]
            ));
            return $reference;
        });
    }

    /** Sending again replaces the earlier price, until the client accepts one. */
    public static function sendQuote(array $user, string $reference, array $form): void
    {
        $amount = whole_number(input($form, 'amount'));
        $message = input($form, 'message');
        $days = whole_number(input($form, 'valid_days'));
        self::checkText($message, 0, t('Keep the message under 2,000 characters.'));
        if (!in_array($days, [3, 7, 14], true)) {
            throw new RuleError(t('Choose how long the price is valid.'));
        }
        Db::transaction(function () use ($user, $reference, $amount, $message, $days): void {
            $booking = self::locked($user, $reference, 'pro', ['requested', 'quoted']);
            ProfileService::checkAmount($user['country_code'], $booking['currency'], $amount);
            Db::run("UPDATE quotes SET status = 'replaced' WHERE booking_id = ? AND status = 'sent'", [$booking['id']]);
            Db::insert('quotes', [
                'booking_id' => $booking['id'],
                'amount' => $amount,
                'currency' => $booking['currency'],
                'message' => $message,
                'expires_at' => gmdate('Y-m-d H:i:s', time() + $days * 86400),
                'created_at' => utc_now(),
            ]);
            self::change($booking, ['status' => 'quoted']);
            Notifier::queueSms($booking['client_id'], 'quote_sent', t(
                '{name} sent a price for {service}: {price}. Sign in to accept it. Ref {ref}.',
                ['name' => $booking['display_name'], 'service' => $booking['service_title'], 'price' => money($amount, $booking['currency']), 'ref' => $reference]
            ));
        });
    }

    /** $quoteId is the price the client was looking at, so a newer one is never accepted by mistake. */
    public static function acceptQuote(array $user, string $reference, int $quoteId): void
    {
        Db::transaction(function () use ($user, $reference, $quoteId): void {
            $booking = self::locked($user, $reference, 'client', ['quoted']);
            $quote = self::currentQuote($booking['id']);
            if ($quote === null || $quote['id'] !== $quoteId) {
                throw new RuleError(t('The professional changed the price. Check the new one before you accept.'));
            }
            if ($quote['expires_at'] < utc_now()) {
                throw new RuleError(t('This price has expired. Ask the professional to send it again.'));
            }
            Db::update('quotes', $quote['id'], ['status' => 'accepted']);
            self::change($booking, ['status' => 'confirmed', 'agreed_price' => $quote['amount']]);
            Notifier::queueSms($booking['pro_user_id'], 'quote_accepted', t(
                '{name} accepted {price} for {service}. Ref {ref}.',
                ['name' => $booking['client_name'], 'price' => money($quote['amount'], $quote['currency']), 'service' => $booking['service_title'], 'ref' => $reference]
            ));
        });
    }

    /** Either side can cancel until the job is done. */
    public static function cancel(array $user, string $reference, string $reason): void
    {
        if (mb_strlen($reason) > 255) {
            throw new RuleError(t('Keep the reason under 255 characters.'));
        }
        Db::transaction(function () use ($user, $reference, $reason): void {
            $booking = self::locked($user, $reference, null, ['requested', 'quoted', 'confirmed']);
            if ($booking['starts_at'] !== null && $booking['starts_at'] <= utc_now()) {
                throw new RuleError(t('This booking has already started, so it cannot be cancelled here.'));
            }
            Db::run("UPDATE quotes SET status = 'declined' WHERE booking_id = ? AND status = 'sent'", [$booking['id']]);
            self::change($booking, ['status' => 'cancelled', 'cancelled_by' => $user['id'], 'cancel_reason' => $reason ?: null]);
            $byClient = $user['id'] === $booking['client_id'];
            Notifier::queueSms($byClient ? $booking['pro_user_id'] : $booking['client_id'], 'booking_cancelled', t(
                '{name} cancelled {service}. Ref {ref}.',
                ['name' => $byClient ? $booking['client_name'] : $booking['display_name'], 'service' => $booking['service_title'], 'ref' => $reference]
            ));
        });
    }

    /** A booking as one of its two people sees it. Anyone else gets "not found". */
    public static function find(array $user, string $reference): array
    {
        $booking = Db::one(
            'SELECT b.*, p.user_id AS pro_user_id, p.display_name, p.slug, pu.phone AS pro_phone,
                cu.name AS client_name, cu.phone AS client_phone, c.timezone
             FROM bookings b
             JOIN pro_profiles p ON p.id = b.pro_id
             JOIN users pu ON pu.id = p.user_id
             JOIN users cu ON cu.id = b.client_id
             JOIN countries c ON c.code = pu.country_code
             WHERE b.reference = ? AND (b.client_id = ? OR p.user_id = ?)',
            [$reference, $user['id'], $user['id']]
        );
        return $booking ?? throw new HttpError(404);
    }

    public static function currentQuote(int $bookingId): ?array
    {
        return Db::one("SELECT * FROM quotes WHERE booking_id = ? AND status IN ('sent', 'accepted') ORDER BY id DESC LIMIT 1", [$bookingId]);
    }

    /** A published pro's active service, ready to book by this client in this style. */
    public static function bookable(array $client, int $serviceId, string $style): array
    {
        $service = Db::one(
            'SELECT s.*, p.user_id AS pro_user_id, p.display_name, p.slug, c.timezone
             FROM services s
             JOIN pro_profiles p ON p.id = s.pro_id
             JOIN regions r ON r.id = p.region_id
             JOIN countries c ON c.code = r.country_code
             WHERE s.id = ? AND s.active = 1 AND s.booking_style = ? AND p.published_at IS NOT NULL',
            [$serviceId, $style]
        );
        if ($service === null) {
            throw new HttpError(404);
        }
        if ($service['pro_user_id'] === $client['id']) {
            throw new RuleError(t('This is your own service, so you cannot book it.'));
        }
        return $service;
    }

    private static function create(array $client, array $service, array $row): string
    {
        do {
            $reference = '';
            for ($i = 0; $i < 8; $i++) {
                $reference .= '23456789ABCDEFGHJKMNPQRSTUVWXYZ'[random_int(0, 30)];
            }
        } while (Db::value('SELECT id FROM bookings WHERE reference = ?', [$reference]) !== null);

        Db::insert('bookings', $row + [
            'reference' => $reference,
            'client_id' => $client['id'],
            'pro_id' => $service['pro_id'],
            'service_id' => $service['id'],
            'service_title' => $service['title'],
            'style' => $service['booking_style'],
            'pay_method' => 'cash',
            'currency' => $service['currency'],
            'created_at' => utc_now(),
            'updated_at' => utc_now(),
        ]);
        return $reference;
    }

    private static function locked(array $user, string $reference, ?string $side, array $statuses): array
    {
        Db::run('SELECT id FROM bookings WHERE reference = ? FOR UPDATE', [$reference]);
        $booking = self::find($user, $reference);
        $owner = ['client' => $booking['client_id'], 'pro' => $booking['pro_user_id']][$side] ?? $user['id'];
        if ($owner !== $user['id']) {
            throw new HttpError(403);
        }
        if (!in_array($booking['status'], $statuses, true)) {
            throw new RuleError(t('This booking has changed. Check its status below.'));
        }
        return $booking;
    }

    private static function change(array $booking, array $row): void
    {
        Db::update('bookings', $booking['id'], $row + ['updated_at' => utc_now()]);
    }

    private static function checkText(string $text, int $min, string $message): void
    {
        if (mb_strlen($text) < $min || mb_strlen($text) > 2000) {
            throw new RuleError($message);
        }
    }
}
