<?php

declare(strict_types=1);

namespace Hub\Payments;

/**
 * One implementation per payment provider.
 *
 * Every call carries our own id, which the provider uses to make a repeated call harmless.
 * Methods throw GatewayRejected when the provider clearly said no, and GatewayUnavailable
 * when we cannot know whether it went through.
 */
interface PaymentGateway
{
    /** Ask a phone to approve a payment. The result comes later. */
    public function collect(int $paymentId, int $amount, string $currency, string $phone, string $name, ?string $email): GatewayResult;

    /** Send money to a mobile money number. */
    public function send(int $payoutId, int $amount, string $phone, string $name, string $reason): GatewayResult;

    public function paymentStatus(string $reference): GatewayResult;

    public function payoutStatus(string $reference): GatewayResult;

    public function minCollect(): int;

    public function minSend(): int;
}
