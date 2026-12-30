<?php

declare(strict_types=1);

namespace App\Dto\Account;

use App\Enum\DietTag;
use App\Enum\NutritionalGoal;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class PreferencesRequest
{
    /**
     * @param list<DietTag>|null $defaultDiets
     * @param list<string>|null  $excludedIngredientIds
     */
    public function __construct(
        #[Assert\Range(min: 1, max: 12, notInRangeMessage: 'Entre {{ min }} et {{ max }} parts.')]
        public ?int $defaultServings = null,
        public ?NutritionalGoal $nutritionalGoal = null,
        public ?array $defaultDiets = null,
        #[Assert\All([new Assert\Uuid(message: 'Identifiant d\'ingrédient invalide.')])]
        public ?array $excludedIngredientIds = null,
        public ?bool $onboardingCompleted = null,
    ) {
    }
}
