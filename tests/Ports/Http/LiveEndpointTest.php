<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ReadLive\Data\LiveApis;
use App\Application\ReadLive\Data\LiveQuery;
use App\Application\ReadLive\ReadLive;
use App\Presentation\Http\Live\LiveEndpoint;
use App\Tests\Support\Examples;
use App\Tests\TestContainer;
use LogicException;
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

/** A port test: the live endpoint, a stand-in in place of its use case: the caller checked, the versions answered. */
final class LiveEndpointTest extends TestCase
{
    public function testTheLiveVersionsAreAnsweredWithTheirSubgraphs(): void
    {
        $use = StandIn::giving(new LiveApis(Examples::version(), null));

        $answer = self::send(TestContainer::tokenFor('owner'), $use);

        self::assertEquals(new LiveQuery(), $use->received());
        self::assertSame([
            'admin' => [
                'id' => Examples::VERSION,
                'number' => 1,
                'publishedAt' => '2026-12-16T09:00:00.000Z',
                'subgraphs' => [['service' => 'media', 'sdl' => 'type Query { entries: [String!]! }']],
            ],
            'public' => null,
        ], Responses::json($answer));
    }

    public function testOnlyTheOwnerMayRead(): void
    {
        $answer = self::send(TestContainer::tokenFor('media'), StandIn::giving(new LiveApis(null, null)));

        self::assertSame(401, $answer->getStatusCode());
    }

    public function testAStoreThatIsDownIs503(): void
    {
        $answer = self::send(
            TestContainer::tokenFor('owner'),
            StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindLive')),
        );

        self::assertSame(503, $answer->getStatusCode());
    }

    private static function send(string $token, StandIn $use): ResponseInterface
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with(
                [ReadLive::class => $use],
            ),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(LiveEndpoint::class);
        $answer = $endpoint(Requests::withToken(Requests::get('/live'), $token));
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return Responses::of($answer);
    }
}
