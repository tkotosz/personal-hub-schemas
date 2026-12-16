<?php

declare(strict_types=1);

namespace App\Presentation\Http\Live;

use App\Application\ReadLive\Data\LiveApis;
use App\Application\ReadLive\Data\LiveQuery;
use App\Application\ReadLive\ReadLive;
use App\Presentation\Http\Callers;
use App\Presentation\Http\Json;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The caller checked (the owner only), the live versions answered (200), or 503 when the store is down. */
final readonly class AnswerLive
{
    public function __construct(private Callers $callers, private Pipelines $pipelines, private Respond $respond)
    {
    }

    /** @param Matched<array{}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        if ($this->callers->of($matched->request) !== Callers::OWNER) {
            return $this->respond->json(401, ['error' => 'unauthorized'])->withHeader('WWW-Authenticate', 'Bearer');
        }
        $live = $this->pipelines->run(ReadLive::class, new LiveQuery());

        return match (true) {
            $live instanceof LiveApis => $this->respond->json(200, [
                'admin' => $live->admin === null ? null : Json::liveVersion($live->admin),
                'public' => $live->public === null ? null : Json::liveVersion($live->public),
            ]),
            $live instanceof BrokenPipe => $this->respond->json(503, ['error' => 'unavailable']),
        };
    }
}
