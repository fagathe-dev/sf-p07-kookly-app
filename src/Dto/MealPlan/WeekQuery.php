<?php

declare(strict_types=1);

namespace App\Dto\MealPlan;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class WeekQuery
{
    public function __construct(
        #[Assert\Regex(pattern: '/^\d{4}-W\d{2}$/', message: 'Format attendu : YYYY-Www.')]
        public ?string $week = null,
    ) {
    }
}
