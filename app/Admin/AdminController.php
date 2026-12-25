<?php

declare(strict_types=1);

namespace Hub\Admin;

use Hub\Bookings\BookingService;
use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\RuleError;
use Hub\Core\Session;
use Hub\Payments\Payouts;
use Hub\Profiles\Directory;

final class AdminController
{
    /** The numbers an admin can set. An empty box switches the rule off. */
    public static function settingFields(): array
    {
        return [
            'commission_bps_new' => ['percent', t('Commission for new professionals, %')],
            'commission_bps_verified' => ['percent', t('Commission for verified professionals, %')],
            'cash_out_fee' => ['whole', t('Cash-out fee, TZS')],
            'wallet_debt_limit' => ['whole', t('Wallet debt limit, TZS')],
            'min_booking_amount' => ['whole', t('Lowest price allowed, TZS')],
            'max_booking_amount' => ['whole', t('Highest price allowed, TZS')],
            'max_deposit_percent' => ['whole', t('Highest deposit, %')],
            'max_bids_per_job' => ['whole', t('Most bids on one job')],
        ];
    }

    public static function home(): void
    {
        $admin = Session::requireAdmin();
        Http::view('admin/home', [
            'title' => t('Admin'),
            'problems' => Db::all(
                "SELECT d.*, b.reference, b.service_title, b.agreed_price, b.currency, b.pay_method, cu.name AS client, cu.phone AS client_phone,
                    p.display_name AS pro, pu.phone AS pro_phone, o.name AS opener,
                    (SELECT COALESCE(SUM(amount), 0) FROM ledger_entries l WHERE l.booking_id = b.id AND l.pot = 'held') AS held
                 FROM disputes d JOIN bookings b ON b.id = d.booking_id JOIN users cu ON cu.id = b.client_id
                 JOIN pro_profiles p ON p.id = b.pro_id JOIN users pu ON pu.id = p.user_id LEFT JOIN users o ON o.id = d.opened_by
                 WHERE d.status = 'open' ORDER BY d.id"
            ),
            'manual' => Db::all("SELECT o.*, u.name, b.reference FROM payouts o JOIN users u ON u.id = o.user_id LEFT JOIN bookings b ON b.id = o.booking_id WHERE o.status = 'manual' ORDER BY o.id"),
            'pros' => Db::all(
                'SELECT p.id, p.slug, p.display_name, p.trust_level, c.name AS category, u.phone,
                    (SELECT COUNT(*) FROM bookings b WHERE b.pro_id = p.id AND b.status = \'completed\') AS jobs
                 FROM pro_profiles p JOIN categories c ON c.id = p.category_id JOIN users u ON u.id = p.user_id
                 WHERE p.published_at IS NOT NULL ORDER BY p.trust_level, p.id DESC LIMIT 100'
            ),
            'settings' => array_column(Db::all('SELECT name, value FROM settings WHERE country_code = ?', [$admin['country_code']]), 'value', 'name'),
            'fields' => self::settingFields(),
            'tree' => Directory::categoryTree(),
        ]);
    }

    public static function resolve(string $id): void
    {
        $admin = Session::requireAdmin();
        self::attempt(
            fn () => BookingService::resolveProblem($admin, (int) $id, whole_number(input($_POST, 'refund')), input($_POST, 'note')),
            t('Settled. Both people get an SMS.')
        );
    }

    /** Manual payouts: the admin sent the money outside the system and records it here. */
    public static function payoutPaid(string $id): void
    {
        Session::requireAdmin();
        if (Db::value('SELECT status FROM payouts WHERE id = ?', [(int) $id]) === 'manual') {
            self::attempt(fn () => Payouts::markPaid((int) $id), t('Marked as sent.'));
        }
        Http::redirect('/admin');
    }

    public static function setTrust(string $id): void
    {
        Session::requireAdmin();
        $level = input($_POST, 'level') === 'verified' ? 'verified' : 'new';
        self::attempt(fn () => Db::update('pro_profiles', (int) $id, ['trust_level' => $level]), t('Saved.'));
    }

    public static function saveSettings(): void
    {
        $admin = Session::requireAdmin();
        self::attempt(function () use ($admin): void {
            $rows = [];
            foreach (self::settingFields() as $name => [$kind, $label]) {
                $typed = input($_POST, $name);
                $value = $typed === '' ? null : ($kind === 'percent' ? self::basisPoints($typed) : whole_number($typed));
                $isPercent = $kind === 'percent' || $name === 'max_deposit_percent';
                if ($typed !== '' && ($value === null || ($isPercent && $value > ($kind === 'percent' ? 10000 : 100)))) {
                    throw new RuleError(t('Check this number: {label}.', ['label' => $label]));
                }
                $rows[$name] = $value;
            }
            Db::transaction(function () use ($rows, $admin): void {
                foreach ($rows as $name => $value) {
                    Db::run('UPDATE settings SET value = ? WHERE country_code = ? AND name = ?', [$value, $admin['country_code'], $name]);
                }
            });
        }, t('Numbers saved. Bookings already agreed keep their old commission.'));
    }

    /** Ticked professions take posted jobs and bids. The others are booked directly. */
    public static function saveBidding(): void
    {
        Session::requireAdmin();
        $ticked = array_filter((array) ($_POST['professions'] ?? []), is_string(...));
        self::attempt(fn () => Db::transaction(function () use ($ticked): void {
            foreach (Db::all('SELECT id FROM categories WHERE parent_id IS NOT NULL') as $row) {
                Db::update('categories', $row['id'], ['takes_bids' => (int) in_array((string) $row['id'], $ticked, true)]);
            }
        }), t('Saved. Jobs already posted keep taking bids.'));
    }

    /** "7.5" percent becomes 750. */
    private static function basisPoints(string $typed): ?int
    {
        return preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $typed) ? (int) round((float) $typed * 100) : null;
    }

    private static function attempt(callable $work, string $success): never
    {
        try {
            $work();
            Session::flash($success);
        } catch (RuleError $error) {
            Session::flash($error->getMessage(), 'error');
        }
        Http::redirect('/admin');
    }
}
