<?php

declare(strict_types=1);

namespace Hub\Payments;

/** Pretend money, for building and testing. The pay page shows buttons to approve or decline. */
final class TestGateway implements PaymentGateway
{
    public function collect(int $paymentId, int $amount, string $currency, string $phone, string $name, ?string $email): GatewayResult
    {
        return new GatewayResult("test-payment-$paymentId", GatewayResult::WAITING);
    }

    public function send(int $payoutId, int $amount, string $phone, string $name, string $reason): GatewayResult
    {
        return new GatewayResult("test-payout-$payoutId", GatewayResult::DONE);
    }

    public function paymentStatus(string $reference): GatewayResult
    {
        return new GatewayResult($reference, GatewayResult::WAITING);
    }

    public function payoutStatus(string $reference): GatewayResult
    {
        return new GatewayResult($reference, GatewayResult::DONE);
    }

    public function minCollect(): int
    {
        return 500;
    }

    public function minSend(): int
    {
        return 5000;
    }
}
