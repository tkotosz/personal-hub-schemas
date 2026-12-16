<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\BrokenOperation;
use App\Domain\Change;
use App\Domain\ChangeLevel;
use App\Domain\Check;
use App\Domain\CheckKind;
use App\Domain\ComposedApi;
use App\Domain\Outcome;
use App\Domain\Sdl;
use App\Domain\Variant;
use App\Domain\Version;
use LogicException;
use Safe\DateTimeImmutable;

/** Made-up checks and versions for the port and contract tests. */
final class Examples
{
    public const string CHECK = '01a27200-0000-7000-8000-000000000001';
    public const string VERSION = '01a27200-0000-7000-8000-000000000002';

    private function __construct()
    {
    }

    public static function sdl(string $text): Sdl
    {
        $sdl = Sdl::from($text, 'an example schema');

        return $sdl instanceof Sdl ? $sdl : throw new LogicException('An empty example schema');
    }

    public static function api(string $service = 'media', string $field = 'entries'): ComposedApi
    {
        $sdl = self::sdl("type Query { $field: [String!]! }");

        return new ComposedApi($sdl, [$service => $sdl]);
    }

    /**
     * @param non-empty-string $id
     * @param positive-int $number
     * @param non-empty-string $checkId
     */
    public static function version(
        string $id = self::VERSION,
        int $number = 1,
        string $checkId = self::CHECK,
        Variant $variant = Variant::Admin,
        ?ComposedApi $api = null,
        string $at = '2026-12-16T09:00:00.000Z',
    ): Version {
        return new Version(
            $id,
            $variant,
            $number,
            new DateTimeImmutable($at),
            $api ?? self::api(),
            ['media'],
            [new Change($variant, ChangeLevel::Safe, 'FIELD_ADDED', 'Query.entries was added.')],
            false,
            $checkId,
        );
    }

    /**
     * @param non-empty-string $id
     * @param list<Version> $published
     */
    public static function check(
        string $id = self::CHECK,
        Outcome $outcome = Outcome::Passed,
        array $published = [],
        string $at = '2026-12-16T09:00:00.000Z',
    ): Check {
        return new Check(
            $id,
            CheckKind::Compose,
            null,
            new DateTimeImmutable($at),
            $outcome,
            ['media'],
            [new Change(Variant::Admin, ChangeLevel::Breaking, 'FIELD_REMOVED', 'Entry.year was removed.')],
            [new BrokenOperation(Variant::Admin, 'mcp-tools/media.graphql', 'Years', 'Cannot query field "year".')],
            $published,
        );
    }
}
