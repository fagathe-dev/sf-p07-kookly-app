<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MealSlotType;
use App\Repository\MealPlanSlotRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: MealPlanSlotRepository::class)]
#[ORM\Table(name: 'meal_plan_slots')]
#[ORM\Index(name: 'idx_meal_plan_user_date', columns: ['user_id', 'date'])]
class MealPlanSlot
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $date;

    #[ORM\Column(length: 10, enumType: MealSlotType::class)]
    private MealSlotType $mealType;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Recipe $recipe;

    #[ORM\Column]
    private int $servings;

    #[ORM\Column]
    private bool $isLeftover = false;

    public function __construct(
        User $user,
        \DateTimeImmutable $date,
        MealSlotType $mealType,
        Recipe $recipe,
        int $servings,
        bool $isLeftover = false,
    ) {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->plan($date, $mealType, $recipe, $servings, $isLeftover);
    }

    public function plan(
        \DateTimeImmutable $date,
        MealSlotType $mealType,
        Recipe $recipe,
        int $servings,
        bool $isLeftover,
    ): void {
        $this->date = $date->setTime(0, 0);
        $this->mealType = $mealType;
        $this->recipe = $recipe;
        $this->servings = max(1, $servings);
        $this->isLeftover = $isLeftover;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user->getId()->equals($user->getId());
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getMealType(): MealSlotType
    {
        return $this->mealType;
    }

    public function getRecipe(): Recipe
    {
        return $this->recipe;
    }

    public function getServings(): int
    {
        return $this->servings;
    }

    public function isLeftover(): bool
    {
        return $this->isLeftover;
    }
}
