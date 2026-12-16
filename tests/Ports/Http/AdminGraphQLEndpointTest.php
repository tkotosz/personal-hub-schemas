<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ListChecks\Data\ChecksQuery;
use App\Application\ListChecks\ListChecks;
use App\Application\ListChecks\ReadModel\CheckPage;
use App\Application\ListVersions\Data\VersionsQuery;
use App\Application\ListVersions\ListVersions;
use App\Application\ListVersions\ReadModel\VersionPage;
use App\Domain\Outcome;
use App\Domain\Variant;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\Support\Examples;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases: the
 * arguments made into the queries, and each page answered in GraphQL's shape.
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testVersionsAreAConnectionWithTheirSchemas(): void
    {
        $list = StandIn::giving(new VersionPage([Examples::version()], true, 3));

        $answer = self::send(self::query(
            '{ schemaVersions(variant: PUBLIC, first: 1, after: "MDFhMjcyMDAtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDA5") '
            . '{ nodes { id variant number publishedAt apiSchema subgraphs { service sdl } changedServices '
            . 'changes { variant level kind message } acceptedBreaking checkId } '
            . 'pageInfo { hasNextPage endCursor } totalCount } }',
        ), [ListVersions::class => $list]);

        self::assertEquals(
            new VersionsQuery(Variant::Public, 1, '01a27200-0000-7000-8000-000000000009'),
            $list->received(),
        );
        self::assertSame(['data' => ['schemaVersions' => [
            'nodes' => [[
                'id' => Examples::VERSION,
                'variant' => 'ADMIN',
                'number' => 1,
                'publishedAt' => '2026-12-16T09:00:00.000Z',
                'apiSchema' => 'type Query { entries: [String!]! }',
                'subgraphs' => [['service' => 'media', 'sdl' => 'type Query { entries: [String!]! }']],
                'changedServices' => ['media'],
                'changes' => [[
                    'variant' => 'ADMIN',
                    'level' => 'SAFE',
                    'kind' => 'FIELD_ADDED',
                    'message' => 'Query.entries was added.',
                ]],
                'acceptedBreaking' => false,
                'checkId' => Examples::CHECK,
            ]],
            'pageInfo' => [
                'hasNextPage' => true,
                'endCursor' => 'MDFhMjcyMDAtMDAwMC03MDAwLTgwMDAtMDAwMDAwMDAwMDAy',
            ],
            'totalCount' => 3,
        ]]], Responses::json($answer));
    }

    public function testChecksAreAConnectionWithWhatTheyPublished(): void
    {
        $list = StandIn::giving(new CheckPage(
            [Examples::check(outcome: Outcome::Accepted, published: [Examples::version()])],
            false,
            1,
        ));

        $answer = self::send(self::query(
            '{ schemaChecks { nodes { id kind service checkedAt outcome changedServices changes { level } '
            . 'brokenOperations { variant source name message } published { number } } totalCount } }',
        ), [ListChecks::class => $list]);

        self::assertEquals(new ChecksQuery(20, null), $list->received());
        self::assertSame(['data' => ['schemaChecks' => [
            'nodes' => [[
                'id' => Examples::CHECK,
                'kind' => 'COMPOSE',
                'service' => null,
                'checkedAt' => '2026-12-16T09:00:00.000Z',
                'outcome' => 'ACCEPTED',
                'changedServices' => ['media'],
                'changes' => [['level' => 'BREAKING']],
                'brokenOperations' => [[
                    'variant' => 'ADMIN',
                    'source' => 'mcp-tools/media.graphql',
                    'name' => 'Years',
                    'message' => 'Cannot query field "year".',
                ]],
                'published' => [['number' => 1]],
            ]],
            'totalCount' => 1,
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ schemaChecks { totalCount } }'),
            [ListChecks::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindChecks'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testABodyThatIsNoGraphQLRequestIs400(): void
    {
        $answer = self::send(Requests::json('/graphql/admin', ['nothing' => 'here']), []);

        self::assertSame(400, Responses::status($answer));
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::send(self::query('{ _service { sdl } }'), []));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type SchemaVersion', $json['data']['_service']['sdl']);
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
