<?php

declare(strict_types=1);

namespace App\Presentation\Http\Live;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /live: the live version of each API with its subgraphs' schemas, for the platform's check
 * before a deploy (personal-hub's bin/schema-check composes the service's new subgraph with them).
 */
final readonly class LiveEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Live endpoint')
            ->pipe(Route::get('/live'))
            ->pipe(AnswerLive::class);
    }
}
