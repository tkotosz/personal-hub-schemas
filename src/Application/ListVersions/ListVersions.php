<?php

declare(strict_types=1);

namespace App\Application\ListVersions;

use App\Application\ListVersions\Component\FindVersions;
use App\Application\ListVersions\Data\VersionsQuery;
use App\Application\ListVersions\ReadModel\VersionPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: a page of one API's published versions. */
final readonly class ListVersions
{
    /** @return Pipeline<VersionsQuery, VersionPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(VersionsQuery::class, 'List versions')
            ->pipe(FindVersions::class);
    }
}
