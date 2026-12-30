<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Enum\DietTag;
use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use App\Service\Recipe\RecipeDietResolver;
use App\Service\Seo\EditorialContentProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'public_home', methods: ['GET'])]
    public function index(
        RecipeRepository $recipes,
        IngredientRepository $ingredients,
        RecipeDietResolver $diets,
        EditorialContentProvider $editorial,
    ): Response {
        $featured = $recipes->findPublishedOrderedByUpdatedDesc(8);
        $countsByCategory = $recipes->countByCategory();
        $countsByStatus = $recipes->countByStatus();

        $publicBadges = [];
        foreach ($featured as $recipe) {
            $publicBadges[$recipe->getId()->toRfc4122()] = $diets->publicBadgesForRecipe($recipe);
        }

        return $this->render('public/home.html.twig', [
            'featured' => $featured,
            'public_badges' => $publicBadges,
            'categories' => RecipeCategory::cases(),
            'category_counts' => $countsByCategory,
            'published_total' => $countsByStatus[RecipePublishStatus::PUBLISHED->value] ?? \count($featured),
            'public_diets' => DietTag::publicCases(),
            'popular_ingredients' => $ingredients->findPopularInPublishedRecipes(12),
            'guides' => array_values($editorial->guides()),
            'diet_hubs' => array_values($editorial->publicDietHubs()),
            'thematic_selections' => array_values($editorial->thematicSelections()),
        ]);
    }
}
