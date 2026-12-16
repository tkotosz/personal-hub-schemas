<?php

declare(strict_types=1);

namespace App\Application\CheckCandidate\Component;

use App\Application\CheckCandidate\Data\CandidateToCheck;
use App\Application\CheckCandidate\Data\Compared;
use App\Domain\ApiComparison;
use App\Domain\ComposedApi;
use App\Domain\KnownOperation;
use App\Domain\Registry;
use App\Domain\Variant;

/**
 * The candidate compared with the live version of each API: the changes, the known operations it
 * would break, and the services whose subgraph differs. The store can be down: that throws.
 */
final readonly class CompareWithLive
{
    public function __construct(private Registry $registry, private ApiComparison $comparison)
    {
    }

    public function __invoke(CandidateToCheck $asked): Compared
    {
        $live = ['admin' => null, 'public' => null];
        $changedServices = [];
        $changes = [];
        $broken = [];
        foreach (Variant::cases() as $variant) {
            $version = $this->registry->live($variant);
            $live[$variant->value] = $version;
            $before = $version?->api;
            $after = $asked->candidate->api($variant);
            $changedServices = [...$changedServices, ...ComposedApi::changedServices($before, $after)];
            $changes = [
                ...$changes,
                ...$this->comparison->changes($variant, $before?->apiSchema, $after?->apiSchema),
            ];
            if ($before !== null && $after !== null) {
                $broken = [...$broken, ...$this->comparison->broken(
                    $variant,
                    $before->apiSchema,
                    $after->apiSchema,
                    array_values(array_filter(
                        $asked->operations,
                        static fn (KnownOperation $o): bool => $o->variant === $variant,
                    )),
                )];
            }
        }
        $changedServices = array_values(array_unique($changedServices));
        sort($changedServices, SORT_STRING);

        return new Compared($asked, $live, $changedServices, $changes, $broken);
    }
}
