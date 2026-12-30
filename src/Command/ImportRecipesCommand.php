<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Ingredient;
use App\Entity\Recipe;
use App\Entity\RecipeIngredient;
use App\Enum\MeasurementUnit;
use App\Enum\RecipeCategory;
use App\Enum\RecipePublishStatus;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\File\JsonFileHandler;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'kookly:import:recipes', description: 'Importe ou met à jour les recettes (JSON) sans purger la base')]
final class ImportRecipesCommand
{
    private const BATCH_SIZE = 50;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IngredientRepository $ingredients,
        private readonly RecipeRepository $recipes,
        private readonly ClockInterface $clock,
        #[Autowire('%kookly.fixtures_dir%')]
        private readonly string $fixturesDir,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Fichier JSON (défaut : tous les kookly_recipes_*.json du dossier data/)')]
        ?string $file = null,
    ): int {
        $files = null !== $file ? [$file] : $this->dataFiles();
        if ([] === $files) {
            $io->error('Aucun fichier de recettes trouvé dans '.$this->fixturesDir);

            return Command::FAILURE;
        }

        /** @var array<string, Ingredient> $ingredientsBySlug */
        $ingredientsBySlug = [];
        foreach ($this->ingredients->findAll() as $ingredient) {
            $ingredientsBySlug[$ingredient->getSlug()] = $ingredient;
        }

        /** @var array<string, Recipe> $recipesBySlug */
        $recipesBySlug = [];
        foreach ($this->recipes->findAll() as $existingRecipe) {
            $recipesBySlug[$existingRecipe->getSlug()] = $existingRecipe;
        }

        $now = $this->clock->now();
        $handler = new JsonFileHandler();
        $created = $updated = $processed = 0;

        foreach ($files as $path) {
            if (!is_file($path)) {
                $io->error('Fichier de recettes introuvable : '.$path);

                return Command::FAILURE;
            }

            /** @var list<array<string, mixed>>|null $rows */
            $rows = $handler->readJson($path);
            if (!\is_array($rows)) {
                $io->error('JSON invalide : '.$path);

                return Command::FAILURE;
            }

            foreach ($rows as $row) {
                $slug = (string) $row['slug'];
                $category = RecipeCategory::from((string) $row['category']);
                $recipe = $recipesBySlug[$slug] ?? null;

                if (null === $recipe) {
                    $recipe = new Recipe((string) $row['title'], $slug, $category, $now);
                    $this->em->persist($recipe);
                    $recipesBySlug[$slug] = $recipe;
                    ++$created;
                } else {
                    $recipe->clearIngredients();
                    ++$updated;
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
                    $ingredient = $ingredientsBySlug[$ingSlug] ?? null;
                    if (null === $ingredient) {
                        $io->error(\sprintf('Recette « %s » : ingrédient inconnu « %s ». Lancez d\'abord kookly:import:ingredients.', $slug, $ingSlug));

                        return Command::FAILURE;
                    }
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

                if (0 === ++$processed % self::BATCH_SIZE) {
                    $this->em->flush();
                }
            }
        }
        $this->em->flush();

        $io->success(\sprintf('%d recette(s) créée(s), %d mise(s) à jour depuis %d fichier(s).', $created, $updated, \count($files)));

        return Command::SUCCESS;
    }

    /** @return list<string> */
    private function dataFiles(): array
    {
        $files = glob(rtrim($this->fixturesDir, '/\\').\DIRECTORY_SEPARATOR.'kookly_recipes_*.json') ?: [];
        sort($files);

        return array_values($files);
    }
}
