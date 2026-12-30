<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\IngredientFlag;
use App\Presenter\CatalogPresenter;
use App\Repository\IngredientRepository;
use App\Repository\RecipeIngredientRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/ingredients')]
#[IsGranted('ROLE_ADMIN')]
final class IngredientAdminController extends AbstractController
{
    private const PER_PAGE = 25;

    #[Route('', name: 'admin_ingredients', methods: ['GET'])]
    public function index(
        Request $request,
        IngredientRepository $ingredients,
        RecipeIngredientRepository $lines,
        CatalogPresenter $presenter,
    ): Response {
        $query = trim($request->query->getString('q'));
        $aisle = IngredientAisle::tryFrom($request->query->getString('aisle'));
        $stapleParam = $request->query->getString('staple');
        $staple = match ($stapleParam) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };
        $page = max(1, $request->query->getInt('page', 1));

        $result = $ingredients->search('' !== $query ? $query : null, $aisle, $staple, $page, self::PER_PAGE);
        $totalPages = max(1, (int) ceil($result['total'] / self::PER_PAGE));
        $ids = array_map(static fn ($ing): string => $ing->getId()->toRfc4122(), $result['items']);
        $usageCounts = $lines->usageCounts($ids);

        $serialized = [];
        foreach ($result['items'] as $ing) {
            $id = $ing->getId()->toRfc4122();
            $serialized[$id] = $presenter->ingredient($ing, $usageCounts[$id] ?? 0, true);
        }

        return $this->render('admin/ingredients.html.twig', [
            'items' => $result['items'],
            'items_json' => $serialized,
            'usage_counts' => $usageCounts,
            'total' => $result['total'],
            'page' => $page,
            'total_pages' => $totalPages,
            'aisles' => IngredientAisle::cases(),
            'public_diets' => DietTag::publicCases(),
            'flags' => IngredientFlag::cases(),
            'search_query' => $query,
            'current_aisle' => $aisle,
            'current_staple' => $stapleParam,
        ]);
    }
}
