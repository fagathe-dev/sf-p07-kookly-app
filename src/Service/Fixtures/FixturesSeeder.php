<?php

declare(strict_types=1);

namespace App\Service\Fixtures;

use App\DataFixtures\AppFixtures;
use App\Entity\Ingredient;
use App\Entity\MealPlanSlot;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Entity\User;
use App\Entity\UserPantry;
use App\Entity\UserRecipe;
use App\Entity\UserTag;
use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\IngredientFlag;
use App\Enum\MealSlotType;
use App\Enum\MeasurementUnit;
use App\Enum\NutritionalGoal;
use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use App\Service\Ingredient\IngredientIconsExporter;
use App\Service\Ingredient\IngredientIconValidator;
use App\Service\MealPlan\IsoWeek;
use App\Service\Recipe\RecipeDietResolver;
use Doctrine\Persistence\ObjectManager;
use Fagathe\CorePhp\File\JsonFileHandler;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Chargeur partagé par DoctrineFixturesBundle (`doctrine:fixtures:load [--prod|--dev]`)
 * et par la commande autonome `app:fixtures:load [--prod|--dev]` utilisable en production sans require-dev.
 */
final readonly class FixturesSeeder
{
    private const BATCH_SIZE = 50;

    public function __construct(
        private UserPasswordHasherInterface $hasher,
        private RecipeDietResolver $diets,
        private IngredientIconValidator $iconValidator,
        private IngredientIconsExporter $iconsExporter,
        private ClockInterface $clock,
        #[Autowire('%kookly.fixtures_dir%')]
        private string $fixturesDir,
    ) {
    }

    /**
     * @return array{ingredients: int, recipes: int, users: int}
     */
    public function seed(ObjectManager $manager, bool $createDefaultUsers): array
    {
        $now = $this->clock->now();
        $ingredients = $this->loadIngredients($manager);
        $recipes = $this->loadRecipes($manager, $ingredients, $now);

        $usersCreated = 0;
        if ($createDefaultUsers) {
            $this->loadDrafts($manager, $ingredients, $now);

            $this->createUser(
                $manager,
                AppFixtures::ADMIN_USERNAME,
                AppFixtures::ADMIN_EMAIL,
                AppFixtures::ADMIN_PASSWORD,
                ['ROLE_ADMIN'],
                $now,
                'Alex',
                'Admin',
                onboarded: true,
            );
            $this->createUser(
                $manager,
                AppFixtures::NEW_USER_USERNAME,
                AppFixtures::NEW_USER_EMAIL,
                AppFixtures::NEW_USER_PASSWORD,
                [],
                $now,
                null,
                null,
                onboarded: false,
            );
            $couple = $this->createUser(
                $manager,
                AppFixtures::COUPLE_USERNAME,
                AppFixtures::COUPLE_EMAIL,
                AppFixtures::COUPLE_PASSWORD,
                [],
                $now,
                'Camille',
                'Dupont',
                onboarded: true,
            );
            $couple->updatePreferences(
                2,
                NutritionalGoal::BALANCE,
                [DietTag::VEGAN, DietTag::GLUTEN_FREE, DietTag::LACTOSE_FREE],
                [],
            );

            $this->loadCoupleData($manager, $couple, $ingredients, $recipes, $now);
            $usersCreated = 3;
        }

        $manager->flush();
        $this->iconsExporter->export();

        return [
            'ingredients' => \count($ingredients),
            'recipes' => \count($recipes),
            'users' => $usersCreated,
        ];
    }

    /** @return array<string, Ingredient> */
    private function loadIngredients(ObjectManager $manager): array
    {
        /** @var array<string, Ingredient> $existingBySlug */
        $existingBySlug = [];
        foreach ($manager->getRepository(Ingredient::class)->findAll() as $existing) {
            $existingBySlug[$existing->getSlug()] = $existing;
        }

        $ingredients = [];
        foreach ($this->readDataFile('kookly_ingredients_*.json') as $row) {
            $slug = (string) $row['slug'];
            $name = (string) $row['name'];
            $aisle = IngredientAisle::from((string) $row['aisle']);
            $isStaple = (bool) $row['isPantryStaple'];
            $compatibleDiets = array_map(DietTag::from(...), $row['compatibleDiets'] ?? []);
            $icon = [] === $this->iconValidator->errors($row['icon'] ?? null) ? ($row['icon'] ?? null) : null;
            $flags = array_map(IngredientFlag::from(...), $row['dietaryFlags'] ?? []);

            $ingredient = $existingBySlug[$slug] ?? null;
            if (null === $ingredient) {
                $ingredient = new Ingredient($name, $slug, $aisle, $isStaple, $compatibleDiets, $icon, $flags);
                $manager->persist($ingredient);
            } else {
                $ingredient->update($name, $slug, $aisle, $isStaple, $compatibleDiets, $icon, $flags);
            }

            $ingredients[$slug] = $ingredient;
        }
        $manager->flush();

        return $ingredients;
    }

    /**
     * @param array<string, Ingredient> $ingredients
     *
     * @return array<string, Recipe>
     */
    private function loadRecipes(ObjectManager $manager, array $ingredients, \DateTimeImmutable $now): array
    {
        /** @var array<string, Recipe> $existingBySlug */
        $existingBySlug = [];
        foreach ($manager->getRepository(Recipe::class)->findAll() as $existing) {
            $existingBySlug[$existing->getSlug()] = $existing;
        }

        $recipes = [];
        foreach ($this->readDataFiles('kookly_recipes_*.json') as $index => $row) {
            $slug = (string) $row['slug'];
            $category = RecipeCategory::from((string) $row['category']);

            $recipe = $existingBySlug[$slug] ?? null;
            if (null === $recipe) {
                $recipe = new Recipe((string) $row['title'], $slug, $category, $now);
                $manager->persist($recipe);
            } else {
                $recipe->clearIngredients();
            }

            $recipe->describe(
                (string) $row['title'],
                $slug,
                (string) $row['description'],
                $category,
                (int) $row['difficulty'],
                (int) $row['prepTimeMinutes'],
                (int) $row['cookTimeMinutes'],
                (int) $row['baseServings'],
                (int) $row['kcalPerServing'],
                (bool) $row['isWeightLoss'],
                (string) ($row['imageUrl'] ?? ''),
                $row['steps'] ?? [],
                $now,
            );

            foreach ($row['ingredients'] as $line) {
                $ingSlug = (string) $line['ingredientSlug'];
                $ingredient = $ingredients[$ingSlug]
                    ?? throw new \RuntimeException(\sprintf('Recette « %s » : ingrédient inconnu « %s ».', $slug, $ingSlug));
                new RecipeIngredient(
                    $recipe,
                    $ingredient,
                    (float) $line['quantity'],
                    MeasurementUnit::from((string) $line['unit']),
                    (bool) $line['isScalable'],
                    isset($line['alternatives']) ? (string) $line['alternatives'] : null,
                );
            }
            $recipe->changeStatus(RecipePublishStatus::from((string) $row['status']), $now);

            $recipes[$slug] = $recipe;

            if (0 === ($index + 1) % self::BATCH_SIZE) {
                $manager->flush();
            }
        }
        $manager->flush();

        return $recipes;
    }

    /** @param array<string, Ingredient> $ingredients */
    private function loadDrafts(ObjectManager $manager, array $ingredients, \DateTimeImmutable $now): void
    {
        if (null === $manager->getRepository(Recipe::class)->findOneBy(['slug' => 'veloute-potimarron-brouillon'])) {
            $draft = new Recipe('Velouté de potimarron en test', 'veloute-potimarron-brouillon', RecipeCategory::STARTER, $now);
            $draft->describe(
                'Velouté de potimarron en test',
                'veloute-potimarron-brouillon',
                'Brouillon de démonstration du back-office : à compléter avant publication.',
                RecipeCategory::STARTER,
                1,
                15,
                25,
                2,
                210,
                true,
                '',
                [['order' => 1, 'instruction' => 'Recette en cours de rédaction.']],
                $now,
            );
            $first = array_values($ingredients)[0] ?? null;
            if (null !== $first) {
                new RecipeIngredient($draft, $first, 1, MeasurementUnit::PIECE, true);
            }
            $manager->persist($draft);
        }

        if (null === $manager->getRepository(Recipe::class)->findOneBy(['slug' => 'gateau-du-dimanche-idee'])) {
            $empty = new Recipe('Gâteau du dimanche (idée)', 'gateau-du-dimanche-idee', RecipeCategory::DESSERT, $now);
            $empty->describe('Gâteau du dimanche (idée)', 'gateau-du-dimanche-idee', 'Idée à développer.', RecipeCategory::DESSERT, 3, 20, 35, 6, 380, false, '', [], $now);
            $manager->persist($empty);
        }
    }

    /**
     * @param list<string> $roles
     */
    private function createUser(
        ObjectManager $manager,
        string $username,
        string $email,
        string $password,
        array $roles,
        \DateTimeImmutable $now,
        ?string $firstname,
        ?string $lastname,
        bool $onboarded,
    ): User {
        $existing = $manager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($existing instanceof User) {
            return $existing;
        }

        $user = new User($email, ['ROLE_USER', ...$roles], $now, $username);
        $user->changePassword($this->hasher->hashPassword($user, $password));
        $user->rename($firstname, $lastname, $now);
        $user->verifyEmail($now);
        if ($onboarded) {
            $user->completeOnboarding($now);
        }
        $manager->persist($user);

        return $user;
    }

    /**
     * @param array<string, Ingredient> $ingredients
     * @param array<string, Recipe>     $recipes
     */
    private function loadCoupleData(ObjectManager $manager, User $user, array $ingredients, array $recipes, \DateTimeImmutable $now): void
    {
        if ([] !== $manager->getRepository(UserTag::class)->findBy(['user' => $user])) {
            return;
        }

        $profile = $user->getDefaultDiets();
        $compatible = array_values(array_filter($recipes, fn (Recipe $recipe): bool => $this->diets->isCompatible($recipe, $profile)));
        $byCategory = static fn (RecipeCategory $category): array => array_values(array_filter(
            $compatible,
            static fn (Recipe $recipe): bool => $recipe->getCategory() === $category,
        ));
        $mains = $byCategory(RecipeCategory::MAIN);
        $starters = $byCategory(RecipeCategory::STARTER);
        $desserts = $byCategory(RecipeCategory::DESSERT);

        $tags = [
            'quick' => new UserTag($user, 'Rapide', '#10B981'),
            'redo' => new UserTag($user, 'À refaire', '#F59E0B'),
            'guests' => new UserTag($user, 'Pour les invités', '#4F46E5'),
        ];
        foreach ($tags as $tag) {
            $manager->persist($tag);
        }

        foreach (\array_slice($mains, 0, 4) as $i => $recipe) {
            $entry = new UserRecipe($user, $recipe);
            $entry->markCooked($now->modify(\sprintf('-%d days', 3 + $i * 4)), 5 - ($i % 2), 0 === $i ? 'Ajouter un peu plus de citron.' : null);
            $entry->replaceTags(0 === $i % 2 ? [$tags['redo'], $tags['quick']] : [$tags['redo']]);
            $manager->persist($entry);
        }
        foreach ([...\array_slice($mains, 4, 2), ...\array_slice($desserts, 0, 2)] as $i => $recipe) {
            $entry = new UserRecipe($user, $recipe);
            if (0 === $i) {
                $entry->replaceTags([$tags['guests']]);
            }
            $manager->persist($entry);
        }

        foreach (['avocat', 'oignon-rouge', 'ail', 'citron-vert', 'pomme-de-terre', 'echalote', 'persil-plat'] as $slug) {
            if (isset($ingredients[$slug])) {
                $manager->persist(new UserPantry($user, $ingredients[$slug], $now));
            }
        }

        $monday = IsoWeek::containing($now)->monday;
        $plan = [
            [0, MealSlotType::DINNER, $mains[6] ?? null, 4],
            [1, MealSlotType::LUNCH, $mains[6] ?? null, 2, true],
            [1, MealSlotType::DINNER, $starters[0] ?? null, 2],
            [2, MealSlotType::DINNER, $mains[7] ?? null, 2],
            [4, MealSlotType::LUNCH, $mains[8] ?? null, 3],
            [5, MealSlotType::DINNER, $mains[9] ?? null, 2],
            [6, MealSlotType::BAKING, $desserts[2] ?? null, 6],
        ];
        foreach ($plan as $slot) {
            [$offset, $type, $recipe, $servings] = $slot;
            if ($recipe instanceof Recipe) {
                $manager->persist(new MealPlanSlot($user, $monday->modify(\sprintf('+%d days', $offset)), $type, $recipe, $servings, $slot[4] ?? false));
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function readDataFile(string $pattern): array
    {
        $files = glob(rtrim($this->fixturesDir, '/\\').\DIRECTORY_SEPARATOR.$pattern) ?: [];
        if ([] === $files) {
            throw new \RuntimeException(\sprintf('Fichier de données introuvable : %s/%s', $this->fixturesDir, $pattern));
        }
        sort($files);

        /** @var list<array<string, mixed>> $rows */
        $rows = (new JsonFileHandler())->readJson(end($files)) ?? throw new \RuntimeException('JSON invalide : '.end($files));

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function readDataFiles(string $pattern): array
    {
        $files = glob(rtrim($this->fixturesDir, '/\\').\DIRECTORY_SEPARATOR.$pattern) ?: [];
        if ([] === $files) {
            throw new \RuntimeException(\sprintf('Fichier de données introuvable : %s/%s', $this->fixturesDir, $pattern));
        }
        sort($files);

        $handler = new JsonFileHandler();
        $all = [];
        foreach ($files as $file) {
            /** @var list<array<string, mixed>>|null $rows */
            $rows = $handler->readJson($file);
            if (!\is_array($rows)) {
                throw new \RuntimeException('JSON invalide : '.$file);
            }
            array_push($all, ...$rows);
        }

        return $all;
    }
}
