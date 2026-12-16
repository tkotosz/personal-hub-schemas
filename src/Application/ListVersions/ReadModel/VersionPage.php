<?php

declare(strict_types=1);

namespace App\Application\ListVersions\ReadModel;

use App\Domain\Version;

/** A page of versions, newest first: the versions, whether more follow, and how many there are in all. */
final readonly class VersionPage
{
    /** @param list<Version> $versions */
    public function __construct(public array $versions, public bool $hasNextPage, public int $totalCount)
    {
    }
}
