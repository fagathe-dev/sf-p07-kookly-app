<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecipeListQuery
{
    public function __construct(
        #[Assert\Length(max: 100)]
        public ?string $q = null,
        public ?RecipePublishStatus $status = null,
        public ?RecipeCategory $category = null,
        #[Assert\Range(min: 1, max: 5)]
        public ?int $difficulty = null,
        #[Assert\Positive]
        public int $page = 1,
        #[Assert\Range(min: 1, max: 100)]
        public int $limit = 15,
    ) {
    }
}
