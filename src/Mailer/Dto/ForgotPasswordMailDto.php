<?php

declare(strict_types=1);

namespace App\Mailer\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ForgotPasswordMailDto
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email]
        public string $recipientEmail,
        #[Assert\NotBlank]
        public string $recipientName,
        #[Assert\NotBlank, Assert\Url(requireTld: false)]
        public string $resetUrl,
        #[Assert\Positive]
        public int $ttlHours,
    ) {
    }
}
