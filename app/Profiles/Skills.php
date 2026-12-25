<?php

declare(strict_types=1);

namespace Hub\Profiles;

use Hub\Core\Db;
use Hub\Core\RuleError;

/** Specific things a pro can do. Used on their page, in search, and to match them with posted jobs. */
final class Skills
{
    public const MAX_PER_PRO = 12;

    /** The skills of one field, in lists named after the profession they belong to. */
    public static function byProfession(int $rootId, bool $forBids = false): array
    {
        $lists = [];
        $rows = Db::all(
            'SELECT s.id, s.name, c.name AS profession FROM skills s JOIN categories c ON c.id = s.category_id
             WHERE c.parent_id = ?' . ($forBids ? ' AND c.takes_bids = 1' : '') . ' ORDER BY c.position, s.id',
            [$rootId]
        );
        foreach ($rows as $row) {
            $lists[$row['profession']][] = ['id' => $row['id'], 'name' => $row['name']];
        }
        return $lists;
    }

    public static function ofPro(int $proId): array
    {
        return Db::all('SELECT s.id, s.name FROM pro_skills ps JOIN skills s ON s.id = ps.skill_id WHERE ps.pro_id = ? ORDER BY s.category_id, s.id', [$proId]);
    }

    /** True for a pro, such as a doctor, whose profession and skills are all booked directly, never by bids. */
    public static function bookedDirectly(int $proId): bool
    {
        return Db::value(
            'SELECT c.id FROM categories c WHERE c.takes_bids = 1 AND (c.id = (SELECT category_id FROM pro_profiles WHERE id = ?)
                OR c.id IN (SELECT s.category_id FROM pro_skills ps JOIN skills s ON s.id = ps.skill_id WHERE ps.pro_id = ?)) LIMIT 1',
            [$proId, $proId]
        ) === null;
    }

    /** A pro may pick from their whole field: a web developer can also do networking, but not roofing. */
    public static function save(array $user, array $ids): void
    {
        $ids = self::ids($ids);
        if (count($ids) > self::MAX_PER_PRO) {
            throw new RuleError(t('Choose up to {max} skills, the ones you do best.', ['max' => self::MAX_PER_PRO]));
        }
        $allowed = array_column(Db::all(
            'SELECT s.id FROM skills s JOIN categories c ON c.id = s.category_id
             WHERE c.parent_id = (SELECT mine.parent_id FROM pro_profiles p JOIN categories mine ON mine.id = p.category_id WHERE p.id = ?)',
            [$user['pro_id']]
        ), 'id');
        if (array_diff($ids, $allowed) !== []) {
            throw new RuleError(t('Choose skills from your own field.'));
        }
        Db::transaction(function () use ($user, $ids): void {
            Db::run('DELETE FROM pro_skills WHERE pro_id = ?', [$user['pro_id']]);
            foreach ($ids as $id) {
                Db::insert('pro_skills', ['pro_id' => $user['pro_id'], 'skill_id' => $id]);
            }
        });
    }

    /** Whole numbers from a list of form values, each once. */
    public static function ids(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($value) => is_scalar($value) ? (int) $value : 0, $values))));
    }
}
