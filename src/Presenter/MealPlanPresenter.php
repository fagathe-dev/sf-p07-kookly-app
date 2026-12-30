<?php

declare(strict_types=1);

namespace App\Presenter;

use App\Entity\MealPlanSlot;

final readonly class MealPlanPresenter
{
    public function __construct(private CatalogPresenter $catalog)
    {
    }

    /** @return array<string, mixed> */
    public function slot(MealPlanSlot $slot): array
    {
        return [
            'id' => $slot->getId()->toRfc4122(),
            'date' => $slot->getDate()->format('Y-m-d'),
            'mealType' => $slot->getMealType()->value,
            'servings' => $slot->getServings(),
            'isLeftover' => $slot->isLeftover(),
            'recipe' => $this->catalog->summary($slot->getRecipe()),
        ];
    }

    /**
     * @param list<MealPlanSlot> $slots
     *
     * @return list<array<string, mixed>>
     */
    public function slots(array $slots): array
    {
        return array_map($this->slot(...), $slots);
    }
}
