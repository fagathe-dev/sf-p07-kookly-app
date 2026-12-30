<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\DietTag;
use App\Enum\RecipeCategory;
use App\Service\Admin\CatalogStats;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractController
{
    #[Route('', name: 'admin_dashboard', methods: ['GET'])]
    public function index(CatalogStats $stats): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'stats' => $stats->compute(),
            'categories' => RecipeCategory::cases(),
            'public_diets' => DietTag::publicCases(),
        ]);
    }
}
