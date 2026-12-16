<?php

declare(strict_types=1);

namespace App\Presentation\Http;

use App\Domain\BrokenOperation;
use App\Domain\Change;
use App\Domain\Check;
use App\Domain\Version;
use DateTimeImmutable;
use DateTimeZone;

/** The HTTP API's JSON shapes (README "The HTTP API"). Names and values as the domain's, lowercase. */
final readonly class Json
{
    /** @return array<string, mixed> */
    public static function check(Check $check): array
    {
        return [
            'id' => $check->id,
            'kind' => $check->kind->value,
            'service' => $check->service,
            'checkedAt' => self::time($check->checkedAt),
            'outcome' => $check->outcome->value,
            'published' => array_map(static fn (Version $v): array => [
                'variant' => $v->variant->value,
                'id' => $v->id,
                'number' => $v->number,
            ], $check->published),
            'changedServices' => $check->changedServices,
            'changes' => array_map(self::change(...), $check->changes),
            'brokenOperations' => array_map(static fn (BrokenOperation $b): array => [
                'variant' => $b->variant->value,
                'source' => $b->source,
                'name' => $b->name,
                'message' => $b->message,
            ], $check->brokenOperations),
        ];
    }

    /** @return array<string, mixed> */
    public static function liveVersion(Version $version): array
    {
        $subgraphs = [];
        foreach ($version->api->subgraphs ?? [] as $service => $sdl) {
            $subgraphs[] = ['service' => $service, 'sdl' => $sdl->asString()];
        }

        return [
            'id' => $version->id,
            'number' => $version->number,
            'publishedAt' => self::time($version->publishedAt),
            'subgraphs' => $subgraphs,
        ];
    }

    /** @return array<string, string> */
    private static function change(Change $change): array
    {
        return [
            'variant' => $change->variant->value,
            'level' => $change->level->value,
            'kind' => $change->kind,
            'message' => $change->message,
        ];
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
