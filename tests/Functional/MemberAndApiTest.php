<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\DataFixtures\AppFixtures;
use App\Enum\IngredientFlag;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use App\Service\Search\SearchNormalizer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MemberAndApiTest extends WebTestCase
{
    public function testMemberPagesHaveNoindexAndRedirectNonOnboardedUsers(): void
    {
        $client = static::createClient();

        // Utilisateur non onboardé : redirigé automatiquement vers /mon-espace/onboarding
        $client->request('GET', '/login');
        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::NEW_USER_USERNAME,
            '_password' => AppFixtures::NEW_USER_PASSWORD,
        ]);
        self::assertResponseRedirects('/mon-espace/onboarding');

        $client->request('GET', '/mon-espace/frigo');
        self::assertResponseRedirects('/mon-espace/onboarding');

        $onboardingCrawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame('noindex, nofollow', $onboardingCrawler->filter('meta[name="robots"]')->attr('content'));
    }

    public function testMemberPagesRenderWithNoindexForOnboardedUser(): void
    {
        $client = static::createClient();
        $this->loginAsCouple($client);

        foreach (['/mon-espace/frigo', '/mon-espace/carnet', '/mon-espace/planning', '/mon-espace/preferences'] as $path) {
            $crawler = $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSame('noindex, nofollow', $crawler->filter('meta[name="robots"]')->attr('content'));
        }
    }

    public function testPantryAutoCompleteFormAddsAndRemovesIngredients(): void
    {
        $client = static::createClient();
        $this->loginAsCouple($client);

        /** @var IngredientRepository $ingredients */
        $ingredients = static::getContainer()->get(IngredientRepository::class);
        $all = $ingredients->findAllOrdered();
        self::assertGreaterThanOrEqual(2, \count($all));
        $firstId = $all[0]->getId()->toRfc4122();
        $secondId = $all[1]->getId()->toRfc4122();

        $crawler = $client->request('GET', '/mon-espace/frigo');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('form[data-kk-pantry-form] select[multiple][data-ds-autocomplete][name="ingredientIds[]"]'));

        $csrfToken = (string) $crawler->filter('form[data-kk-pantry-form] input[name="_csrf_token"]')->attr('value');
        self::assertNotEmpty($csrfToken);

        // Soumission POST : ajoute 2 ingrédients au frigo
        $client->request('POST', '/mon-espace/frigo', [
            '_csrf_token' => $csrfToken,
            'ingredientIds' => [$firstId, $secondId],
        ]);
        self::assertResponseRedirects('/mon-espace/frigo');

        $afterAdd = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame('2', trim($afterAdd->filter('[data-kk-pantry-count]')->text()));
        self::assertCount(2, $afterAdd->filter('select[data-kk-pantry-select] option[selected]'));

        // Soumission POST : retire le second ingrédient (1 seul restant)
        $nextCsrf = (string) $afterAdd->filter('form[data-kk-pantry-form] input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/mon-espace/frigo', [
            '_csrf_token' => $nextCsrf,
            'ingredientIds' => [$firstId],
        ]);
        self::assertResponseRedirects('/mon-espace/frigo');

        $afterRemove = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame('1', trim($afterRemove->filter('[data-kk-pantry-count]')->text()));
        self::assertCount(1, $afterRemove->filter('select[data-kk-pantry-select] option[selected]'));
    }

    public function testApiRecipesMatchIgnoresAccentsAndLigaturesInSearchQuery(): void
    {
        $client = static::createClient();
        $this->loginAsCouple($client);

        // Récupère une première recette compatible avec le profil connecté puis teste sa recherche sans accents
        $client->request('GET', '/api/recipes/match?limit=5');
        self::assertResponseIsSuccessful();
        $initial = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertNotEmpty($initial['items']);

        $targetTitle = (string) $initial['items'][0]['title'];
        $targetId = (string) $initial['items'][0]['id'];
        $unaccentedQuery = SearchNormalizer::normalize($targetTitle);

        $client->request('GET', '/api/recipes/match?q='.urlencode($unaccentedQuery));
        self::assertResponseIsSuccessful();
        $matched = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $returnedIds = array_column($matched['items'], 'id');
        self::assertContains($targetId, $returnedIds);

        // Même résultat en envoyant la requête avec accents bruts
        $client->request('GET', '/api/recipes/match?q='.urlencode($targetTitle));
        self::assertResponseIsSuccessful();
        $matchedAccented = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($matched['total'], $matchedAccented['total']);
    }

    public function testApiMutationsRequireValidCsrfHeader(): void
    {
        $client = static::createClient();
        $csrf = $this->loginAsCoupleAndExtractCsrf($client);

        // Sans en-tête X-CSRF-Token : 403 invalid_csrf_token
        $client->jsonRequest('PUT', '/api/me/pantry', ['ingredientIds' => []]);
        self::assertResponseStatusCodeSame(403);
        $error = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('invalid_csrf_token', $error['code'] ?? null);

        // Avec X-CSRF-Token valide : 200 OK
        $client->jsonRequest('PUT', '/api/me/pantry', ['ingredientIds' => []], ['HTTP_X_CSRF_TOKEN' => $csrf]);
        self::assertResponseIsSuccessful();
    }

    public function testExcludedIngredientsAreEnforcedEvenInGuestModeAndHalalKosherNeverAppearAsBadges(): void
    {
        $client = static::createClient();
        $csrf = $this->loginAsCoupleAndExtractCsrf($client);

        /** @var IngredientRepository $ingredients */
        $ingredients = static::getContainer()->get(IngredientRepository::class);
        $garlic = $ingredients->findOneBy(['slug' => 'ail']);
        self::assertNotNull($garlic);
        $garlicId = $garlic->getId()->toRfc4122();

        // Enregistre l'ail comme ingrédient banni
        $client->jsonRequest(
            'PATCH',
            '/api/me/preferences',
            ['excludedIngredientIds' => [$garlicId]],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseIsSuccessful();

        // Même sans aucun filtre de régime (Mode Invités : diets=[]), aucune recette retournée ne contient l'ail
        $client->request('GET', '/api/recipes/match?limit=600');
        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertGreaterThan(0, $payload['total']);
        foreach ($payload['items'] as $recipeSummary) {
            $ingIds = array_column($recipeSummary['ingredients'], 'ingredientId');
            self::assertNotContains($garlicId, $ingIds, 'Un ingrédient banni ne doit jamais remonter, même en Mode Invités.');
            self::assertNotContains('HALAL', $recipeSummary['diets']);
            self::assertNotContains('KOSHER', $recipeSummary['diets']);
        }

        // Filtrage Halal & Casher : exclut porc/alcool/crustacés/viande+lait sans jamais exposer HALAL/KOSHER dans diets
        $client->request('GET', '/api/recipes/match?diets[]=HALAL&diets[]=KOSHER');
        self::assertResponseIsSuccessful();
        $filtered = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertGreaterThan(0, $filtered['total']);

        $allIngredientsById = [];
        foreach ($ingredients->findAll() as $ing) {
            $allIngredientsById[$ing->getId()->toRfc4122()] = $ing;
        }
        foreach (\array_slice($filtered['items'], 0, 30) as $summary) {
            self::assertNotContains('HALAL', $summary['diets']);
            self::assertNotContains('KOSHER', $summary['diets']);
            $hasMeat = false;
            $hasDairy = false;
            foreach ($summary['ingredients'] as $line) {
                $ing = $allIngredientsById[$line['ingredientId']];
                $flags = $ing->getDietaryFlags();
                self::assertNotContains(IngredientFlag::PORK, $flags);
                self::assertNotContains(IngredientFlag::ALCOHOL, $flags);
                self::assertNotContains(IngredientFlag::SHELLFISH, $flags);
                $hasMeat = $hasMeat || \in_array(IngredientFlag::MEAT, $flags, true);
                $hasDairy = $hasDairy || \in_array(IngredientFlag::DAIRY, $flags, true);
            }
            self::assertFalse($hasMeat && $hasDairy, 'Une recette Casher ne peut mélanger viande et produit laitier.');
        }
    }

    public function testNotebookBookmarkPreservesCookedHistoryAndMealPlanLeftoversExcludeFromShopping(): void
    {
        $client = static::createClient();
        $csrf = $this->loginAsCoupleAndExtractCsrf($client);

        /** @var RecipeRepository $recipes */
        $recipes = static::getContainer()->get(RecipeRepository::class);
        $published = $recipes->findPublishedOrderedByUpdatedDesc(1)[0];
        $recipeId = $published->getId()->toRfc4122();

        // Marque la recette comme cuisinée (COOKED, note 5/5)
        $client->jsonRequest(
            'POST',
            '/api/recipes/'.$recipeId.'/cook',
            ['rating' => 5, 'personalNote' => 'Parfait !'],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseIsSuccessful();
        $cooked = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('COOKED', $cooked['notebook']['status']);
        self::assertSame(5, $cooked['notebook']['rating']);

        // Bookmark puis unbookmark : doit revenir à COOKED (et non supprimer l'historique !)
        $client->jsonRequest('POST', '/api/recipes/'.$recipeId.'/bookmark', [], ['HTTP_X_CSRF_TOKEN' => $csrf]);
        self::assertResponseIsSuccessful();
        $bookmarked = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('BOOKMARKED', $bookmarked['notebook']['status']);

        $client->jsonRequest('POST', '/api/recipes/'.$recipeId.'/bookmark', [], ['HTTP_X_CSRF_TOKEN' => $csrf]);
        self::assertResponseIsSuccessful();
        $unbookmarked = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('COOKED', $unbookmarked['notebook']['status']);

        // Planifie 4 parts le lundi midi sur une semaine future vierge (2028-W10 : lundi 2028-03-06)
        $client->jsonRequest(
            'POST',
            '/api/meal-plan/slots',
            ['date' => '2028-03-06', 'mealType' => 'LUNCH', 'recipeId' => $recipeId, 'servings' => 4, 'isLeftover' => false],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseStatusCodeSame(201);
        $slot = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        $client->request('GET', '/api/meal-plan/shopping-list?week=2028-W10');
        self::assertResponseIsSuccessful();
        $shoppingBefore = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        // Duplique les 2 parts restantes sur le dîner du même jour (isLeftover = true)
        $client->jsonRequest(
            'POST',
            '/api/meal-plan/slots/'.$slot['id'].'/duplicate-leftover',
            [],
            ['HTTP_X_CSRF_TOKEN' => $csrf],
        );
        self::assertResponseStatusCodeSame(201);
        $leftover = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertTrue($leftover['isLeftover']);
        self::assertSame('DINNER', $leftover['mealType']);
        self::assertSame(2, $leftover['servings']);

        // La liste de courses ignore strictement les créneaux de restes : quantités identiques !
        $client->request('GET', '/api/meal-plan/shopping-list?week=2028-W10');
        self::assertResponseIsSuccessful();
        $shoppingAfter = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame($shoppingBefore, $shoppingAfter);
    }

    private function loginAsCouple(KernelBrowser $client): void
    {
        $client->request('GET', '/login');
        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::COUPLE_USERNAME,
            '_password' => AppFixtures::COUPLE_PASSWORD,
        ]);
        self::assertResponseRedirects('/mon-espace/frigo');
    }

    private function loginAsCoupleAndExtractCsrf(KernelBrowser $client): string
    {
        $this->loginAsCouple($client);
        $crawler = $client->followRedirect();
        $token = (string) $crawler->filter('meta[name="csrf-token"]')->attr('content');
        self::assertNotEmpty($token);

        return $token;
    }
}
