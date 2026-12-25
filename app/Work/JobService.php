<?php

declare(strict_types=1);

namespace Hub\Work;

use Hub\Bookings\BookingService;
use Hub\Core\Db;
use Hub\Core\HttpError;
use Hub\Core\RuleError;
use Hub\Notifications\Notifier;
use Hub\Payments\Ledger;
use Hub\Profiles\ProfileService;
use Hub\Profiles\Skills;

/**
 * A client posts work, professionals with the right skills bid, and the client accepts one bid.
 * The accepted bid becomes a normal booking, so payment, "job done" and problems work as always.
 * Anything that changes a job or its bids locks the job first.
 */
final class JobService
{
    public const MAX_SKILLS = 3;
    public const OPEN_DAYS = [3, 7, 14];
    private const MAX_OPEN_JOBS = 5;

    /** Returns the job reference. */
    public static function post(array $client, array $form): string
    {
        $title = input($form, 'title');
        $details = input($form, 'details');
        $area = input($form, 'area');
        $date = input($form, 'preferred_date');
        $days = whole_number(input($form, 'open_days'));
        $skills = Skills::ids((array) ($form['skills'] ?? []));
        self::length($title, 5, 100, t('Say what you need done, in up to 100 characters.'));
        self::length($details, 20, 3000, t('Describe the job in a few sentences, up to 3,000 characters.'));
        self::length($area, 0, 80, t('Keep the area under 80 characters.'));
        self::noContacts($title . "\n" . $details . "\n" . $area);
        if (!in_array($days, self::OPEN_DAYS, true)) {
            throw new RuleError(t('Choose how long professionals can bid.'));
        }
        if ($skills === [] || count($skills) > self::MAX_SKILLS) {
            throw new RuleError(t('Choose from 1 to {max} skills this job needs.', ['max' => self::MAX_SKILLS]));
        }
        $marks = implode(',', array_fill(0, count($skills), '?'));
        $takesBids = array_column(Db::all("SELECT c.takes_bids FROM skills s JOIN categories c ON c.id = s.category_id WHERE s.id IN ($marks)", $skills), 'takes_bids');
        if (count($takesBids) !== count($skills)) {
            throw new RuleError(t('Choose the skills from the list.'));
        }
        if (in_array(0, $takesBids, true)) {
            throw new RuleError(t('This kind of work is booked directly, not by bids. Find a professional and book them.'));
        }
        $region = Db::value('SELECT id FROM regions WHERE id = ? AND country_code = ?', [input($form, 'region_id'), $client['country_code']])
            ?? throw new RuleError(t('Choose the region where the work is.'));
        $budget = null;
        if (input($form, 'budget') !== '') {
            $budget = whole_number(input($form, 'budget'));
            ProfileService::checkAmount($client['country_code'], $client['currency'], $budget);
        }
        if ($date !== '') {
            $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$day || $day->format('Y-m-d') !== $date || $date < local_time(utc_now(), $client['timezone'], 'Y-m-d')) {
                throw new RuleError(t('Choose a date from today onwards.'));
            }
        }

