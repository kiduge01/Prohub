<?php

declare(strict_types=1);

// Fills a local database with made-up professionals, to try the site: php bin/demo.php

require dirname(__DIR__) . '/app/bootstrap.php';

use Hub\Core\Config;
use Hub\Core\Db;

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
    ]],
    ['Juma Electrical Works', 'electrician', 'Dar es Salaam', 'Ilala', 'House wiring, repairs and solar', [
        ['Fault finding visit', 'slot', 'fixed', 25000, 60, 'I come to you, find the fault and tell you the cost to repair it.'],
        ['Full house wiring', 'quote', 'quote', null, null, 'Tell me the number of rooms and where the house is.'],
    ]],
    ['Dr Rehema Mushi', 'dentist', 'Arusha', 'Njiro', 'General and children\'s dentist', [
        ['Check-up and cleaning', 'slot', 'fixed', 40000, 30, ''],
        ['Braces consultation', 'slot', 'fixed', 30000, 30, ''],
    ]],
    ['Mama Zawadi Fashions', 'fashion-designer', 'Mwanza', 'Nyamagana', 'Kitenge dresses and wedding outfits', [
        ['Kitenge dress', 'quote', 'from', 45000, null, 'Bring your own fabric or choose from mine.'],
        ['Fitting appointment', 'slot', 'fixed', 10000, 30, ''],
    ]],
    ['Baraka Builders', 'builder', 'Dodoma', '', 'Family houses, from foundation to roof', [
        ['New house', 'quote', 'quote', null, null, 'Share your plan if you have one.'],
        ['Site visit', 'slot', 'fixed', 50000, 120, ''],
    ]],
    ['Kelvin Code', 'web-developer', 'Dar es Salaam', 'Ubungo', 'Websites for shops, schools and clinics', [
        ['Business website', 'quote', 'from', 350000, null, 'Up to five pages, with training so you can update it.'],
    ]],
];

Db::transaction(function () use ($pros): void {
    foreach ($pros as $i => [$name, $profession, $region, $area, $headline, $services]) {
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
        for ($day = 1; $day <= 6; $day++) {
            Db::insert('availability', ['pro_id' => $pro, 'weekday' => $day, 'starts' => '08:00', 'ends' => $day === 6 ? '13:00' : '17:00']);
        }
    }
});
echo "Added " . count($pros) . " demo professionals. Sign in as the first with 0700 000 001.\n";
