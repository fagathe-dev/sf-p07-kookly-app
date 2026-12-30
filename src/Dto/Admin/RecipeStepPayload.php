<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RecipeStepPayload
{
    public function __construct(
        #[Assert\NotBlank(message: 'L\'instruction de l\'étape est obligatoire.')]
        #[Assert\Length(max: 2000)]
        public string $instruction,
        public ?int $order = null,
        #[Assert\Range(min: 1, max: 1440)]
        public ?int $durationMinutes = null,
    ) {
    }
}
