<?php

declare(strict_types=1);

namespace Hub\Profiles;

use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\HttpError;
use Hub\Core\Session;

final class PublicController
{
    /** The landing page. People who are signed in go straight to work. */
    public static function home(): void
    {
        $user = Session::user();
        if ($user !== null) {
            Http::redirect($user['role'] === 'pro' ? '/pro' : '/search');
        }
        Http::view('home', ['title' => null, 'landing' => true, 'tree' => Directory::categoryTree()]);
    }

    public static function search(): void
    {
        $query = input($_GET, 'q');
        $category = input($_GET, 'category');
        $region = whole_number(input($_GET, 'region')) ?? 0;
        $page = min(500, max(1, whole_number(input($_GET, 'page')) ?? 1));
        $result = Directory::search($query, $category, $region, $page);
        Http::view('search', [
            'title' => t('Find a professional'),
            'tree' => Directory::categoryTree(),
            'regions' => Directory::regions(),
            'query' => $query,
            'category' => $category,
            'region' => $region,
            'page' => $page,
            'pages' => (int) ceil($result['total'] / Directory::PER_PAGE),
        ] + $result);
    }

    public static function pro(string $slug): void
    {
        $pro = Directory::pro($slug);
        $isOwner = $pro !== null && $pro['user_id'] === (Session::user()['id'] ?? null);
        if ($pro === null || ($pro['published_at'] === null && !$isOwner)) {
            throw new HttpError(404);
        }
        Http::view('pro-page', [
            'title' => $pro['display_name'],
            'pro' => $pro,
            'isOwner' => $isOwner,
            'services' => Directory::services($pro['id']),
            'skills' => Skills::ofPro($pro['id']),
            'jobsDone' => Db::value("SELECT COUNT(*) FROM bookings WHERE pro_id = ? AND status = 'completed'", [$pro['id']]),
            'portfolio' => Directory::portfolio($pro['id']),
            'reviews' => Directory::reviews($pro['id']),
        ]);
    }
}
