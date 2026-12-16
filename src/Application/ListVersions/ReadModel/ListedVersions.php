<?php

declare(strict_types=1);

namespace App\Application\ListVersions\ReadModel;

use App\Domain\Variant;
use RuntimeException;

/** The versions as a list reads them. It can be down: that throws. */
interface ListedVersions
{
    /**
     * Up to `$first` versions of one API, newest first, after the version with the id given (from
     * the newest when null).
     *
     * @param int<1, 100> $first
     * @throws RuntimeException the store is down
     */
    public function versions(Variant $variant, int $first, ?string $afterId): VersionPage;
}
