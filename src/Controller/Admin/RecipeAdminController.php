<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Recipe;
use App\Enum\DietTag;
use App\Enum\MeasurementUnit;
use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use App\Presenter\CatalogPresenter;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use App\Service\Admin\RecipeWriter;
use App\Service\Recipe\RecipeDietResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/recettes')]
#[IsGranted('ROLE_ADMIN')]
final class RecipeAdminController extends AbstractController
{
    private const PER_PAGE = 20;

    #[Route('', name: 'admin_recipes', methods: ['GET'])]
    public function index(
        Request $request,
        RecipeRepository $recipes,
        RecipeDietResolver $dietResolver,
    ): Response {
        $query = trim($request->query->getString('q'));
        $status = RecipePublishStatus::tryFrom($request->query->getString('status'));
        $category = RecipeCategory::tryFrom($request->query->getString('category'));
        $difficultyRaw = $request->query->getString('difficulty');
        $difficulty = '' !== $difficultyRaw ? max(1, min(5, (int) $difficultyRaw)) : null;
        $page = max(1, $request->query->getInt('page', 1));

        $result = $recipes->adminSearch('' !== $query ? $query : null, $status, $category, $difficulty, $page, self::PER_PAGE);
        $totalPages = max(1, (int) ceil($result['total'] / self::PER_PAGE));

        $publicBadges = [];
        foreach ($result['items'] as $recipe) {
            $publicBadges[$recipe->getId()->toRfc4122()] = $dietResolver->publicBadgesForRecipe($recipe);
        }

        return $this->render('admin/recipes.html.twig', [
            'items' => $result['items'],
            'public_badges' => $publicBadges,
            'total' => $result['total'],
            'page' => $page,
            'total_pages' => $totalPages,
            'categories' => RecipeCategory::cases(),
            'statuses' => RecipePublishStatus::cases(),
            'search_query' => $query,
            'current_status' => $status,
            'current_category' => $category,
            'current_difficulty' => $difficulty,
        ]);
    }

    #[Route('/nouvelle', name: 'admin_recipe_new', methods: ['GET'])]
    public function create(
        Request $request,
        RecipeRepository $recipes,
        IngredientRepository $ingredients,
        CatalogPresenter $presenter,
    ): Response {
        $sourceRecipe = null;
        $fromId = trim($request->query->getString('from'));
        if ('' !== $fromId) {
            $sourceRecipe = $recipes->findWithIngredients($fromId);
        }

        return $this->renderEditor(null, $sourceRecipe, $ingredients, $presenter);
    }

    #[Route('/{id}/modifier', name: 'admin_recipe_edit', methods: ['GET'])]
    public function edit(
        string $id,
        RecipeWriter $writer,
        IngredientRepository $ingredients,
        CatalogPresenter $presenter,
    ): Response {
        return $this->renderEditor($writer->find($id), null, $ingredients, $presenter);
    }

    private function renderEditor(
        ?Recipe $recipe,
        ?Recipe $duplicateFrom,
        IngredientRepository $ingredients,
        CatalogPresenter $presenter,
    ): Response {
        $allIngredients = $ingredients->findAllOrdered();
        $seed = $recipe ?? $duplicateFrom;
        $initialJson = null;

        if (null !== $seed) {
            $detail = $presenter->detail($seed);
            if (null === $recipe && null !== $duplicateFrom) {
                $detail['id'] = null;
                $detail['title'] = $duplicateFrom->getTitle().' (copie)';
                $detail['slug'] = '';
                $detail['status'] = RecipePublishStatus::DRAFT->value;
            }
            $initialJson = $detail;
        }

        return $this->render('admin/recipe_editor.html.twig', [
            'recipe' => $recipe,
            'is_edit' => null !== $recipe,
            'initial_json' => $initialJson,
            'categories' => RecipeCategory::cases(),
            'statuses' => RecipePublishStatus::cases(),
            'units' => MeasurementUnit::cases(),
            'public_diets' => DietTag::publicCases(),
            'ingredients_json' => array_map($presenter->ingredient(...), $allIngredients),
        ]);
    }
}
