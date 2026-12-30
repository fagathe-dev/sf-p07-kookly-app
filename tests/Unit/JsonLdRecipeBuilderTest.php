<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\MeasurementUnit;
use App\Enum\RecipeCategory;
use App\Media\PublicUrlGenerator;
use App\Service\Recipe\RecipeDietResolver;
use App\Service\Recipe\RecipeScaler;
use App\Service\Seo\JsonLdRecipeBuilder;
use App\Twig\KooklyExtension;
use PHPUnit\Framework\TestCase;

final class JsonLdRecipeBuilderTest extends TestCase
{
    public function testIsoDurationFormatting(): void
    {
        self::assertSame('PT0M', JsonLdRecipeBuilder::isoDuration(0));
        self::assertSame('PT25M', JsonLdRecipeBuilder::isoDuration(25));
        self::assertSame('PT1H', JsonLdRecipeBuilder::isoDuration(60));
        self::assertSame('PT1H35M', JsonLdRecipeBuilder::isoDuration(95));
    }

    public function testBuildExposesSchemaOrgRecipeAndNeverExposesHalalOrKosher(): void
    {
        $now = new \DateTimeImmutable('2026-03-15T12:00:00+00:00');
        $recipe = new Recipe('Dahl de lentilles corail', 'dahl-lentilles-corail', RecipeCategory::MAIN, $now);
        $recipe->describe(
            'Dahl de lentilles corail',
            'dahl-lentilles-corail',
            'Un plat végétal parfumé au lait de coco.',
            RecipeCategory::MAIN,
            2,
            15,
            25,
            4,
            420,
            true,
            '/images/recipes/dahl.svg',
            [
                ['order' => 1, 'instruction' => 'Rincer les lentilles.'],
                ['order' => 2, 'instruction' => 'Mijoter avec le lait de coco.', 'durationMinutes' => 25],
            ],
            $now,
        );
        $recipe->publish($now);

        $chickpea = new Ingredient(
            'Pois chiches',
            'pois-chiches',
            IngredientAisle::GROCERY,
            true,
            [DietTag::VEGAN, DietTag::GLUTEN_FREE, DietTag::LACTOSE_FREE],
            '🫘',
            [], // compatible Halal et Casher
        );
        new RecipeIngredient($recipe, $chickpea, 250, MeasurementUnit::G, true);

        $builder = new JsonLdRecipeBuilder(
            new PublicUrlGenerator('https://kookly.example'),
            new RecipeDietResolver(),
            new KooklyExtension(new RecipeScaler(), __DIR__.'/non-existent-icons.json'),
        );

        $data = $builder->build($recipe, 'https://kookly.example/recettes/dahl-lentilles-corail');
        $json = $builder->toJson($recipe, 'https://kookly.example/recettes/dahl-lentilles-corail');

        self::assertSame('https://schema.org', $data['@context']);
        self::assertSame('Recipe', $data['@type']);
        self::assertSame('Dahl de lentilles corail', $data['name']);
        self::assertSame('PT15M', $data['prepTime']);
        self::assertSame('PT25M', $data['cookTime']);
        self::assertSame('PT40M', $data['totalTime']);
        self::assertSame('4 parts', $data['recipeYield']);
        self::assertSame(['https://kookly.example/images/recipes/dahl.svg'], $data['image']);
        self::assertSame(['250 g Pois chiches'], $data['recipeIngredient']);
        self::assertCount(2, $data['recipeInstructions']);
        self::assertSame('420 calories', $data['nutrition']['calories']);

        self::assertContains('https://schema.org/VeganDiet', $data['suitableForDiet']);
        self::assertStringNotContainsStringIgnoringCase('halal', $json);
        self::assertStringNotContainsStringIgnoringCase('kosher', $json);
        self::assertStringNotContainsStringIgnoringCase('casher', $json);
    }
}
