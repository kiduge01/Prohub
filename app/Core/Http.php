<?php

declare(strict_types=1);

namespace Hub\Core;

final class Http
{
    public static function redirect(string $path): never
    {
        header('Location: ' . $path, true, 303);
        exit;
    }

    public static function view(string $name, array $data = [], int $status = 200): void
    {
        http_response_code($status);
        $user = Session::user();
        $flash = Session::takeFlash();
        extract($data, EXTR_SKIP);
        ob_start();
        require ROOT . "/views/$name.php";
        $content = ob_get_clean();
        require ROOT . '/views/layout.php';
    }

    public static function securityHeaders(): void
    {
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header_remove('X-Powered-By');
    }
}
