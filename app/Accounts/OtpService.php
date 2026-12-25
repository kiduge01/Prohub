<?php

declare(strict_types=1);

namespace Hub\Accounts;

use Hub\Core\Db;
use Hub\Core\RuleError;
use Hub\Notifications\Notifier;

final class OtpService
{
    private const VALID_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;
    private const WAIT_SECONDS = 60;
    private const PER_PHONE_HOURLY = 5;
    // High on purpose: many phones on one mobile network can share an address.
    private const PER_IP_HOURLY = 60;

    /** Sends a new code and returns it. Only local builds may show the returned code. */
    public static function send(string $phone, string $ip): string
    {
        $hourAgo = self::ago(3600);
        $newest = Db::value('SELECT MAX(created_at) FROM otp_codes WHERE phone = ?', [$phone]);
        if ($newest !== null && $newest > self::ago(self::WAIT_SECONDS)) {
            throw new RuleError(t('A code was just sent. Wait a minute before asking for another.'));
        }
        if (
            Db::value('SELECT COUNT(*) FROM otp_codes WHERE phone = ? AND created_at > ?', [$phone, $hourAgo]) >= self::PER_PHONE_HOURLY
            || Db::value('SELECT COUNT(*) FROM otp_codes WHERE ip = ? AND created_at > ?', [$ip, $hourAgo]) >= self::PER_IP_HOURLY
        ) {
            throw new RuleError(t('Too many codes were sent. Try again in an hour.'));
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Db::insert('otp_codes', [
            'phone' => $phone,
            'code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'ip' => $ip,
            'created_at' => utc_now(),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::VALID_MINUTES * 60),
        ]);
        Notifier::sms()->send($phone, t('{code} is your Professional Hub code. It works for 10 minutes. Never share it.', ['code' => $code]));
        return $code;
    }

    /** Only the newest code works, once, with a limited number of tries. */
    public static function verify(string $phone, string $code): bool
    {
        $row = Db::one('SELECT * FROM otp_codes WHERE phone = ? ORDER BY id DESC LIMIT 1', [$phone]);
        if ($row === null || $row['used_at'] !== null || $row['expires_at'] < utc_now()) {
            return false;
        }
        // Count the try before checking it, so parallel guesses cannot pass the limit.
        $counted = Db::run(
            'UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ? AND attempts < ?',
            [$row['id'], self::MAX_ATTEMPTS]
        );
        if ($counted->rowCount() === 0 || !password_verify($code, $row['code_hash'])) {
            return false;
        }
        return Db::run('UPDATE otp_codes SET used_at = ? WHERE id = ? AND used_at IS NULL', [utc_now(), $row['id']])->rowCount() === 1;
    }

    private static function ago(int $seconds): string
    {
        return gmdate('Y-m-d H:i:s', time() - $seconds);
    }
}
