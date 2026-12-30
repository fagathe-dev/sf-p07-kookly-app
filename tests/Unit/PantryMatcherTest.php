<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Enum\IngredientAisle;
use App\Enum\MeasurementUnit;
use App\Enum\RecipeCategory;
use App\Service\Recipe\PantryMatcher;
use PHPUnit\Framework\TestCase;

final class PantryMatcherTest extends TestCase
{
    public function testIgnoresPantryStaplesAndSortsByDescendingRatio(): void
    {
        $now = new \DateTimeImmutable();
        $avocado = new Ingredient('Avocat', 'avocat', IngredientAisle::PRODUCE, false, []);
        $mango = new Ingredient('Mangue', 'mangue', IngredientAisle::PRODUCE, false, []);
        $salt = new Ingredient('Sel', 'sel', IngredientAisle::PANTRY, true, []);

        $r1 = new Recipe('Salade avocat mangue', 'salade-avocat-mangue', RecipeCategory::STARTER, $now);
        new RecipeIngredient($r1, $avocado, 1, MeasurementUnit::PIECE, true);
        new RecipeIngredient($r1, $mango, 1, MeasurementUnit::PIECE, true);
        new RecipeIngredient($r1, $salt, 1, MeasurementUnit::PINCH, false);

        $r2 = new Recipe('Toast avocat', 'toast-avocat', RecipeCategory::STARTER, $now);
        new RecipeIngredient($r2, $avocado, 1, MeasurementUnit::PIECE, true);
        new RecipeIngredient($r2, $salt, 1, MeasurementUnit::PINCH, false);

        $matcher = new PantryMatcher();
        $pantryIds = [$avocado->getId()->toRfc4122()];

        $m1 = $matcher->match($r1, $pantryIds);
        self::assertFalse($m1['isReady']);
        self::assertSame(2, $m1['total']);
        self::assertSame(1, $m1['available']);
        self::assertSame('1/2 ingrédients', $m1['label']);

        $m2 = $matcher->match($r2, $pantryIds);
        self::assertTrue($m2['isReady']);
        self::assertSame('100 % prêt', $m2['label']);

        $sorted = $matcher->sortByMatch([$r1, $r2], $pantryIds);
        self::assertSame('toast-avocat', $sorted[0]['recipe']->getSlug());
        self::assertSame('salade-avocat-mangue', $sorted[1]['recipe']->getSlug());
    }
}
