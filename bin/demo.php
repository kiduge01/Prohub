<?php

declare(strict_types=1);

// Fills a local database with made-up professionals, to try the site: php bin/demo.php

require dirname(__DIR__) . '/app/bootstrap.php';

use Hub\Core\Config;
use Hub\Core\Db;
use Hub\Work\JobService;

if (!Config::isLocal()) {
    exit("Demo data is only for APP_ENV=local.\n");
}
if (Db::value("SELECT id FROM users WHERE phone = '255700000001'") !== null) {
    exit("Demo data is already there.\n");
}

$pros = [
    ['Neema Massawe Studio', 'graphic-designer', 'Dar es Salaam', 'Kinondoni', 'Logos and packaging for small businesses', [
        ['Logo design', 'quote', 'from', 50000, null, 'Three ideas, two rounds of changes, and files for print and web.'],
        ['Poster or flyer', 'quote', 'fixed', 30000, null, 'One design, ready to print.'],
        ['Brand advice call', 'slot', 'fixed', 20000, 45, 'We look at your current brand and what to fix first.'],
    ], ['Logos', 'Packaging', 'Posters and flyers']],
    ['Juma Electrical Works', 'electrician', 'Dar es Salaam', 'Ilala', 'House wiring, repairs and solar', [
        ['Fault finding visit', 'slot', 'fixed', 25000, 60, 'I come to you, find the fault and tell you the cost to repair it.'],
        ['Full house wiring', 'quote', 'quote', null, null, 'Tell me the number of rooms and where the house is.'],
    ], ['House wiring', 'Solar', 'Fault finding']],
    ['Dr Rehema Mushi', 'dentist', 'Arusha', 'Njiro', 'General and children\'s dentist', [
        ['Check-up and cleaning', 'slot', 'fixed', 40000, 30, ''],
        ['Braces consultation', 'slot', 'fixed', 30000, 30, ''],
    ], ['Braces', 'Children']],
    ['Mama Zawadi Fashions', 'fashion-designer', 'Mwanza', 'Nyamagana', 'Kitenge dresses and wedding outfits', [
        ['Kitenge dress', 'quote', 'from', 45000, null, 'Bring your own fabric or choose from mine.'],
        ['Fitting appointment', 'slot', 'fixed', 10000, 30, ''],
    ], ['Kitenge', 'Wedding outfits']],
    ['Baraka Builders', 'builder', 'Dodoma', '', 'Family houses, from foundation to roof', [
        ['New house', 'quote', 'quote', null, null, 'Share your plan if you have one.'],
        ['Site visit', 'slot', 'fixed', 50000, 120, ''],
    ], ['New houses', 'Roofing', 'Tiling']],
    ['Kelvin Code', 'web-developer', 'Dar es Salaam', 'Ubungo', 'Websites for shops, schools and clinics', [
        ['Business website', 'quote', 'from', 350000, null, 'Up to five pages, with training so you can update it.'],
    ], ['Business websites', 'Online shops', 'Networking']],
    ['Netlink Mbezi', 'it-support', 'Dar es Salaam', 'Mbezi', 'Office networks, Wi-Fi and cameras', [
        ['Network check', 'slot', 'fixed', 40000, 90, 'I test your network and tell you what slows it down.'],
        ['CCTV installation', 'quote', 'from', 250000, null, ''],
    ], ['Networking', 'Cabling', 'CCTV and security']],
    ['Fatma IT Services', 'it-support', 'Dar es Salaam', 'Ilala', 'Computer repair and small office support', [
        ['Computer repair visit', 'slot', 'fixed', 25000, 60, ''],
    ], ['Networking', 'Cabling', 'Computer maintenance', 'Printers']],
];

Db::transaction(function () use ($pros): void {
    foreach ($pros as $i => [$name, $profession, $region, $area, $headline, $services, $skills]) {
        $category = Db::value('SELECT id FROM categories WHERE slug = ?', [$profession]);
        $user = Db::insert('users', [
            'country_code' => 'TZ', 'phone' => '25570000000' . ($i + 1), 'name' => $name, 'role' => 'pro', 'created_at' => utc_now(),
        ]);
        $pro = Db::insert('pro_profiles', [
            'user_id' => $user, 'category_id' => $category,
            'region_id' => Db::value('SELECT id FROM regions WHERE name = ?', [$region]),
            'slug' => trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-'),
            'display_name' => $name, 'headline' => $headline, 'area' => $area,
            'bio' => 'This is a made-up professional, here to try the site.',
            'published_at' => utc_now(), 'created_at' => utc_now(),
        ]);
        foreach ($services as [$title, $style, $pricing, $price, $minutes, $description]) {
            Db::insert('services', [
                'pro_id' => $pro, 'category_id' => $category, 'title' => $title, 'description' => $description,
                'booking_style' => $style, 'pricing' => $pricing, 'price' => $price, 'currency' => 'TZS',
                'duration_minutes' => $minutes, 'created_at' => utc_now(),
            ]);
        }
        foreach ($skills as $skill) {
            Db::insert('pro_skills', ['pro_id' => $pro, 'skill_id' => Db::value('SELECT id FROM skills WHERE name = ?', [$skill])]);
        }
        for ($day = 1; $day <= 6; $day++) {
            Db::insert('availability', ['pro_id' => $pro, 'weekday' => $day, 'starts' => '08:00', 'ends' => $day === 6 ? '13:00' : '17:00']);
        }
    }
});

// A posted job with two bids, sent the same way as on the site.
$person = fn (string $phone): array => Db::one(
    'SELECT u.*, c.timezone, c.currency, p.id AS pro_id FROM users u JOIN countries c ON c.code = u.country_code
     LEFT JOIN pro_profiles p ON p.user_id = u.id WHERE u.phone = ?',
    [$phone]
);
Db::insert('users', ['country_code' => 'TZ', 'phone' => '255700000020', 'name' => 'Salma Juma', 'role' => 'client', 'created_at' => utc_now()]);
$job = JobService::post($person('255700000020'), [
    'title' => 'Office network for 12 computers',
    'details' => 'We moved to a new office and need cables, a router and Wi-Fi for 12 computers. The office is one floor with four rooms.',
    'skills' => array_column(Db::all("SELECT id FROM skills WHERE name IN ('Networking', 'Cabling')"), 'id'),
    'region_id' => (string) Db::value("SELECT id FROM regions WHERE name = 'Dar es Salaam'"),
    'area' => 'Mikocheni', 'budget' => '900,000', 'open_days' => '7',
]);
JobService::bid($person('255700000007'), $job, ['amount' => '780,000', 'days' => '5', 'message' => 'I bring the cable and the router, and test every point before I leave.']);
JobService::bid($person('255700000008'), $job, ['amount' => '920,000', 'days' => '2', 'message' => 'Everything included, with one free visit after a month.']);

echo "Added " . count($pros) . " demo professionals. Sign in as the first with 0700 000 001, or as a client with 0700 000 020.\n";
