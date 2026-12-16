<?php

declare(strict_types=1);

use App\Application\ListChecks\ReadModel\ListedChecks;
use App\Application\ListVersions\ReadModel\ListedVersions;
use App\Domain\ApiComparison;
use App\Domain\Ids;
use App\Domain\Registry;
use App\Infrastructure\GraphQL\GraphQLComparison;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresRegistry;
use App\Infrastructure\SystemClock;
use App\Infrastructure\Uuid7;
use App\Presentation\Cli\Cli;
use App\Presentation\Http\Api;
use App\Presentation\Http\Callers;
use App\Presentation\Http\Middleware;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use OpenTelemetry\API\Globals;
use PersonalHub\Sdk\Correlation\CorrelationId;
use PersonalHub\Sdk\Logging\LogContext;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Tkotosz\Container\Container;
use Turnout\Application;
use Turnout\Console\Commands;
use Turnout\Environment;
use Turnout\Http\Middlewares;
use Turnout\OpenTelemetry\Spans;
use Turnout\Pipeline\Observer;
use Turnout\Trace\Keep;
use Turnout\Trace\Traces;

// What autowiring can't handle: every other class is created from its constructor. The settings
// come from environment variables (personal-hub's bin/platform-services writes them into
// var/platform-services/schemas.env; its compose.yaml passes them on).

// a setting the service cannot run without
$required = static fn (Container $c, string $name): string => $c->get(Environment::class)->variable($name)
    ?? throw new LogicException("$name is not set (personal-hub's bin/platform-services writes it)");

return [
    // the service over HTTP, the middleware every request goes through first, its console commands
    Application::class => Api::class,
    Middlewares::class => Middleware::class,
    Commands::class => Cli::class,

    // its database
    PDO::class => static fn (Container $c): PDO => Connection::fromUrl($required($c, 'DATABASE_URL')),

    // the checks and versions, kept and read in PostgreSQL; APIs compared by webonyx/graphql-php
    Registry::class => PostgresRegistry::class,
    ListedVersions::class => PostgresRegistry::class,
    ListedChecks::class => PostgresRegistry::class,
    ApiComparison::class => GraphQLComparison::class,
    Ids::class => Uuid7::class,
    ClockInterface::class => SystemClock::class,

    // who calls the HTTP API: only the owner's token (OWNER_TOKEN) is let in, checked with the
    // platform's token secret
    Callers::class => static fn (Container $c): Callers => new Callers($required($c, 'SERVICE_TOKEN_SECRET')),

    // log lines: JSON on the error output, with service, level, correlationId and traceId
    // (personal-hub contract); LOG_LEVEL sets the lowest level written (info by default). The
    // kernel logs a step that threw with this logger (Turnout's LogFailures): its run's id
    // (`runId`, the name of the run's file in var/traces) is copied beside traceId, under "extra"
    CorrelationId::class => static fn (): CorrelationId => new CorrelationId(),
    LoggerInterface::class => static fn (Container $c): LoggerInterface => new Logger(
        'schemas',
        [new StreamHandler('php://stderr', match ($c->get(Environment::class)->variable('LOG_LEVEL')) {
            'debug' => Level::Debug,
            'notice' => Level::Notice,
            'warning' => Level::Warning,
            'error' => Level::Error,
            default => Level::Info,
        })->setFormatter(new JsonFormatter())],
        [
            new LogContext($c->get(CorrelationId::class), 'schemas'),
            static fn (LogRecord $record): LogRecord => is_string($record->context['runId'] ?? null)
                ? $record->with(extra: [...$record->extra, 'runId' => $record->context['runId']])
                : $record,
        ],
    ),

    // the runs where something broke (a step threw), kept to replay (README "Failed runs"):
    // without values, at most 200 a pipeline, the oldest removed first, in var/traces (a volume in
    // personal-hub's compose.yaml). The tests keep none (TestContainer).
    Traces::class => static fn (): Traces => new Traces(
        dirname(__DIR__) . '/var/traces',
        Keep::Failures,
        values: false,
        most: 200,
        root: dirname(__DIR__),
    ),

    // a span for every run and each of its stages (tkotosz/turnout-opentelemetry), from the
    // tracer provider OpenTelemetry's autoloading set up (OTEL_* in compose.yaml): a run's span
    // is a child of the span current when it starts (the request's)
    Observer::class => static fn (): Observer => new Spans(Globals::tracerProvider()->getTracer('turnout')),
];
