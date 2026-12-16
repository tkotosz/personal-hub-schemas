<?php

declare(strict_types=1);

namespace App\Application\CheckCandidate\Data;

use App\Domain\BrokenOperation;
use App\Domain\Change;
use App\Domain\Variant;
use App\Domain\Version;

/** The candidate compared with the live APIs: what it would change, before anything is decided. */
final readonly class Compared
{
    /**
     * @param array{admin: ?Version, public: ?Version} $live the live version of each API
     * @param list<string> $changedServices
     * @param list<Change> $changes
     * @param list<BrokenOperation> $broken
     */
    public function __construct(
        public CandidateToCheck $asked,
        public array $live,
        public array $changedServices,
        public array $changes,
        public array $broken,
    ) {
    }

    public function live(Variant $variant): ?Version
    {
        return $this->live[$variant->value];
    }
}
