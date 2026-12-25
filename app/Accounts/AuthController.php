<?php

declare(strict_types=1);

namespace Hub\Accounts;

use Hub\Core\Config;
use Hub\Core\Db;
use Hub\Core\Http;
use Hub\Core\RuleError;
use Hub\Core\Session;

final class AuthController
{
    public static function phoneForm(): void
    {
        if (Session::user()) {
            Http::redirect('/bookings');
        }
        if (input($_GET, 'as') === 'pro') {
            $_SESSION['join_role'] = 'pro';
        }
        Http::view('auth/phone', ['title' => t('Sign in'), 'phone' => '', 'error' => null]);
    }

    public static function sendCode(): void
    {
        $typed = input($_POST, 'phone');
        $phone = Phone::normalize($typed);
        try {
            if ($phone === null) {
                throw new RuleError(t('Enter a Tanzanian mobile number, like 0712 345 678.'));
            }
            $code = OtpService::send($phone, $_SERVER['REMOTE_ADDR']);
        } catch (RuleError $error) {
            Http::view('auth/phone', ['title' => t('Sign in'), 'phone' => $typed, 'error' => $error->getMessage()], 422);
            return;
        }
        $_SESSION['login_phone'] = $phone;
        unset($_SESSION['verified_phone']);
        if (Config::isLocal()) {
            $_SESSION['local_code'] = $code;
        }
        Http::redirect('/login/code');
    }

    public static function codeForm(?string $error = null): void
    {
        $phone = $_SESSION['login_phone'] ?? null;
        if ($phone === null) {
            Http::redirect('/login');
        }
        Http::view('auth/code', [
            'title' => t('Enter your code'),
            'phone' => $phone,
            'error' => $error,
            'localCode' => Config::isLocal() ? ($_SESSION['local_code'] ?? null) : null,
        ], $error ? 422 : 200);
    }

    public static function checkCode(): void
    {
        $phone = $_SESSION['login_phone'] ?? null;
        if ($phone === null) {
            Http::redirect('/login');
        }
        if (!OtpService::verify($phone, preg_replace('/\D/', '', input($_POST, 'code')))) {
            self::codeForm(t('That code is wrong or has expired. Check it, or ask for a new one.'));
            return;
        }
        unset($_SESSION['local_code']);
        $userId = Db::value('SELECT id FROM users WHERE phone = ?', [$phone]);
        if ($userId === null) {
            $_SESSION['verified_phone'] = $phone;
            Http::redirect('/join');
        }
        self::enter((int) $userId);
    }

    public static function joinForm(): void
    {
        if (empty($_SESSION['verified_phone'])) {
            Http::redirect('/login');
        }
        Http::view('auth/join', [
            'title' => t('Create your account'),
            'name' => '',
            'role' => $_SESSION['join_role'] ?? 'client',
            'error' => null,
        ]);
    }

    public static function join(): void
    {
        $phone = $_SESSION['verified_phone'] ?? null;
        if ($phone === null) {
            Http::redirect('/login');
        }
        $name = input($_POST, 'name');
        // Admins are never created from this form.
        $role = input($_POST, 'role') === 'pro' ? 'pro' : 'client';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            Http::view('auth/join', ['title' => t('Create your account'), 'name' => $name, 'role' => $role, 'error' => t('Enter your full name.')], 422);
            return;
        }
        $userId = Db::value('SELECT id FROM users WHERE phone = ?', [$phone])
            ?? Db::insert('users', [
                'country_code' => 'TZ',
                'phone' => $phone,
                'name' => $name,
                'role' => $role,
                'created_at' => utc_now(),
            ]);
        self::enter((int) $userId);
    }

    public static function logout(): void
    {
        Session::logout();
        Http::redirect('/');
    }

    private static function enter(int $userId): never
    {
        $next = $_SESSION['after_login'] ?? null;
        unset($_SESSION['after_login']);
        Session::login($userId);
        $user = Session::user();
        if ($next !== null) {
            // One leading slash only, so the address can never point at another site.
            Http::redirect('/' . ltrim($next, '/\\'));
        }
        Http::redirect(['pro' => '/pro', 'admin' => '/admin'][$user['role']] ?? '/search');
    }
}
