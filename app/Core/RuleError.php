<?php

declare(strict_types=1);

namespace Hub\Core;

use RuntimeException;

/** A business rule said no. The message is written for the person using the site. */
final class RuleError extends RuntimeException
{
}
