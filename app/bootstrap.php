<?php

declare(strict_types=1);

define('ROOT', dirname(__DIR__));

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

spl_autoload_register(function (string $class): void {
    if (str_starts_with($class, 'Hub\\')) {
        $file = ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require ROOT . '/app/helpers.php';

Hub\Core\Config::load(ROOT . '/.env');

error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '1');
if (PHP_SAPI !== 'cli') {
    ini_set('error_log', ROOT . '/storage/logs/php.log');
}
