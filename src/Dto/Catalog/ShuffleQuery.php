<?php

declare(strict_types=1);

namespace App\Dto\Catalog;

use App\Enum\DietTag;
use App\Enum\RecipeCategory;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ShuffleQuery
{
    public const MODE_ALL = 'ALL';
    public const MODE_COOKED = 'COOKED';

    /**
     * @param list<DietTag> $diets
     */
    public function __construct(
        public array $diets = [],
        #[Assert\Choice(choices: [self::MODE_ALL, self::MODE_COOKED])]
        public string $mode = self::MODE_ALL,
        public ?RecipeCategory $category = null,
        #[Assert\Uuid]
        public ?string $excludeId = null,
    ) {
    }
}
