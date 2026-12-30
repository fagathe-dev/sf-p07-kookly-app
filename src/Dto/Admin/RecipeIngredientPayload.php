<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use App\Enum\MeasurementUnit;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecipeIngredientPayload
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid]
        public string $ingredientId,
        #[Assert\Positive(message: 'La quantité doit être strictement positive.')]
        public float $quantity = 1.0,
        public MeasurementUnit $unit = MeasurementUnit::PIECE,
        public bool $isScalable = true,
        #[Assert\Length(max: 180)]
        public ?string $alternatives = null,
    ) {
    }
}
