<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** New ids for checks and versions: UUIDv7, ordered by time. */
interface Ids
{
    /** @return non-empty-string */
    public function next(DateTimeImmutable $at): string;
}
