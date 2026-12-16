<?php

declare(strict_types=1);

namespace App\Application\CheckCandidate\Data;

use App\Domain\Candidate;
use App\Domain\CheckKind;
use App\Domain\KnownOperation;

/**
 * The command: a candidate to check against the live APIs, with the operations clients are known
 * to send; published when asked and the check allows it, breaking changes accepted only when asked.
 */
final readonly class CandidateToCheck
{
    /**
     * @param ?string $service the service a deploy check is for
     * @param list<KnownOperation> $operations
     */
    public function __construct(
        public CheckKind $kind,
        public ?string $service,
        public bool $publish,
        public bool $acceptBreaking,
        public Candidate $candidate,
        public array $operations,
    ) {
    }
}
