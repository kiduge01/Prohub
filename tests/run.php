<?php

declare(strict_types=1);

// Checks the booking, sign-in and profile rules against a real MySQL database.
// Uses its own database, hub_test, and empties it after every test.
// Run: DB_NAME=hub_test php bin/migrate.php && php tests/run.php

putenv('APP_ENV=local');
putenv('SMS_DRIVER=log');
putenv('PAYMENT_DRIVER=test');
putenv('SNIPPE_WEBHOOK_SECRET=test-secret');
putenv('DB_NAME=' . (getenv('TEST_DB_NAME') ?: 'hub_test'));
require dirname(__DIR__) . '/app/bootstrap.php';

use Hub\Accounts\OtpService;
use Hub\Accounts\Phone;
use Hub\Bookings\BookingService;
use Hub\Bookings\Slots;
use Hub\Core\Db;
use Hub\Core\HttpError;
use Hub\Core\RuleError;
use Hub\Payments\Jobs;
use Hub\Payments\Ledger;
use Hub\Payments\Payments;
use Hub\Payments\Payouts;
use Hub\Payments\SnippeGateway;
use Hub\Payments\WebhookController;
use Hub\Profiles\Directory;
use Hub\Profiles\ProfileService;
use Hub\Profiles\Skills;
use Hub\Work\JobService;

