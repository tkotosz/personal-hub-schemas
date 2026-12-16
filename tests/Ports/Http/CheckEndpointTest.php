<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\CheckCandidate\CheckCandidate;
use App\Application\CheckCandidate\Data\CandidateToCheck;
use App\Domain\Candidate;
use App\Domain\CheckKind;
use App\Domain\ComposedApi;
use App\Domain\InvalidSchema;
use App\Domain\KnownOperation;
use App\Domain\Outcome;
use App\Domain\Variant;
use App\Presentation\Http\Checks\CheckEndpoint;
use App\Tests\Support\Examples;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the check endpoint on requests, a stand-in in place of its use case: the caller
 * checked, the body read into the command, each result answered with its status.
 */
final class CheckEndpointTest extends TestCase
{
    public function testTheBodyIsTheCommandAndTheCheckIsAnswered(): void
    {
        $use = StandIn::giving(Examples::check(published: [Examples::version()]));

        $answer = self::send(TestContainer::tokenFor('owner'), [
            'kind' => 'deploy',
            'service' => 'media',
            'publish' => false,
            'acceptBreaking' => true,
            'variants' => [
                'admin' => [
                    'apiSchema' => 'type Query { entries: [String!]! }',
                    'subgraphs' => [['service' => 'media', 'sdl' => 'type Query { entries: [String!]! }']],
                ],
                'public' => null,
            ],
            'operations' => [
                ['variant' => 'admin', 'source' => 'mcp-tools/media.graphql', 'document' => '{ entries }'],
            ],
        ], $use);

        self::assertEquals(new CandidateToCheck(
            CheckKind::Deploy,
            'media',
            false,
            true,
            new Candidate(
                new ComposedApi(Examples::sdl('type Query { entries: [String!]! }'), [
                    'media' => Examples::sdl('type Query { entries: [String!]! }'),
                ]),
                null,
            ),
            [new KnownOperation(Variant::Admin, 'mcp-tools/media.graphql', '{ entries }')],
        ), $use->received());
        self::assertSame(200, $answer->getStatusCode());
        self::assertSame([
            'id' => Examples::CHECK,
            'kind' => 'compose',
            'service' => null,
            'checkedAt' => '2026-12-16T09:00:00.000Z',
            'outcome' => 'passed',
            'published' => [['variant' => 'admin', 'id' => Examples::VERSION, 'number' => 1]],
            'changedServices' => ['media'],
            'changes' => [[
                'variant' => 'admin',
                'level' => 'breaking',
                'kind' => 'FIELD_REMOVED',
                'message' => 'Entry.year was removed.',
            ]],
            'brokenOperations' => [[
                'variant' => 'admin',
                'source' => 'mcp-tools/media.graphql',
                'name' => 'Years',
                'message' => 'Cannot query field "year".',
            ]],
        ], Responses::json($answer));
    }

    public function testARefusedCheckIsAnsweredToo(): void
    {
        $answer = self::send(
            TestContainer::tokenFor('owner'),
            self::minimal(),
            StandIn::giving(Examples::check(outcome: Outcome::Refused)),
        );

        self::assertSame(200, $answer->getStatusCode());
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertSame('refused', $json['outcome'] ?? null);
    }

    public function testOnlyTheOwnerMayCheck(): void
    {
        $use = StandIn::giving(Examples::check());

        self::assertSame(401, self::send(TestContainer::tokenFor('media'), self::minimal(), $use)->getStatusCode());
        self::assertSame(401, self::send('owner.forged', self::minimal(), $use)->getStatusCode());
        self::assertSame(401, self::send(null, self::minimal(), $use)->getStatusCode());
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function malformed(): iterable
    {
        yield 'no object' => ['check', 'the body is not a JSON object'];
        yield 'no kind' => [self::minimal(['kind' => 'later']), '"kind" is "compose" or "deploy"'];
        yield 'a deploy without its service' => [
            self::minimal(['kind' => 'deploy']),
            'a deploy check names its "service"',
        ];
        yield 'no variants' => [
            self::minimal(['variants' => 'admin']),
            '"variants" is an object with "admin" and "public"',
        ];
        yield 'a variant without its schema' => [
            self::minimal(['variants' => ['admin' => ['subgraphs' => []]]]),
            '"variants.admin" is null or an object with "apiSchema" and "subgraphs"',
        ];
        yield 'a service twice' => [
            self::minimal(['variants' => ['admin' => ['apiSchema' => 'type Query { a: Int }', 'subgraphs' => [
                ['service' => 'media', 'sdl' => 'type Query { a: Int }'],
                ['service' => 'media', 'sdl' => 'type Query { a: Int }'],
            ]]]]),
            '"variants.admin.subgraphs" names media twice',
        ];
        yield 'an operation without its variant' => [
            self::minimal(['operations' => [['source' => 'x', 'document' => '{ a }']]]),
            'each of "operations" has a "variant" (admin or public), a "source" and a "document"',
        ];
    }

    #[DataProvider('malformed')]
    public function testAMalformedBodyIs400WithWhatIsWrong(mixed $body, string $message): void
    {
        $answer = self::send(TestContainer::tokenFor('owner'), $body, StandIn::giving(Examples::check()));

        self::assertSame(400, $answer->getStatusCode());
        self::assertSame(['error' => 'malformed', 'message' => $message], Responses::json($answer));
    }

    public function testAnEmptySchemaIs422(): void
    {
        $answer = self::send(
            TestContainer::tokenFor('owner'),
            self::minimal(['variants' => ['admin' => ['apiSchema' => ' ', 'subgraphs' => []]]]),
            StandIn::giving(Examples::check()),
        );

        self::assertSame(422, $answer->getStatusCode());
        self::assertSame(
            ['error' => 'invalid_schema', 'message' => "the admin API schema can't be read: it is empty"],
            Responses::json($answer),
        );
    }

    public function testASchemaTheUseCaseCantReadIs422(): void
    {
        $answer = self::send(
            TestContainer::tokenFor('owner'),
            self::minimal(),
            StandIn::giving(new InvalidSchema('the admin API schema', 'Unknown type "Entry".')),
        );

        self::assertSame(422, $answer->getStatusCode());
    }

    public function testAStoreThatIsDownIs503(): void
    {
        $answer = self::send(
            TestContainer::tokenFor('owner'),
            self::minimal(),
            StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'KeepCheck')),
        );

        self::assertSame(503, $answer->getStatusCode());
        self::assertSame(['error' => 'unavailable'], Responses::json($answer));
    }

    /**
     * A body that passes, with these fields in place of its own.
     *
     * @param array<string, mixed> $with
     * @return array<string, mixed>
     */
    private static function minimal(array $with = []): array
    {
        return [
            ...['kind' => 'compose', 'publish' => true, 'variants' => ['admin' => null, 'public' => null]],
            ...$with,
        ];
    }

    private static function send(?string $token, mixed $body, StandIn $use): ResponseInterface
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with(
                [CheckCandidate::class => $use],
            ),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(CheckEndpoint::class);
        $request = Requests::json('/checks', $body);
        $answer = $endpoint($token === null ? $request : Requests::withToken($request, $token));
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return Responses::of($answer);
    }
}
