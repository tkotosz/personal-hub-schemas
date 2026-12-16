<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** One change from the live API to a candidate. */
final readonly class Change
{
    /**
     * @param string $kind what kind of change, for example FIELD_REMOVED or FIELD_ADDED
     * @param string $message the change in words, for example "Query.files was removed."
     */
    #[NoThrow]
    public function __construct(
        public Variant $variant,
        public ChangeLevel $level,
        public string $kind,
        public string $message,
    ) {
    }
}
