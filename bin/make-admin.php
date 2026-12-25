<?php

declare(strict_types=1);

// Gives a phone number an admin account: php bin/make-admin.php "0712 345 678" "Full Name"

require dirname(__DIR__) . '/app/bootstrap.php';

use Hub\Accounts\Phone;
use Hub\Core\Db;

$phone = Phone::normalize($argv[1] ?? '');
$name = trim($argv[2] ?? '');
if ($phone === null || $name === '') {
    exit("Usage: php bin/make-admin.php \"0712 345 678\" \"Full Name\"\n");
}
if (Db::value('SELECT id FROM users WHERE phone = ?', [$phone]) !== null) {
    exit("That number already has an account. Use a separate number for the admin.\n");
}
Db::insert('users', ['country_code' => 'TZ', 'phone' => $phone, 'name' => $name, 'role' => 'admin', 'created_at' => utc_now()]);
echo "Done. Sign in with that number, then open /admin.\n";
