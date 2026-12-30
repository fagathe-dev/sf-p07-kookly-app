<?php

declare(strict_types=1);

namespace App\Dto\Account;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PantryRequest
{
    /**
     * @param list<string> $ingredientIds
     */
    public function __construct(
        #[Assert\All([new Assert\Uuid()])]
        #[Assert\Count(max: 500)]
        public array $ingredientIds = [],
    ) {
    }
}
