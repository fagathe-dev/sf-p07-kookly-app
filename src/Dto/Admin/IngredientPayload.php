<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\IngredientFlag;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class IngredientPayload
{
    /**
     * @param list<DietTag>        $compatibleDiets
     * @param list<IngredientFlag> $dietaryFlags
     */
    public function __construct(
        #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
        #[Assert\Length(max: 120)]
        public string $name,
        public IngredientAisle $aisle,
        #[Assert\Length(max: 140)]
        #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Slug en minuscules, chiffres et tirets.')]
        public ?string $slug = null,
        public bool $isPantryStaple = false,
        public array $compatibleDiets = [],
        public array $dietaryFlags = [],
        #[Assert\Length(max: 20000)]
        public ?string $icon = null,
    ) {
    }
}
