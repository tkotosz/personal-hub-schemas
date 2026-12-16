<?php

declare(strict_types=1);

namespace App\Application\ListChecks\Component;

use App\Application\ListChecks\Data\ChecksQuery;
use App\Application\ListChecks\ReadModel\CheckPage;
use App\Application\ListChecks\ReadModel\ListedChecks;

/** The page asked for. The store can be down: that throws. */
final readonly class FindChecks
{
    public function __construct(private ListedChecks $checks)
    {
    }

    public function __invoke(ChecksQuery $query): CheckPage
    {
        return $this->checks->checks($query->first, $query->after);
    }
}