function same(mixed $expected, mixed $actual, string $what = 'value'): void
{
    if ($expected !== $actual) {
        throw new Exception("$what: expected " . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function fails(string $class, callable $work, string $contains = ''): void
{
    try {
        $work();
    } catch (Throwable $error) {
        if ($error instanceof $class && ($contains === '' || str_contains($error->getMessage(), $contains))) {
            return;
        }
        throw new Exception("expected $class '$contains', got " . $error::class . ': ' . $error->getMessage());
    }
    throw new Exception("expected $class, but nothing was thrown");
}

function user(string $phone, string $role): array
{
    $id = Db::insert('users', ['country_code' => 'TZ', 'phone' => $phone, 'name' => "Test $role", 'role' => $role, 'created_at' => utc_now()]);
    return ['id' => $id, 'name' => "Test $role", 'role' => $role, 'country_code' => 'TZ', 'currency' => 'TZS', 'timezone' => 'Africa/Dar_es_Salaam', 'pro_id' => null];
}

function category(string $slug): string
{
    return (string) Db::value('SELECT id FROM categories WHERE slug = ?', [$slug]);
}

function pro(string $phone = '255711000001'): array
{
    $user = user($phone, 'pro');
    ProfileService::saveProfile($user, [
        'display_name' => 'Fundi Test', 'headline' => 'Fixes pipes', 'category_id' => category('plumber'),
        'region_id' => (string) Db::value("SELECT id FROM regions WHERE name = 'Arusha'"),
    ], null);
    $user['pro_id'] = Db::value('SELECT id FROM pro_profiles WHERE user_id = ?', [$user['id']]);
    return $user;
}

function service(array $pro, array $form): int
{
    ProfileService::saveService($pro, null, $form + ['title' => 'Pipe repair', 'category_id' => category('plumber')]);
    return (int) Db::value('SELECT MAX(id) FROM services WHERE pro_id = ?', [$pro['pro_id']]);
}

/** A published pro with one bookable hour-long service, open every day 08:00-17:00. */
function slotSetup(): array
{
    $pro = pro();
    $service = service($pro, ['booking_style' => 'slot', 'price' => '25,000', 'duration_minutes' => '60']);
    $days = range(1, 7);
    ProfileService::saveHours($pro, [
        'open' => array_fill_keys($days, '1'), 'starts' => array_fill_keys($days, '08:00'), 'ends' => array_fill_keys($days, '17:00'),
    ]);
    ProfileService::publish($pro);
    return [$pro, $service];
}

function quoteSetup(): array
{
    $pro = pro();
    $service = service($pro, ['booking_style' => 'quote', 'pricing' => 'quote']);
    ProfileService::publish($pro);
    $client = user('255712000001', 'client');
    return [$pro, $client, BookingService::requestQuote($client, $service, ['details' => 'My kitchen sink leaks']), $service];
}

function booking(string $reference): array
{
    return Db::one('SELECT * FROM bookings WHERE reference = ?', [$reference]);
}

function setting(string $name, int $value): void
{
    Db::run('UPDATE settings SET value = ? WHERE name = ?', [$value, $name]);
}

/** A price request accepted at 100,000 with 10% commission. Returns [pro, client, reference]. */
function agreed(string $method, int $depositPercent = 0): array
{
    setting('commission_bps_new', 1000);
    [$pro, $client, $ref, $service] = quoteSetup();
    Db::update('services', $service, ['deposit_percent' => $depositPercent]);
    BookingService::sendQuote($pro, $ref, ['amount' => '100000', 'valid_days' => '7']);
    BookingService::acceptQuote($client, $ref, BookingService::currentQuote(booking($ref)['id'])['id'], $method);
    return [$pro, $client, $ref];
}

/** Pays whatever is due online, as the provider's webhook would. */
function pay(array $client, string $ref): array
{
    Payments::payBooking($client, $ref, '0712 000 001');
    $payment = Db::one('SELECT * FROM payments ORDER BY id DESC LIMIT 1');
    webhook('payment.completed', $payment['provider_reference'], $payment['amount']);
    return $payment;
}

function webhook(string $type, string $reference, int $amount = 0): void
{
    WebhookController::handle(['type' => $type, 'data' => ['reference' => $reference, 'amount' => ['value' => $amount, 'currency' => 'TZS']]]);
}

function wallet(array $pro): array
{
    return array_values(Ledger::balances($pro['pro_id']));
}

function skill(string $name): int
{
    return (int) Db::value('SELECT id FROM skills WHERE name = ?', [$name]);
}

/** A published IT support pro with the named skills. */
function itPro(string $phone, array $skills, string $region = 'Arusha'): array
{
    $user = user($phone, 'pro');
    ProfileService::saveProfile($user, [
        'display_name' => "IT $phone", 'headline' => 'Computers and networks', 'category_id' => category('it-support'),
        'region_id' => (string) Db::value('SELECT id FROM regions WHERE name = ?', [$region]),
    ], null);
    $user['pro_id'] = Db::value('SELECT id FROM pro_profiles WHERE user_id = ?', [$user['id']]);
    service($user, ['title' => 'Office visit', 'booking_style' => 'quote', 'pricing' => 'quote']);
    ProfileService::publish($user);
    Skills::save($user, array_map(skill(...), $skills));
    return $user;
}

function networkJob(array $client, array $form = []): string
{
    return JobService::post($client, $form + [
        'title' => 'Office network', 'details' => 'Cables, a router and Wi-Fi for 12 computers.', 'open_days' => '7',
        'skills' => [skill('Networking'), skill('Cabling')], 'area' => 'Njiro',
        'region_id' => (string) Db::value("SELECT id FROM regions WHERE name = 'Arusha'"),
    ]);
}

function bid(array $pro, string $job, string $amount = '850,000', array $form = []): array
{
    JobService::bid($pro, $job, $form + ['amount' => $amount, 'days' => '3', 'message' => 'I test every point before I leave.']);
    return JobService::find($pro, $job)['my_bid'];
}

$tests = [
    'phone numbers are cleaned up' => function (): void {
        foreach (['0712 345 678', '+255 712-345-678', '255712345678', '712345678'] as $typed) {
            same('255712345678', Phone::normalize($typed), $typed);
        }
        foreach (['', '12345', '0812345678', '+254712345678', '07123456789'] as $typed) {
            same(null, Phone::normalize($typed), $typed);
        }
    },
    'a sign-in code works once' => function (): void {
        $code = OtpService::send('255713000001', '10.0.0.1');
        same(false, OtpService::verify('255713000002', $code), 'other phone');
        same(true, OtpService::verify('255713000001', $code), 'first use');
        same(false, OtpService::verify('255713000001', $code), 'second use');
    },
    'a sign-in code locks after five wrong tries' => function (): void {
        $code = OtpService::send('255713000001', '10.0.0.1');
        for ($i = 0; $i < 5; $i++) {
            same(false, OtpService::verify('255713000001', $code === '000000' ? '111111' : '000000'));
        }
        same(false, OtpService::verify('255713000001', $code), 'right code after lock');
    },
    'a sign-in code expires' => function (): void {
        $code = OtpService::send('255713000001', '10.0.0.1');
        Db::run('UPDATE otp_codes SET expires_at = ?', [gmdate('Y-m-d H:i:s', time() - 1)]);
        same(false, OtpService::verify('255713000001', $code));
    },
    'codes cannot be requested too often' => function (): void {
        OtpService::send('255713000001', '10.0.0.1');
        fails(RuleError::class, fn () => OtpService::send('255713000001', '10.0.0.1'), 'Wait a minute');
        for ($i = 0; $i < 4; $i++) {
            Db::run('UPDATE otp_codes SET created_at = DATE_SUB(created_at, INTERVAL 2 MINUTE)');
            OtpService::send('255713000001', '10.0.0.1');
        }
        Db::run('UPDATE otp_codes SET created_at = DATE_SUB(created_at, INTERVAL 2 MINUTE)');
        fails(RuleError::class, fn () => OtpService::send('255713000001', '10.0.0.1'), 'Too many');
    },
    'a page needs a service before it is published, and hides without one' => function (): void {
        $pro = pro();
        fails(RuleError::class, fn () => ProfileService::publish($pro));
        $id = service($pro, ['booking_style' => 'quote', 'pricing' => 'from', 'price' => '5000']);
        ProfileService::publish($pro);
        same(1, Directory::search('plumber', '', 0, 1)['total'], 'found');
        ProfileService::removeService($pro, $id);
        same(0, Directory::search('plumber', '', 0, 1)['total'], 'hidden');
    },
    'search matches Swahili words, plurals, region and category' => function (): void {
        [$pro] = quoteSetup();
        $region = Db::value("SELECT id FROM regions WHERE name = 'Arusha'");
        foreach (['fundi bomba', 'I need plumbers', 'repairing pipes', 'Pipe Repair', ''] as $query) {
            same(1, Directory::search($query, '', 0, 1)['total'], $query);
        }
        same(0, Directory::search('plumber dentist', '', 0, 1)['total'], 'every word must match');
        same(1, Directory::search('%', '', 0, 1)['total'], 'only symbols is an empty search');
        same(1, Directory::search('', 'building', $region, 1)['total'], 'group and region');
        same(0, Directory::search('', 'health', 0, 1)['total'], 'other group');
        same(0, Directory::search('', '', $region + 1, 1)['total'], 'other region');
    },
    'two pros with one name get different links' => function (): void {
        pro('255711000001');
        pro('255711000002');
        same(['fundi-test', 'fundi-test-2'], array_column(Db::all('SELECT slug FROM pro_profiles ORDER BY id'), 'slug'));
    },
    'a pro cannot change another pro\'s service' => function (): void {
        $id = service(pro('255711000001'), ['booking_style' => 'quote', 'pricing' => 'quote']);
        $other = pro('255711000002');
        fails(HttpError::class, fn () => ProfileService::removeService($other, $id));
        fails(HttpError::class, fn () => ProfileService::saveService($other, $id, ['title' => 'Mine now', 'category_id' => category('plumber'), 'pricing' => 'quote']));
    },
    'price limits apply only once they are set' => function (): void {
        $pro = pro();
        $form = ['booking_style' => 'quote', 'pricing' => 'fixed', 'price' => '100', 'deposit_percent' => '90'];
        service($pro, $form);
        Db::run("UPDATE settings SET value = '1000' WHERE name = 'min_booking_amount'");
        fails(RuleError::class, fn () => service($pro, $form), 'lowest price');
        Db::run("UPDATE settings SET value = '50' WHERE name = 'max_deposit_percent'");
        fails(RuleError::class, fn () => service($pro, ['price' => '5000'] + $form), '50 percent');
    },
    'free times follow hours, days off, notice and time zone' => function (): void {
        [$pro] = slotSetup();
        // Monday 28 December 2026, 08:30 in Dar es Salaam.
        $now = new DateTimeImmutable('2026-12-28 05:30:00', new DateTimeZone('UTC'));
        $free = Slots::free($pro['pro_id'], 60, 'Africa/Dar_es_Salaam', $now);
        same('2026-12-28 08:00:00', $free['2026-12-28'][0], 'two hours of notice, so 11:00 local');
        same('2026-12-29 05:00:00', $free['2026-12-29'][0], '08:00 local');
        same(9, count($free['2026-12-29']), 'nine one-hour slots');
        Db::insert('blocked_dates', ['pro_id' => $pro['pro_id'], 'day' => '2026-12-29']);
        same(false, isset(Slots::free($pro['pro_id'], 60, 'Africa/Dar_es_Salaam', $now)['2026-12-29']), 'day off');
    },
    'one time can be booked once, and is free again after a cancellation' => function (): void {
        [$pro, $service] = slotSetup();
        $one = user('255712000001', 'client');
        $two = user('255712000002', 'client');
        $time = array_values(Slots::free($pro['pro_id'], 60, 'Africa/Dar_es_Salaam'))[1][3];
        $reference = BookingService::bookSlot($one, $service, $time, '');
        $booking = booking($reference);
        same(['confirmed', 25000, 'cash'], [$booking['status'], $booking['agreed_price'], $booking['pay_method']]);
        fails(RuleError::class, fn () => BookingService::bookSlot($two, $service, $time, ''), 'no longer free');
        fails(RuleError::class, fn () => BookingService::bookSlot($two, $service, '2030-01-01 05:00:00', ''), 'no longer free');
        BookingService::cancel($one, $reference, '');
        BookingService::bookSlot($two, $service, $time, '');
    },
    'a price change later does not change a booking' => function (): void {
        [$pro, $service] = slotSetup();
        $time = array_values(Slots::free($pro['pro_id'], 60, 'Africa/Dar_es_Salaam'))[1][0];
        $reference = BookingService::bookSlot(user('255712000001', 'client'), $service, $time, '');
        ProfileService::saveService($pro, $service, ['title' => 'New name', 'category_id' => category('plumber'), 'booking_style' => 'slot', 'price' => '99000', 'duration_minutes' => '60']);
        same([25000, 'Pipe repair'], [booking($reference)['agreed_price'], booking($reference)['service_title']]);
    },
    'a pro cannot book themselves or be booked while hidden' => function (): void {
        [$pro, $client, , $service] = quoteSetup();
        fails(RuleError::class, fn () => BookingService::requestQuote($pro, $service, ['details' => 'Fix my own sink']), 'your own');
        Db::update('pro_profiles', $pro['pro_id'], ['published_at' => null]);
        fails(HttpError::class, fn () => BookingService::requestQuote($client, $service, ['details' => 'My kitchen sink leaks']));
    },
    'a quote is sent, accepted and locked' => function (): void {
        [$pro, $client, $ref] = quoteSetup();
        BookingService::sendQuote($pro, $ref, ['amount' => '80,000', 'valid_days' => '7']);
        $quote = BookingService::currentQuote(booking($ref)['id']);
        BookingService::acceptQuote($client, $ref, $quote['id']);
        same(['confirmed', 80000], [booking($ref)['status'], booking($ref)['agreed_price']]);
        fails(RuleError::class, fn () => BookingService::sendQuote($pro, $ref, ['amount' => '90000', 'valid_days' => '7']), 'has changed');
        same(80000, booking($ref)['agreed_price'], 'still locked');
    },
    'a client cannot accept a price that was replaced or has expired' => function (): void {
        [$pro, $client, $ref] = quoteSetup();
        BookingService::sendQuote($pro, $ref, ['amount' => '80000', 'valid_days' => '7']);
        $old = BookingService::currentQuote(booking($ref)['id'])['id'];
        BookingService::sendQuote($pro, $ref, ['amount' => '95000', 'valid_days' => '7']);
        fails(RuleError::class, fn () => BookingService::acceptQuote($client, $ref, $old), 'changed the price');
        $new = BookingService::currentQuote(booking($ref)['id'])['id'];
        Db::update('quotes', $new, ['expires_at' => gmdate('Y-m-d H:i:s', time() - 1)]);
        fails(RuleError::class, fn () => BookingService::acceptQuote($client, $ref, $new), 'expired');
    },
    'only the two people in a booking can touch it, each in their own role' => function (): void {
        [$pro, $client, $ref] = quoteSetup();
        $stranger = user('255712000009', 'client');
        fails(HttpError::class, fn () => BookingService::find($stranger, $ref));
        fails(HttpError::class, fn () => BookingService::cancel($stranger, $ref, ''));
        fails(HttpError::class, fn () => BookingService::sendQuote($client, $ref, ['amount' => '1', 'valid_days' => '7']));
        BookingService::sendQuote($pro, $ref, ['amount' => '80000', 'valid_days' => '7']);
        $quote = BookingService::currentQuote(booking($ref)['id'])['id'];
        fails(HttpError::class, fn () => BookingService::acceptQuote($pro, $ref, $quote));
    },
    'messages are queued for the right person' => function (): void {
        [$pro, $client, $ref] = quoteSetup();
        BookingService::sendQuote($pro, $ref, ['amount' => '80000', 'valid_days' => '7']);
        BookingService::cancel($client, $ref, 'Too much');
        same(
            [[$pro['id'], 'quote_requested'], [$client['id'], 'quote_sent'], [$pro['id'], 'booking_cancelled']],
            array_map(array_values(...), Db::all('SELECT user_id, template FROM notifications ORDER BY id'))
        );
    },
    'an online job is held, released on the code, and pays commission' => function (): void {
        [$pro, $client, $ref] = agreed('online');
        same('awaiting_payment', booking($ref)['status']);
        pay($client, $ref);
        same('confirmed', booking($ref)['status']);
        same([100000, 0, 0], wallet($pro), 'held');
        BookingService::finish($pro, $ref, false);
        $code = booking($ref)['completion_code'];
        fails(RuleError::class, fn () => BookingService::confirmDone($client, $ref, $code === '1111' ? '2222' : '1111'), 'does not match');
        BookingService::confirmDone($client, $ref, $code);
        same('completed', booking($ref)['status']);
        same([0, 90000, 0], wallet($pro), 'paid, but a new pro waits 24 hours');
        fails(RuleError::class, fn () => BookingService::confirmDone($client, $ref, null), 'has changed');
        same([0, 90000, 0], wallet($pro), 'never paid twice');
    },
    'a deposit confirms the job and the rest must be paid before it ends' => function (): void {
        [$pro, $client, $ref] = agreed('online', 30);
        same(30000, pay($client, $ref)['amount'], 'deposit');
        fails(RuleError::class, fn () => BookingService::finish($pro, $ref, false), 'TZS 70,000');
        fails(RuleError::class, fn () => BookingService::confirmDone($client, $ref, null), 'TZS 70,000');
        same(70000, pay($client, $ref)['amount'], 'rest');
        fails(RuleError::class, fn () => Payments::payBooking($client, $ref, '0712000001'), 'nothing to pay');
        BookingService::finish($pro, $ref, false);
        BookingService::confirmDone($client, $ref, null);
        same([0, 90000, 0], wallet($pro));
    },
    'the rest can be paid in cash, and commission still covers the whole price' => function (): void {
        [$pro, $client, $ref] = agreed('online', 30);
        pay($client, $ref);
        BookingService::finish($pro, $ref, true);
        BookingService::confirmDone($client, $ref, null);
        same([0, 20000, 0], wallet($pro), '30,000 less 10,000 commission');
    },
    'a cash job takes commission from the wallet, and the debt limit stops new bookings' => function (): void {
        [$pro, $client, $ref] = agreed('cash');
        same('confirmed', booking($ref)['status']);
        BookingService::confirmDone($client, $ref, null);
        same([0, -10000, 0], wallet($pro));
        $service = booking($ref)['service_id'];
        BookingService::requestQuote($client, $service, ['details' => 'No limit is set yet']);
        setting('wallet_debt_limit', 9000);
        fails(RuleError::class, fn () => BookingService::requestQuote($client, $service, ['details' => 'Now there is a limit']), 'not taking new bookings');
        Payments::topUp($pro, '0711000001', 1000);
        $payment = Db::one('SELECT * FROM payments ORDER BY id DESC LIMIT 1');
        webhook('payment.completed', $payment['provider_reference'], 1000);
        same([0, -9000, 0], wallet($pro));
        BookingService::requestQuote($client, $service, ['details' => 'Back under the limit']);
    },
    'commission is fixed when the price is agreed' => function (): void {
        [$pro, $client, $ref] = agreed('cash');
        setting('commission_bps_new', 5000);
        BookingService::confirmDone($client, $ref, null);
        same([0, -10000, 0], wallet($pro));
    },
    'silence for 24 hours releases the money, a problem report stops that' => function (): void {
        [$pro, $client, $ref] = agreed('online');
        pay($client, $ref);
        BookingService::finish($pro, $ref, false);
        BookingService::releaseOverdue();
        same('done', booking($ref)['status'], 'too early');
        Db::update('bookings', booking($ref)['id'], ['done_at' => gmdate('Y-m-d H:i:s', time() - 86401)]);
        BookingService::reportProblem($client, $ref, 'The sink still leaks');
        BookingService::releaseOverdue();
        same('disputed', booking($ref)['status'], 'frozen');
        Db::update('bookings', booking($ref)['id'], ['status' => 'done']);
        BookingService::releaseOverdue();
        same('completed', booking($ref)['status'], 'released');
        same([0, 90000, 0], wallet($pro));
    },
    'an admin can split the money of a problem job, once' => function (): void {
        [$pro, $client, $ref] = agreed('online');
        pay($client, $ref);
        BookingService::reportProblem($client, $ref, 'Only half was finished');
        $admin = user('255714000001', 'admin');
        $id = Db::value('SELECT id FROM disputes');
        fails(RuleError::class, fn () => BookingService::resolveProblem($admin, $id, 100001, 'Too much'), 'from 0 to');
        BookingService::resolveProblem($admin, $id, 40000, 'Half the work was done');
        same([0, 54000, 0], wallet($pro), '60,000 less 10%');
        same([['refund', 40000, '255712000001']], array_map(array_values(...), Db::all('SELECT kind, amount, phone FROM payouts')));
        same('completed', booking($ref)['status']);
        fails(RuleError::class, fn () => BookingService::resolveProblem($admin, $id, 1000, 'Once more'), 'already settled');
    },
    'cancelling returns every payment to the number it came from' => function (): void {
        [$pro, $client, $ref] = agreed('online', 30);
        pay($client, $ref);
        pay($client, $ref);
        fails(RuleError::class, fn () => BookingService::cancel($client, $ref, ''), 'Report a problem');
        BookingService::cancel($pro, $ref, 'I am ill');
        same([0, 0, 0], wallet($pro));
        same([70000, 30000], array_column(Db::all('SELECT amount FROM payouts ORDER BY id'), 'amount'));
        Jobs::run();
        same(['paid', 'paid'], array_column(Db::all('SELECT status FROM payouts'), 'status'));
    },
    'an unpaid time slot is freed, and a payment that comes too late goes back' => function (): void {
        [$pro, $service] = slotSetup();
        [$one, $two] = [user('255712000001', 'client'), user('255712000002', 'client')];
        $time = array_values(Slots::free($pro['pro_id'], 60, 'Africa/Dar_es_Salaam'))[1][0];
        $ref = BookingService::bookSlot($one, $service, $time, '', 'online');
        fails(RuleError::class, fn () => BookingService::bookSlot($two, $service, $time, ''), 'no longer free');
        Payments::payBooking($one, $ref, '0712000001');
        Db::update('bookings', booking($ref)['id'], ['pay_by' => gmdate('Y-m-d H:i:s', time() - 1)]);
        Jobs::run();
        same('cancelled', booking($ref)['status']);
        BookingService::bookSlot($two, $service, $time, '');
        $payment = Db::one('SELECT * FROM payments');
        webhook('payment.completed', $payment['provider_reference'], 25000);
        same('cancelled', booking($ref)['status'], 'stays cancelled');
        same([0, 0, 0], wallet($pro));
        same(['refund', 25000], array_values(Db::one('SELECT kind, amount FROM payouts')));
    },
    'the same webhook twice, or with the wrong amount, credits nothing extra' => function (): void {
        [$pro, $client, $ref] = agreed('online');
        Payments::payBooking($client, $ref, '0712000001');
        Payments::payBooking($client, $ref, '0712000001');
        same(1, Db::value('SELECT COUNT(*) FROM payments'), 'one prompt at a time');
        $reference = Db::value('SELECT provider_reference FROM payments');
        fails(RuntimeException::class, fn () => webhook('payment.completed', $reference, 500), 'does not match');
        same([0, 0, 0], wallet($pro));
        webhook('payment.completed', $reference, 100000);
        webhook('payment.completed', $reference, 100000);
        webhook('payment.failed', $reference);
        same([100000, 0, 0], wallet($pro));
    },
    'cash-out respects the 24-hour wait, the fee and the balance' => function (): void {
        [$pro, $client, $ref] = agreed('online');
        setting('cash_out_fee', 1000);
        pay($client, $ref);
        BookingService::confirmDone($client, $ref, null);
        fails(RuleError::class, fn () => Payouts::cashOut($pro, '0711000001', 5000), 'more than you can');
        Db::update('pro_profiles', $pro['pro_id'], ['trust_level' => 'verified']);
        same([0, 90000, 90000], wallet($pro), 'verified: at once');
        fails(RuleError::class, fn () => Payouts::cashOut($pro, '0711000001', 90000), 'more than you can');
        fails(RuleError::class, fn () => Payouts::cashOut($pro, '0711000001', 100), 'at least');
        Payouts::cashOut($pro, '0711000001', 50000);
        same([0, 39000, 39000], wallet($pro));
        Jobs::run();
        same('paid', Db::value('SELECT status FROM payouts'));
        webhook('payout.reversed', Db::value('SELECT provider_reference FROM payouts'));
        webhook('payout.reversed', Db::value('SELECT provider_reference FROM payouts'));
        same([0, 90000, 90000], wallet($pro), 'money and fee back, once');
    },
    'a refund too small for the provider goes to an admin' => function (): void {
        [$pro, $client, $ref] = agreed('cash', 2);
        same(2000, pay($client, $ref)['amount']);
        BookingService::cancel($pro, $ref, '');
        Jobs::run();
        same('manual', Db::value('SELECT status FROM payouts'));
    },
    'a payment taken back by the network opens a problem' => function (): void {
        [$pro, $client, $ref] = agreed('online');
        $payment = pay($client, $ref);
        webhook('payment.reversed', $payment['provider_reference']);
        same([0, 0, 0], wallet($pro));
        same(['disputed', 1], [booking($ref)['status'], Db::value("SELECT COUNT(*) FROM disputes WHERE status = 'open'")]);
    },
    'only a client with a finished job can review, once' => function (): void {
        [$pro, $client, $ref] = agreed('cash');
        fails(RuleError::class, fn () => BookingService::review($client, $ref, 5, ''), 'has changed');
        BookingService::confirmDone($client, $ref, null);
        fails(HttpError::class, fn () => BookingService::review($pro, $ref, 5, ''));
        fails(RuleError::class, fn () => BookingService::review($client, $ref, 6, ''));
        BookingService::review($client, $ref, 5, 'Fast and tidy');
        fails(RuleError::class, fn () => BookingService::review($client, $ref, 1, ''), 'already reviewed');
    },
    'only Snippe can sign a webhook' => function (): void {
        $now = 1800000000;
        $sign = fn (int $time, string $body) => hash_hmac('sha256', "$time.$body", 'test-secret');
        same(true, SnippeGateway::signatureIsValid('{}', "$now", $sign($now, '{}'), $now + 2700), 'last retry');
        same(false, SnippeGateway::signatureIsValid('{"a":1}', "$now", $sign($now, '{}'), $now), 'changed body');
        same(false, SnippeGateway::signatureIsValid('{}', "$now", $sign($now, '{}'), $now + 3601), 'too old');
        same(false, SnippeGateway::signatureIsValid('{}', "$now", '', $now), 'unsigned');
    },
    'skills come from the pro\'s own field, and search finds them' => function (): void {
        $pro = itPro('255711000010', ['Networking']);
        fails(RuleError::class, fn () => Skills::save($pro, [skill('Roofing')]), 'own field');
        Skills::save($pro, [skill('Networking'), skill('Web systems')]);
        same(['Web systems', 'Networking'], array_column(Skills::ofPro($pro['pro_id']), 'name'));
        itPro('255711000011', ['Printers']);
        same(1, Directory::search('mtandao', '', 0, 1)['total']);
        // Changing to another field drops the old skills.
        ProfileService::saveProfile($pro, ['display_name' => 'Changed', 'headline' => 'Now a plumber', 'category_id' => category('plumber'),
            'region_id' => (string) Db::value("SELECT id FROM regions WHERE name = 'Arusha'")], null);
        same([], Skills::ofPro($pro['pro_id']));
    },
    'only a pro with every needed skill sees a job and can bid' => function (): void {
        $client = user('255722000001', 'client');
        $job = networkJob($client);
        $able = itPro('255711000010', ['Networking', 'Cabling', 'Printers']);
        $half = itPro('255711000011', ['Networking']);
        $far = itPro('255711000012', ['Networking', 'Cabling'], 'Mwanza');
        same([1, 0, 0, 1], [count(JobService::matching($able)), count(JobService::matching($half)), count(JobService::matching($far)), count(JobService::matching($far, true))]);
        fails(HttpError::class, fn () => JobService::find($half, $job));
        fails(HttpError::class, fn () => JobService::find(user('255722000002', 'client'), $job));
        fails(RuleError::class, fn () => bid($half, $job), 'needs skills');
        bid($able, $job);
        same(null, JobService::find($able, $job)['bids'], 'a pro does not see other bids');
        same(1, count(JobService::find($client, $job)['bids']));
    },
    'health and legal work is booked directly, until an admin allows bids' => function (): void {
        $client = user('255722000001', 'client');
        fails(RuleError::class, fn () => networkJob($client, ['skills' => [skill('Braces')]]), 'booked directly');
        fails(RuleError::class, fn () => networkJob($client, ['skills' => [skill('Networking'), skill('Contracts')]]), 'booked directly');
        same([], Skills::byProfession(1, true));
        same(false, isset(Skills::byProfession(7, true)['Lawyer']));
        same(true, isset(Skills::byProfession(7)['Lawyer']), 'lawyers still show skills on their page');

        $pro = itPro('255711000010', ['Networking']);
        same(false, Skills::bookedDirectly($pro['pro_id']));
        ProfileService::saveProfile($pro, ['display_name' => 'Wakili', 'headline' => 'Contracts', 'category_id' => category('lawyer'),
            'region_id' => (string) Db::value("SELECT id FROM regions WHERE name = 'Arusha'")], null);
        same(true, Skills::bookedDirectly($pro['pro_id']));
        Skills::save($pro, [skill('Contracts'), skill('Bookkeeping')]);
        same(false, Skills::bookedDirectly($pro['pro_id']), 'can still bid on bookkeeping');

        Db::run("UPDATE categories SET takes_bids = 1 WHERE slug = 'lawyer'");
        try {
            networkJob($client, ['skills' => [skill('Contracts')]]);
        } finally {
            Db::run("UPDATE categories SET takes_bids = 0 WHERE slug = 'lawyer'");
        }
    },
    'phone numbers and emails stay out of jobs and bids' => function (): void {
        $client = user('255722000001', 'client');
        foreach (['Call me on 0755 123 456 for the details.', 'Write to office@example.com for the details.'] as $text) {
            fails(RuleError::class, fn () => networkJob($client, ['details' => $text]), 'Leave out');
        }
        $job = networkJob($client, ['details' => 'My budget is 1,500,000 to 2,000,000 for 12 computers.']);
        $pro = itPro('255711000010', ['Networking', 'Cabling']);
        fails(RuleError::class, fn () => bid($pro, $job, '500,000', ['message' => 'Nipigie +255-755-123-456']), 'Leave out');
        same(false, array_key_exists('client_phone', JobService::find($pro, $job)));
    },
    'an accepted bid locks the price and runs as a normal paid booking' => function (): void {
        setting('commission_bps_new', 1000);
        $client = user('255722000001', 'client');
        $job = networkJob($client);
        $pro = itPro('255711000010', ['Networking', 'Cabling']);
        $other = itPro('255711000011', ['Networking', 'Cabling']);
        $bid = bid($pro, $job, '800,000');
        $second = bid($other, $job, '700,000');
        fails(HttpError::class, fn () => JobService::accept(user('255722000002', 'client'), $job, $bid['id'], 1, 'online'));
        $ref = JobService::accept($client, $job, $bid['id'], 1, 'online');
        same(['awaiting_payment', 800000, 1000, 'bid'], [booking($ref)['status'], booking($ref)['agreed_price'], booking($ref)['commission_bps'], booking($ref)['style']]);
        fails(RuleError::class, fn () => JobService::accept($client, $job, $second['id'], 1, 'online'), 'no longer open');
        fails(RuleError::class, fn () => bid($other, $job, '600,000'), 'no longer takes bids');
        pay($client, $ref);
        BookingService::finish($pro, $ref, false);
        BookingService::confirmDone($client, $ref, booking($ref)['completion_code']);
        same(['completed', 720000], [booking($ref)['status'], wallet($pro)[1]]);
    },
    'a changed bid cannot be accepted at the old price' => function (): void {
        $client = user('255722000001', 'client');
        $job = networkJob($client);
        $pro = itPro('255711000010', ['Networking', 'Cabling']);
        $bid = bid($pro, $job, '800,000');
        same(2, bid($pro, $job, '900,000')['version']);
        fails(RuleError::class, fn () => JobService::accept($client, $job, $bid['id'], 1, 'cash'), 'changed this bid');
        JobService::withdraw($pro, $job);
        fails(RuleError::class, fn () => JobService::accept($client, $job, $bid['id'], 2, 'cash'), 'taken back');
    },
    'if the chosen pro cancels, the job opens again for the other bids' => function (): void {
        $client = user('255722000001', 'client');
        $job = networkJob($client);
        $pro = itPro('255711000010', ['Networking', 'Cabling']);
        $other = itPro('255711000011', ['Networking', 'Cabling']);
        $bid = bid($pro, $job);
        $second = bid($other, $job);
        BookingService::cancel($pro, JobService::accept($client, $job, $bid['id'], 1, 'cash'), 'Sick');
        same(['open', 1], [JobService::find($client, $job)['status'], count(JobService::find($client, $job)['bids'])]);
        same('confirmed', booking(JobService::accept($client, $job, $second['id'], 1, 'cash'))['status']);
    },
    'bids: the limit, the closing time, and who comes first' => function (): void {
        $client = user('255722000001', 'client');
        $job = networkJob($client);
        [$a, $b, $c] = array_map(fn ($n) => itPro("25571100001$n", ['Networking', 'Cabling']), [1, 2, 3]);
        setting('max_bids_per_job', 2);
        bid($a, $job, '500,000');
        bid($b, $job, '900,000');
        fails(RuleError::class, fn () => bid($c, $job), 'all the bids');
        bid($a, $job, '510,000');
        Db::run("UPDATE pro_profiles SET trust_level = 'verified' WHERE id = ?", [$b['pro_id']]);
        same([900000, 510000], array_column(JobService::find($client, $job)['bids'], 'amount'), 'verified first, not cheapest');
        same(1, Db::value("SELECT COUNT(*) FROM notifications WHERE template = 'first_bid'"));
        Db::run('UPDATE jobs SET closes_at = ?', [gmdate('Y-m-d H:i:s', time() - 60)]);
        fails(RuleError::class, fn () => bid($a, $job, '400,000'), 'no longer takes bids');
        same([], JobService::matching($a));
    },
];

$failed = 0;
foreach ($tests as $name => $test) {
    TestDb::begin();
    try {
        $test();
        echo "ok    $name\n";
    } catch (Throwable $error) {
        $failed++;
        echo "FAIL  $name\n      {$error->getMessage()} ({$error->getFile()}:{$error->getLine()})\n";
    }
    TestDb::reset();
}
echo $failed ? "\n$failed of " . count($tests) . " failed\n" : "\nAll " . count($tests) . " passed\n";
exit($failed ? 1 : 0);

/** Code under test opens its own transactions, so tests clean up by emptying tables. */
final class TestDb
{
    public static function begin(): void
    {
        if (!str_ends_with((string) Db::value('SELECT DATABASE()'), '_test')) {
            exit("Refusing to run: the test database name must end in _test.\n");
        }
        self::reset();
    }

    public static function reset(): void
    {
        foreach (['reviews', 'disputes', 'ledger_entries', 'payouts', 'payments', 'notifications', 'quotes', 'bookings', 'bids', 'job_skills', 'jobs', 'pro_skills', 'blocked_dates', 'availability', 'portfolio_images', 'portfolio_items', 'services', 'pro_profiles', 'otp_codes', 'users'] as $table) {
            Db::run("DELETE FROM $table");
        }
        Db::run('UPDATE settings SET value = NULL');
    }
}
