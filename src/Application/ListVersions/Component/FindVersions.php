<?php

declare(strict_types=1);

namespace App\Application\ListVersions\Component;

use App\Application\ListVersions\Data\VersionsQuery;
use App\Application\ListVersions\ReadModel\ListedVersions;
use App\Application\ListVersions\ReadModel\VersionPage;

/** The page asked for. The store can be down: that throws. */
final readonly class FindVersions
{
    public function __construct(private ListedVersions $versions)
    {
    }

    public function __invoke(VersionsQuery $query): VersionPage
    {
        return $this->versions->versions($query->variant, $query->first, $query->after);
    }
}
