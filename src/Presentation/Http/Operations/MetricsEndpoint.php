<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `schemas_…`, read from the
 * database at each scrape: the live version of each API, and the checks by outcome (a refused one
 * means the gateways stay on the last live API until the cause is fixed or accepted).
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        $live = $this->grouped('SELECT variant, MAX(number) FROM versions GROUP BY variant');
        $checks = $this->grouped('SELECT outcome, COUNT(*) FROM checks GROUP BY outcome');

        return implode("\n", [
            '# HELP schemas_live_version The number of each API\'s live version (0 before the first).',
            '# TYPE schemas_live_version gauge',
            ...array_map(
                static fn (string $variant): string => "schemas_live_version{variant=\"$variant\"} "
                    . ($live[$variant] ?? 0),
                ['admin', 'public'],
            ),
            '# HELP schemas_checks Checks kept, by outcome.',
            '# TYPE schemas_checks gauge',
            ...array_map(
                static fn (string $outcome): string => "schemas_checks{outcome=\"$outcome\"} "
                    . ($checks[$outcome] ?? 0),
                ['passed', 'refused', 'accepted'],
            ),
        ]) . "\n";
    }

    /** @return array<string, int> the second column by the first */
    private function grouped(string $query): array
    {
        $rows = $this->pdo->query($query);
        $grouped = [];
        foreach ($rows === false ? [] : $rows->fetchAll(PDO::FETCH_NUM) as $row) {
            if (is_array($row) && is_string($row[0] ?? null)) {
                $grouped[$row[0]] = is_numeric($row[1] ?? null) ? (int) $row[1] : 0;
            }
        }

        return $grouped;
    }
}
