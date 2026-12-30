<?php

declare(strict_types=1);

namespace App\Service\MealPlan;

use App\Entity\MealPlanSlot;
use App\Entity\Recipe;
use App\Entity\User;
use App\Enum\MealSlotType;
use App\Exception\ApiProblem;
use App\Repository\MealPlanSlotRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Planning hebdomadaire : Lundi → Dimanche (LUNCH, DINNER) + encart BAKING (gâteaux de la semaine).
 */
final readonly class MealPlanner
{
    public function __construct(
        private EntityManagerInterface $em,
        private MealPlanSlotRepository $slots,
    ) {
    }

    public function save(
        User $user,
        ?string $slotId,
        \DateTimeImmutable $date,
        MealSlotType $type,
        Recipe $recipe,
        int $servings,
        bool $isLeftover,
    ): MealPlanSlot {
        $slot = null;
        if (null !== $slotId) {
            $slot = $this->slots->findOwned($user, $slotId) ?? throw ApiProblem::notFound('Créneau introuvable.');
        }

        if (MealSlotType::BAKING !== $type) {
            $occupant = $this->slots->findOneAt($user, $date, $type);
            if (null !== $occupant && (null === $slot || !$occupant->getId()->equals($slot->getId()))) {
                if (null === $slot) {
                    $slot = $occupant;
                } else {
                    $this->em->remove($occupant);
                }
            }
        }

        if (null === $slot) {
            $slot = new MealPlanSlot($user, $date, $type, $recipe, $servings, $isLeftover);
            $this->em->persist($slot);
        } else {
            $slot->plan($date, $type, $recipe, $servings, $isLeftover);
        }

        $this->em->flush();

        return $slot;
    }

    public function duplicateLeftover(User $user, string $slotId): MealPlanSlot
    {
        $slot = $this->slots->findOwned($user, $slotId) ?? throw ApiProblem::notFound('Créneau introuvable.');

        if (MealSlotType::BAKING === $slot->getMealType() || $slot->isLeftover()) {
            throw ApiProblem::invalid(['slot' => ['Seul un déjeuner ou un dîner cuisiné peut être reporté en restes.']]);
        }

        $leftoverServings = $slot->getServings() - $user->getDefaultServings();
        if ($leftoverServings <= 0) {
            throw ApiProblem::invalid(['servings' => ['Aucune part en trop à reporter pour ce repas.']]);
        }

        [$date, $type] = self::nextMeal($slot->getDate(), $slot->getMealType());
        if (null !== $this->slots->findOneAt($user, $date, $type)) {
            throw ApiProblem::conflict('Le repas suivant est déjà planifié.', 'next_slot_taken');
        }

        $leftover = new MealPlanSlot($user, $date, $type, $slot->getRecipe(), $leftoverServings, true);
        $this->em->persist($leftover);
        $this->em->flush();

        return $leftover;
    }

    public function delete(User $user, string $slotId): void
    {
        $slot = $this->slots->findOwned($user, $slotId) ?? throw ApiProblem::notFound('Créneau introuvable.');
        $this->em->remove($slot);
        $this->em->flush();
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: MealSlotType}
     */
    public static function nextMeal(\DateTimeImmutable $date, MealSlotType $type): array
    {
        return MealSlotType::LUNCH === $type
            ? [$date, MealSlotType::DINNER]
            : [$date->modify('+1 day'), MealSlotType::LUNCH];
    }
}
