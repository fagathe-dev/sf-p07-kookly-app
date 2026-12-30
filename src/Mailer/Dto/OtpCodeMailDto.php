<?php

declare(strict_types=1);

namespace App\Mailer\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class OtpCodeMailDto
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email]
        public string $recipientEmail,
        #[Assert\NotBlank]
        public string $recipientName,
        #[Assert\Regex(pattern: '/^\d{6}$/')]
        public string $otpCode,
        public string $purposeLabel,
        public string $validityLabel,
        public string $subjectPrefix = 'Code de confirmation',
    ) {
    }
}
