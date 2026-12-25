<?php

declare(strict_types=1);

namespace Hub\Notifications;

/** One implementation per SMS provider. Swala SMS comes next, for Tanzania. */
interface SmsSender
{
    /** Throws if the message could not be handed over. */
    public function send(string $phone, string $message): void;
}
