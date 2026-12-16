<?php

declare(strict_types=1);

namespace App\Presentation\Http\Checks;

use App\Application\CheckCandidate\Data\CandidateToCheck;
use App\Domain\Candidate;
use App\Domain\CheckKind;
use App\Domain\ComposedApi;
use App\Domain\InvalidSchema;
use App\Domain\KnownOperation;
use App\Domain\Sdl;
use App\Domain\Variant;
use JsonException;

/**
 * The check request read from its JSON body (README "The HTTP API"): the command, a schema that is
 * empty (a domain error), or what is wrong with the body.
 */
final readonly class ReadCheckRequest
{
    public function read(string $body): CandidateToCheck|InvalidSchema|string
    {
        try {
            $request = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return 'the body is not JSON';
        }
        if (!is_array($request)) {
            return 'the body is not a JSON object';
        }
        $kind = CheckKind::tryFrom(is_string($request['kind'] ?? null) ? $request['kind'] : '');
        if ($kind === null) {
            return '"kind" is "compose" or "deploy"';
        }
        $service = $request['service'] ?? null;
        if ($service !== null && (!is_string($service) || $service === '')) {
            return '"service" is a name or null';
        }
        if ($kind === CheckKind::Deploy && $service === null) {
            return 'a deploy check names its "service"';
        }
        $publish = $request['publish'] ?? false;
        $acceptBreaking = $request['acceptBreaking'] ?? false;
        if (!is_bool($publish) || !is_bool($acceptBreaking)) {
            return '"publish" and "acceptBreaking" are true or false';
        }
        $variants = $request['variants'] ?? null;
        if (!is_array($variants)) {
            return '"variants" is an object with "admin" and "public"';
        }
        $apis = [];
        foreach (Variant::cases() as $variant) {
            $api = self::api($variant, $variants[$variant->value] ?? null);
            if (is_string($api) || $api instanceof InvalidSchema) {
                return $api;
            }
            $apis[$variant->value] = $api;
        }
        $operations = self::operations($request['operations'] ?? []);
        if (is_string($operations)) {
            return $operations;
        }

        return new CandidateToCheck(
            $kind,
            $service,
            $publish,
            $acceptBreaking,
            new Candidate($apis['admin'] ?? null, $apis['public'] ?? null),
            $operations,
        );
    }

    private static function api(Variant $variant, mixed $api): ComposedApi|InvalidSchema|string|null
    {
        if ($api === null) {
            return null;
        }
        if (!is_array($api) || !is_string($api['apiSchema'] ?? null) || !is_array($api['subgraphs'] ?? null)) {
            return "\"variants.{$variant->value}\" is null or an object with \"apiSchema\" and \"subgraphs\"";
        }
        $apiSchema = Sdl::from($api['apiSchema'], "the {$variant->value} API schema");
        if ($apiSchema instanceof InvalidSchema) {
            return $apiSchema;
        }
        $subgraphs = [];
        foreach ($api['subgraphs'] as $subgraph) {
            $service = is_array($subgraph) ? $subgraph['service'] ?? null : null;
            $text = is_array($subgraph) ? $subgraph['sdl'] ?? null : null;
            if (!is_string($service) || $service === '' || !is_string($text)) {
                return "each of \"variants.{$variant->value}.subgraphs\" has a \"service\" and its \"sdl\"";
            }
            if (isset($subgraphs[$service])) {
                return "\"variants.{$variant->value}.subgraphs\" names $service twice";
            }
            $sdl = Sdl::from($text, "the {$variant->value} subgraph of $service");
            if ($sdl instanceof InvalidSchema) {
                return $sdl;
            }
            $subgraphs[$service] = $sdl;
        }

        return new ComposedApi($apiSchema, $subgraphs);
    }

    /** @return list<KnownOperation>|string */
    private static function operations(mixed $operations): array|string
    {
        if (!is_array($operations)) {
            return '"operations" is a list';
        }
        $known = [];
        foreach ($operations as $operation) {
            $variant = Variant::tryFrom(is_array($operation) && is_string($operation['variant'] ?? null)
                ? $operation['variant']
                : '');
            $source = is_array($operation) ? $operation['source'] ?? null : null;
            $document = is_array($operation) ? $operation['document'] ?? null : null;
            if ($variant === null || !is_string($source) || !is_string($document)) {
                return 'each of "operations" has a "variant" (admin or public), a "source" and a "document"';
            }
            $known[] = new KnownOperation($variant, $source, $document);
        }

        return $known;
    }
}
