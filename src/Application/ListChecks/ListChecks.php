<?php

declare(strict_types=1);

namespace App\Application\ListChecks;

use App\Application\ListChecks\Component\FindChecks;
use App\Application\ListChecks\Data\ChecksQuery;
use App\Application\ListChecks\ReadModel\CheckPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of checks, refused ones included. */
final readonly class ListChecks
{
    /** @return Pipeline<ChecksQuery, CheckPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ChecksQuery::class, 'List checks')
            ->pipe(FindChecks::class);
    }
}
