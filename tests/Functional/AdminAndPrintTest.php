<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\DataFixtures\AppFixtures;
use App\Repository\IngredientRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminAndPrintTest extends WebTestCase
{
    public function testAdminPagesHaveNoindexAndRenderCatalogStats(): void
    {
        $client = static::createClient();
        $this->loginAsAdmin($client);

        foreach (['/admin', '/admin/ingredients', '/admin/recettes', '/admin/recettes/nouvelle'] as $path) {
            $crawler = $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSame('noindex, nofollow', $crawler->filter('meta[name="robots"]')->attr('content'));
            self::assertDoesNotMatchRegularExpression('/\b(halal|casher|kosher)\b/iu', $crawler->filter('.kk-badges')->text(''));
        }
    }

    public function testIngredientCrudValidatesSvgXssProtectsInUseIngredientsAndRegeneratesIconsJson(): void
    {
        $client = static::createClient();
        $csrf = $this->loginAsAdminAndExtractCsrf($client);

        // Rejet 422 d'une icône SVG malveillante (<script>)
        $client->jsonRequest(
            'POST',
            '/api/admin/ingredients',
            [
                'name' => 'Ingrédient XSS',
                'aisle' => 'PRODUCE',
                'compatibleDiets' => ['VEGAN'],
                'dietaryFlags' => [],
                'icon' => '<svg viewBox="0 0 64 64"><script>alert(1)</script></svg>',
            ],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseStatusCodeSame(422);

        // Création valide -> régénération automatique de public/data/ingredients-icons.json
        $client->jsonRequest(
            'POST',
            '/api/admin/ingredients',
            [
                'name' => 'Yuzu frais',
                'slug' => 'yuzu-frais-test',
                'aisle' => 'PRODUCE',
                'isPantryStaple' => false,
                'compatibleDiets' => ['VEGAN', 'GLUTEN_FREE', 'LACTOSE_FREE'],
                'dietaryFlags' => [],
                'icon' => '🍋',
            ],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseStatusCodeSame(201);
        $created = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $iconsFile = (string) static::getContainer()->getParameter('kookly.ingredient_icons_file');
        $icons = json_decode((string) file_get_contents($iconsFile), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('🍋', $icons['yuzu-frais-test'] ?? null);

        // Suppression de l'ingrédient non utilisé -> 204
        $client->jsonRequest('DELETE', '/api/admin/ingredients/'.$created['id'], [], ['HTTP_X_CSRF_TOKEN' => $csrf]);
        self::assertResponseStatusCodeSame(204);

        // Suppression d'un ingrédient utilisé dans des recettes -> 409 ingredient_in_use
        /** @var IngredientRepository $ingredients */
        $ingredients = static::getContainer()->get(IngredientRepository::class);
        $garlic = $ingredients->findOneBy(['slug' => 'ail']);
        self::assertNotNull($garlic);

        $client->jsonRequest('DELETE', '/api/admin/ingredients/'.$garlic->getId()->toRfc4122(), [], ['HTTP_X_CSRF_TOKEN' => $csrf]);
        self::assertResponseStatusCodeSame(409);
        $conflict = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('ingredient_in_use', $conflict['code'] ?? null);
    }

    public function testRecipeDraftToPublishedWorkflowAndPrintViews(): void
    {
        $client = static::createClient();
        $csrf = $this->loginAsAdminAndExtractCsrf($client);

        /** @var IngredientRepository $ingredients */
        $ingredients = static::getContainer()->get(IngredientRepository::class);
        $avocado = $ingredients->findOneBy(['slug' => 'avocat']);
        self::assertNotNull($avocado);

        // Impossible de publier une recette sans ingrédient ni étape (422)
        $client->jsonRequest(
            'POST',
            '/api/admin/recipes',
            [
                'title' => 'Recette incomplète',
                'category' => 'STARTER',
                'status' => 'PUBLISHED',
                'ingredients' => [],
                'steps' => [],
            ],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseStatusCodeSame(422);

        // Création en DRAFT puis publication
        $client->jsonRequest(
            'POST',
            '/api/admin/recipes',
            [
                'title' => 'Tartine avocat citronnée',
                'slug' => 'tartine-avocat-citronnee-test',
                'description' => 'Une entrée fraîche et rapide.',
                'category' => 'STARTER',
                'status' => 'DRAFT',
                'difficulty' => 1,
                'prepTimeMinutes' => 10,
                'cookTimeMinutes' => 0,
                'baseServings' => 2,
                'kcalPerServing' => 260,
                'isWeightLoss' => true,
                'imageUrl' => '/images/recipes/sample.svg',
                'ingredients' => [
                    [
                        'ingredientId' => $avocado->getId()->toRfc4122(),
                        'quantity' => 2,
                        'unit' => 'PIECE',
                        'isScalable' => true,
                    ],
                ],
                'steps' => [
                    ['order' => 1, 'instruction' => 'Écraser les avocats à la fourchette.'],
                ],
            ],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseStatusCodeSame(201);
        $draft = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        // En DRAFT : 404 en public
        $client->request('GET', '/recettes/tartine-avocat-citronnee-test');
        self::assertResponseStatusCodeSame(404);

        // Bascule en PUBLISHED -> accessible en public avec JSON-LD
        $client->jsonRequest(
            'PATCH',
            '/api/admin/recipes/'.$draft['id'].'/status',
            ['status' => 'PUBLISHED'],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseIsSuccessful();

        $publicCrawler = $client->request('GET', '/recettes/tartine-avocat-citronnee-test');
        self::assertResponseIsSuccessful();
        self::assertSame('Tartine avocat citronnée', trim($publicCrawler->filter('h1')->text()));

        // Vues d'impression A4 (Feuille de Frigo paysage + Liste de courses portrait) en noindex
        foreach (['/mon-espace/planning/imprimer', '/mon-espace/planning/courses/imprimer'] as $printPath) {
            $printCrawler = $client->request('GET', $printPath);
            self::assertResponseIsSuccessful();
            self::assertSame('noindex, nofollow', $printCrawler->filter('meta[name="robots"]')->attr('content'));
        }
    }

    private function loginAsAdmin(KernelBrowser $client): void
    {
        $client->request('GET', '/login');
        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::ADMIN_USERNAME,
            '_password' => AppFixtures::ADMIN_PASSWORD,
        ]);
        self::assertResponseRedirects('/mon-espace/frigo');
    }

    private function loginAsAdminAndExtractCsrf(KernelBrowser $client): string
    {
        $this->loginAsAdmin($client);
        $crawler = $client->followRedirect();
        $token = (string) $crawler->filter('meta[name="csrf-token"]')->attr('content');
        self::assertNotEmpty($token);

        return $token;
    }
}
