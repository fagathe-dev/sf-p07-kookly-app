<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Enum\IngredientAisle;
use App\Enum\MealSlotType;
use App\Enum\MeasurementUnit;
use App\Presenter\CatalogPresenter;
use App\Presenter\MealPlanPresenter;
use App\Repository\MealPlanSlotRepository;
use App\Repository\RecipeRepository;
use App\Repository\UserPantryRepository;
use App\Service\MealPlan\IsoWeek;
use App\Service\MealPlan\ShoppingListBuilder;
use App\Service\Recipe\RecipeCatalog;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/mon-espace')]
#[IsGranted('ROLE_USER')]
final class MealPlanController extends AbstractController
{
    private const DAY_NAMES = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

    #[Route('/planning', name: 'app_meal_plan', methods: ['GET'])]
    public function index(
        Request $request,
        MealPlanSlotRepository $slotsRepo,
        UserPantryRepository $pantryRepo,
        RecipeRepository $recipeRepo,
        RecipeCatalog $catalog,
        ShoppingListBuilder $shoppingBuilder,
        MealPlanPresenter $planPresenter,
        CatalogPresenter $catalogPresenter,
        ClockInterface $clock,
    ): Response {
        $user = $this->getUser();
        \assert($user instanceof User);

        $now = $clock->now();
        $rawWeek = $request->query->getString('week');
        try {
            $isoWeek = IsoWeek::parse('' !== $rawWeek ? $rawWeek : null, $now);
        } catch (\Throwable) {
            $isoWeek = IsoWeek::containing($now);
        }

        $prevWeek = IsoWeek::containing($isoWeek->monday->modify('-7 days'))->label();
        $nextWeek = IsoWeek::containing($isoWeek->monday->modify('+7 days'))->label();
        $currentWeek = IsoWeek::containing($now)->label();

        $slots = $slotsRepo->findForUserBetween($user, $isoWeek->monday, $isoWeek->sunday);
        $pantryIds = $pantryRepo->ingredientIdsFor($user);
        $shopping = $shoppingBuilder->build($slots, $pantryIds);

        $days = [];
        $todayIso = $now->format('Y-m-d');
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

        $slotGrid = [];
        $bakingSlots = [];
        foreach ($slots as $slot) {
            if (MealSlotType::BAKING === $slot->getMealType()) {
                $bakingSlots[] = $slot;
            } else {
                $slotGrid[$slot->getDate()->format('Y-m-d')][$slot->getMealType()->value] = $slot;
            }
        }

        $addRecipeId = trim($request->query->getString('addRecipe'));
        $preselectedRecipe = null;
        if ('' !== $addRecipeId) {
            $candidate = $recipeRepo->findWithIngredients($addRecipeId);
            if (null !== $candidate && $catalog->isVisibleTo($candidate, $user)) {
                $preselectedRecipe = $catalogPresenter->summary($candidate);
            }
        }

        $aisleLabels = [];
        foreach (IngredientAisle::cases() as $aisle) {
            $aisleLabels[$aisle->value] = $aisle->label();
        }
        $unitLabels = [];
        foreach (MeasurementUnit::cases() as $unit) {
            $unitLabels[$unit->value] = $unit->label();
        }

        return $this->render('app/meal_plan.html.twig', [
            'member' => $user,
            'week_label' => $isoWeek->label(),
            'week_start' => $isoWeek->monday,
            'week_end' => $isoWeek->sunday,
            'prev_week' => $prevWeek,
            'next_week' => $nextWeek,
            'current_week' => $currentWeek,
            'days' => $days,
            'slot_grid' => $slotGrid,
            'baking_slots' => $bakingSlots,
            'slots_json' => $planPresenter->slots($slots),
            'shopping' => $shopping,
            'pantry_ids' => $pantryIds,
            'aisle_labels' => $aisleLabels,
            'unit_labels' => $unitLabels,
            'preselected_recipe' => $preselectedRecipe,
        ]);
    }
}
