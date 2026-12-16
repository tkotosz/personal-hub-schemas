<?php

declare(strict_types=1);

namespace App\Application\ReadLive;

use App\Application\ReadLive\Component\FindLive;
use App\Application\ReadLive\Data\LiveApis;
use App\Application\ReadLive\Data\LiveQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the live version of each API, for a check before a deploy. */
final readonly class ReadLive
{
    /** @return Pipeline<LiveQuery, LiveApis, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(LiveQuery::class, 'Read live')
            ->pipe(FindLive::class);
    }
}
