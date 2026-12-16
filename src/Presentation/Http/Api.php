<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Presentation\Http\Checks\CheckEndpoint;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Presentation\Http\Live\LiveEndpoint;
use App\Presentation\Http\Operations\HealthEndpoint;
use App\Presentation\Http\Operations\MetricsEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Application;
use Turnout\Http\NoSuchRoute;
use Turnout\Http\ServerError;
use Turnout\Pipeline\Pipeline;

/**
 * The service over HTTP, on the platform's network only (no route from outside): its GraphQL
 * subgraph (the history, through the gateways), the HTTP API of the platform's composition (checks,
 * the live versions), and the contract's operations endpoints; then a request no route takes (404),
 * and an exception (500).
 */
final readonly class Api implements Application
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, never> */
    public function pipeline(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'schemas')
            ->pipe(Pipeline::choose(
                AdminGraphQLEndpoint::class,
                CheckEndpoint::class,
                LiveEndpoint::class,
                HealthEndpoint::class,
                MetricsEndpoint::class,
            ))
            ->pipeError(NoSuchRoute::class)
            ->pipeError(ServerError::class);
    }
}
