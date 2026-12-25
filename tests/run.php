<?php

declare(strict_types=1);

// Checks the booking, sign-in and profile rules against a real MySQL database.
// Uses its own database, hub_test, and empties it after every test.
// Run: DB_NAME=hub_test php bin/migrate.php && php tests/run.php

putenv('APP_ENV=local');
putenv('SMS_DRIVER=log');
putenv('DB_NAME=' . (getenv('TEST_DB_NAME') ?: 'hub_test'));
require dirname(__DIR__) . '/app/bootstrap.php';

use Hub\Accounts\OtpService;
use Hub\Accounts\Phone;
use Hub\Bookings\BookingService;
use Hub\Bookings\Slots;
use Hub\Core\Db;
use Hub\Core\HttpError;
use Hub\Core\RuleError;
use Hub\Profiles\Directory;
use Hub\Profiles\ProfileService;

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
        foreach (['notifications', 'quotes', 'bookings', 'blocked_dates', 'availability', 'portfolio_images', 'portfolio_items', 'services', 'pro_profiles', 'otp_codes', 'users'] as $table) {
            Db::run("DELETE FROM $table");
        }
        Db::run('UPDATE settings SET value = NULL');
    }
}
