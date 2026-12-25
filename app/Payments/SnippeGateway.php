<?php

declare(strict_types=1);

namespace Hub\Payments;

use Hub\Core\Config;

/** Snippe, API version 2026-01-25. See https://docs.snippe.sh */
final class SnippeGateway implements PaymentGateway
{
    private const API = 'https://api.snippe.sh/v1';

    public function collect(int $paymentId, int $amount, string $currency, string $phone, string $name, ?string $email): GatewayResult
    {
        // Snippe wants two names. Someone with one name gets it twice.
        $names = preg_split('/\s+/', trim($name), 2);
        return $this->result($this->call('POST', '/payments', [
            'payment_type' => 'mobile',
            'details' => ['amount' => $amount, 'currency' => $currency],
            'phone_number' => $phone,
            'customer' => [
                'firstname' => $names[0],
                'lastname' => $names[1] ?? $names[0],
                'email' => $email ?: Config::get('SNIPPE_FALLBACK_EMAIL'),
            ],
            'webhook_url' => $this->webhookUrl(),
            'metadata' => ['payment_id' => (string) $paymentId],
        ], "pay-$paymentId"));
    }

    public function send(int $payoutId, int $amount, string $phone, string $name, string $reason): GatewayResult
    {
        return $this->result($this->call('POST', '/payouts/send', [
            'amount' => $amount,
            'channel' => 'mobile',
            'recipient_phone' => $phone,
            'recipient_name' => $name,
            'narration' => $reason,
            'webhook_url' => $this->webhookUrl(),
            'metadata' => ['payout_id' => (string) $payoutId],
        ], "payout-$payoutId"));
    }

    public function paymentStatus(string $reference): GatewayResult
    {
        return $this->result($this->call('GET', '/payments/' . rawurlencode($reference)));
    }

    public function payoutStatus(string $reference): GatewayResult
    {
        return $this->result($this->call('GET', '/payouts/' . rawurlencode($reference)));
    }

    public function minCollect(): int
    {
        return 500;
    }

    public function minSend(): int
    {
        return 5000;
    }

    /**
     * True if this request body really came from Snippe. The age limit is an hour, not the
     * five minutes Snippe suggests, because its own retries run for up to 45 minutes.
     * An old message sent again does no harm: every event is applied only once.
     */
    public static function signatureIsValid(string $body, string $timestamp, string $signature, ?int $now = null): bool
    {
        $secret = Config::get('SNIPPE_WEBHOOK_SECRET');
        return $secret !== ''
            && ctype_digit($timestamp)
            && abs(($now ?? time()) - (int) $timestamp) <= 3600
            && hash_equals(hash_hmac('sha256', "$timestamp.$body", $secret), $signature);
    }

    private function webhookUrl(): string
    {
        return rtrim(Config::get('APP_URL'), '/') . '/webhooks/snippe';
    }

    private function result(array $data): GatewayResult
    {
        if (empty($data['reference'])) {
            throw new GatewayUnavailable('Snippe answered without a reference');
        }
        return new GatewayResult((string) $data['reference'], match ($data['status'] ?? '') {
            'completed' => GatewayResult::DONE,
            'failed', 'cancelled', 'reversed' => GatewayResult::FAILED,
            default => GatewayResult::WAITING,
        });
    }

    private function call(string $method, string $path, ?array $body = null, ?string $key = null): array
    {
        $headers = ['Authorization: Bearer ' . Config::get('SNIPPE_API_KEY'), 'Accept: application/json'];
        $curl = curl_init(self::API . $path);
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $headers[] = "Idempotency-Key: $key";
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
        }
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 25,
        ]);
        $answer = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);

        if ($answer === false) {
            throw new GatewayUnavailable("Snippe $method $path: $error");
        }
        $json = json_decode($answer, true);
        if ($status >= 200 && $status < 300 && is_array($json['data'] ?? null)) {
            return $json['data'];
        }
        $message = "Snippe $method $path: $status " . ($json['error_code'] ?? '') . ' ' . ($json['message'] ?? '');
        // 401, 403 and 429 are our own setup or speed, not a "no" to this payment.
        if (in_array($status, [400, 404, 409, 422], true)) {
            throw new GatewayRejected($message);
        }
        throw new GatewayUnavailable($message);
    }
}
