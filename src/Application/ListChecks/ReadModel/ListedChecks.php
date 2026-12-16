<?php

declare(strict_types=1);

namespace App\Application\ListChecks\ReadModel;

use RuntimeException;

/** The checks as a list reads them, each with the versions it published. It can be down: that throws. */
interface ListedChecks
{
    /**
     * Up to `$first` checks, newest first, after the check with the id given (from the newest when
     * null).
     *
     * @param int<1, 100> $first
     * @throws RuntimeException the store is down
     */
    public function checks(int $first, ?string $afterId): CheckPage;
}
