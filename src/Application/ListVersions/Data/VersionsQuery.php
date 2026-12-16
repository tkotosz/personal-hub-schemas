<?php

declare(strict_types=1);

namespace App\Application\ListVersions\Data;

use App\Domain\Variant;

/** The query: a page of one API's versions, after the version with the id given (from the newest when null). */
final readonly class VersionsQuery
{
    /** @param int<1, 100> $first */
    public function __construct(public Variant $variant, public int $first, public ?string $after)
    {
    }
}
