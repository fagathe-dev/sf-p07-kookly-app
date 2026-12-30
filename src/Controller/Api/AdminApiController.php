<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Admin\IngredientPayload;
use App\Dto\Admin\RecipePayload;
use App\Dto\Admin\RecipeStatusRequest;
use App\Media\MediaPath;
use App\Media\PublicUrlGenerator;
use App\Presenter\CatalogPresenter;
use App\Service\Admin\IngredientAdmin;
use App\Service\Admin\RecipeImageUploader;
use App\Service\Admin\RecipeWriter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Endpoints JSON internes du back-office (ROLE_ADMIN + session + CSRF X-CSRF-Token).
 */
#[Route('/api/admin')]
#[IsGranted('ROLE_ADMIN')]
final class AdminApiController extends AbstractApiController
{
    public function __construct(
        private readonly IngredientAdmin $ingredients,
        private readonly RecipeWriter $recipes,
        private readonly RecipeImageUploader $uploader,
        private readonly CatalogPresenter $presenter,
        private readonly PublicUrlGenerator $urls,
    ) {
    }

    #[Route('/ingredients', name: 'api_admin_ingredients_create', methods: ['POST'])]
    public function createIngredient(#[MapRequestPayload] IngredientPayload $payload): JsonResponse
    {
        $ingredient = $this->ingredients->create($payload);

        return $this->json($this->presenter->ingredient($ingredient, 0, true), Response::HTTP_CREATED);
    }

    #[Route('/ingredients/{id}', name: 'api_admin_ingredients_update', methods: ['PUT'])]
    public function updateIngredient(string $id, #[MapRequestPayload] IngredientPayload $payload): JsonResponse
    {
        $ingredient = $this->ingredients->update($id, $payload);

        return $this->json($this->presenter->ingredient($ingredient, null, true));
    }

    #[Route('/ingredients/{id}', name: 'api_admin_ingredients_delete', methods: ['DELETE'])]
    public function deleteIngredient(string $id): Response
    {
        $this->ingredients->delete($id);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/recipes', name: 'api_admin_recipes_create', methods: ['POST'])]
    public function createRecipe(#[MapRequestPayload] RecipePayload $payload): JsonResponse
    {
        $recipe = $this->recipes->create($payload);

        return $this->json($this->presenter->detail($recipe), Response::HTTP_CREATED);
    }

    #[Route('/recipes/{id}', name: 'api_admin_recipes_update', methods: ['PUT'])]
    public function updateRecipe(string $id, #[MapRequestPayload] RecipePayload $payload): JsonResponse
    {
        $recipe = $this->recipes->update($id, $payload);

        return $this->json($this->presenter->detail($recipe));
    }

    #[Route('/recipes/{id}/status', name: 'api_admin_recipes_status', methods: ['PATCH'])]
    public function updateRecipeStatus(string $id, #[MapRequestPayload] RecipeStatusRequest $payload): JsonResponse
    {
        $recipe = $this->recipes->changeStatus($id, $payload->status);

        return $this->json($this->presenter->summary($recipe));
    }

    #[Route('/recipes/{id}', name: 'api_admin_recipes_delete', methods: ['DELETE'])]
    public function deleteRecipe(string $id): Response
    {
        $this->recipes->delete($id);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/media/recipe-image', name: 'api_admin_recipe_image', methods: ['POST'])]
    public function uploadRecipeImage(Request $request): JsonResponse
    {
        $relativePath = $this->uploader->upload($request->files->get('file'));

        return $this->json([
            'path' => $relativePath,
            'url' => MediaPath::absolute($this->urls->domain(), $relativePath),
        ], Response::HTTP_CREATED);
    }
}
