<?php

declare(strict_types=1);

namespace Hub\Profiles;

use Hub\Core\Db;
use Hub\Core\HttpError;
use Hub\Core\Images;
use Hub\Core\RuleError;

/** Rules for what a pro may put on their page. */
final class ProfileService
{
    public const MAX_PORTFOLIO_ITEMS = 30;
    public const MAX_IMAGES_PER_ITEM = 6;

    public static function saveProfile(array $user, array $form, ?array $photo): void
    {
        $name = input($form, 'display_name');
        $headline = input($form, 'headline');
        $bio = input($form, 'bio');
        $area = input($form, 'area');
        self::length($name, 2, 80, t('Enter the name clients should see.'));
        self::length($headline, 5, 120, t('Describe what you do in one line, up to 120 characters.'));
        self::length($bio, 0, 3000, t('Keep the description under 3,000 characters.'));
        self::length($area, 0, 80, t('Keep the area under 80 characters.'));
        $category = self::profession($form);
        $region = Db::value('SELECT id FROM regions WHERE id = ? AND country_code = ?', [input($form, 'region_id'), $user['country_code']]);
        if ($region === null) {
            throw new RuleError(t('Choose your region.'));
        }

        $row = [
            'display_name' => $name, 'headline' => $headline, 'bio' => $bio, 'area' => $area,
            'category_id' => $category, 'region_id' => $region,
        ];
        $oldPhoto = null;
        if ($photo !== null) {
            $row['photo'] = Images::save($photo);
            $oldPhoto = Db::value('SELECT photo FROM pro_profiles WHERE user_id = ?', [$user['id']]);
        }
        if ($user['pro_id'] !== null) {
            Db::update('pro_profiles', $user['pro_id'], $row);
            // Moving to another field drops skills that no longer fit.
            Db::run(
                'DELETE ps FROM pro_skills ps JOIN skills s ON s.id = ps.skill_id JOIN categories c ON c.id = s.category_id
                 WHERE ps.pro_id = ? AND c.parent_id <> (SELECT mine.parent_id FROM categories mine WHERE mine.id = ?)',
                [$user['pro_id'], $category]
            );
        } else {
            Db::insert('pro_profiles', $row + ['user_id' => $user['id'], 'slug' => self::newSlug($name), 'created_at' => utc_now()]);
        }
        if ($oldPhoto !== null) {
            Images::delete($oldPhoto);
        }
    }

    public static function saveService(array $user, ?int $serviceId, array $form): void
    {
        $title = input($form, 'title');
        $description = input($form, 'description');
        self::length($title, 3, 100, t('Give the service a name, up to 100 characters.'));
        self::length($description, 0, 2000, t('Keep the description under 2,000 characters.'));

        $style = input($form, 'booking_style') === 'slot' ? 'slot' : 'quote';
        // A client who picks a time agrees the price on the spot, so that price must be fixed.
        $pricing = $style === 'slot' ? 'fixed' : input($form, 'pricing');
        if (!in_array($pricing, ['fixed', 'from', 'quote'], true)) {
            throw new RuleError(t('Choose how you price this service.'));
        }
        $price = null;
        if ($pricing !== 'quote') {
            $price = whole_number(input($form, 'price'));
            self::checkAmount($user['country_code'], $user['currency'], $price);
        }
        $duration = null;
        if ($style === 'slot') {
            $duration = whole_number(input($form, 'duration_minutes'));
            if ($duration === null || $duration < 15 || $duration > 600) {
                throw new RuleError(t('Enter how long it takes, between 15 minutes and 10 hours.'));
            }
        }
        $deposit = whole_number(input($form, 'deposit_percent') ?: '0');
        self::checkDeposit($user['country_code'], $deposit);

        $row = [
            'title' => $title, 'description' => $description, 'category_id' => self::profession($form),
            'booking_style' => $style, 'pricing' => $pricing, 'price' => $price, 'currency' => $user['currency'],
            'deposit_percent' => $deposit, 'duration_minutes' => $duration,
        ];
        if ($serviceId !== null) {
            self::ownService($user, $serviceId);
            Db::update('services', $serviceId, $row);
        } else {
            Db::insert('services', $row + ['pro_id' => $user['pro_id'], 'created_at' => utc_now()]);
        }
    }

    /** Hidden, not deleted, because past bookings point at it. */
    public static function removeService(array $user, int $serviceId): void
    {
        self::ownService($user, $serviceId);
        Db::transaction(function () use ($user, $serviceId): void {
            Db::update('services', $serviceId, ['active' => 0]);
            if (Db::value('SELECT COUNT(*) FROM services WHERE pro_id = ? AND active = 1', [$user['pro_id']]) === 0) {
                Db::update('pro_profiles', $user['pro_id'], ['published_at' => null]);
            }
        });
    }

    public static function ownService(array $user, int $serviceId): array
    {
        return Db::one('SELECT * FROM services WHERE id = ? AND pro_id = ? AND active = 1', [$serviceId, $user['pro_id']])
            ?? throw new HttpError(404);
    }

