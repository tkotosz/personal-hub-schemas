<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ListChecks\ReadModel\ListedChecks;
use App\Application\ListVersions\ReadModel\ListedVersions;
use App\Domain\Check;
use App\Domain\Outcome;
use App\Domain\Registry;
use App\Domain\Variant;
use App\Domain\Version;
use App\Infrastructure\InMemory\InMemoryRegistry;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresRegistry;
use App\Tests\Support\Examples;
use Closure;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
use Turnout\Database\Migrations;

/**
 * A contract test: the same cases for the in-memory registry the application tests use and the
 * PostgreSQL one the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it to the standalone database): each case in a schema of its own, dropped after it.
 */
final class RegistryTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): (Registry&ListedVersions&ListedChecks)}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryRegistry => new InMemoryRegistry()];
        yield 'PostgreSQL' => [static fn (): PostgresRegistry => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): (Registry&ListedVersions&ListedChecks) $adapter */
    #[DataProvider('adapters')]
    public function testTheLiveVersionIsTheLastPublishedOneWithItsSchemas(Closure $adapter): void
    {
        $registry = $adapter();
        self::assertNull($registry->live(Variant::Admin));

        $registry->record(Examples::check('01a27200-0000-7000-8000-000000000011', published: [
            Examples::version('01a27200-0000-7000-8000-000000000012', 1, '01a27200-0000-7000-8000-000000000011'),
        ]));
        $second = Examples::version(
            '01a27200-0000-7000-8000-000000000022',
            2,
            '01a27200-0000-7000-8000-000000000021',
            api: Examples::api('media', 'shelves'),
            at: '2026-12-16T10:00:00.123Z',
        );
        $registry->record(Examples::check('01a27200-0000-7000-8000-000000000021', published: [$second]));

        self::assertEquals($second, $registry->live(Variant::Admin));
        self::assertNull($registry->live(Variant::Public));
    }

    /** @param Closure(): (Registry&ListedVersions&ListedChecks) $adapter */
    #[DataProvider('adapters')]
    public function testAVersionWithoutAnApiIsKeptToo(Closure $adapter): void
    {
        $registry = $adapter();
        $gone = new Version(
            '01a27200-0000-7000-8000-000000000032',
            Variant::Public,
            1,
            new DateTimeImmutable('2026-12-16T09:00:00Z'),
            null,
            ['media'],
            [],
            true,
            '01a27200-0000-7000-8000-000000000031',
        );

        $registry->record(Examples::check('01a27200-0000-7000-8000-000000000031', published: [$gone]));

        self::assertEquals($gone, $registry->live(Variant::Public));
    }

    /** @param Closure(): (Registry&ListedVersions&ListedChecks) $adapter */
    #[DataProvider('adapters')]
    public function testANumberTakenIsRefusedAndNothingOfTheCheckIsKept(Closure $adapter): void
    {
        $registry = $adapter();
        $registry->record(Examples::check('01a27200-0000-7000-8000-000000000041', published: [
            Examples::version('01a27200-0000-7000-8000-000000000042', 1, '01a27200-0000-7000-8000-000000000041'),
        ]));

        try {
            $registry->record(Examples::check('01a27200-0000-7000-8000-000000000051', published: [
                Examples::version('01a27200-0000-7000-8000-000000000052', 1, '01a27200-0000-7000-8000-000000000051'),
            ]));
            self::fail('A second version 1 was kept');
        } catch (RuntimeException) {
        }

        self::assertSame(1, $registry->checks(10, null)->totalCount);
        self::assertSame('01a27200-0000-7000-8000-000000000042', $registry->live(Variant::Admin)?->id);
    }

    /** @param Closure(): (Registry&ListedVersions&ListedChecks) $adapter */
    #[DataProvider('adapters')]
    public function testVersionsAreListedNewestFirstAPageAtATimePerApi(Closure $adapter): void
    {
        $registry = $adapter();
        foreach ([1, 2, 3] as $number) {
            $check = "01a27200-0000-7000-8000-00000000006$number";
            $registry->record(Examples::check($check, at: "2026-12-16T09:00:0$number.000Z", published: [
                Examples::version("01a27200-0000-7000-8000-00000000007$number", $number, $check),
            ]));
        }

        $page = $registry->versions(Variant::Admin, 2, null);
        self::assertSame([3, 2], array_map(static fn (Version $v): int => $v->number, $page->versions));
        self::assertTrue($page->hasNextPage);
        self::assertSame(3, $page->totalCount);

        $rest = $registry->versions(Variant::Admin, 2, '01a27200-0000-7000-8000-000000000072');
        self::assertSame([1], array_map(static fn (Version $v): int => $v->number, $rest->versions));
        self::assertFalse($rest->hasNextPage);
        self::assertSame(0, $registry->versions(Variant::Public, 2, null)->totalCount);
    }

    /** @param Closure(): (Registry&ListedVersions&ListedChecks) $adapter */
    #[DataProvider('adapters')]
    public function testChecksAreListedNewestFirstWithWhatTheyPublished(Closure $adapter): void
    {
        $registry = $adapter();
        $refused = Examples::check(
            '01a27200-0000-7000-8000-000000000081',
            Outcome::Refused,
            at: '2026-12-16T09:00:01.000Z',
        );
        $passed = Examples::check('01a27200-0000-7000-8000-000000000082', at: '2026-12-16T09:00:02.000Z', published: [
            Examples::version('01a27200-0000-7000-8000-000000000083', 1, '01a27200-0000-7000-8000-000000000082'),
        ]);
        $registry->record($refused);
        $registry->record($passed);

        $page = $registry->checks(1, null);
        self::assertEquals([$passed], $page->checks);
        self::assertTrue($page->hasNextPage);
        self::assertSame(2, $page->totalCount);

        $rest = $registry->checks(1, $passed->id);
        self::assertEquals([$refused], $rest->checks);
        self::assertFalse($rest->hasNextPage);
    }

    private static function postgres(): PostgresRegistry
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresRegistry(self::$pdo);
    }
}
