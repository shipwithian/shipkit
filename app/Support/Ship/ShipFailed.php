<?php

namespace App\Support\Ship;

use RuntimeException;

/**
 * A failure `shipkit:ship` reports with an exit code of its own, so an agent knows what to do next
 * without reading the output.
 */
class ShipFailed extends RuntimeException
{
    public const int CONFLICT = 2;

    public const int CHECK_FAILED = 3;

    public const int LOCK_TIMED_OUT = 4;

    public const int PUSH_REFUSED = 5;

    public function __construct(string $message, public readonly int $exitCode)
    {
        parent::__construct($message);
    }
}