    public static function addPortfolioItem(array $user, array $form, array $files): void
    {
        $title = input($form, 'title');
        $description = input($form, 'description');
        self::length($title, 2, 100, t('Give this work a title, up to 100 characters.'));
        self::length($description, 0, 2000, t('Keep the description under 2,000 characters.'));
        if ($files === []) {
            throw new RuleError(t('Add at least one photo.'));
        }
        if (count($files) > self::MAX_IMAGES_PER_ITEM) {
            throw new RuleError(t('Add up to {max} photos for each piece of work.', ['max' => self::MAX_IMAGES_PER_ITEM]));
        }
        if (Db::value('SELECT COUNT(*) FROM portfolio_items WHERE pro_id = ?', [$user['pro_id']]) >= self::MAX_PORTFOLIO_ITEMS) {
            throw new RuleError(t('You have reached {max} pieces of work. Remove one to add another.', ['max' => self::MAX_PORTFOLIO_ITEMS]));
        }

        $saved = [];
        try {
            foreach ($files as $file) {
                $saved[] = Images::save($file);
            }
            Db::transaction(function () use ($user, $title, $description, $saved): void {
                $item = Db::insert('portfolio_items', [
                    'pro_id' => $user['pro_id'], 'title' => $title, 'description' => $description, 'created_at' => utc_now(),
                ]);
                foreach ($saved as $position => $name) {
                    Db::insert('portfolio_images', ['item_id' => $item, 'file' => $name, 'position' => $position]);
                }
            });
        } catch (\Throwable $error) {
            array_map(Images::delete(...), $saved);
            throw $error;
        }
    }

    public static function removePortfolioItem(array $user, int $itemId): void
    {
        if (Db::value('SELECT id FROM portfolio_items WHERE id = ? AND pro_id = ?', [$itemId, $user['pro_id']]) === null) {
            throw new HttpError(404);
        }
        $files = array_column(Db::all('SELECT file FROM portfolio_images WHERE item_id = ?', [$itemId]), 'file');
        Db::run('DELETE FROM portfolio_items WHERE id = ?', [$itemId]);
        array_map(Images::delete(...), $files);
    }

    /** $form: open[1..7], starts[1..7], ends[1..7] in the pro's local time. */
    public static function saveHours(array $user, array $form): void
    {
        $rows = [];
        for ($day = 1; $day <= 7; $day++) {
            if (empty($form['open'][$day])) {
                continue;
            }
            $starts = input((array) ($form['starts'] ?? []), (string) $day);
            $ends = input((array) ($form['ends'] ?? []), (string) $day);
            $clock = '/^([01]\d|2[0-3]):[0-5]\d$/D';
            if (!preg_match($clock, $starts) || !preg_match($clock, $ends) || $starts >= $ends) {
                throw new RuleError(t('Each open day needs a start time that is before its end time.'));
            }
            $rows[] = ['pro_id' => $user['pro_id'], 'weekday' => $day, 'starts' => $starts, 'ends' => $ends];
        }
        Db::transaction(function () use ($user, $rows): void {
            Db::run('DELETE FROM availability WHERE pro_id = ?', [$user['pro_id']]);
            foreach ($rows as $row) {
                Db::insert('availability', $row);
            }
        });
    }

    public static function blockDate(array $user, string $day): void
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);
        if (!$date || $date->format('Y-m-d') !== $day || $day < gmdate('Y-m-d', time() - 86400)) {
            throw new RuleError(t('Choose a date from today onwards.'));
        }
        Db::run('INSERT IGNORE INTO blocked_dates (pro_id, day) VALUES (?, ?)', [$user['pro_id'], $day]);
    }

    public static function publish(array $user): void
    {
        if (Db::value('SELECT COUNT(*) FROM services WHERE pro_id = ? AND active = 1', [$user['pro_id']]) === 0) {
            throw new RuleError(t('Add at least one service before you publish.'));
        }
        Db::update('pro_profiles', $user['pro_id'], ['published_at' => utc_now()]);
    }

    /** The platform's only price rules: a floor and a ceiling, each off until a number is decided. */
    public static function checkAmount(string $country, string $currency, ?int $amount): void
    {
        if ($amount === null || $amount < 1) {
            throw new RuleError(t('Enter the price as a whole number, like 15,000.'));
        }
        $min = Db::setting($country, 'min_booking_amount');
        $max = Db::setting($country, 'max_booking_amount');
        if ($min !== null && $amount < (int) $min) {
            throw new RuleError(t('The lowest price allowed is {price}.', ['price' => money($min, $currency)]));
        }
        if ($max !== null && $amount > (int) $max) {
            throw new RuleError(t('That price looks too high. The most allowed is {price}.', ['price' => money($max, $currency)]));
        }
    }

    public static function checkDeposit(string $country, ?int $percent): void
    {
        $max = (int) (Db::setting($country, 'max_deposit_percent') ?? 100);
        if ($percent === null || $percent > $max) {
            throw new RuleError(t('The deposit must be a whole number from 0 to {max} percent.', ['max' => $max]));
        }
    }

    private static function profession(array $form): int
    {
        return Db::value('SELECT id FROM categories WHERE id = ? AND parent_id IS NOT NULL', [input($form, 'category_id')])
            ?? throw new RuleError(t('Choose a profession.'));
    }

    private static function length(string $value, int $min, int $max, string $message): void
    {
        if (mb_strlen($value) < $min || mb_strlen($value) > $max) {
            throw new RuleError($message);
        }
    }

    private static function newSlug(string $name): string
    {
        $ascii = (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name);
        $base = trim(substr(preg_replace('/[^a-z0-9]+/', '-', $ascii), 0, 60), '-') ?: 'pro';
        $slug = $base;
        for ($n = 2; Db::value('SELECT id FROM pro_profiles WHERE slug = ?', [$slug]) !== null; $n++) {
            $slug = "$base-$n";
        }
        return $slug;
    }
}
