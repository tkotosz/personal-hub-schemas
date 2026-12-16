<?php

declare(strict_types=1);

namespace App\Application\ReadLive\Component;

use App\Application\ReadLive\Data\LiveApis;
use App\Application\ReadLive\Data\LiveQuery;
use App\Domain\Registry;
use App\Domain\Variant;

/** The live versions, from the store. The store can be down: that throws. */
final readonly class FindLive
{
    public function __construct(private Registry $registry)
    {
    }

    public function __invoke(LiveQuery $query): LiveApis
    {
        return new LiveApis($this->registry->live(Variant::Admin), $this->registry->live(Variant::Public));
    }
}
