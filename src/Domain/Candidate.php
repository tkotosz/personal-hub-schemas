<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** The APIs the platform would make live: each variant composed, or null when no service offers it. */
final readonly class Candidate
{
    #[NoThrow]
    public function __construct(public ?ComposedApi $admin, public ?ComposedApi $public)
    {
    }

    #[NoThrow]
    public function api(Variant $variant): ?ComposedApi
    {
        return match ($variant) {
            Variant::Admin => $this->admin,
            Variant::Public => $this->public,
        };
    }
}
