<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and a candidate
 * checked over the HTTP API and read back as a version through GraphQL. The rules are the
 * feature's, the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("schemas_live_version{variant=\"admin\"} 0\n", (string) $metrics->getBody());
        self::assertStringContainsString("schemas_checks{outcome=\"refused\"} 0\n", (string) $metrics->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testACandidatePublishedIsReadBackAsTheLiveVersion(): void
    {
        $kernel = TestContainer::kernel();
        $schema = 'type Query { entries: [String!]! }';

        $check = $kernel->handle(Requests::withToken(Requests::json('/checks', [
            'kind' => 'compose',
            'publish' => true,
            'variants' => [
                'admin' => ['apiSchema' => $schema, 'subgraphs' => [['service' => 'media', 'sdl' => $schema]]],
                'public' => null,
            ],
            'operations' => [],
        ]), TestContainer::tokenFor('owner')));
        $versions = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ schemaVersions(variant: ADMIN) { nodes { number changedServices } totalCount } }',
        ]));
        $live = $kernel->handle(Requests::withToken(Requests::get('/live'), TestContainer::tokenFor('owner')));

        $checked = Responses::json($check);
        self::assertIsArray($checked);
        self::assertSame('passed', $checked['outcome'] ?? null);
        self::assertSame(
            ['data' => ['schemaVersions' => [
                'nodes' => [['number' => 1, 'changedServices' => ['media']]],
                'totalCount' => 1,
            ]]],
            Responses::json($versions),
        );
        $json = Responses::json($live);
        self::assertIsArray($json);
        self::assertIsArray($json['admin'] ?? null);
        self::assertSame([['service' => 'media', 'sdl' => $schema]], $json['admin']['subgraphs'] ?? null);
    }
}
