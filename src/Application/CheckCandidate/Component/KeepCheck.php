<?php

declare(strict_types=1);

namespace App\Application\CheckCandidate\Component;

use App\Application\CheckCandidate\Data\Compared;
use App\Domain\Change;
use App\Domain\Check;
use App\Domain\ComposedApi;
use App\Domain\Ids;
use App\Domain\Outcome;
use App\Domain\Registry;
use App\Domain\Variant;
use App\Domain\Version;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The outcome decided, and the check kept with the versions it publishes: when asked to publish
 * and the outcome allows it, a new version of each API that differs from its live one (none when
 * nothing changed). The store can be down, or another check can publish first: that throws.
 */
final readonly class KeepCheck
{
    public function __construct(private Registry $registry, private Ids $ids, private ClockInterface $clock)
    {
    }

    public function __invoke(Compared $compared): Check
    {
        $asked = $compared->asked;
        $now = $this->clock->now();
        $id = $this->ids->next($now);
        $outcome = Outcome::of($compared->changes, $compared->broken, $asked->acceptBreaking);
        $published = [];
        if ($asked->publish && $outcome->allowsPublishing()) {
            foreach (Variant::cases() as $variant) {
                $version = $this->version($compared, $variant, $outcome, $id, $now);
                if ($version !== null) {
                    $published[] = $version;
                }
            }
        }
        $check = new Check(
            $id,
            $asked->kind,
            $asked->service,
            $now,
            $outcome,
            $compared->changedServices,
            $compared->changes,
            $compared->broken,
            $published,
        );
        $this->registry->record($check);

        return $check;
    }

    /** @param non-empty-string $checkId */
    private function version(
        Compared $compared,
        Variant $variant,
        Outcome $outcome,
        string $checkId,
        DateTimeImmutable $now,
    ): ?Version {
        $live = $compared->live($variant);
        $api = $compared->asked->candidate->api($variant);
        if (ComposedApi::same($live?->api, $api)) {
            return null;
        }

        return new Version(
            $this->ids->next($now),
            $variant,
            ($live->number ?? 0) + 1,
            $now,
            $api,
            ComposedApi::changedServices($live?->api, $api),
            array_values(array_filter($compared->changes, static fn (Change $c): bool => $c->variant === $variant)),
            $outcome === Outcome::Accepted,
            $checkId,
        );
    }
}
