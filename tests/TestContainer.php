<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\ListChecks\ReadModel\ListedChecks;
use App\Application\ListVersions\ReadModel\ListedVersions;
use App\Domain\Registry;
use App\Infrastructure\InMemory\InMemoryRegistry;
use App\Presentation\Http\Callers;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * registry in place of PostgreSQL, the tests' clock and token secret, and an SQLite database in
 * memory with the tables the metrics read: what the application tests (Behat calls `create()` for
 * each scenario, behat.php), the port tests and the end-to-end tests run on. The APIs are compared
 * by the real comparison (webonyx/graphql-php): its rules are the service's.
 */
final class TestContainer
{
    /** the token secret of the tests' callers (`tokenFor()`) */
    public const string SECRET = 'test-secret';

    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $registry = new InMemoryRegistry();
        $clock = new TestClock();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryRegistry::class => $registry,
            Registry::class => $registry,
            ListedVersions::class => $registry,
            ListedChecks::class => $registry,
            TestClock::class => $clock,
            ClockInterface::class => $clock,
            Callers::class => new Callers(self::SECRET),
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** A caller's token, as personal-hub's bin/service-token makes it, with the tests' secret. */
    public static function tokenFor(string $caller): string
    {
        return $caller . '.' . rtrim(
            strtr(base64_encode(hash_hmac('sha256', "personal-hub:$caller", self::SECRET, true)), '+/', '-_'),
            '=',
        );
    }

    /** SQLite in memory with the tables the metrics read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE versions (variant TEXT, number INTEGER)');
        $pdo->exec('CREATE TABLE checks (outcome TEXT)');

        return $pdo;
    }
}
