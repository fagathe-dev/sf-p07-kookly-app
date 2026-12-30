<?php

declare(strict_types=1);

namespace App\Dto\MealPlan;

use App\Enum\MealSlotType;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class MealSlotRequest
{
    public function __construct(
        #[Assert\Date(message: 'Date attendue au format YYYY-MM-DD.')]
        #[Assert\NotBlank]
        public string $date,
        public MealSlotType $mealType,
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $recipeId,
        #[Assert\Range(min: 1, max: 24)]
        public int $servings = 2,
        public bool $isLeftover = false,
        #[Assert\Uuid]
        public ?string $id = null,
    ) {
    }
}
