<?php

declare(strict_types=1);

namespace App\Dto\Catalog;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CookRequest
{
    public function __construct(
        #[Assert\Range(min: 1, max: 5, notInRangeMessage: 'Note entre {{ min }} et {{ max }} étoiles.')]
        public ?int $rating = null,
        #[Assert\Length(max: 2000)]
        public ?string $personalNote = null,
    ) {
    }
}
