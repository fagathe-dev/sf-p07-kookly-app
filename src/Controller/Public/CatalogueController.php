<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Enum\DietTag;
use App\Enum\RecipeCategory;
use App\Repository\IngredientRepository;
use App\Service\Recipe\RecipeCatalog;
use App\Service\Recipe\RecipeDietResolver;
use App\Service\Seo\EditorialContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class CatalogueController extends AbstractController
{
    private const PER_PAGE = 24;

    public function __construct(
        private readonly RecipeCatalog $catalog,
        private readonly RecipeDietResolver $dietResolver,
        private readonly IngredientRepository $ingredients,
        private readonly EditorialContentProvider $editorial,
    ) {
    }

    #[Route('/recettes', name: 'public_recipes', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $rawCategory = trim((string) $request->query->get('category', ''));
        $category = '' !== $rawCategory ? RecipeCategory::fromSlugOrValue($rawCategory) : null;

        return $this->renderCatalogue($request, $category, false);
    }

    #[Route('/recettes/categorie/{category}', name: 'public_recipes_category', methods: ['GET'])]
    public function byCategory(string $category, Request $request): Response
    {
        $resolved = RecipeCategory::fromSlugOrValue($category);
        if (null === $resolved) {
            throw $this->createNotFoundException('Catégorie de recettes introuvable.');
        }

        if ($category !== $resolved->slug()) {
            return $this->redirectToRoute('public_recipes_category', ['category' => $resolved->slug()], Response::HTTP_MOVED_PERMANENTLY);
        }

        return $this->renderCatalogue($request, $resolved, true);
    }

    private function renderCatalogue(Request $request, ?RecipeCategory $category, bool $isCategoryRoute): Response
    {
        $rawDiets = $request->query->all('diets');
        $selectedDiets = [];
        foreach ($rawDiets as $value) {
            $diet = \is_string($value) ? DietTag::tryFrom($value) : null;
            if (null !== $diet && $diet->isPublicBadge()) {
                $selectedDiets[$diet->value] = $diet;
            }
        }
        $selectedDiets = array_values($selectedDiets);

        $allIngredients = $this->ingredients->findAllOrdered();
        $knownSlugs = [];
        foreach ($allIngredients as $ing) {
            $knownSlugs[$ing->getSlug()] = true;
        }

        $selectedIngredients = [];
        foreach ($request->query->all('ingredients') as $rawSlug) {
            $slug = \is_string($rawSlug) ? mb_strtolower(trim($rawSlug)) : '';
            if ('' !== $slug && isset($knownSlugs[$slug])) {
                $selectedIngredients[$slug] = $slug;
            }
        }
        $selectedIngredients = array_values($selectedIngredients);

        $query = trim((string) $request->query->get('q', ''));
        $weightLoss = '1' === (string) $request->query->get('light') ? true : null;
        $onlyEasy = '1' === (string) $request->query->get('easy');
        $onlyBudget = '1' === (string) $request->query->get('budget');
        $page = max(1, (int) $request->query->get('page', 1));

        $all = $this->catalog->searchPublic(
            $selectedDiets,
            $category,
            $weightLoss,
            '' !== $query ? $query : null,
            $selectedIngredients,
            $onlyEasy,
            $onlyBudget,
        );
        $total = \count($all);
        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $totalPages);
        $items = \array_slice($all, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        $publicBadges = [];
        foreach ($items as $recipe) {
            $publicBadges[$recipe->getId()->toRfc4122()] = $this->dietResolver->publicBadgesForRecipe($recipe);
        }

        $selectedDietValues = array_map(static fn (DietTag $d): string => $d->value, $selectedDiets);
        $paginationQuery = array_filter([
            'q' => '' !== $query ? $query : null,
            'category' => !$isCategoryRoute && null !== $category ? $category->slug() : null,
            'diets' => [] !== $selectedDietValues ? $selectedDietValues : null,
            'ingredients' => [] !== $selectedIngredients ? $selectedIngredients : null,
            'light' => true === $weightLoss ? '1' : null,
            'easy' => $onlyEasy ? '1' : null,
            'budget' => $onlyBudget ? '1' : null,
        ], static fn (mixed $v): bool => null !== $v);

        $breadcrumbs = [
            ['label' => 'Accueil', 'url' => $this->generateUrl('public_home', [], UrlGeneratorInterface::ABSOLUTE_URL)],
            ['label' => 'Recettes', 'url' => $this->generateUrl('public_recipes', [], UrlGeneratorInterface::ABSOLUTE_URL)],
        ];
        if ($isCategoryRoute && null !== $category) {
            $breadcrumbs[] = [
                'label' => $category->label(),
                'url' => $this->generateUrl('public_recipes_category', ['category' => $category->slug()], UrlGeneratorInterface::ABSOLUTE_URL),
            ];
        }

        return $this->render('public/catalogue.html.twig', [
            'recipes' => $items,
            'public_badges' => $publicBadges,
            'total' => $total,
            'page' => $page,
            'total_pages' => $totalPages,
            'per_page' => self::PER_PAGE,
            'current_category' => $category,
            'is_category_route' => $isCategoryRoute,
            'categories' => RecipeCategory::cases(),
            'public_diets' => DietTag::publicCases(),
            'selected_diets' => $selectedDietValues,
            'all_ingredients' => $allIngredients,
            'selected_ingredients' => $selectedIngredients,
            'search_query' => $query,
            'weight_loss' => true === $weightLoss,
            'only_easy' => $onlyEasy,
            'only_budget' => $onlyBudget,
            'pagination_query' => $paginationQuery,
            'breadcrumbs' => $breadcrumbs,
            'breadcrumb_json_ld' => $this->editorial->breadcrumbJsonLd($breadcrumbs),
            'diet_hubs' => array_values($this->editorial->publicDietHubs()),
            'thematic_selections' => array_values($this->editorial->thematicSelections()),
        ]);
    }
}
