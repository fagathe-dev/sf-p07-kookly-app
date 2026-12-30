<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\MealPlan\MealSlotRequest;
use App\Dto\MealPlan\WeekQuery;
use App\Exception\ApiProblem;
use App\Presenter\MealPlanPresenter;
use App\Repository\MealPlanSlotRepository;
use App\Repository\RecipeRepository;
use App\Repository\UserPantryRepository;
use App\Service\MealPlan\IsoWeek;
use App\Service\MealPlan\MealPlanner;
use App\Service\MealPlan\ShoppingListBuilder;
use App\Service\Recipe\RecipeCatalog;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/meal-plan')]
#[IsGranted('ROLE_USER')]
final class MealPlanApiController extends AbstractApiController
{
    public function __construct(
        private readonly MealPlanSlotRepository $slots,
        private readonly MealPlanner $planner,
        private readonly MealPlanPresenter $presenter,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'api_meal_plan', methods: ['GET'])]
    public function week(#[MapQueryString] WeekQuery $query = new WeekQuery()): JsonResponse
    {
        $week = IsoWeek::parse($query->week, $this->clock->now());
        $slots = $this->slots->findForUserBetween($this->currentUser(), $week->monday, $week->sunday);

        return $this->json([
            'week' => $week->label(),
            'startDate' => $week->monday->format('Y-m-d'),
            'endDate' => $week->sunday->format('Y-m-d'),
            'slots' => $this->presenter->slots($slots),
        ]);
    }

    #[Route('/slots', name: 'api_meal_plan_slots_save', methods: ['POST'])]
    public function save(
        #[MapRequestPayload] MealSlotRequest $payload,
        RecipeRepository $recipes,
        RecipeCatalog $catalog,
    ): JsonResponse {
        $user = $this->currentUser();
        $recipe = $recipes->findWithIngredients($payload->recipeId);
        if (null === $recipe || !$catalog->isVisibleTo($recipe, $user)) {
            throw ApiProblem::invalid(['recipeId' => ['Recette introuvable ou contenant un ingrédient banni.']]);
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $payload->date)
            ?: throw ApiProblem::invalid(['date' => ['Date invalide.']]);
        $slot = $this->planner->save(
            $user,
            $payload->id,
            $date,
            $payload->mealType,
            $recipe,
            $payload->servings,
            $payload->isLeftover,
        );

        return $this->json(
            $this->presenter->slot($slot),
            null === $payload->id ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }

    #[Route('/slots/{id}/duplicate-leftover', name: 'api_meal_plan_slots_leftover', methods: ['POST'])]
    public function duplicateLeftover(string $id): JsonResponse
    {
        return $this->json(
            $this->presenter->slot($this->planner->duplicateLeftover($this->currentUser(), $id)),
            Response::HTTP_CREATED,
        );
    }

    #[Route('/slots/{id}', name: 'api_meal_plan_slots_delete', methods: ['DELETE'])]
    public function delete(string $id): Response
    {
        $this->planner->delete($this->currentUser(), $id);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/shopping-list', name: 'api_meal_plan_shopping_list', methods: ['GET'])]
    public function shoppingList(
        ShoppingListBuilder $builder,
        UserPantryRepository $pantry,
        #[MapQueryString] WeekQuery $query = new WeekQuery(),
    ): JsonResponse {
        $user = $this->currentUser();
        $week = IsoWeek::parse($query->week, $this->clock->now());
        $slots = $this->slots->findForUserBetween($user, $week->monday, $week->sunday);

        return $this->json([
            'week' => $week->label(),
            ...$builder->build($slots, $pantry->ingredientIdsFor($user)),
        ]);
    }
}
