<?php

declare(strict_types=1);

namespace Hub\Profiles;

use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\Images;
use Hub\Core\RuleError;
use Hub\Core\Session;
use Hub\Payments\Ledger;
use Hub\Work\JobService;

/** The pro's own pages for building their public page. */
final class ProController
{
    public static function dashboard(): void
    {
        $user = Session::requireProfile();
        $counts = Db::one(
            "SELECT (SELECT COUNT(*) FROM services WHERE pro_id = p.id AND active = 1) AS services,
                (SELECT COUNT(*) FROM services WHERE pro_id = p.id AND active = 1 AND booking_style = 'slot') AS slot_services,
                (SELECT COUNT(*) FROM portfolio_items WHERE pro_id = p.id) AS works,
                (SELECT COUNT(*) FROM availability WHERE pro_id = p.id) AS open_days,
                (SELECT COUNT(*) FROM pro_skills WHERE pro_id = p.id) AS skills,
                (SELECT COUNT(*) FROM bookings WHERE pro_id = p.id AND status = 'requested') AS waiting
             FROM pro_profiles p WHERE p.id = ?",
            [$user['pro_id']]
        );
        $counts['stars'] = Db::value('SELECT ROUND(AVG(r.stars), 1) FROM reviews r JOIN bookings b ON b.id = r.booking_id WHERE b.pro_id = ?', [$user['pro_id']]);
        [$counts['this_month'], $months] = self::completedByMonth($user);
        $next = Db::all(
            "SELECT b.*, u.name AS other_name FROM bookings b JOIN users u ON u.id = b.client_id
             WHERE b.pro_id = ? AND (b.status = 'requested' OR (b.status = 'confirmed' AND (b.ends_at IS NULL OR b.ends_at >= ?)))
             ORDER BY b.status = 'requested' DESC, b.starts_at IS NULL, b.starts_at LIMIT 6",
            [$user['pro_id'], utc_now()]
        );
        Http::view('pro/dashboard', [
            'title' => t('Overview'),
            'pro' => self::profile($user),
            'counts' => $counts,
            'direct' => Skills::bookedDirectly($user['pro_id']),
            'balances' => Ledger::balances($user['pro_id']),
            'months' => $months,
            'jobs' => $counts['skills'] ? count(array_filter(JobService::matching($user), fn (array $job) => $job['my_status'] !== 'sent')) : 0,
            'next' => $next,
        ]);
    }

