<?php

declare(strict_types=1);

namespace App\Service\Seo;

use App\Entity\Recipe;
use App\Enum\DietTag;
use App\Media\PublicUrlGenerator;
use App\Service\Recipe\RecipeDietResolver;
use App\Twig\KooklyExtension;

/**
 * Construit les données structurées JSON-LD schema.org/Recipe d'une fiche recette publique.
 * Aucun filtre invisible (HALAL / KOSHER) n'est jamais exposé.
 */
final readonly class JsonLdRecipeBuilder
{
    public function __construct(
        private PublicUrlGenerator $urls,
        private RecipeDietResolver $diets,
        private KooklyExtension $formatter,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(Recipe $recipe, string $canonicalUrl): array
    {
        $ingredients = [];
        foreach ($recipe->getIngredients() as $line) {
            $qty = $this->formatter->formatQuantity($line->getQuantity());
            $ingredients[] = trim(\sprintf(
                '%s %s %s',
                $qty,
                $line->getUnit()->label(),
                $line->getIngredient()->getName(),
            ));
        }

        $instructions = [];
        foreach ($recipe->getSteps() as $step) {
            $instructions[] = [
                '@type' => 'HowToStep',
                'position' => $step['order'],
                'text' => $step['instruction'],
            ];
        }

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Recipe',
            'name' => $recipe->getTitle(),
            'description' => $recipe->getDescription(),
            'url' => $canonicalUrl,
            'recipeCategory' => $recipe->getCategory()->singularLabel(),
            'recipeYield' => \sprintf('%d parts', $recipe->getBaseServings()),
            'prepTime' => self::isoDuration($recipe->getPrepTimeMinutes()),
            'cookTime' => self::isoDuration($recipe->getCookTimeMinutes()),
            'totalTime' => self::isoDuration($recipe->getTotalTimeMinutes()),
            'datePublished' => $recipe->getCreatedAt()->format(\DATE_ATOM),
            'dateModified' => $recipe->getUpdatedAt()->format(\DATE_ATOM),
            'recipeIngredient' => $ingredients,
            'recipeInstructions' => $instructions,
            'nutrition' => [
                '@type' => 'NutritionInformation',
                'calories' => \sprintf('%d calories', $recipe->getKcalPerServing()),
            ],
        ];

        $imageUrl = $recipe->getImage($this->urls->domain());
        if (null !== $imageUrl) {
            $data['image'] = [$imageUrl];
        }

        $schemaDiets = [];
        foreach ($this->diets->publicBadgesForRecipe($recipe) as $diet) {
            $schemaUri = match ($diet) {
                DietTag::VEGAN => 'https://schema.org/VeganDiet',
                DietTag::GLUTEN_FREE => 'https://schema.org/GlutenFreeDiet',
                DietTag::LACTOSE_FREE => 'https://schema.org/LowLactoseDiet',
                default => null,
            };
            if (null !== $schemaUri) {
                $schemaDiets[] = $schemaUri;
            }
        }
        if ([] !== $schemaDiets) {
            $data['suitableForDiet'] = $schemaDiets;
        }

        return $data;
    }

    public function toJson(Recipe $recipe, string $canonicalUrl): string
    {
        return json_encode(
            $this->build($recipe, $canonicalUrl),
            \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR,
        );
    }

    public static function isoDuration(int $minutes): string
    {
        $minutes = max(0, $minutes);
        if (0 === $minutes) {
            return 'PT0M';
        }

        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;
        $out = 'PT';
        if ($hours > 0) {
            $out .= $hours.'H';
        }
        if ($rem > 0) {
            $out .= $rem.'M';
        }

        return $out;
    }
}
