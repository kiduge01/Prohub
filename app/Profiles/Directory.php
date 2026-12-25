<?php

declare(strict_types=1);

namespace Hub\Profiles;

use Hub\Core\Db;

/** Finding professionals: categories, regions, search and one pro's public page. */
final class Directory
{
    public const PER_PAGE = 12;

    private const CARD = 'p.id, p.slug, p.display_name, p.headline, p.area, p.photo, p.trust_level,
        r.name AS region, c.name AS category, root.slug AS field';

    private const FROM = 'FROM pro_profiles p
        JOIN regions r ON r.id = p.region_id
        JOIN categories c ON c.id = p.category_id
        JOIN categories root ON root.id = COALESCE(c.parent_id, c.id)';

    /** Top categories, each with its professions under 'children'. */
    public static function categoryTree(): array
    {
        $tree = [];
        foreach (Db::all('SELECT id, parent_id, slug, name, takes_bids FROM categories ORDER BY parent_id IS NOT NULL, position') as $row) {
            if ($row['parent_id'] === null) {
                $tree[$row['id']] = $row + ['children' => []];
            } else {
                $tree[$row['parent_id']]['children'][] = $row;
            }
        }
        return array_values($tree);
    }

    public static function regions(string $country = 'TZ'): array
    {
        return Db::all('SELECT id, name FROM regions WHERE country_code = ? ORDER BY name', [$country]);
    }

    /** Returns ['total' => int, 'pros' => list]. Every word typed must match something about the pro. */
    public static function search(string $query, string $categorySlug, int $regionId, int $page): array
    {
        $where = ['p.published_at IS NOT NULL'];
        $params = [];

        foreach (self::words($query) as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $where[] = "(CONCAT_WS(' ', p.display_name, p.headline, c.name, c.keywords, root.name, root.keywords) LIKE ?
                OR EXISTS (SELECT 1 FROM services s JOIN categories sc ON sc.id = s.category_id
                    WHERE s.pro_id = p.id AND s.active = 1
                    AND CONCAT_WS(' ', s.title, s.description, sc.name, sc.keywords) LIKE ?)
                OR EXISTS (SELECT 1 FROM pro_skills ps JOIN skills sk ON sk.id = ps.skill_id
                    WHERE ps.pro_id = p.id AND CONCAT_WS(' ', sk.name, sk.keywords) LIKE ?))";
            array_push($params, $like, $like, $like);
        }
        if ($categorySlug !== '') {
            $where[] = '(c.slug = ? OR root.slug = ? OR EXISTS (SELECT 1 FROM services s JOIN categories sc ON sc.id = s.category_id
                WHERE s.pro_id = p.id AND s.active = 1 AND sc.slug = ?))';
            array_push($params, $categorySlug, $categorySlug, $categorySlug);
        }
        if ($regionId > 0) {
            $where[] = 'p.region_id = ?';
            $params[] = $regionId;
        }

        $sql = self::FROM . ' WHERE ' . implode(' AND ', $where);
        $offset = ($page - 1) * self::PER_PAGE;
        return [
            'total' => (int) Db::value("SELECT COUNT(*) $sql", $params),
            'pros' => self::withCard(Db::all(
                'SELECT ' . self::CARD . " $sql ORDER BY p.trust_level = 'verified' DESC, p.published_at DESC, p.id DESC LIMIT " . self::PER_PAGE . " OFFSET $offset",
                $params
            )),
        ];
    }

    public static function pro(string $slug): ?array
    {
        return Db::one(
            'SELECT ' . self::CARD . ', p.user_id, p.bio, p.published_at, co.timezone, co.currency ' . self::FROM . '
             JOIN countries co ON co.code = r.country_code WHERE p.slug = ?',
            [$slug]
        );
    }

    public static function services(int $proId): array
    {
        return Db::all('SELECT * FROM services WHERE pro_id = ? AND active = 1 ORDER BY id', [$proId]);
    }

    public static function portfolio(int $proId): array
    {
        $items = array_column(Db::all('SELECT * FROM portfolio_items WHERE pro_id = ? ORDER BY id DESC', [$proId]), null, 'id');
        $images = Db::all(
            'SELECT i.item_id, i.file FROM portfolio_images i JOIN portfolio_items p ON p.id = i.item_id WHERE p.pro_id = ? ORDER BY i.position, i.id',
            [$proId]
        );
        foreach ($images as $image) {
            $items[$image['item_id']]['images'][] = $image['file'];
        }
        return array_values($items);
    }

    public static function reviews(int $proId): array
    {
        return Db::all(
            'SELECT r.stars, r.comment, r.created_at, u.name, b.service_title FROM reviews r
             JOIN bookings b ON b.id = r.booking_id JOIN users u ON u.id = b.client_id
             WHERE b.pro_id = ? ORDER BY r.id DESC LIMIT 20',
            [$proId]
        );
    }

    /** Adds the lowest price and a photo to each pro in a list: their latest work, or else their own photo. */
    private static function withCard(array $pros): array
    {
        if ($pros === []) {
            return [];
        }
        $ids = array_column($pros, 'id');
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $prices = array_column(Db::all(
            "SELECT pro_id, MIN(price) AS price, MIN(currency) AS currency FROM services WHERE active = 1 AND price IS NOT NULL AND pro_id IN ($marks) GROUP BY pro_id",
            $ids
        ), null, 'pro_id');
        // Newest work last, so it is the one that stays.
        $photos = array_column(Db::all(
            "SELECT p.pro_id, i.file FROM portfolio_items p JOIN portfolio_images i ON i.item_id = p.id
             WHERE p.pro_id IN ($marks) ORDER BY p.id, i.position DESC, i.id DESC",
            $ids
        ), 'file', 'pro_id');
        return array_map(fn (array $pro) => $pro + [
            'from_price' => $prices[$pro['id']]['price'] ?? null,
            'currency' => $prices[$pro['id']]['currency'] ?? null,
            'cover' => $photos[$pro['id']] ?? $pro['photo'],
        ], $pros);
    }

    /** "I need two dentists" searches for "two" and "dentist": filler words and common endings are dropped. */
    private static function words(string $query): array
    {
        $filler = ['a', 'an', 'the', 'i', 'need', 'want', 'my', 'for', 'to', 'in', 'of', 'and', 'or', 'with', 'who', 'can', 'fix', 'na', 'ya', 'wa', 'kwa', 'nahitaji', 'natafuta'];
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(mb_substr($query, 0, 100)), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_diff($words, $filler);
        return array_slice(array_map(self::stem(...), array_values($words)), 0, 6);
    }

    /** "plumbers" also finds "plumber", and "leaking" finds "leak". */
    private static function stem(string $word): string
    {
        if (mb_strlen($word) > 3 && str_ends_with($word, 's') && !str_ends_with($word, 'ss')) {
            return substr($word, 0, -1);
        }
        return mb_strlen($word) > 5 && str_ends_with($word, 'ing') ? substr($word, 0, -3) : $word;
    }
}
