<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ListChecks\ReadModel\CheckPage;
use App\Application\ListChecks\ReadModel\ListedChecks;
use App\Application\ListVersions\ReadModel\ListedVersions;
use App\Application\ListVersions\ReadModel\VersionPage;
use App\Domain\Check;
use App\Domain\Registry;
use App\Domain\Variant;
use App\Domain\Version;
use RuntimeException;

/** The checks and versions in memory: for the application tests. Newest first is the order they were kept in. */
final class InMemoryRegistry implements Registry, ListedVersions, ListedChecks
{
    /** @var list<Check> oldest first */
    private array $checks = [];

    /** @var list<Version> oldest first */
    private array $versions = [];

    public function live(Variant $variant): ?Version
    {
        $live = null;
        foreach ($this->versions as $version) {
            if ($version->variant === $variant) {
                $live = $version;
            }
        }

        return $live;
    }

    public function record(Check $check): void
    {
        foreach ($check->published as $version) {
            foreach ($this->versions as $kept) {
                if ($kept->variant === $version->variant && $kept->number === $version->number) {
                    throw new RuntimeException(
                        "The {$version->variant->value} API has a version $version->number already",
                    );
                }
            }
        }
        $this->checks[] = $check;
        foreach ($check->published as $version) {
            $this->versions[] = $version;
        }
    }

    public function versions(Variant $variant, int $first, ?string $afterId): VersionPage
    {
        $newestFirst = array_values(array_filter(
            array_reverse($this->versions),
            static fn (Version $v): bool => $v->variant === $variant,
        ));
        $after = self::after($newestFirst, $afterId);

        return new VersionPage(array_slice($after, 0, $first), count($after) > $first, count($newestFirst));
    }

    public function checks(int $first, ?string $afterId): CheckPage
    {
        $newestFirst = array_reverse($this->checks);
        $after = self::after($newestFirst, $afterId);

        return new CheckPage(array_slice($after, 0, $first), count($after) > $first, count($newestFirst));
    }

    /**
     * What follows the item with the id given (all of them when null, none when it is not there).
     *
     * @template T of Check|Version
     * @param list<T> $items
     * @return list<T>
     */
    private static function after(array $items, ?string $afterId): array
    {
        if ($afterId === null) {
            return $items;
        }
        foreach ($items as $position => $item) {
            if ($item->id === $afterId) {
                return array_slice($items, $position + 1);
            }
        }

        return [];
    }
}
