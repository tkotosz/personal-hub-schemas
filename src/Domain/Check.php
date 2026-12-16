<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A candidate checked against the live APIs: what it would change, and what was decided. */
final readonly class Check
{
    /**
     * @param non-empty-string $id a UUIDv7
     * @param ?string $service the service a deploy check was for
     * @param list<string> $changedServices the services whose subgraph differs from the live one
     * @param list<Change> $changes
     * @param list<BrokenOperation> $brokenOperations
     * @param list<Version> $published the versions it published (none when refused, unchanged, or
     *     not asked to publish)
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public CheckKind $kind,
        public ?string $service,
        public DateTimeImmutable $checkedAt,
        public Outcome $outcome,
        public array $changedServices,
        public array $changes,
        public array $brokenOperations,
        public array $published,
    ) {
    }
}
