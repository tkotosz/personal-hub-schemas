<?php

declare(strict_types=1);

namespace App\Application\ListChecks\Data;

/** The query: a page of checks, after the check with the id given (from the newest when null). */
final readonly class ChecksQuery
{
    /** @param int<1, 100> $first */
    public function __construct(public int $first, public ?string $after)
    {
    }
}
