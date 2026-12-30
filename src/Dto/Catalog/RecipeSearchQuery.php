<?php

declare(strict_types=1);

namespace App\Dto\Catalog;

use App\Enum\DietTag;
use App\Enum\RecipeCategory;
use App\Enum\UserRecipeStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecipeSearchQuery
{
    /**
     * @param list<DietTag> $diets
     */
    public function __construct(
        public array $diets = [],
        public ?RecipeCategory $category = null,
        public ?bool $weightLoss = null,
        public ?UserRecipeStatus $status = null,
        #[Assert\Uuid]
        public ?string $tagId = null,
        #[Assert\Length(max: 100)]
        public ?string $q = null,
        #[Assert\Range(min: 1, max: 600)]
        public int $limit = 60,
    ) {
    }
}
