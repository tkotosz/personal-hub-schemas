<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A published version of one API: what went live, and what changed from the version before. */
final readonly class Version
{
    /**
     * @param non-empty-string $id a UUIDv7
     * @param positive-int $number 1, 2, … per variant
     * @param ?ComposedApi $api null: no service offered this API in this version
     * @param list<string> $changedServices the services whose subgraph was added, removed or changed
     * @param list<Change> $changes from the version before
     * @param bool $acceptedBreaking published with breaking changes, accepted on purpose
     * @param non-empty-string $checkId the check that published it
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public Variant $variant,
        public int $number,
        public DateTimeImmutable $publishedAt,
        public ?ComposedApi $api,
        public array $changedServices,
        public array $changes,
        public bool $acceptedBreaking,
        public string $checkId,
    ) {
    }
}
