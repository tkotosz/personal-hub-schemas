<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\ComposedApi;
use App\Domain\Sdl;
use LogicException;
use PHPUnit\Framework\TestCase;

/** When two composed APIs are the same, and which services changed between them. */
final class ComposedApiTest extends TestCase
{
    public function testTheSameApiIsTheSameWhateverTheOrderOfItsServices(): void
    {
        $one = new ComposedApi(self::sdl('api'), ['media' => self::sdl('m'), 'files' => self::sdl('f')]);
        $other = new ComposedApi(self::sdl('api'), ['files' => self::sdl('f'), 'media' => self::sdl('m')]);

        self::assertTrue(ComposedApi::same($one, $other));
        self::assertSame(['files', 'media'], array_keys($other->subgraphs));
        self::assertTrue(ComposedApi::same(null, null));
        self::assertFalse(ComposedApi::same($one, null));
    }

    public function testAChangedSubgraphIsAnotherApiEvenWithTheSameApiSchema(): void
    {
        $one = new ComposedApi(self::sdl('api'), ['media' => self::sdl('m')]);
        $other = new ComposedApi(self::sdl('api'), ['media' => self::sdl('m2')]);

        self::assertFalse(ComposedApi::same($one, $other));
    }

    public function testTheChangedServicesAreTheAddedRemovedAndChangedOnes(): void
    {
        $live = new ComposedApi(self::sdl('api'), [
            'files' => self::sdl('f'),
            'media' => self::sdl('m'),
            'shares' => self::sdl('s'),
        ]);
        $candidate = new ComposedApi(self::sdl('api2'), [
            'bills' => self::sdl('b'),
            'files' => self::sdl('f'),
            'media' => self::sdl('m2'),
        ]);

        self::assertSame(['bills', 'media', 'shares'], ComposedApi::changedServices($live, $candidate));
        self::assertSame(['bills', 'files', 'media'], ComposedApi::changedServices(null, $candidate));
        self::assertSame([], ComposedApi::changedServices(null, null));
    }

    private static function sdl(string $text): Sdl
    {
        $sdl = Sdl::from($text, 'a test schema');

        return $sdl instanceof Sdl ? $sdl : throw new LogicException('An empty test schema');
    }
}
