<?php

declare(strict_types=1);

namespace App\Application\ReadLive\Data;

use App\Domain\Version;

/** The live version of each API; null before its first. */
final readonly class LiveApis
{
    public function __construct(public ?Version $admin, public ?Version $public)
    {
    }
}
