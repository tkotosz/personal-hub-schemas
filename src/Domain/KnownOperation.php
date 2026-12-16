<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * A GraphQL document a client is known to send: a service's MCP tool file, or a registered public
 * operation. It may hold several operations; each is checked on its own.
 */
final readonly class KnownOperation
{
    /** @param string $source where it comes from, for people ("mcp-tools/media.graphql") */
    #[NoThrow]
    public function __construct(public Variant $variant, public string $source, public string $document)
    {
    }
}
