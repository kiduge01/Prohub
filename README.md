# Professional Hub

A website where professionals show their services, prices and past work, and clients find and
book them. Starting in Tanzania. Native PHP (no framework) and MySQL.

## What works now

- Sign in with a phone number and an SMS code, as a client or a professional
- A page for each professional: profile, services with prices, photos of past work, working hours
- Search by word (English or Swahili), profession and region
- Booking a time, or asking for a price that the client accepts and that is then locked
- Cancelling, and SMS messages for each step

## What is not built yet

- **Real SMS.** Messages are written to `storage/logs/sms.log`. Sign-in works only with
  `APP_ENV=local` until a Swala SMS sender is added in `app/Notifications/`.
- **Payments and the Hub Wallet** (Snippe), "job done" codes, reviews, subscriptions and the admin
  pages. Their tables exist; every booking is a cash booking for now.
- **Email** (Resend), Swahili screens and hosting setup.

Commission, minimum price, maximum deposit, wallet debt limit and cash-out fee are empty in the
`settings` table because they are not decided. An empty value means that rule is off.

## Run it on your computer

You need PHP 8.1 or newer with pdo_mysql, gd, exif, intl, mbstring, and MySQL 8. (Tested on PHP 8.3 and MySQL 8.0.)

1. Create an empty database and a user for it.
2. Copy `.env.example` to `.env` and fill in the database details.
3. `php bin/migrate.php` creates the tables.
4. `php bin/demo.php` adds made-up professionals (optional).
5. `bin/serve.sh`, then open http://localhost:8000. On Windows:
   `php -d upload_max_filesize=12M -d post_max_size=64M -S localhost:8000 -t public public/index.php`

In local mode the sign-in code is shown on the screen. `php bin/worker.php` sends queued messages.

## Tests

Create a second database called `hub_test`, then:

    DB_NAME=hub_test php bin/migrate.php
    php tests/run.php

## Where things are

| Folder | What is in it |
| --- | --- |
| `public/` | The only folder the web server may show. `index.php` receives every request. |
| `app/routes.php` | Every address on the site and the code that answers it |
| `app/Accounts`, `Profiles`, `Bookings`, `Notifications` | One module each, holding the rules |
| `app/Core` | Database, sessions, routing, photos |
| `views/` | The screens |
| `database/migrations/` | Tables and starting data. Add a new numbered file; never edit one that has run. |

On a server, point the web root at `public/`, set `APP_ENV=production` and an `https://` `APP_URL`,
and let PHP write to `storage/` and `public/uploads/`.
