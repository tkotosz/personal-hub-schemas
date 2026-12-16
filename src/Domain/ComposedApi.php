<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * One API as the platform composed it: the API schema clients see, and the subgraph schema of
 * every service in it, by service name (sorted by name).
 */
final readonly class ComposedApi
{
    /** @var array<string, Sdl> */
    public array $subgraphs;

    /** @param array<string, Sdl> $subgraphs by service name */
    #[NoThrow]
    public function __construct(public Sdl $apiSchema, array $subgraphs)
    {
        ksort($subgraphs, SORT_STRING);
        $this->subgraphs = $subgraphs;
    }

    /** Whether two are the same API: the same API schema and the same services with the same subgraphs. */
    public static function same(?self $one, ?self $other): bool
    {
        if ($one === null || $other === null) {
            return $one === $other;
        }

        return $one->apiSchema->equals($other->apiSchema)
            && self::hashes($one->subgraphs) === self::hashes($other->subgraphs);
    }

    /**
     * The services whose subgraph was added, removed or changed from one to the other, sorted.
     *
     * @return list<string>
     */
    public static function changedServices(?self $live, ?self $candidate): array
    {
        $before = self::hashes($live->subgraphs ?? []);
        $after = self::hashes($candidate->subgraphs ?? []);
        $changed = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $service) {
            if (($before[$service] ?? null) !== ($after[$service] ?? null)) {
                $changed[] = $service;
            }
        }
        sort($changed, SORT_STRING);

        return $changed;
    }

    /**
     * @param array<string, Sdl> $subgraphs
     * @return array<string, string>
     */
    private static function hashes(array $subgraphs): array
    {
        return array_map(static fn (Sdl $sdl): string => $sdl->hash(), $subgraphs);
    }
}
