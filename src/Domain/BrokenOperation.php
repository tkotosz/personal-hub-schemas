<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A known operation the live API answers and a candidate would not. */
final readonly class BrokenOperation
{
    /**
     * @param string $source the document it is in (KnownOperation::$source)
     * @param ?string $name the operation's name; null for an anonymous one
     * @param string $message why the candidate would not answer it (the first validation error)
     */
    #[NoThrow]
    public function __construct(
        public Variant $variant,
        public string $source,
        public ?string $name,
        public string $message,
    ) {
    }
}
