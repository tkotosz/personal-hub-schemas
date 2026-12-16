<?php

declare(strict_types=1);

namespace App\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** The time now, in UTC. */
final readonly class SystemClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new SafeDateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
