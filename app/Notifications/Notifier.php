<?php

declare(strict_types=1);

namespace Hub\Notifications;

use Hub\Core\Config;
use Hub\Core\Db;
use RuntimeException;
use Throwable;

final class Notifier
{
    public static function sms(): SmsSender
    {
        $driver = Config::get('SMS_DRIVER');
        if ($driver === 'log' && Config::isLocal()) {
            return new LogSmsSender();
        }
        throw new RuntimeException("No SMS provider is set up for SMS_DRIVER=$driver in this environment");
    }

    /** Queue an SMS. Safe inside a transaction: nothing is sent if it rolls back. */
    public static function queueSms(int $userId, string $template, string $body): void
    {
        Db::insert('notifications', [
            'user_id' => $userId,
            'channel' => 'sms',
            'template' => $template,
            'body' => $body,
            'created_at' => utc_now(),
        ]);
    }

    /** Send what is waiting. Each row is claimed first, so two workers never send it twice. */
    public static function sendQueued(int $limit = 50): int
    {
        $sent = 0;
        $rows = Db::all(
            "SELECT n.id, n.body, u.phone FROM notifications n JOIN users u ON u.id = n.user_id
             WHERE n.status = 'queued' AND n.channel = 'sms' ORDER BY n.id LIMIT $limit"
        );
        foreach ($rows as $row) {
            $claimed = Db::run("UPDATE notifications SET status = 'sending' WHERE id = ? AND status = 'queued'", [$row['id']]);
            if ($claimed->rowCount() === 0) {
                continue;
            }
            try {
                self::sms()->send($row['phone'], $row['body']);
                Db::update('notifications', $row['id'], ['status' => 'sent', 'sent_at' => utc_now()]);
                $sent++;
            } catch (Throwable $error) {
                Db::update('notifications', $row['id'], ['status' => 'failed']);
                error_log('SMS ' . $row['id'] . ' failed: ' . $error->getMessage());
            }
        }
        return $sent;
    }
}
