<?php

declare(strict_types=1);

namespace Hub\Payments;

use Hub\Core\Db;

final class WebhookController
{
    /** Any answer other than 2xx makes Snippe try again, up to five times. */
    public static function snippe(): void
    {
        $body = (string) file_get_contents('php://input');
        if (!SnippeGateway::signatureIsValid($body, $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '', $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '')) {
            http_response_code(400);
            return;
        }
        self::handle(json_decode($body, true) ?: []);
        http_response_code(200);
        echo 'OK';
    }

    public static function handle(array $event): void
    {
        [$object, $what] = explode('.', (string) ($event['type'] ?? '')) + ['', ''];
        $data = $event['data'] ?? [];
        if (!in_array($object, ['payment', 'payout'], true)) {
            return;
        }
        $id = self::ourId($object, $data);
        if ($id === null) {
            error_log("Snippe webhook {$event['type']} for unknown reference " . json_encode($data['reference'] ?? null));
            return;
        }
        if ($object === 'payment') {
            match ($what) {
                'completed' => Payments::markPaid($id, (int) ($data['amount']['value'] ?? 0), (string) ($data['amount']['currency'] ?? '')),
                'failed', 'cancelled' => Payments::markFailed($id),
                'reversed' => Payments::markReversed($id),
                default => null,
            };
        } else {
            match ($what) {
                'completed' => Payouts::markPaid($id),
                'failed', 'reversed' => Payouts::markFailed($id),
                default => null,
            };
        }
    }

    /** By reference, or by the id we sent along if the reference never reached us. */
    private static function ourId(string $object, array $data): ?int
    {
        $table = $object . 's';
        return Db::value("SELECT id FROM $table WHERE provider_reference = ?", [(string) ($data['reference'] ?? '')])
            ?? Db::value("SELECT id FROM $table WHERE id = ? AND provider_reference IS NULL", [(int) ($data['metadata'][$object . '_id'] ?? 0)]);
    }
}
