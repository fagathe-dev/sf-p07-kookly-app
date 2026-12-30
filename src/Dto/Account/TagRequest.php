<?php

declare(strict_types=1);

namespace App\Dto\Account;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class TagRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le libellé est obligatoire.')]
        #[Assert\Length(max: 40)]
        public string $label = '',
        #[Assert\Regex(pattern: '/^#[0-9A-Fa-f]{6}$/', message: 'Couleur attendue au format #RRGGBB.')]
        public string $colorHex = '#4F46E5',
    ) {
    }
}
