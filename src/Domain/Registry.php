<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** Where the checks and the published versions are kept. It can be down, as a database can: that throws. */
interface Registry
{
    /**
     * The live version of an API: the last one published; null before the first.
     *
     * @throws RuntimeException the store is down
     */
    public function live(Variant $variant): ?Version;

    /**
     * Keeps a check and the versions it published, in one transaction: all of it, or nothing.
     *
     * @throws RuntimeException the store is down, or a version's number is taken (another check
     *     published first)
     */
    public function record(Check $check): void;
}
