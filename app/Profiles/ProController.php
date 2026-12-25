<?php

declare(strict_types=1);

namespace Hub\Profiles;

use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\Images;
use Hub\Core\RuleError;
use Hub\Core\Session;

/** The pro's own pages for building their public page. */
final class ProController
{
    public static function dashboard(): void
    {
        $user = Session::requirePro();
        if ($user['pro_id'] === null) {
            Http::redirect('/pro/profile');
        }
        $counts = Db::one(
            "SELECT (SELECT COUNT(*) FROM services WHERE pro_id = p.id AND active = 1) AS services,
                (SELECT COUNT(*) FROM services WHERE pro_id = p.id AND active = 1 AND booking_style = 'slot') AS slot_services,
                (SELECT COUNT(*) FROM portfolio_items WHERE pro_id = p.id) AS works,
                (SELECT COUNT(*) FROM availability WHERE pro_id = p.id) AS open_days,
                (SELECT COUNT(*) FROM bookings WHERE pro_id = p.id AND status = 'requested') AS waiting
             FROM pro_profiles p WHERE p.id = ?",
            [$user['pro_id']]
        );
        $next = Db::all(
            "SELECT b.*, u.name AS other_name FROM bookings b JOIN users u ON u.id = b.client_id
             WHERE b.pro_id = ? AND (b.status = 'requested' OR (b.status = 'confirmed' AND (b.ends_at IS NULL OR b.ends_at >= ?)))
             ORDER BY b.status = 'requested' DESC, b.starts_at IS NULL, b.starts_at LIMIT 6",
            [$user['pro_id'], utc_now()]
        );
        Http::view('pro/dashboard', ['title' => t('Your page'), 'pro' => self::profile($user), 'counts' => $counts, 'next' => $next]);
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
        $user = self::requireProfile();
        Http::view('pro/services', ['title' => t('Services'), 'services' => Directory::services($user['pro_id'])]);
    }

    public static function serviceForm(string $id = 'new', ?RuleError $error = null): void
    {
        $user = self::requireProfile();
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
        $user = self::requireProfile();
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
        ProfileService::removeService(self::requireProfile(), (int) $id);
        Session::flash(t('Service removed.'));
        Http::redirect('/pro/services');
    }

    public static function portfolio(?RuleError $error = null): void
    {
        $user = self::requireProfile();
        Http::view('pro/portfolio', [
            'title' => t('Past work'),
            'items' => Directory::portfolio($user['pro_id']),
            'values' => $error ? self::typed() : [],
            'error' => $error?->getMessage(),
        ], $error ? 422 : 200);
    }

    public static function addPortfolioItem(): void
    {
        $user = self::requireProfile();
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
        ProfileService::removePortfolioItem(self::requireProfile(), (int) $id);
        Session::flash(t('Work removed.'));
        Http::redirect('/pro/portfolio');
    }

    public static function hours(): void
    {
        $user = self::requireProfile();
        Http::view('pro/hours', [
            'title' => t('Working hours'),
            'hours' => array_column(Db::all('SELECT * FROM availability WHERE pro_id = ?', [$user['pro_id']]), null, 'weekday'),
            'blocked' => array_column(Db::all('SELECT day FROM blocked_dates WHERE pro_id = ? AND day >= ? ORDER BY day', [$user['pro_id'], gmdate('Y-m-d')]), 'day'),
        ]);
    }

    public static function saveHours(): void
    {
        $user = self::requireProfile();
        self::attempt(fn () => ProfileService::saveHours($user, $_POST), t('Working hours saved.'));
        Http::redirect('/pro/hours');
    }

    public static function blockDate(): void
    {
        $user = self::requireProfile();
        self::attempt(fn () => ProfileService::blockDate($user, input($_POST, 'day')), t('Day off added.'));
        Http::redirect('/pro/hours');
    }

    public static function unblockDate(): void
    {
        $user = self::requireProfile();
        Db::run('DELETE FROM blocked_dates WHERE pro_id = ? AND day = ?', [$user['pro_id'], input($_POST, 'day')]);
        Session::flash(t('Day off removed.'));
        Http::redirect('/pro/hours');
    }

    public static function publish(): void
    {
        $user = self::requireProfile();
        self::attempt(fn () => ProfileService::publish($user), t('Your page is published. Clients can find you now.'));
        Http::redirect('/pro');
    }

    public static function unpublish(): void
    {
        $user = self::requireProfile();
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

    private static function requireProfile(): array
    {
        $user = Session::requirePro();
        if ($user['pro_id'] === null) {
            Http::redirect('/pro/profile');
        }
        return $user;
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
