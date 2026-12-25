<?php

declare(strict_types=1);

namespace Hub\Core;

final class Session
{
    private static ?array $user = null;

    public static function start(): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) (30 * 86400));
        // Our own folder: some servers clear the shared one after a few minutes.
        session_save_path(ROOT . '/storage/sessions');
        session_name('hub');
        session_set_cookie_params([
            'lifetime' => 30 * 86400,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => str_starts_with(Config::get('APP_URL'), 'https://'),
        ]);
        session_start();
    }

    public static function token(): string
    {
        return $_SESSION['token'] ??= bin2hex(random_bytes(32));
    }

    public static function checkToken(): void
    {
        if (!hash_equals(self::token(), input($_POST, '_token'))) {
            throw new HttpError(419);
        }
    }

    public static function login(int $userId): void
    {
        session_regenerate_id(true);
        unset($_SESSION['token'], $_SESSION['login_phone'], $_SESSION['verified_phone'], $_SESSION['join_role']);
        $_SESSION['user_id'] = $userId;
        self::$user = null;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
    }

    /** The signed-in user with their country's time zone and currency, and pro profile id if any. */
    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        return self::$user ??= Db::one(
            'SELECT u.*, c.timezone, c.currency, p.id AS pro_id
             FROM users u
             JOIN countries c ON c.code = u.country_code
             LEFT JOIN pro_profiles p ON p.user_id = u.id
             WHERE u.id = ?',
            [$_SESSION['user_id']]
        );
    }

    public static function requireUser(): array
    {
        $user = self::user();
        if ($user === null) {
            // Only remember pages that can be opened again with a link.
            if ($_SERVER['REQUEST_METHOD'] === 'GET') {
                $_SESSION['after_login'] = $_SERVER['REQUEST_URI'];
            }
            Http::redirect('/login');
        }
        return $user;
    }

    public static function requirePro(): array
    {
        $user = self::requireUser();
        if ($user['role'] !== 'pro') {
            throw new HttpError(403);
        }
        return $user;
    }

    /** A pro who has started their page. */
    public static function requireProfile(): array
    {
        $user = self::requirePro();
        if ($user['pro_id'] === null) {
            Http::redirect('/pro/profile');
        }
        return $user;
    }

    public static function requireAdmin(): array
    {
        $user = self::requireUser();
        if ($user['role'] !== 'admin') {
            throw new HttpError(404);
        }
        return $user;
    }

    public static function flash(string $message, string $kind = 'ok'): void
    {
        $_SESSION['flash'] = ['message' => $message, 'kind' => $kind];
    }

    public static function takeFlash(): ?array
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $flash;
    }
}
