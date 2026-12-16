<?php

declare(strict_types=1);

namespace App\Domain;

/** How two versions of an API compare, by GraphQL's rules. */
interface ApiComparison
{
    /** Why an API schema can't be read (it does not parse, or does not build); null when it can. */
    public function problem(Sdl $apiSchema): ?string;

    /**
     * Every change from the live API schema to the candidate's: breaking and dangerous ones, and
     * the safe additions. A null schema is an API no service offers.
     *
     * @return list<Change>
     */
    public function changes(Variant $variant, ?Sdl $live, ?Sdl $candidate): array;

    /**
     * The operations of these documents the live API answers and the candidate would not. One the
     * live API does not answer either is not this change's doing: it is left out.
     *
     * @param list<KnownOperation> $operations this variant's
     * @return list<BrokenOperation>
     */
    public function broken(Variant $variant, Sdl $live, Sdl $candidate, array $operations): array;
}
