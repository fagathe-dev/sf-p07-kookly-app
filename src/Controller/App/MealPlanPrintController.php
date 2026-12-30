<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Enum\IngredientAisle;
use App\Enum\MealSlotType;
use App\Enum\MeasurementUnit;
use App\Repository\MealPlanSlotRepository;
use App\Repository\UserPantryRepository;
use App\Service\MealPlan\IsoWeek;
use App\Service\MealPlan\ShoppingListBuilder;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/mon-espace/planning')]
#[IsGranted('ROLE_USER')]
final class MealPlanPrintController extends AbstractController
{
    private const DAY_NAMES = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

    #[Route('/imprimer', name: 'app_meal_plan_print', methods: ['GET'])]
    public function printFridge(
        Request $request,
        MealPlanSlotRepository $slotsRepo,
        ClockInterface $clock,
    ): Response {
        $user = $this->getUser();
        \assert($user instanceof User);

        $now = $clock->now();
        $isoWeek = $this->resolveWeek($request->query->getString('week'), $now);
        $slots = $slotsRepo->findForUserBetween($user, $isoWeek->monday, $isoWeek->sunday);

        $slotGrid = [];
        $bakingSlots = [];
        foreach ($slots as $slot) {
            if (MealSlotType::BAKING === $slot->getMealType()) {
                $bakingSlots[] = $slot;
            } else {
                $slotGrid[$slot->getDate()->format('Y-m-d')][$slot->getMealType()->value] = $slot;
            }
        }

        $todayIso = $now->format('Y-m-d');
        $days = [];
        for ($i = 0; $i < 7; ++$i) {
            $date = $isoWeek->monday->modify(\sprintf('+%d days', $i));
            $iso = $date->format('Y-m-d');
            $days[] = [
                'iso' => $iso,
                'name' => self::DAY_NAMES[$i],
                'shortDate' => $date->format('d/m'),
                'isToday' => $iso === $todayIso,
            ];
        }

        return $this->render('app/print_fridge.html.twig', [
            'week_label' => $isoWeek->label(),
            'week_start' => $isoWeek->monday,
            'week_end' => $isoWeek->sunday,
            'days' => $days,
            'slot_grid' => $slotGrid,
            'baking_slots' => $bakingSlots,
        ]);
    }

    #[Route('/courses/imprimer', name: 'app_shopping_print', methods: ['GET'])]
    public function printShopping(
        Request $request,
        MealPlanSlotRepository $slotsRepo,
        UserPantryRepository $pantryRepo,
        ShoppingListBuilder $shoppingBuilder,
        ClockInterface $clock,
    ): Response {
        $user = $this->getUser();
        \assert($user instanceof User);

        $now = $clock->now();
        $isoWeek = $this->resolveWeek($request->query->getString('week'), $now);
        $slots = $slotsRepo->findForUserBetween($user, $isoWeek->monday, $isoWeek->sunday);
        $shopping = $shoppingBuilder->build($slots, $pantryRepo->ingredientIdsFor($user));

        $aisleLabels = [];
        foreach (IngredientAisle::cases() as $aisle) {
            $aisleLabels[$aisle->value] = $aisle->label();
        }
        $unitLabels = [];
        foreach (MeasurementUnit::cases() as $unit) {
            $unitLabels[$unit->value] = $unit->label();
        }

        return $this->render('app/print_shopping.html.twig', [
            'week_label' => $isoWeek->label(),
            'week_start' => $isoWeek->monday,
            'week_end' => $isoWeek->sunday,
            'shopping' => $shopping,
            'aisle_labels' => $aisleLabels,
            'unit_labels' => $unitLabels,
        ]);
    }

    private function resolveWeek(string $rawWeek, \DateTimeImmutable $now): IsoWeek
    {
        try {
            return IsoWeek::parse('' !== trim($rawWeek) ? trim($rawWeek) : null, $now);
        } catch (\Throwable) {
            return IsoWeek::containing($now);
        }
    }
}
