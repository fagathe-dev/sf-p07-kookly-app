<?php

declare(strict_types=1);

namespace App\Dto\Catalog;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecipeTagsRequest
{
    /**
     * @param list<string> $tagIds
     */
    public function __construct(
        #[Assert\All([new Assert\Uuid()])]
        public array $tagIds = [],
    ) {
    }
}
