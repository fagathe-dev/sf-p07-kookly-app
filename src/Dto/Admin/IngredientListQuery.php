<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\IngredientAisle;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class IngredientListQuery
{
    public function __construct(
        #[Assert\Length(max: 100)]
        public ?string $q = null,
        public ?IngredientAisle $aisle = null,
        public ?bool $isPantryStaple = null,
        #[Assert\Positive]
        public int $page = 1,
        #[Assert\Range(min: 1, max: 100)]
        public int $limit = 20,
    ) {
    }
}
