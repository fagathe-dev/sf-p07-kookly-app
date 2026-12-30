<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\User;
use App\Enum\UserRecipeStatus;
use App\Repository\UserRecipeRepository;
use App\Repository\UserTagRepository;
use App\Service\Recipe\RecipeCatalog;
use App\Service\Recipe\RecipeDietResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/mon-espace')]
#[IsGranted('ROLE_USER')]
final class NotebookController extends AbstractController
{
    #[Route('/carnet', name: 'app_notebook', methods: ['GET'])]
    public function index(
        Request $request,
        UserRecipeRepository $notebookRepo,
        UserTagRepository $tagRepo,
        RecipeCatalog $catalog,
        RecipeDietResolver $dietResolver,
    ): Response {
        $user = $this->getUser();
        \assert($user instanceof User);

        $statusFilter = UserRecipeStatus::tryFrom((string) $request->query->get('status', ''));
        $tagFilter = trim((string) $request->query->get('tag', ''));
        $query = trim((string) $request->query->get('q', ''));
        $needle = mb_strtolower($query);

        $allEntries = $notebookRepo->findForUserIndexedByRecipe($user);
        $entries = [];
        $publicBadges = [];

        foreach ($allEntries as $recipeId => $entry) {
            $recipe = $entry->getRecipe();
            if (!$catalog->isVisibleTo($recipe, $user)) {
                continue;
            }
            if (null !== $statusFilter && $entry->getStatus() !== $statusFilter) {
                continue;
            }
            if ('' !== $tagFilter && !$entry->hasTag($tagFilter)) {
                continue;
            }
            if ('' !== $needle && !str_contains(mb_strtolower($recipe->getTitle()), $needle)) {
                continue;
            }
            $entries[] = $entry;
            $publicBadges[$recipeId] = $dietResolver->publicBadgesForRecipe($recipe);
        }

        return $this->render('app/notebook.html.twig', [
            'member' => $user,
            'entries' => $entries,
            'total_entries' => \count($allEntries),
            'public_badges' => $publicBadges,
            'tags' => $tagRepo->findForUser($user),
            'statuses' => UserRecipeStatus::cases(),
            'current_status' => $statusFilter,
            'current_tag' => $tagFilter,
            'search_query' => $query,
        ]);
    }
}
