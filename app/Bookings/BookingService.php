<?php

declare(strict_types=1);

namespace Hub\Bookings;

use Hub\Core\Config;
use Hub\Core\Db;
use Hub\Core\HttpError;
use Hub\Core\RuleError;
use Hub\Notifications\Notifier;
use Hub\Payments\Ledger;
use Hub\Payments\Payments;
use Hub\Payments\Payouts;
use Hub\Profiles\ProfileService;
use Hub\Work\JobService;

/**
 * Every change to a booking happens here, inside a transaction that locks the booking,
 * so two people pressing buttons at the same moment cannot leave it half changed.
 */
final class BookingService
{
    private const MAX_OPEN_REQUESTS = 10;
    private const PAY_MINUTES_SLOT = 15;
    private const PAY_DAYS_QUOTE = 3;
    public const RELEASE_HOURS = 24;

    /** Returns the booking reference. $startsAt is a UTC time from Slots::free(). */
    public static function bookSlot(array $client, int $serviceId, string $startsAt, string $details, string $method = 'cash'): string
    {
        return Db::transaction(function () use ($client, $serviceId, $startsAt, $details, $method): string {
            // Lock the pro first: bookings for one pro are made one at a time.
            Db::run('SELECT p.id FROM pro_profiles p JOIN services s ON s.pro_id = p.id WHERE s.id = ? FOR UPDATE', [$serviceId]);
            $service = self::bookable($client, $serviceId, 'slot');
            self::checkText($details, 0, t('Keep the note under 2,000 characters.'));

            self::cancelUnpaid($service['pro_id']);
            $free = Slots::free($service['pro_id'], $service['duration_minutes'], $service['timezone']);
            if (!in_array($startsAt, array_merge([], ...array_values($free)), true)) {
                throw new RuleError(t('That time is no longer free. Choose another one.'));
            }
            $reference = self::create($client, $service, [
                ...self::terms($service['pro_id'], $service['price'], $service['deposit_percent'], $method, self::PAY_MINUTES_SLOT * 60),
                'starts_at' => $startsAt,
                'ends_at' => gmdate('Y-m-d H:i:s', strtotime($startsAt . ' UTC') + $service['duration_minutes'] * 60),
                'details' => $details,
            ]);
            self::ifConfirmed($reference);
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
    public static function acceptQuote(array $user, string $reference, int $quoteId, string $method = 'cash'): void
    {
        Db::transaction(function () use ($user, $reference, $quoteId, $method): void {
            $booking = self::locked($user, $reference, 'client', ['quoted']);
            $quote = self::currentQuote($booking['id']);
            if ($quote === null || $quote['id'] !== $quoteId) {
                throw new RuleError(t('The professional changed the price. Check the new one before you accept.'));
            }
            if ($quote['expires_at'] < utc_now()) {
                throw new RuleError(t('This price has expired. Ask the professional to send it again.'));
            }
            Db::update('quotes', $quote['id'], ['status' => 'accepted']);
            $percent = Db::value('SELECT deposit_percent FROM services WHERE id = ?', [$booking['service_id']]);
            self::change($booking, self::terms($booking['pro_id'], $quote['amount'], $percent, $method, self::PAY_DAYS_QUOTE * 86400));
            self::ifConfirmed($reference);
        });
    }

    /** Turns an accepted bid into a booking. JobService checks the bid and holds the lock on the job. */
    public static function bookBid(array $client, array $job, array $bid, string $method): string
    {
        $reference = self::create($client, [
            'pro_id' => $bid['pro_id'], 'id' => null, 'title' => $job['title'], 'booking_style' => 'bid', 'currency' => $bid['currency'],
        ], [
            ...self::terms($bid['pro_id'], $bid['amount'], $bid['deposit_percent'], $method, self::PAY_DAYS_QUOTE * 86400),
            'job_id' => $job['id'],
            'preferred_date' => $job['preferred_date'],
            'location' => implode(', ', array_filter([$job['area'], $job['region']])),
            'details' => $job['details'],
        ]);
        self::ifConfirmed($reference);
        return $reference;
    }

    /**
     * The pro can cancel until the job is finished, and the client then gets everything back.
     * A client gets everything back too, but not once a booked time has started, and not by
     * themselves on a paid job without a set time: the work may already be done, so they
     * report a problem instead.
     */
    public static function canCancel(array $booking, bool $isPro): bool
    {
        if (in_array($booking['status'], ['requested', 'quoted', 'awaiting_payment'], true)) {
            return true;
        }
        if ($booking['status'] !== 'confirmed' || ($booking['starts_at'] !== null && $booking['starts_at'] <= utc_now())) {
            return false;
        }
        return $isPro || $booking['starts_at'] !== null || Ledger::held($booking['id']) === 0;
    }

    public static function cancel(array $user, string $reference, string $reason): void
    {
        if (mb_strlen($reason) > 255) {
            throw new RuleError(t('Keep the reason under 255 characters.'));
        }
        Db::transaction(function () use ($user, $reference, $reason): void {
            $booking = self::locked($user, $reference, null, ['requested', 'quoted', 'awaiting_payment', 'confirmed']);
            $byClient = $user['id'] === $booking['client_id'];
            if (!self::canCancel($booking, !$byClient)) {
                throw new RuleError(t('This booking can no longer be cancelled here. Report a problem instead.'));
            }
            Db::run("UPDATE quotes SET status = 'declined' WHERE booking_id = ? AND status = 'sent'", [$booking['id']]);
            Payouts::refund($booking, Ledger::held($booking['id']));
            self::change($booking, ['status' => 'cancelled', 'cancelled_by' => $user['id'], 'cancel_reason' => $reason ?: null]);
            Notifier::queueSms($byClient ? $booking['pro_user_id'] : $booking['client_id'], 'booking_cancelled', t(
                '{name} cancelled {service}. Ref {ref}.',
                ['name' => $byClient ? $booking['client_name'] : $booking['display_name'], 'service' => $booking['service_title'], 'ref' => $reference]
            ));
        });
    }

    /** Called with the booking locked, right after a payment was added to the held money. */
    public static function paymentArrived(array $booking): void
    {
        if ($booking['status'] === 'awaiting_payment' && Payments::due($booking) === 0) {
            self::change($booking, ['status' => 'confirmed', 'pay_by' => null]);
            self::ifConfirmed($booking['reference']);
        } elseif (in_array($booking['status'], ['cancelled', 'completed'], true)) {
            // Too late to be used, so it goes straight back.
            Payouts::refund($booking, Ledger::held($booking['id']));
        }
    }

    /** Frees time slots and quotes that were accepted but not paid in time. */
    public static function cancelUnpaid(?int $proId = null): void
    {
        $late = Db::all("SELECT id FROM bookings WHERE status = 'awaiting_payment' AND pay_by < ?" . ($proId ? ' AND pro_id = ' . $proId : '') . ' LIMIT 100', [utc_now()]);
        $work = function (int $id): void {
            $booking = self::lockById($id);
            if ($booking['status'] === 'awaiting_payment' && $booking['pay_by'] < utc_now()) {
                Payouts::refund($booking, Ledger::held($id));
                self::change($booking, ['status' => 'cancelled', 'cancel_reason' => t('Not paid in time')]);
            }
        };
        foreach ($late as $row) {
            // Inside bookSlot() a transaction is already open.
            Db::pdo()->inTransaction() ? $work($row['id']) : Db::transaction(fn () => $work($row['id']));
        }
    }

    /**
     * The pro says the job is finished. This makes the 4-digit code and starts the 24 hours.
     * $restInCash: the client paid what was left in cash instead of online.
     */
    public static function finish(array $user, string $reference, bool $restInCash): void
    {
        Db::transaction(function () use ($user, $reference, $restInCash): void {
            $booking = self::locked($user, $reference, 'pro', ['confirmed']);
            self::checkStarted($booking);
            if (Payments::due($booking) > 0) {
                if (!$restInCash) {
                    throw new RuleError(t('The client still has {price} to pay online. Ask them to pay it, or tick that they paid it in cash.', ['price' => money(Payments::due($booking), $booking['currency'])]));
                }
                $booking['pay_method'] = 'cash';
            }
            $token = bin2hex(random_bytes(16));
            self::change($booking, [
                'status' => 'done', 'pay_method' => $booking['pay_method'], 'done_at' => utc_now(), 'done_token' => $token,
                'completion_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            ]);
            Notifier::queueSms($booking['client_id'], 'job_finished', t(
                '{name} says {service} is finished. Confirm here: {link} If something is wrong, sign in and report it within 24 hours.',
                ['name' => $booking['display_name'], 'service' => $booking['service_title'], 'link' => rtrim(Config::get('APP_URL'), '/') . "/done/$token"]
            ));
        });
    }

    /** The client agrees. $code is what the pro showed them, or null when they tap "Job done" without it. */
    public static function confirmDone(array $user, string $reference, ?string $code): void
    {
        Db::transaction(function () use ($user, $reference, $code): void {
            $booking = self::locked($user, $reference, 'client', ['confirmed', 'done']);
            if ($booking['status'] === 'confirmed') {
                self::checkStarted($booking);
                if (Payments::due($booking) > 0) {
                    throw new RuleError(t('Pay the remaining {price} first.', ['price' => money(Payments::due($booking), $booking['currency'])]));
                }
            }
            if ($code !== null && $code !== $booking['completion_code']) {
                throw new RuleError(t('That code does not match. Check it with the professional.'));
            }
            self::complete($booking);
        });
    }

    /** The booking behind a "job done" link from an SMS. The long random token stands in for signing in. */
    public static function findByToken(string $token): array
    {
        $id = Db::value('SELECT id FROM bookings WHERE done_token = ?', [$token]) ?? throw new HttpError(404);
        return self::byId($id);
    }

    public static function confirmDoneByToken(string $token): void
    {
        $id = self::findByToken($token)['id'];
        Db::transaction(function () use ($id): void {
            $booking = self::lockById($id);
            if ($booking['status'] === 'done') {
                self::complete($booking);
            }
        });
    }

    /** Worker step: a client who says nothing for 24 hours has agreed. */
    public static function releaseOverdue(): void
    {
        $limit = gmdate('Y-m-d H:i:s', time() - self::RELEASE_HOURS * 3600);
        foreach (Db::all("SELECT id FROM bookings WHERE status = 'done' AND done_at <= ? LIMIT 100", [$limit]) as $row) {
            Db::transaction(function () use ($row): void {
                $booking = self::lockById($row['id']);
                if ($booking['status'] === 'done') {
                    self::complete($booking);
                }
            });
        }
    }

    /** Freezes this job's money until an admin decides. Only for jobs with money held. */
    public static function reportProblem(array $user, string $reference, string $reason): void
    {
        self::checkText($reason, 10, t('Say what went wrong in a sentence or more, up to 2,000 characters.'));
        Db::transaction(function () use ($user, $reference, $reason): void {
            $booking = self::locked($user, $reference, null, ['confirmed', 'done']);
            if (Ledger::held($booking['id']) === 0) {
                throw new RuleError(t('No money is held for this job, so there is nothing to freeze.'));
            }
            self::change($booking, ['status' => 'disputed']);
            Db::insert('disputes', ['booking_id' => $booking['id'], 'opened_by' => $user['id'], 'reason' => $reason, 'created_at' => utc_now()]);
            $byClient = $user['id'] === $booking['client_id'];
            Notifier::queueSms($byClient ? $booking['pro_user_id'] : $booking['client_id'], 'problem_reported', t(
                'A problem was reported on {service}, ref {ref}. The money for this job is on hold while we look into it.',
                ['service' => $booking['service_title'], 'ref' => $reference]
            ));
        });
    }

    public static function openSystemDispute(array $booking, string $reason): void
    {
        if (in_array($booking['status'], ['awaiting_payment', 'confirmed', 'done'], true)) {
            self::change($booking, ['status' => 'disputed', 'pay_by' => null]);
        }
        Db::insert('disputes', ['booking_id' => $booking['id'], 'opened_by' => null, 'reason' => $reason, 'created_at' => utc_now()]);
    }

    /** An admin splits the held money: $refund to the client, the rest to the pro less commission. */
    public static function resolveProblem(array $admin, int $disputeId, ?int $refund, string $note): void
    {
        self::checkText($note, 5, t('Write a short note on why you decided this.'));
        $bookingId = Db::value('SELECT booking_id FROM disputes WHERE id = ?', [$disputeId]) ?? throw new HttpError(404);
        Db::transaction(function () use ($admin, $disputeId, $bookingId, $refund, $note): void {
            $booking = self::lockById($bookingId);
            if (Db::value('SELECT status FROM disputes WHERE id = ? FOR UPDATE', [$disputeId]) !== 'open') {
                throw new RuleError(t('This problem is already settled.'));
            }
            $held = Ledger::held($booking['id']);
            if ($refund === null || $refund > $held) {
                throw new RuleError(t('The refund must be from 0 to {price}.', ['price' => money($held, $booking['currency'])]));
            }
            Payouts::refund($booking, $refund);
            Ledger::release($booking, $held - $refund);
            Db::update('disputes', $disputeId, [
                'status' => 'resolved', 'refund_amount' => $refund, 'note' => $note, 'resolved_by' => $admin['id'], 'resolved_at' => utc_now(),
            ]);
            if ($booking['status'] === 'disputed') {
                $allBack = $refund === $held;
                self::change($booking, $allBack
                    ? ['status' => 'cancelled', 'cancel_reason' => t('Refunded after a problem was reported')]
                    : ['status' => 'completed', 'completed_at' => utc_now()]);
            }
            foreach ([$booking['client_id'], $booking['pro_user_id']] as $person) {
                Notifier::queueSms($person, 'problem_settled', t(
                    'The problem on {service}, ref {ref}, is settled. {refund} goes back to the client and {rest} to the professional, before commission.',
                    ['service' => $booking['service_title'], 'ref' => $booking['reference'], 'refund' => money($refund, $booking['currency']), 'rest' => money($held - $refund, $booking['currency'])]
                ));
            }
        });
    }

    /** One review per finished job, by its client. */
    public static function review(array $user, string $reference, ?int $stars, string $comment): void
    {
        self::checkText($comment, 0, t('Keep the review under 2,000 characters.'));
        if ($stars === null || $stars < 1 || $stars > 5) {
            throw new RuleError(t('Choose from 1 to 5.'));
        }
        Db::transaction(function () use ($user, $reference, $stars, $comment): void {
            $booking = self::locked($user, $reference, 'client', ['completed']);
            if (self::reviewOf($booking['id'])) {
                throw new RuleError(t('You have already reviewed this job.'));
            }
            Db::insert('reviews', ['booking_id' => $booking['id'], 'stars' => $stars, 'comment' => $comment, 'created_at' => utc_now()]);
        });
    }

    public static function reviewOf(int $bookingId): ?array
    {
        return Db::one('SELECT * FROM reviews WHERE booking_id = ?', [$bookingId]);
    }

    /** A booking as one of its two people sees it. Anyone else gets "not found". */
    public static function find(array $user, string $reference): array
    {
        $booking = self::byId((int) Db::value('SELECT id FROM bookings WHERE reference = ?', [$reference]));
        if (!in_array($user['id'], [$booking['client_id'], $booking['pro_user_id']], true)) {
            throw new HttpError(404);
        }
        return $booking;
    }

    /** Locks a booking until the transaction ends, then reads it fresh. */
    public static function lockById(int $id): array
    {
        Db::run('SELECT id FROM bookings WHERE id = ? FOR UPDATE', [$id]);
        return self::byId($id);
    }

    private static function byId(int $id): array
    {
        return Db::one(
            'SELECT b.*, p.user_id AS pro_user_id, p.display_name, p.slug, pu.phone AS pro_phone,
                cu.name AS client_name, cu.phone AS client_phone, c.timezone
             FROM bookings b
             JOIN pro_profiles p ON p.id = b.pro_id
             JOIN users pu ON pu.id = p.user_id
             JOIN users cu ON cu.id = b.client_id
             JOIN countries c ON c.code = pu.country_code
             WHERE b.id = ?',
            [$id]
        ) ?? throw new HttpError(404);
    }

    public static function currentQuote(int $bookingId): ?array
    {
        return Db::one("SELECT * FROM quotes WHERE booking_id = ? AND status IN ('sent', 'accepted') ORDER BY id DESC LIMIT 1", [$bookingId]);
    }

    /** A published pro's active service, ready to book by this client in this style. */
    public static function bookable(array $client, int $serviceId, string $style): array
    {
        $service = Db::one(
            'SELECT s.*, p.user_id AS pro_user_id, p.display_name, p.slug, c.timezone, c.code AS country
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
        if (Ledger::overDebtLimit($service['pro_id'], $service['country'])) {
            throw new RuleError(t('{name} is not taking new bookings right now.', ['name' => $service['display_name']]));
        }
        return $service;
    }

    private static function create(array $client, array $service, array $row): string
    {
        $reference = new_reference('bookings');
        Db::insert('bookings', $row + [
            'reference' => $reference,
            'client_id' => $client['id'],
            'pro_id' => $service['pro_id'],
            'service_id' => $service['id'],
            'service_title' => $service['title'],
            'style' => $service['booking_style'],
            'pay_method' => 'cash', // Replaced when the price is agreed.
            'currency' => $service['currency'],
            'created_at' => utc_now(),
            'updated_at' => utc_now(),
        ]);
        return $reference;
    }

    /** The booking, locked, after checking who is asking and that its status allows the change. */
    public static function locked(array $user, string $reference, ?string $side, array $statuses): array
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

    /** What gets locked into a booking when its price is agreed. */
    private static function terms(int $proId, int $price, int $depositPercent, string $method, int $secondsToPay): array
    {
        $method = $method === 'online' && Payments::canPayOnline($price) ? 'online' : 'cash';
        $due = Payments::dueFirst($price, $depositPercent, $method);
        return [
            'status' => $due > 0 ? 'awaiting_payment' : 'confirmed',
            'pay_method' => $method,
            'agreed_price' => $price,
            'deposit_amount' => $due,
            'commission_bps' => Ledger::rate($proId),
            'pay_by' => $due > 0 ? gmdate('Y-m-d H:i:s', time() + $secondsToPay) : null,
        ];
    }

    /** Tells both people, once, when a booking becomes confirmed. */
    private static function ifConfirmed(string $reference): void
    {
        $booking = self::byId((int) Db::value('SELECT id FROM bookings WHERE reference = ?', [$reference]));
        if ($booking['status'] !== 'confirmed') {
            return;
        }
        $service = $booking['service_title'];
        $price = money($booking['agreed_price'], $booking['currency']);
        $when = $booking['starts_at'] ? t(' on {time}', ['time' => local_time($booking['starts_at'], $booking['timezone'], 'D j M, H:i')]) : '';
        Notifier::queueSms($booking['pro_user_id'], 'booked_pro', t(
            'Booking {ref} is confirmed: {service} for {name}{when}, {price}.',
            ['ref' => $reference, 'name' => $booking['client_name'], 'service' => $service, 'when' => $when, 'price' => $price]
        ));
        $left = $booking['agreed_price'] - Payments::paidFor($booking['id']);
        $pay = match (true) {
            $left === 0 => t('It is paid, and we hold the money until the job is done.'),
            $booking['pay_method'] === 'online' => t('Pay the remaining {price} online before the job ends.', ['price' => money($left, $booking['currency'])]),
            default => t('Pay {price} in cash.', ['price' => money($left, $booking['currency'])]),
        };
        Notifier::queueSms($booking['client_id'], 'booked_client', t(
            'Booking {ref} is confirmed: {service} with {name}{when}. {pay}',
            ['ref' => $reference, 'name' => $booking['display_name'], 'service' => $service, 'when' => $when, 'pay' => $pay]
        ));
    }

    /** Pays the pro what is held, and takes commission on the whole agreed price, cash part included. */
    private static function complete(array $booking): void
    {
        $held = Ledger::held($booking['id']);
        Ledger::release($booking, $held);
        $onCash = Ledger::commission($booking['agreed_price'], $booking['commission_bps']) - Ledger::commission($held, $booking['commission_bps']);
        Ledger::add($booking['pro_id'], $booking['id'], 'available', 'cash_commission', -$onCash, $booking['currency']);
        self::change($booking, ['status' => 'completed', 'completed_at' => utc_now()]);
        Notifier::queueSms($booking['pro_user_id'], 'job_completed', $held > 0
            ? t('{service} is complete. {price} is in your wallet. Ref {ref}.', ['service' => $booking['service_title'], 'price' => money($held - Ledger::commission($held, $booking['commission_bps']), $booking['currency']), 'ref' => $booking['reference']])
            : t('{service} is complete. Ref {ref}.', ['service' => $booking['service_title'], 'ref' => $booking['reference']]));
    }

    private static function checkStarted(array $booking): void
    {
        if ($booking['starts_at'] !== null && $booking['starts_at'] > utc_now()) {
            throw new RuleError(t('This booking has not started yet.'));
        }
    }

    private static function change(array $booking, array $row): void
    {
        Db::update('bookings', $booking['id'], $row + ['updated_at' => utc_now()]);
        if (($row['status'] ?? '') === 'cancelled' && $booking['job_id'] !== null) {
            JobService::reopen($booking['job_id']);
        }
    }

    private static function checkText(string $text, int $min, string $message): void
    {
        if (mb_strlen($text) < $min || mb_strlen($text) > 2000) {
            throw new RuleError($message);
        }
    }
}
