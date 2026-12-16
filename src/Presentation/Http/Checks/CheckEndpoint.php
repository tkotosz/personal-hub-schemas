<?php

declare(strict_types=1);

namespace App\Presentation\Http\Checks;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * POST /checks: the platform's composition (personal-hub's bin/compose-schema and bin/schema-check,
 * as the owner) asks whether a candidate may go live, and has it published when it may.
 */
final readonly class CheckEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Check endpoint')
            ->pipe(Route::post('/checks'))
            ->pipe(AnswerCheck::class);
    }
}
