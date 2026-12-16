<?php

declare(strict_types=1);

namespace App\Application\ListChecks\ReadModel;

use App\Domain\Check;

/** A page of checks, newest first: the checks, whether more follow, and how many there are in all. */
final readonly class CheckPage
{
    /** @param list<Check> $checks */
    public function __construct(public array $checks, public bool $hasNextPage, public int $totalCount)
    {
    }
}
