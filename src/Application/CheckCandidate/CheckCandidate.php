<?php

declare(strict_types=1);

namespace App\Application\CheckCandidate;

use App\Application\CheckCandidate\Component\CompareWithLive;
use App\Application\CheckCandidate\Component\KeepCheck;
use App\Application\CheckCandidate\Component\ReadSchemas;
use App\Application\CheckCandidate\Data\CandidateToCheck;
use App\Domain\Check;
use App\Domain\InvalidSchema;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: a candidate's API schemas read, compared with the live APIs, the outcome decided,
 * the check kept with the versions it publishes.
 */
final readonly class CheckCandidate
{
    /** @return Pipeline<CandidateToCheck, Check, InvalidSchema|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CandidateToCheck::class, 'Check candidate')
            ->pipe(ReadSchemas::class)
            ->pipe(CompareWithLive::class)
            ->pipe(KeepCheck::class);
    }
}
