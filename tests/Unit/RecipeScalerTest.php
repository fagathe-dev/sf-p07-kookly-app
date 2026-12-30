<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\Recipe\RecipeScaler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecipeScalerTest extends TestCase
{
    /** @return iterable<string, array{float, int, int, bool, float}> */
    public static function cases(): iterable
    {
        yield 'doublement sous 10 : arrondi à 0,5' => [1.5, 2, 4, true, 3.0];
        yield 'tiers sous 10 : 0,5 près' => [1, 3, 4, true, 1.5];
        yield 'au-delà de 10 : entier' => [400, 2, 3, true, 600.0];
        yield '10,4 → 10' => [5.2, 2, 4, true, 10.0];
        yield 'non scalable : dose conservée' => [1, 2, 6, false, 1.0];
        yield 'jamais 0 pour une quantité positive' => [0.1, 4, 1, true, 0.5];
    }

    #[DataProvider('cases')]
    public function testScale(float $quantity, int $base, int $target, bool $scalable, float $expected): void
    {
        self::assertSame($expected, (new RecipeScaler())->scale($quantity, $base, $target, $scalable));
    }
}