    /**
     * How many jobs were completed this month, and the price of completed jobs for each of the last six
     * months by how the client chose to pay. The months are empty if there were no jobs in them.
     */
    private static function completedByMonth(array $user): array
    {
        $now = new \DateTimeImmutable('first day of this month', new \DateTimeZone($user['timezone']));
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[$now->modify("-$i months")->format('Y-m')] = ['online' => 0, 'cash' => 0];
        }
        $jobs = array_fill_keys(array_keys($months), 0);
        $rows = Db::all(
            "SELECT completed_at, agreed_price, pay_method FROM bookings WHERE pro_id = ? AND status = 'completed' AND completed_at >= ?",
            [$user['pro_id'], gmdate('Y-m-d H:i:s', strtotime('-7 months'))]
        );
        foreach ($rows as $row) {
            $month = local_time($row['completed_at'], $user['timezone'], 'Y-m');
            if (isset($months[$month])) {
                $months[$month][$row['pay_method']] += $row['agreed_price'];
                $jobs[$month]++;
            }
        }
        return [$jobs[$now->format('Y-m')], array_sum($jobs) ? $months : []];
    }

    public static function skills(?RuleError $error = null): void
    {
        $user = Session::requireProfile();
        $field = Db::value('SELECT c.parent_id FROM pro_profiles p JOIN categories c ON c.id = p.category_id WHERE p.id = ?', [$user['pro_id']]);
        Http::view('pro/skills', [
            'title' => t('Skills'),
            'lists' => Skills::byProfession($field),
            'direct' => Skills::bookedDirectly($user['pro_id']),
            'chosen' => $error ? Skills::ids((array) ($_POST['skills'] ?? [])) : array_column(Skills::ofPro($user['pro_id']), 'id'),
            'max' => Skills::MAX_PER_PRO,
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function saveSkills(): void
    {
        $user = Session::requireProfile();
        try {
            Skills::save($user, (array) ($_POST['skills'] ?? []));
        } catch (RuleError $error) {
            self::skills($error);
            return;
        }
        Session::flash(Skills::bookedDirectly($user['pro_id'])
            ? t('Skills saved. Clients see them on your page and find you by them.')
            : t('Skills saved. Posted jobs that need them show under Jobs.'));
        Http::redirect('/pro/skills');
    }

    public static function profileForm(?RuleError $error = null): void
    {
        $user = Session::requirePro();
        $saved = self::profile($user) ?? ['display_name' => $user['name']];
        Http::view('pro/profile', [
            'title' => t('Your profile'),
            'values' => $error ? array_replace($saved, self::typed()) : $saved,
            'tree' => Directory::categoryTree(),
            'regions' => Directory::regions($user['country_code']),
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function saveProfile(): void
    {
        $user = Session::requirePro();
        try {
            ProfileService::saveProfile($user, $_POST, Images::uploaded('photo')[0] ?? null);
        } catch (RuleError $error) {
            self::profileForm($error);
            return;
        }
        Session::flash(t('Profile saved.'));
        Http::redirect($user['pro_id'] === null ? '/pro/services/new' : '/pro');
    }

    public static function services(): void
    {
        $user = Session::requireProfile();
        Http::view('pro/services', ['title' => t('Services'), 'services' => Directory::services($user['pro_id'])]);
    }

    public static function serviceForm(string $id = 'new', ?RuleError $error = null): void
    {
        $user = Session::requireProfile();
        $saved = $id === 'new'
            ? ['category_id' => Db::value('SELECT category_id FROM pro_profiles WHERE id = ?', [$user['pro_id']])]
            : ProfileService::ownService($user, (int) $id);
        Http::view('pro/service-form', [
            'title' => $id === 'new' ? t('Add a service') : t('Edit service'),
            'id' => $id,
            'values' => $error ? array_replace($saved, self::typed()) : $saved,
            'tree' => Directory::categoryTree(),
            'maxDeposit' => (int) (Db::setting($user['country_code'], 'max_deposit_percent') ?? 100),
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function saveService(string $id): void
    {
        $user = Session::requireProfile();
        try {
            ProfileService::saveService($user, $id === 'new' ? null : (int) $id, $_POST);
        } catch (RuleError $error) {
            self::serviceForm($id, $error);
            return;
        }
        Session::flash(t('Service saved.'));
        Http::redirect('/pro/services');
    }

    public static function removeService(string $id): void
    {
        ProfileService::removeService(Session::requireProfile(), (int) $id);
        Session::flash(t('Service removed.'));
        Http::redirect('/pro/services');
    }

    public static function portfolio(?RuleError $error = null): void
    {
        $user = Session::requireProfile();
        Http::view('pro/portfolio', [
            'title' => t('Past work'),
            'items' => Directory::portfolio($user['pro_id']),
            'values' => $error ? self::typed() : [],
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function addPortfolioItem(): void
    {
        $user = Session::requireProfile();
        try {
            ProfileService::addPortfolioItem($user, $_POST, Images::uploaded('photos'));
        } catch (RuleError $error) {
            self::portfolio($error);
            return;
        }
        Session::flash(t('Work added.'));
        Http::redirect('/pro/portfolio');
    }

    public static function removePortfolioItem(string $id): void
    {
        ProfileService::removePortfolioItem(Session::requireProfile(), (int) $id);
        Session::flash(t('Work removed.'));
        Http::redirect('/pro/portfolio');
    }

    public static function hours(): void
    {
        $user = Session::requireProfile();
        Http::view('pro/hours', [
            'title' => t('Working hours'),
            'hours' => array_column(Db::all('SELECT * FROM availability WHERE pro_id = ?', [$user['pro_id']]), null, 'weekday'),
            'blocked' => array_column(Db::all('SELECT day FROM blocked_dates WHERE pro_id = ? AND day >= ? ORDER BY day', [$user['pro_id'], gmdate('Y-m-d')]), 'day'),
        ]);
    }

    public static function saveHours(): void
    {
        $user = Session::requireProfile();
        self::attempt(fn () => ProfileService::saveHours($user, $_POST), t('Working hours saved.'));
        Http::redirect('/pro/hours');
    }

    public static function blockDate(): void
    {
        $user = Session::requireProfile();
        self::attempt(fn () => ProfileService::blockDate($user, input($_POST, 'day')), t('Day off added.'));
        Http::redirect('/pro/hours');
    }

    public static function unblockDate(): void
    {
        $user = Session::requireProfile();
        Db::run('DELETE FROM blocked_dates WHERE pro_id = ? AND day = ?', [$user['pro_id'], input($_POST, 'day')]);
        Session::flash(t('Day off removed.'));
        Http::redirect('/pro/hours');
    }

    public static function publish(): void
    {
        $user = Session::requireProfile();
        self::attempt(fn () => ProfileService::publish($user), t('Your page is published. Clients can find you now.'));
        Http::redirect('/pro');
    }

    public static function unpublish(): void
    {
        $user = Session::requireProfile();
        Db::update('pro_profiles', $user['pro_id'], ['published_at' => null]);
        Session::flash(t('Your page is hidden. Bookings you already have are not affected.'));
        Http::redirect('/pro');
    }

    private static function attempt(callable $work, string $success): void
    {
        try {
            $work();
            Session::flash($success);
        } catch (RuleError $error) {
            Session::flash($error->getMessage(), 'error');
        }
    }

    private static function profile(array $user): ?array
    {
        return $user['pro_id'] === null ? null : Db::one('SELECT * FROM pro_profiles WHERE id = ?', [$user['pro_id']]);
    }

    /** What the person typed, to fill the form again after an error. */
    private static function typed(): array
    {
        return array_filter($_POST, is_string(...));
    }
}
