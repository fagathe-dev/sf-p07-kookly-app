<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Catalog\CookRequest;
use App\Dto\Catalog\RecipeSearchQuery;
use App\Dto\Catalog\RecipeTagsRequest;
use App\Dto\Catalog\ShuffleQuery;
use App\Entity\Recipe;
use App\Exception\ApiProblem;
use App\Presenter\CatalogPresenter;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use App\Repository\UserPantryRepository;
use App\Service\Notebook\NotebookManager;
use App\Service\Recipe\PantryMatcher;
use App\Service\Recipe\RecipeCatalog;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Endpoints JSON internes de l'espace membre (session Symfony + CSRF X-CSRF-Token) :
 * référentiel d'ingrédients, matching Frigo & Placards, Shuffle et carnet personnel.
 */
#[Route('/api')]
#[IsGranted('ROLE_USER')]
final class RecipeApiController extends AbstractApiController
{
    public function __construct(
        private readonly RecipeCatalog $catalog,
        private readonly PantryMatcher $pantryMatcher,
        private readonly RecipeRepository $recipes,
        private readonly UserPantryRepository $pantry,
        private readonly NotebookManager $notebookManager,
        private readonly CatalogPresenter $presenter,
    ) {
    }

    #[Route('/ingredients', name: 'api_ingredients', methods: ['GET'])]
    public function ingredients(IngredientRepository $ingredients): JsonResponse
    {
        return $this->json(array_map($this->presenter->ingredient(...), $ingredients->findAllOrdered()));
    }

    #[Route('/recipes/match', name: 'api_recipes_match', methods: ['GET'])]
    public function match(#[MapQueryString] RecipeSearchQuery $query = new RecipeSearchQuery()): JsonResponse
    {
        $user = $this->currentUser();
        $result = $this->catalog->search(
            $user,
            $query->diets,
            $query->category,
            $query->weightLoss,
            $query->status,
            $query->tagId,
            $query->q,
        );

        $pantryIds = $this->pantry->ingredientIdsFor($user);
        $scored = $this->pantryMatcher->sortByMatch($result['recipes'], $pantryIds);
        $total = \count($scored);
        $slice = \array_slice($scored, 0, $query->limit);
        $notebook = $result['notebook'];

        return $this->json([
            'items' => array_map(
                fn (array $row): array => [
                    ...$this->presenter->summary(
                        $row['recipe'],
                        $notebook[$row['recipe']->getId()->toRfc4122()] ?? null,
                    ),
                    'match' => $row['match'],
                    'url' => $this->generateUrl('public_recipe_show', ['slug' => $row['recipe']->getSlug()]),
                ],
                $slice,
            ),
            'total' => $total,
            'pantryCount' => \count($pantryIds),
        ]);
    }

    #[Route('/recipes/shuffle', name: 'api_recipes_shuffle', methods: ['GET'])]
    public function shuffle(#[MapQueryString] ShuffleQuery $query = new ShuffleQuery()): JsonResponse
    {
        $result = $this->catalog->shuffle(
            $this->currentUser(),
            $query->diets,
            ShuffleQuery::MODE_COOKED === $query->mode,
            $query->category,
            $query->excludeId,
        ) ?? throw ApiProblem::notFound('Aucune recette ne correspond à ces critères.');

        $recipe = $result['recipe'];

        return $this->json([
            ...$this->presenter->detail($recipe, $result['notebook'][$recipe->getId()->toRfc4122()] ?? null),
            'url' => $this->generateUrl('public_recipe_show', ['slug' => $recipe->getSlug()]),
        ]);
    }

    #[Route('/recipes/{id}/bookmark', name: 'api_recipes_bookmark', methods: ['POST'])]
    public function bookmark(string $id): JsonResponse
    {
        $entry = $this->notebookManager->toggleBookmark($this->currentUser(), $this->visibleRecipe($id));

        return $this->json([
            'notebook' => null === $entry ? null : $this->presenter->notebookEntry($entry),
        ]);
    }

    #[Route('/recipes/{id}/cook', name: 'api_recipes_cook', methods: ['POST'])]
    public function cook(string $id, #[MapRequestPayload] CookRequest $payload = new CookRequest()): JsonResponse
    {
        $entry = $this->notebookManager->markCooked(
            $this->currentUser(),
            $this->visibleRecipe($id),
            $payload->rating,
            $payload->personalNote,
        );

        return $this->json(['notebook' => $this->presenter->notebookEntry($entry)]);
    }

    #[Route('/recipes/{id}/tags', name: 'api_recipes_tags', methods: ['PUT'])]
    public function tags(string $id, #[MapRequestPayload] RecipeTagsRequest $payload): JsonResponse
    {
        $entry = $this->notebookManager->replaceTags(
            $this->currentUser(),
            $this->visibleRecipe($id),
            $payload->tagIds,
        );

        return $this->json(['notebook' => $this->presenter->notebookEntry($entry)]);
    }

    private function visibleRecipe(string $id): Recipe
    {
        $recipe = $this->recipes->findWithIngredients($id);
        if (null === $recipe || !$this->catalog->isVisibleTo($recipe, $this->currentUser())) {
            throw ApiProblem::notFound('Recette introuvable.');
        }

        return $recipe;
    }
}
