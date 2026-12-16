<?php

declare(strict_types=1);

namespace App\Tests;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** The time in the tests: fixed, and set by a scenario's "it is …". */
final class TestClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = new SafeDateTimeImmutable('2026-12-16T09:00:00Z');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function setTo(DateTimeImmutable $now): void
    {
        $this->now = $now;
    }
}
