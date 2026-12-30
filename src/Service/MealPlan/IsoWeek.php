<?php

declare(strict_types=1);

namespace App\Service\MealPlan;

use App\Exception\ApiProblem;

/** Semaine ISO 8601 au format `YYYY-Www` (lundi → dimanche). */
final readonly class IsoWeek
{
    private function __construct(
        public \DateTimeImmutable $monday,
        public \DateTimeImmutable $sunday,
    ) {
    }

    public static function parse(?string $week, \DateTimeImmutable $today): self
    {
        if (null === $week || '' === $week) {
            return self::containing($today);
        }

        if (1 !== preg_match('/^(\d{4})-W(\d{2})$/', $week, $m) || (int) $m[2] < 1 || (int) $m[2] > 53) {
            throw ApiProblem::invalid(['week' => ['Format attendu : YYYY-Www (ex. 2026-W48).']]);
        }

        $monday = $today->setISODate((int) $m[1], (int) $m[2], 1)->setTime(0, 0);

        return new self($monday, $monday->modify('+6 days'));
    }

    public static function containing(\DateTimeImmutable $date): self
    {
        $monday = $date->setISODate((int) $date->format('o'), (int) $date->format('W'), 1)->setTime(0, 0);

        return new self($monday, $monday->modify('+6 days'));
    }

    public function label(): string
    {
        return $this->monday->format('o-\WW');
    }

    public function previous(): self
    {
        return self::containing($this->monday->modify('-7 days'));
    }

    public function next(): self
    {
        return self::containing($this->monday->modify('+7 days'));
    }

    /**
     * @return list<\DateTimeImmutable> les 7 jours de lundi à dimanche
     */
    public function days(): array
    {
        $days = [];
        for ($i = 0; $i < 7; ++$i) {
            $days[] = $this->monday->modify(\sprintf('+%d days', $i));
        }

        return $days;
    }
}
