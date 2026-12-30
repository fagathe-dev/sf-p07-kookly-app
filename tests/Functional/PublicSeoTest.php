<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\DataFixtures\AppFixtures;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use App\Service\Search\SearchNormalizer;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicSeoTest extends WebTestCase
{
    public function testHomePageHasSingleH1CanonicalOpenGraphMinimalNavbarAndNoHalalOrKosherBadge(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertCount(0, $crawler->filter('meta[name="robots"]'));
        self::assertNotEmpty($crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame('website', $crawler->filter('meta[property="og:type"]')->attr('content'));
        self::assertNotEmpty($crawler->filter('meta[property="og:title"]')->attr('content'));

        // Navbar épurée : logo + toggler + authentification (Se connecter | S’inscrire), theme switcher dans le mega-menu
        self::assertCount(1, $crawler->filter('.kk-navbar [data-kk-drawer-open]'));
        self::assertCount(1, $crawler->filter('.kk-navbar .kk-auth-bar'));
        self::assertCount(0, $crawler->filter('.kk-navbar [data-theme-switcher]'));
        self::assertCount(1, $crawler->filter('#kk-mega-menu [data-theme-switcher]'));

        // Visiteur non connecté : aucun lien vers l'espace membre ni vers /admin dans le mega-menu
        self::assertCount(0, $crawler->filter('#kk-mega-menu a[href^="/mon-espace"]'));
        self::assertCount(0, $crawler->filter('#kk-mega-menu a[href^="/admin"]'));

        self::assertNoForbiddenRecipeBadges($crawler);
        self::assertNoKosherPublicLeak((string) $client->getResponse()->getContent());
    }

    public function testCatalogueAndCategoryRoutesRenderSeoMetadataAndIgnoreInvisibleDietQueryParams(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/recettes?diets[]=HALAL&diets[]=KOSHER');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertGreaterThan(0, $crawler->filter('.kk-recipe-card')->count());
        self::assertNoForbiddenRecipeBadges($crawler);
        self::assertNoKosherPublicLeak((string) $client->getResponse()->getContent());

        // Redirection 301 canonique depuis la valeur d'enum vers le slug SEO français
        $client->request('GET', '/recettes/categorie/MAIN');
        self::assertResponseRedirects('/recettes/categorie/plats', 301);

        $catCrawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertCount(1, $catCrawler->filter('h1'));
        self::assertSame('Plats', trim($catCrawler->filter('h1')->text()));
        self::assertStringEndsWith('/recettes/categorie/plats', (string) $catCrawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertNoForbiddenRecipeBadges($catCrawler);
        self::assertNoKosherPublicLeak((string) $client->getResponse()->getContent());
    }

    public function testRecipeShowRendersJsonLdCanonicalTeaserCookingModeAndHidesDrafts(): void
    {
        $client = static::createClient();
        /** @var RecipeRepository $recipes */
        $recipes = static::getContainer()->get(RecipeRepository::class);
        $published = $recipes->findPublishedOrderedByUpdatedDesc(1);
        self::assertNotEmpty($published);
        $recipe = $published[0];

        $crawler = $client->request('GET', '/recettes/'.$recipe->getSlug());
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSame($recipe->getTitle(), trim($crawler->filter('h1')->text()));
        self::assertSame('article', $crawler->filter('meta[property="og:type"]')->attr('content'));
        self::assertStringEndsWith('/recettes/'.$recipe->getSlug(), (string) $crawler->filter('link[rel="canonical"]')->attr('href'));

        // JSON-LD schema.org/Recipe + BreadcrumbList valides
        $jsonLdScripts = $crawler->filter('script[type="application/ld+json"]');
        self::assertCount(2, $jsonLdScripts);
        $decoded = json_decode($jsonLdScripts->first()->text(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame('https://schema.org', $decoded['@context'] ?? null);
        self::assertSame('Recipe', $decoded['@type'] ?? null);
        self::assertSame($recipe->getTitle(), $decoded['name'] ?? null);

        $breadcrumbLd = json_decode($jsonLdScripts->last()->text(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($breadcrumbLd);
        self::assertSame('BreadcrumbList', $breadcrumbLd['@type'] ?? null);

        // Maillage interne : liens vers les fiches ingrédients depuis les tuiles de la recette
        self::assertGreaterThan(0, $crawler->filter('.kk-ingredient-tiles a[href^="/ingredients/"]')->count());

        // Visiteur non connecté : encart teaser membre + Mode Cuisine embarqué + sélecteur de parts
        self::assertCount(1, $crawler->filter('[data-kk-member-teaser]'));
        self::assertCount(1, $crawler->filter('[data-kk-servings-stepper]'));
        self::assertCount(1, $crawler->filter('[data-kk-cooking-modal]'));

        $html = (string) $client->getResponse()->getContent();
        self::assertNoForbiddenRecipeBadges($crawler);
        self::assertNoKosherPublicLeak($html);

        // Les brouillons retournent 404 en zone publique
        $client->request('GET', '/recettes/veloute-potimarron-brouillon');
        self::assertResponseStatusCodeSame(404);
    }

    public function testSeoHubsPreFilteredPagesPantryModeAndAccentInsensitiveSearch(): void
    {
        $client = static::createClient();
        /** @var IngredientRepository $ingredients */
        $ingredients = static::getContainer()->get(IngredientRepository::class);
        $popular = $ingredients->findPopularInPublishedRecipes(1);
        self::assertNotEmpty($popular);
        $topIngredient = $popular[0]['ingredient'];

        $seoPaths = [
            '/ingredients',
            '/ingredients/'.$topIngredient->getSlug(),
            '/regimes',
            '/regimes/vegan',
            '/regimes/sans-gluten',
            '/regimes/sans-porc',
            '/regimes/recettes-legeres',
            '/recettes/selection/faciles-et-rapides',
            '/recettes/selection/pas-cher-anti-gaspi',
            '/recettes/selection/dans-mon-placard',
            '/guides',
            '/guides/cuisine-anti-gaspi-frigo',
            '/guides/substitutions-en-cuisine',
        ];

        foreach ($seoPaths as $path) {
            $crawler = $client->request('GET', $path);
            self::assertResponseIsSuccessful(\sprintf('La page SEO %s doit répondre en 200.', $path));
            self::assertCount(1, $crawler->filter('h1'), \sprintf('La page SEO %s doit avoir un unique <h1>.', $path));
            self::assertCount(0, $crawler->filter('meta[name="robots"]'));
            self::assertNotEmpty($crawler->filter('link[rel="canonical"]')->attr('href'));
            self::assertGreaterThanOrEqual(1, $crawler->filter('script[type="application/ld+json"]')->count());
            self::assertNoForbiddenRecipeBadges($crawler);
            self::assertNoKosherPublicLeak((string) $client->getResponse()->getContent());
        }

        // /regimes/halal redirige en 301 canonique vers /regimes/sans-porc, sans jamais afficher de badge Halal sur les cartes
        $client->request('GET', '/regimes/halal');
        self::assertResponseRedirects('/regimes/sans-porc', 301);
        $porkFreeCrawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $porkFreeCrawler->filter('.kk-recipe-card')->count());
        self::assertNoForbiddenRecipeBadges($porkFreeCrawler);

        // Mode « Dans mon placard » : fond de placard pré-rempli dans l'AutoComplete + badges de matching
        $placardCrawler = $client->request('GET', '/recettes/selection/dans-mon-placard');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $placardCrawler->filter('select[multiple][data-ds-autocomplete][name="ingredients[]"]'));
        self::assertGreaterThan(0, $placardCrawler->filter('select[multiple][data-ds-autocomplete] option[selected]')->count());
        self::assertGreaterThan(0, $placardCrawler->filter('.kk-recipe-card .kk-match')->count());

        // Recherche publique sans accents : un titre accentué est trouvé même en tapant sans accents
        /** @var RecipeRepository $recipesRepo */
        $recipesRepo = static::getContainer()->get(RecipeRepository::class);
        $sampleRecipe = $recipesRepo->findPublishedOrderedByUpdatedDesc(1)[0];
        $asciiQuery = SearchNormalizer::normalize($sampleRecipe->getTitle());
        $searchCrawler = $client->request('GET', '/recettes?q='.urlencode($asciiQuery));
        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $searchCrawler->filter('.kk-recipe-card')->count());

        // Les filtres non exposés en page publique restent en 404
        foreach (['/regimes/casher', '/regimes/kosher'] as $forbiddenPath) {
            $client->request('GET', $forbiddenPath);
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testNavbarMegaMenuShowsMemberLinksOnlyWhenAuthenticatedAndAdminLinkOnlyForAdmins(): void
    {
        $client = static::createClient();

        // Membre standard (ROLE_USER) : voit son avatar et les liens membre, mais PAS /admin
        $client->request('GET', '/login');
        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::COUPLE_USERNAME,
            '_password' => AppFixtures::COUPLE_PASSWORD,
        ]);
        $memberCrawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertCount(1, $memberCrawler->filter('.kk-navbar .kk-account-pill'));
        self::assertGreaterThanOrEqual(4, $memberCrawler->filter('#kk-mega-menu a[href^="/mon-espace"]')->count());
        self::assertCount(0, $memberCrawler->filter('#kk-mega-menu a[href^="/admin"]'));

        // Administrateur (ROLE_ADMIN) : voit aussi le lien Admin dans le mega-menu
        $client->getCookieJar()->clear();
        $client->request('GET', '/login');
        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::ADMIN_USERNAME,
            '_password' => AppFixtures::ADMIN_PASSWORD,
        ]);
        $adminCrawler = $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertCount(1, $adminCrawler->filter('#kk-mega-menu a[href="/admin"]'));
    }

    public function testSitemapXmlListsOnlyPublishedPages(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sitemap.xml');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('application/xml', (string) $client->getResponse()->headers->get('Content-Type'));

        $xmlContent = (string) $client->getResponse()->getContent();
        $xml = simplexml_load_string($xmlContent);
        self::assertNotFalse($xml);
        self::assertGreaterThanOrEqual(615, \count($xml->url));
        self::assertStringContainsString('/regimes/sans-porc', $xmlContent);
        self::assertStringContainsString('/recettes/selection/dans-mon-placard', $xmlContent);
        self::assertStringNotContainsString('veloute-potimarron-brouillon', $xmlContent);
        self::assertNoKosherPublicLeak($xmlContent);
    }

    /**
     * Règle absolue (SKILL.md) : jamais de badge « Halal » ou « Casher » sur une carte ou fiche recette.
     */
    private static function assertNoForbiddenRecipeBadges(\Symfony\Component\DomCrawler\Crawler $crawler): void
    {
        $crawler->filter('.kk-badges')->each(static function (\Symfony\Component\DomCrawler\Crawler $badges): void {
            self::assertDoesNotMatchRegularExpression('/\b(halal|casher|kosher)\b/iu', $badges->text(''));
        });
    }

    private static function assertNoKosherPublicLeak(string $content): void
    {
        self::assertDoesNotMatchRegularExpression('/\b(casher|kosher)\b/iu', $content);
    }
}
