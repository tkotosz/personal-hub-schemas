<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * What a check decided. A candidate with a breaking change, or one that breaks a known operation, is
 * refused, unless the caller accepted breaking changes on purpose; anything else passes.
 */
enum Outcome: string
{
    case Passed = 'passed';
    case Refused = 'refused';
    case Accepted = 'accepted';

    /**
     * @param list<Change> $changes
     * @param list<BrokenOperation> $broken
     */
    #[NoThrow]
    public static function of(array $changes, array $broken, bool $acceptBreaking): self
    {
        $breaking = $broken !== []
            || array_filter($changes, static fn (Change $c): bool => $c->level === ChangeLevel::Breaking) !== [];
        if (!$breaking) {
            return self::Passed;
        }

        return $acceptBreaking ? self::Accepted : self::Refused;
    }

    /** Whether a candidate with this outcome may go live. */
    #[NoThrow]
    public function allowsPublishing(): bool
    {
        return $this !== self::Refused;
    }
}
