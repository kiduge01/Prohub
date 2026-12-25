<?php

declare(strict_types=1);

namespace Hub\Notifications;

/** Writes messages to a file, for building and testing without an SMS account. */
final class LogSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        file_put_contents(
            ROOT . '/storage/logs/sms.log',
            sprintf("[%s] %s %s\n", utc_now(), $phone, str_replace("\n", ' ', $message)),
            FILE_APPEND | LOCK_EX
        );
    }
}
