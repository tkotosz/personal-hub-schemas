<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A schema that can't be read: empty, or an API schema that does not build. */
final readonly class InvalidSchema implements DomainError
{
    /**
     * @param string $what which schema, in words ("the admin API schema", "the subgraph of media")
     * @param string $problem why it can't be read
     */
    #[NoThrow]
    public function __construct(public string $what, public string $problem)
    {
    }
}
