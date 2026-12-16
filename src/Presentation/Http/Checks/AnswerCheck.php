<?php

declare(strict_types=1);

namespace App\Presentation\Http\Checks;

use App\Application\CheckCandidate\CheckCandidate;
use App\Domain\Check;
use App\Domain\InvalidSchema;
use App\Presentation\Http\Callers;
use App\Presentation\Http\Json;
use Psr\Http\Message\ResponseInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The caller checked (the owner only), the request read, the use case run, the check answered
 * (200, whatever its outcome: the caller reads `outcome`). A body that can't be read is 400 with
 * what is wrong; a schema that can't be read is 422; a store that is down is 503.
 */
final readonly class AnswerCheck
{
    public function __construct(
        private Callers $callers,
        private ReadCheckRequest $read,
        private Pipelines $pipelines,
        private Respond $respond,
    ) {
    }

    /** @param Matched<array{}> $matched */
    public function __invoke(Matched $matched): ResponseInterface
    {
        if ($this->callers->of($matched->request) !== Callers::OWNER) {
            return $this->respond->json(401, ['error' => 'unauthorized'])->withHeader('WWW-Authenticate', 'Bearer');
        }
        $asked = $this->read->read((string) $matched->request->getBody());
        if (is_string($asked)) {
            return $this->respond->json(400, ['error' => 'malformed', 'message' => $asked]);
        }
        $check = $asked instanceof InvalidSchema ? $asked : $this->pipelines->run(CheckCandidate::class, $asked);

        return match (true) {
            $check instanceof Check => $this->respond->json(200, Json::check($check)),
            $check instanceof InvalidSchema => $this->respond->json(422, [
                'error' => 'invalid_schema',
                'message' => "$check->what can't be read: $check->problem",
            ]),
            $check instanceof BrokenPipe => $this->respond->json(503, ['error' => 'unavailable']),
        };
    }
}
