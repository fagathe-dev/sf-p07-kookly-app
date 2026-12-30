<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[Assert\Callback('validatePublishable')]
final readonly class RecipePayload
{
    /**
     * @param list<RecipeIngredientPayload> $ingredients
     * @param list<RecipeStepPayload>       $steps
     */
    public function __construct(
        #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
        #[Assert\Length(max: 160)]
        public string $title,
        public RecipeCategory $category,
        public RecipePublishStatus $status = RecipePublishStatus::DRAFT,
        #[Assert\Length(max: 180)]
        #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Slug en minuscules, chiffres et tirets.')]
        public ?string $slug = null,
        #[Assert\Length(max: 5000)]
        public string $description = '',
        #[Assert\Range(min: 1, max: 5)]
        public int $difficulty = 1,
        #[Assert\Range(min: 0, max: 1440)]
        public int $prepTimeMinutes = 0,
        #[Assert\Range(min: 0, max: 1440)]
        public int $cookTimeMinutes = 0,
        #[Assert\Range(min: 1, max: 24)]
        public int $baseServings = 2,
        #[Assert\Range(min: 0, max: 5000)]
        public int $kcalPerServing = 0,
        public bool $isWeightLoss = false,
        #[Assert\Length(max: 255)]
        public string $imageUrl = '',
        #[Assert\Valid]
        public array $ingredients = [],
        #[Assert\Valid]
        public array $steps = [],
    ) {
    }

    public function validatePublishable(ExecutionContextInterface $context): void
    {
        if (RecipePublishStatus::PUBLISHED !== $this->status) {
            return;
        }
        if ([] === $this->ingredients) {
            $context->buildViolation('Une recette publiée doit contenir au moins un ingrédient.')->atPath('ingredients')->addViolation();
        }
        if ([] === $this->steps) {
            $context->buildViolation('Une recette publiée doit contenir au moins une étape.')->atPath('steps')->addViolation();
        }

        $seen = [];
        foreach ($this->ingredients as $index => $line) {
            $key = $line->ingredientId.'|'.$line->unit->value;
            if (isset($seen[$key])) {
                $context->buildViolation('Ingrédient en double avec la même unité.')->atPath(\sprintf('ingredients[%d].ingredientId', $index))->addViolation();
            }
            $seen[$key] = true;
        }
    }
}
