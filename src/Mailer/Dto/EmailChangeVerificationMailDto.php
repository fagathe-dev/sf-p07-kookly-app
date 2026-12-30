<?php

declare(strict_types=1);

namespace App\Mailer\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class EmailChangeVerificationMailDto
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email]
        public string $newEmail,
        #[Assert\NotBlank]
        public string $recipientName,
        #[Assert\NotBlank, Assert\Url(requireTld: false)]
        public string $confirmationUrl,
        #[Assert\Positive]
        public int $ttlHours,
    ) {
    }
}