        return Db::transaction(function () use ($client, $title, $details, $area, $date, $days, $skills, $region, $budget): string {
            // Lock the client, so the limit on open jobs holds.
            Db::run('SELECT id FROM users WHERE id = ? FOR UPDATE', [$client['id']]);
            $open = Db::value("SELECT COUNT(*) FROM jobs WHERE client_id = ? AND status = 'open' AND closes_at > ?", [$client['id'], utc_now()]);
            if ($open >= self::MAX_OPEN_JOBS) {
                throw new RuleError(t('You already have {max} open jobs. Choose someone or cancel one before you post another.', ['max' => self::MAX_OPEN_JOBS]));
            }
            $reference = new_reference('jobs');
            $id = Db::insert('jobs', [
                'reference' => $reference, 'client_id' => $client['id'], 'region_id' => $region, 'title' => $title, 'details' => $details,
                'area' => $area, 'budget' => $budget, 'currency' => $client['currency'], 'preferred_date' => $date ?: null,
                'closes_at' => gmdate('Y-m-d H:i:s', time() + $days * 86400), 'created_at' => utc_now(),
            ]);
            foreach ($skills as $skill) {
                Db::insert('job_skills', ['job_id' => $id, 'skill_id' => $skill]);
            }
            return $reference;
        });
    }

    public static function cancel(array $client, string $reference): void
    {
        Db::transaction(function () use ($client, $reference): void {
            $job = self::locked($reference);
            if ($job['client_id'] !== $client['id']) {
                throw new HttpError(404);
            }
            if ($job['status'] !== 'open') {
                throw new RuleError(t('This job is no longer open.'));
            }
            Db::update('jobs', $job['id'], ['status' => 'cancelled']);
        });
    }

    /** Sends a bid, or changes the one this pro already sent. */
    public static function bid(array $user, string $reference, array $form): void
    {
        $amount = whole_number(input($form, 'amount'));
        $days = whole_number(input($form, 'days'));
        $deposit = whole_number(input($form, 'deposit_percent') ?: '0');
        $message = input($form, 'message');
        self::length($message, 10, 2000, t('Say how you will do the job, in 10 to 2,000 characters.'));
        self::noContacts($message);
        if ($days === null || $days < 1 || $days > 365) {
            throw new RuleError(t('Enter how many days you need, from 1 to 365.'));
        }
        ProfileService::checkDeposit($user['country_code'], $deposit);

        Db::transaction(function () use ($user, $reference, $amount, $days, $deposit, $message): void {
            $job = self::locked($reference);
            self::checkCanBid($user, $job);
            ProfileService::checkAmount($user['country_code'], $job['currency'], $amount);
            $bid = [
                'amount' => $amount, 'currency' => $job['currency'], 'days' => $days, 'deposit_percent' => $deposit,
                'message' => $message, 'status' => 'sent', 'updated_at' => utc_now(),
            ];
            $mine = self::bidOf($job['id'], $user['pro_id']);
            if ($mine === null || $mine['status'] !== 'sent') {
                $count = Db::value("SELECT COUNT(*) FROM bids WHERE job_id = ? AND status = 'sent'", [$job['id']]);
                $max = Db::setting($user['country_code'], 'max_bids_per_job');
                if ($max !== null && $count >= (int) $max) {
                    throw new RuleError(t('This job already has all the bids it can take.'));
                }
            }
            if ($mine !== null) {
                Db::update('bids', $mine['id'], $bid + ['version' => $mine['version'] + 1]);
                return;
            }
            // One SMS for the first bid only. Every bid shows on the job's page.
            if (Db::value('SELECT id FROM bids WHERE job_id = ? LIMIT 1', [$job['id']]) === null) {
                Notifier::queueSms($job['client_id'], 'first_bid', t(
                    'Your job "{title}" has its first bid. Sign in to see who wants it. Ref {ref}.',
                    ['title' => $job['title'], 'ref' => $job['reference']]
                ));
            }
            Db::insert('bids', $bid + ['job_id' => $job['id'], 'pro_id' => $user['pro_id'], 'created_at' => utc_now()]);
        });
    }

    public static function withdraw(array $user, string $reference): void
    {
        Db::transaction(function () use ($user, $reference): void {
            $job = self::locked($reference);
            $mine = $user['pro_id'] === null ? null : self::bidOf($job['id'], $user['pro_id']);
            if ($job['status'] !== 'open' || $mine === null || $mine['status'] !== 'sent') {
                throw new RuleError(t('There is no open bid of yours on this job.'));
            }
            Db::update('bids', $mine['id'], ['status' => 'withdrawn', 'updated_at' => utc_now()]);
        });
    }

    /**
     * Locks the price and makes the booking. Returns the booking reference. $version is the
     * version of the bid the client was looking at.
     */
    public static function accept(array $client, string $reference, int $bidId, int $version, string $method): string
    {
        return Db::transaction(function () use ($client, $reference, $bidId, $version, $method): string {
            $job = self::locked($reference);
            if ($job['client_id'] !== $client['id']) {
                throw new HttpError(404);
            }
            if ($job['status'] !== 'open') {
                throw new RuleError(t('This job is no longer open.'));
            }
            $bid = Db::one("SELECT * FROM bids WHERE id = ? AND job_id = ? AND status = 'sent'", [$bidId, $job['id']])
                ?? throw new RuleError(t('This bid was taken back. Choose another one.'));
            if ($bid['version'] !== $version) {
                throw new RuleError(t('The professional changed this bid. Check it again before you accept.'));
            }
            $pro = Db::one('SELECT display_name, published_at FROM pro_profiles WHERE id = ?', [$bid['pro_id']]);
            if ($pro['published_at'] === null || Ledger::overDebtLimit($bid['pro_id'], $client['country_code'])) {
                throw new RuleError(t('{name} is not taking new bookings right now.', ['name' => $pro['display_name']]));
            }
            Db::update('bids', $bid['id'], ['status' => 'accepted', 'updated_at' => utc_now()]);
            Db::update('jobs', $job['id'], ['status' => 'awarded']);
            return BookingService::bookBid($client, $job, $bid, $method);
        });
    }

    /** The chosen pro or the client dropped out before the work was done, so other bids can be chosen again. */
    public static function reopen(int $jobId): void
    {
        Db::run('SELECT id FROM jobs WHERE id = ? FOR UPDATE', [$jobId]);
        Db::run("UPDATE jobs SET status = 'open' WHERE id = ? AND status = 'awarded'", [$jobId]);
        Db::run("UPDATE bids SET status = 'withdrawn', updated_at = ? WHERE job_id = ? AND status = 'accepted'", [utc_now(), $jobId]);
    }

    /** Open jobs a pro has every needed skill for, newest first, without what others bid. */
    public static function matching(array $user, bool $anyRegion = false): array
    {
        return self::withSkills(Db::all(
            "SELECT j.*, r.name AS region, b.amount AS my_amount, b.status AS my_status,
                (SELECT COUNT(*) FROM bids x WHERE x.job_id = j.id AND x.status = 'sent') AS bids
             FROM jobs j
             JOIN regions r ON r.id = j.region_id
             JOIN pro_profiles p ON p.id = ?
             LEFT JOIN bids b ON b.job_id = j.id AND b.pro_id = p.id
             WHERE j.status = 'open' AND j.closes_at > ? AND j.client_id <> p.user_id AND (? OR j.region_id = p.region_id)
                AND NOT EXISTS (SELECT 1 FROM job_skills js WHERE js.job_id = j.id
                    AND js.skill_id NOT IN (SELECT ps.skill_id FROM pro_skills ps WHERE ps.pro_id = p.id))
             ORDER BY j.id DESC LIMIT 50",
            [$user['pro_id'], utc_now(), (int) $anyRegion]
        ));
    }

    public static function ofClient(array $client): array
    {
        return self::withSkills(Db::all(
            "SELECT j.*, r.name AS region, (SELECT COUNT(*) FROM bids x WHERE x.job_id = j.id AND x.status = 'sent') AS bids
             FROM jobs j JOIN regions r ON r.id = j.region_id WHERE j.client_id = ? ORDER BY j.id DESC LIMIT 50",
            [$client['id']]
        ));
    }

    /**
     * A job as one person may see it. Its client gets every bid. A pro who can bid, or has bid, gets
     * only their own bid and never sees the client's phone number. Anyone else gets "not found".
     */
    public static function find(array $user, string $reference): array
    {
        $job = self::byReference($reference);
        if ($job['client_id'] === $user['id']) {
            return $job + ['bids' => self::bids($job['id']), 'my_bid' => null];
        }
        $mine = $user['pro_id'] === null ? null : self::bidOf($job['id'], $user['pro_id']);
        $visible = $user['pro_id'] !== null && self::hasSkills($user['pro_id'], $job['id']) && $job['status'] === 'open';
        if ($mine === null && !$visible) {
            throw new HttpError(404);
        }
        return $job + ['bids' => null, 'my_bid' => $mine];
    }

    /**
     * Verified professionals first, then the best reviewed, then the most jobs done. Price is shown
     * but does not decide the order, so the cheapest bid does not always win.
     */
    private static function bids(int $jobId): array
    {
        return Db::all(
            "SELECT b.*, p.display_name, p.slug, p.photo, p.trust_level,
                (SELECT COUNT(*) FROM bookings k WHERE k.pro_id = p.id AND k.status = 'completed') AS jobs_done,
                (SELECT ROUND(AVG(rv.stars), 1) FROM reviews rv JOIN bookings k ON k.id = rv.booking_id WHERE k.pro_id = p.id) AS stars
             FROM bids b JOIN pro_profiles p ON p.id = b.pro_id
             WHERE b.job_id = ? AND b.status <> 'withdrawn'
             ORDER BY p.trust_level = 'verified' DESC, stars DESC, jobs_done DESC, b.id",
            [$jobId]
        );
    }

    private static function checkCanBid(array $user, array $job): void
    {
        if ($user['pro_id'] === null || Db::value('SELECT published_at FROM pro_profiles WHERE id = ?', [$user['pro_id']]) === null) {
            throw new RuleError(t('Publish your page first, so the client can see who is bidding.'));
        }
        if ($job['client_id'] === $user['id']) {
            throw new RuleError(t('This is your own job, so you cannot bid on it.'));
        }
        if ($job['status'] !== 'open' || $job['closes_at'] <= utc_now()) {
            throw new RuleError(t('This job no longer takes bids.'));
        }
        if (!self::hasSkills($user['pro_id'], $job['id'])) {
            throw new RuleError(t('This job needs skills that are not on your page. Add them only if you can do the work.'));
        }
        if (Ledger::overDebtLimit($user['pro_id'], $user['country_code'])) {
            throw new RuleError(t('Top up your wallet to pay the commission you owe. Then you can bid again.'));
        }
    }

    private static function hasSkills(int $proId, int $jobId): bool
    {
        return Db::value(
            'SELECT js.skill_id FROM job_skills js LEFT JOIN pro_skills ps ON ps.skill_id = js.skill_id AND ps.pro_id = ?
             WHERE js.job_id = ? AND ps.pro_id IS NULL LIMIT 1',
            [$proId, $jobId]
        ) === null;
    }

    private static function bidOf(int $jobId, int $proId): ?array
    {
        return Db::one('SELECT * FROM bids WHERE job_id = ? AND pro_id = ?', [$jobId, $proId]);
    }

    private static function locked(string $reference): array
    {
        Db::run('SELECT id FROM jobs WHERE reference = ? FOR UPDATE', [$reference]);
        return self::byReference($reference);
    }

    private static function byReference(string $reference): array
    {
        $job = Db::one('SELECT j.*, r.name AS region FROM jobs j JOIN regions r ON r.id = j.region_id WHERE j.reference = ?', [$reference])
            ?? throw new HttpError(404);
        return self::withSkills([$job])[0];
    }

    public static function statusLabel(array $job): string
    {
        return match (true) {
            $job['status'] === 'awarded' => t('Booked'),
            $job['status'] === 'cancelled' => t('Taken down'),
            $job['closes_at'] <= utc_now() => t('Bidding closed'),
            default => t('Open for bids'),
        };
    }

    /** Adds the names of the needed skills to each job, with one query for all of them. */
    private static function withSkills(array $jobs): array
    {
        if ($jobs === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($jobs), '?'));
        $names = [];
        foreach (Db::all("SELECT js.job_id, s.name FROM job_skills js JOIN skills s ON s.id = js.skill_id WHERE js.job_id IN ($marks) ORDER BY s.id", array_column($jobs, 'id')) as $row) {
            $names[$row['job_id']][] = $row['name'];
        }
        return array_map(fn (array $job) => $job + ['skills' => $names[$job['id']] ?? []], $jobs);
    }

    /** Phone numbers and emails stay out until a bid is accepted. Both people then see them on the booking. */
    private static function noContacts(string $text): void
    {
        if (preg_match('/(?:\d[\s.\-()]*){9,}|[^\s@]+@[^\s@]+\.[^\s@]+/', $text)) {
            throw new RuleError(t('Leave out phone numbers and emails. You both see them once a bid is accepted.'));
        }
    }

    private static function length(string $value, int $min, int $max, string $message): void
    {
        if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
            throw new RuleError($message);
        }
    }
}
