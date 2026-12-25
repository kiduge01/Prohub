# Professional Hub

A website where professionals show their services, prices and past work, and clients find and
book them. Starting in Tanzania. Native PHP (no framework) and MySQL.

## What works now

- Sign in with a phone number and an SMS code, as a client or a professional
- A page for each professional: profile, services with prices, photos of past work, working hours
- Search by word (English or Swahili), profession and region
- Booking a time, or asking for a price that the client accepts and that is then locked
- Skills on each professional's page, which search also uses
- Direct booking only for health and legal work. An admin can switch bidding on or off for each
  profession
- Posting a job that needs 1 to 3 skills. Only professionals who have all of them can bid. The client
  accepts one bid, the price is locked and it becomes a normal booking. Phone numbers stay hidden
  until then
- Cancelling, and SMS messages for each step
- Hub Wallet: the client pays by mobile money, the money is held, and it reaches the professional's
  wallet when the client confirms "job done" (with a 4-digit code, a tap, or the link in the SMS).
  If the client does nothing for 24 hours it is released by itself
- Deposits, cash jobs, commission, cash-out to mobile money, top-up, refunds
- Reporting a problem, which freezes only that job, and an admin page to settle it
- Reviews, only from clients whose job was completed

## What is not built yet

- **Real SMS.** Messages are written to `storage/logs/sms.log`. Sign-in works only with
  `APP_ENV=local` until a Swala SMS sender is added in `app/Notifications/`.
- **Real money has never been moved.** The Snippe connection is written from its public
  documentation and has not been tried against the live service. Test it with small amounts first.
- Subscriptions, email (Resend), Swahili screens and hosting setup.

## Payments

`PAYMENT_DRIVER` in `.env` is empty (cash bookings only), `test` (pretend payments, local only) or
`snippe` (real money). For Snippe, also set the API key and the webhook secret, and give Snippe the
address `https://your-site/webhooks/snippe`.

`php bin/worker.php` must be running. It sends SMS, sends cash-outs and refunds, cancels bookings
that were not paid in time and releases money after 24 hours.

`php bin/make-admin.php 07XXXXXXXX "Name"` makes an admin, who can then open `/admin` to settle
problems, verify professionals and set commission, prices, deposit, debt limit and cash-out fee.
An empty number means that rule is off. They are all empty until someone decides them.

## Run it on your computer

You need PHP 8.1 or newer with pdo_mysql, gd, exif, intl, mbstring, and MySQL 8. (Tested on PHP 8.3 and MySQL 8.0.)

1. Create an empty database and a user for it.
2. Copy `.env.example` to `.env` and fill in the database details.
3. `php bin/migrate.php` creates the tables.
4. `php bin/demo.php` adds made-up professionals (optional).
5. `bin/serve.sh`, then open http://localhost:8000. On Windows:
   `php -d upload_max_filesize=12M -d post_max_size=64M -S localhost:8000 -t public public/index.php`

In local mode the sign-in code is shown on the screen.

## Tests

Create a second database called `hub_test`, then:

    DB_NAME=hub_test php bin/migrate.php
    php tests/run.php

## Where things are

| Folder | What is in it |
| --- | --- |
| `public/` | The only folder the web server may show. `index.php` receives every request. |
| `app/routes.php` | Every address on the site and the code that answers it |
| `app/Accounts`, `Profiles`, `Bookings`, `Work` (posted jobs and bids), `Payments`, `Notifications`, `Admin` | One module each, holding the rules |
| `app/Core` | Database, sessions, routing, photos |
| `views/` | The screens |
| `database/migrations/` | Tables and starting data. Add a new numbered file; never edit one that has run. |

On a server, point the web root at `public/`, set `APP_ENV=production` and an `https://` `APP_URL`,
and let PHP write to `storage/` and `public/uploads/`.
