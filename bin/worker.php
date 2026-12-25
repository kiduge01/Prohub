<?php

declare(strict_types=1);

// Sends queued messages, pays out, and releases or cancels bookings on time. Run it all the time on the server: php bin/worker.php
// Use --once to do what is waiting and stop.

require dirname(__DIR__) . '/app/bootstrap.php';

do {
    Hub\Payments\Jobs::run();
    $sent = Hub\Notifications\Notifier::sendQueued();
    if ($sent > 0) {
        echo utc_now() . " sent $sent\n";
    }
    if (in_array('--once', $argv, true)) {
        break;
    }
    sleep(5);
} while (true);
