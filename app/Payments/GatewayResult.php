<?php

declare(strict_types=1);

namespace Hub\Payments;

final class GatewayResult
{
    public const WAITING = 'waiting';
    public const DONE = 'done';
    public const FAILED = 'failed';

    public function __construct(public readonly string $reference, public readonly string $state)
    {
    }
}
