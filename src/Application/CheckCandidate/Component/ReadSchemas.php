<?php

declare(strict_types=1);

namespace App\Application\CheckCandidate\Component;

use App\Application\CheckCandidate\Data\CandidateToCheck;
use App\Domain\ApiComparison;
use App\Domain\InvalidSchema;
use App\Domain\Variant;

/** Each API schema of the candidate read: the candidate as it was, or the first schema that can't be read. */
final readonly class ReadSchemas
{
    public function __construct(private ApiComparison $comparison)
    {
    }

    public function __invoke(CandidateToCheck $asked): CandidateToCheck|InvalidSchema
    {
        foreach (Variant::cases() as $variant) {
            $api = $asked->candidate->api($variant);
            $problem = $api === null ? null : $this->comparison->problem($api->apiSchema);
            if ($problem !== null) {
                return new InvalidSchema("the {$variant->value} API schema", $problem);
            }
        }

        return $asked;
    }
}
