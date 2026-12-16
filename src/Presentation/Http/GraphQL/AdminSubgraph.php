<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ListChecks\Data\ChecksQuery;
use App\Application\ListChecks\ListChecks;
use App\Application\ListVersions\Data\VersionsQuery;
use App\Application\ListVersions\ListVersions;
use App\Domain\BrokenOperation;
use App\Domain\Change;
use App\Domain\Check;
use App\Domain\Variant;
use App\Domain\Version;
use DateTimeImmutable;
use DateTimeZone;
use PersonalHub\Sdk\GraphQL\Connection;
use RuntimeException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): the history of the
 * APIs, read only. Each list runs its use case; a store that is down (a `BrokenPipe`) is a GraphQL
 * error, as the conventions say. Checking and publishing are not here: only the platform's
 * composition does that, over the HTTP API.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.schemaVersions' => fn (mixed $root, array $args): array => $this->versions($args),
                'Query.schemaChecks' => fn (mixed $root, array $args): array => $this->checks($args),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function versions(array $args): array
    {
        $variant = Variant::tryFrom(strtolower(is_string($args['variant'] ?? null) ? $args['variant'] : ''))
            ?? throw new RuntimeException('No such variant');
        $page = $this->pipelines->run(ListVersions::class, new VersionsQuery(
            $variant,
            self::first($args),
            Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null),
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The versions could not be read', 0, $page->exception);
        }

        return self::connection(array_map(self::version(...), $page->versions), $page->hasNextPage, $page->totalCount);
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function checks(array $args): array
    {
        $page = $this->pipelines->run(ListChecks::class, new ChecksQuery(
            self::first($args),
            Connection::decodeCursor(is_string($args['after'] ?? null) ? $args['after'] : null),
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The checks could not be read', 0, $page->exception);
        }

        return self::connection(array_map(self::check(...), $page->checks), $page->hasNextPage, $page->totalCount);
    }

    /**
     * @param array<string, mixed> $args
     * @return int<1, 100>
     */
    private static function first(array $args): int
    {
        return max(1, min(100, Connection::first(is_int($args['first'] ?? null) ? $args['first'] : null)));
    }

    /**
     * @param list<array{id: string}&array<string, mixed>> $nodes
     * @return array<string, mixed>
     */
    private static function connection(array $nodes, bool $hasNextPage, int $totalCount): array
    {
        $last = $nodes === [] ? null : $nodes[array_key_last($nodes)];

        return [
            'nodes' => $nodes,
            'pageInfo' => [
                'hasNextPage' => $hasNextPage,
                'endCursor' => $last === null ? null : Connection::encodeCursor($last['id']),
            ],
            'totalCount' => $totalCount,
        ];
    }

    /** @return array{id: string}&array<string, mixed> */
    private static function version(Version $version): array
    {
        $subgraphs = [];
        foreach ($version->api->subgraphs ?? [] as $service => $sdl) {
            $subgraphs[] = ['service' => $service, 'sdl' => $sdl->asString()];
        }

        return [
            'id' => $version->id,
            'variant' => strtoupper($version->variant->value),
            'number' => $version->number,
            'publishedAt' => self::time($version->publishedAt),
            'apiSchema' => $version->api?->apiSchema->asString(),
            'subgraphs' => $subgraphs,
            'changedServices' => $version->changedServices,
            'changes' => array_map(self::change(...), $version->changes),
            'acceptedBreaking' => $version->acceptedBreaking,
            'checkId' => $version->checkId,
        ];
    }

    /** @return array{id: string}&array<string, mixed> */
    private static function check(Check $check): array
    {
        return [
            'id' => $check->id,
            'kind' => strtoupper($check->kind->value),
            'service' => $check->service,
            'checkedAt' => self::time($check->checkedAt),
            'outcome' => strtoupper($check->outcome->value),
            'changedServices' => $check->changedServices,
            'changes' => array_map(self::change(...), $check->changes),
            'brokenOperations' => array_map(static fn (BrokenOperation $b): array => [
                'variant' => strtoupper($b->variant->value),
                'source' => $b->source,
                'name' => $b->name,
                'message' => $b->message,
            ], $check->brokenOperations),
            'published' => array_map(self::version(...), $check->published),
        ];
    }

    /** @return array<string, string> */
    private static function change(Change $change): array
    {
        return [
            'variant' => strtoupper($change->variant->value),
            'level' => strtoupper($change->level->value),
            'kind' => $change->kind,
            'message' => $change->message,
        ];
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
