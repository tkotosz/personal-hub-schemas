<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\GraphQL;

use App\Domain\BrokenOperation;
use App\Domain\Change;
use App\Domain\KnownOperation;
use App\Domain\Sdl;
use App\Domain\Variant;
use App\Infrastructure\GraphQL\GraphQLComparison;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * The comparison's edges: what it adds to graphql-php's finder (the safe changes, the built-in
 * scalars left out, an API that appears or goes) and how it reads known operations. The rules
 * themselves are the feature's (features/check_a_candidate.feature).
 */
final class GraphQLComparisonTest extends TestCase
{
    private const string LIVE = <<<'GRAPHQL'
        type Query { entries(kind: Kind): [Entry!]! }
        type Entry { id: ID! title: String! year: Int }
        enum Kind { BOOK FILM }
        GRAPHQL;

    public function testASchemaThatBuildsHasNoProblem(): void
    {
        self::assertNull(new GraphQLComparison()->problem(self::sdl(self::LIVE)));
    }

    public function testASchemaThatDoesNotParseOrBuildSaysWhy(): void
    {
        $comparison = new GraphQLComparison();

        self::assertStringContainsString('Syntax Error', (string) $comparison->problem(self::sdl('type Query {')));
        self::assertStringContainsString(
            'Entry',
            (string) $comparison->problem(self::sdl('type Query { entries: [Entry!]! }')),
        );
    }

    public function testAdditionsAndDeprecationsAreSafe(): void
    {
        $changes = new GraphQLComparison()->changes(Variant::Admin, self::sdl(self::LIVE), self::sdl(<<<'GRAPHQL'
            type Query { entries(kind: Kind): [Entry!]! shelves: [Shelf!]! }
            type Entry { id: ID! title: String! year: Int @deprecated(reason: "Use releasedOn") releasedOn: String }
            type Shelf { id: ID! }
            enum Kind { BOOK FILM @deprecated }
            GRAPHQL));

        self::assertSame([
            ['safe', 'FIELD_ADDED', 'Query.shelves was added.'],
            ['safe', 'FIELD_DEPRECATED', 'Entry.year was deprecated.'],
            ['safe', 'FIELD_ADDED', 'Entry.releasedOn was added.'],
            ['safe', 'TYPE_ADDED', 'Shelf was added.'],
            ['safe', 'ENUM_VALUE_DEPRECATED', 'Kind.FILM was deprecated.'],
        ], self::described($changes));
    }

    public function testAnEnumValueAddedIsDangerous(): void
    {
        $changes = new GraphQLComparison()->changes(
            Variant::Admin,
            self::sdl(self::LIVE),
            self::sdl(str_replace('BOOK FILM', 'BOOK FILM GAME', self::LIVE)),
        );

        self::assertSame(
            [['dangerous', 'VALUE_ADDED_TO_ENUM', 'GAME was added to enum type Kind.']],
            self::described($changes),
        );
    }

    public function testABuiltInScalarNoLongerUsedIsNoChange(): void
    {
        $changes = new GraphQLComparison()->changes(
            Variant::Admin,
            self::sdl(self::LIVE),
            self::sdl(str_replace(' year: Int', '', self::LIVE)),
        );

        self::assertSame([['breaking', 'FIELD_REMOVED', 'Entry.year was removed.']], self::described($changes));
    }

    public function testAnApiThatAppearsOrGoesIsOneChange(): void
    {
        $comparison = new GraphQLComparison();

        self::assertSame(
            [['safe', 'API_ADDED', 'The public API was added.']],
            self::described($comparison->changes(Variant::Public, null, self::sdl(self::LIVE))),
        );
        self::assertSame(
            [['breaking', 'API_REMOVED', 'The public API was removed: no service offers it.']],
            self::described($comparison->changes(Variant::Public, self::sdl(self::LIVE), null)),
        );
        self::assertSame([], $comparison->changes(Variant::Public, null, null));
    }

    public function testEachOperationOfADocumentIsCheckedOnItsOwnWithTheDocumentsFragments(): void
    {
        $document = <<<'GRAPHQL'
            query Titles @mcpTool(name: "titles") { entries { ...Basics } }
            query Years { entries { year } }
            query Kinds { entries(kind: BOOK) { id } }
            fragment Basics on Entry { id title }
            GRAPHQL;

        $broken = new GraphQLComparison()->broken(
            Variant::Admin,
            self::sdl(self::LIVE),
            self::sdl(str_replace(' year: Int', '', self::LIVE)),
            [new KnownOperation(Variant::Admin, 'mcp-tools/entries.graphql', $document)],
        );

        self::assertEquals([new BrokenOperation(
            Variant::Admin,
            'mcp-tools/entries.graphql',
            'Years',
            'Cannot query field "year" on type "Entry".',
        )], $broken);
    }

    public function testAnAnonymousOperationHasNoName(): void
    {
        $broken = new GraphQLComparison()->broken(
            Variant::Public,
            self::sdl(self::LIVE),
            self::sdl(str_replace(' year: Int', '', self::LIVE)),
            [new KnownOperation(Variant::Public, 'public/Years.graphql', '{ entries { year } }')],
        );

        self::assertCount(1, $broken);
        self::assertNull($broken[0]->name);
    }

    public function testADocumentThatDoesNotParseIsNotTheCandidatesDoing(): void
    {
        $broken = new GraphQLComparison()->broken(
            Variant::Admin,
            self::sdl(self::LIVE),
            self::sdl(self::LIVE),
            [new KnownOperation(Variant::Admin, 'mcp-tools/broken.graphql', 'query {')],
        );

        self::assertSame([], $broken);
    }

    /**
     * @param list<Change> $changes
     * @return list<array{string, string, string}>
     */
    private static function described(array $changes): array
    {
        return array_map(static fn (Change $c): array => [$c->level->value, $c->kind, $c->message], $changes);
    }

    private static function sdl(string $text): Sdl
    {
        $sdl = Sdl::from($text, 'a test schema');

        return $sdl instanceof Sdl ? $sdl : throw new LogicException('An empty test schema');
    }
}
