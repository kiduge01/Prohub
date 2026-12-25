<?php

declare(strict_types=1);

namespace Hub\Work;

use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\RuleError;
use Hub\Core\Session;
use Hub\Profiles\Directory;
use Hub\Profiles\Skills;

final class JobController
{
    /** Jobs the signed-in person posted. */
    public static function mine(): void
    {
        $user = Session::requireUser();
        Http::view('jobs/list', ['title' => $user['role'] === 'pro' ? t('Jobs you posted') : t('Your jobs'), 'jobs' => JobService::ofClient($user), 'side' => 'client']);
    }

    /** Open jobs the signed-in pro can bid on. */
    public static function forPro(): void
    {
        $user = Session::requireProfile();
        $anyRegion = input($_GET, 'all') === '1';
        $skills = Skills::ofPro($user['pro_id']);
        Http::view('jobs/list', [
            'title' => t('Jobs that need your skills'),
            'jobs' => $skills ? JobService::matching($user, $anyRegion) : [],
            'skills' => $skills,
            'direct' => Skills::bookedDirectly($user['pro_id']),
            'anyRegion' => $anyRegion,
            'side' => 'pro',
        ]);
    }

    public static function form(?RuleError $error = null): void
    {
        $user = Session::requireUser();
        $fields = $direct = [];
        foreach (Directory::categoryTree() as $group) {
            $fields[$group['name']] = Skills::byProfession($group['id'], true);
            $closed = array_filter($group['children'], fn ($profession) => !$profession['takes_bids']);
            // A field with no bidding at all is named once, not profession by profession.
            array_push($direct, ...(count($closed) === count($group['children']) ? [$group['name']] : array_column($closed, 'name')));
        }
        Http::view('jobs/form', [
            'title' => t('Post a job'),
            'fields' => array_filter($fields),
            'direct' => $direct,
            'chosen' => $error ? Skills::ids((array) ($_POST['skills'] ?? [])) : [],
            'max' => JobService::MAX_SKILLS,
            'regions' => Directory::regions($user['country_code']),
            'today' => local_time(utc_now(), $user['timezone'], 'Y-m-d'),
            'values' => $error ? array_filter($_POST, is_string(...)) : [],
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function post(): void
    {
        $user = Session::requireUser();
        try {
            $reference = JobService::post($user, $_POST);
        } catch (RuleError $error) {
            self::form($error);
            return;
        }
        Session::flash(t('Your job is posted. Professionals with the right skills can bid now.'));
        Http::redirect("/jobs/$reference");
    }

    public static function show(string $reference, ?RuleError $error = null): void
    {
        $user = Session::requireUser();
        $job = JobService::find($user, $reference);
        $maySeeBooking = $job['bids'] !== null || ($job['my_bid']['status'] ?? null) === 'accepted';
        Http::view('jobs/show', [
            'title' => $job['title'],
            'job' => $job,
            'menuAddress' => $job['bids'] === null ? '/pro/jobs' : '/jobs',
            'booking' => $maySeeBooking && $job['status'] === 'awarded'
                ? Db::value('SELECT reference FROM bookings WHERE job_id = ? ORDER BY id DESC LIMIT 1', [$job['id']]) : null,
            'maxDeposit' => (int) (Db::setting($user['country_code'], 'max_deposit_percent') ?? 100),
            'values' => $error ? array_filter($_POST, is_string(...)) : [],
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function bid(string $reference): void
    {
        self::act($reference, fn ($user) => JobService::bid($user, $reference, $_POST), t('Bid sent. You get an SMS if the client accepts it.'));
    }

    public static function withdraw(string $reference): void
    {
        self::act($reference, fn ($user) => JobService::withdraw($user, $reference), t('Your bid is taken back.'));
    }

    public static function cancel(string $reference): void
    {
        self::act($reference, fn ($user) => JobService::cancel($user, $reference), t('The job is taken down.'));
    }

    public static function accept(string $reference): void
    {
        $user = Session::requireUser();
        try {
            $booking = JobService::accept(
                $user,
                $reference,
                whole_number(input($_POST, 'bid_id')) ?? 0,
                whole_number(input($_POST, 'version')) ?? 0,
                input($_POST, 'pay_method')
            );
        } catch (RuleError $error) {
            self::show($reference, $error);
            return;
        }
        if (Db::value('SELECT status FROM bookings WHERE reference = ?', [$booking]) === 'awaiting_payment') {
            Http::redirect("/bookings/$booking/pay");
        }
        Session::flash(t('Bid accepted. The booking is confirmed.'));
        Http::redirect("/bookings/$booking");
    }

    private static function act(string $reference, callable $work, string $success): void
    {
        $user = Session::requireUser();
        try {
            $work($user);
        } catch (RuleError $error) {
            self::show($reference, $error);
            return;
        }
        Session::flash($success);
        Http::redirect("/jobs/$reference");
    }
}
