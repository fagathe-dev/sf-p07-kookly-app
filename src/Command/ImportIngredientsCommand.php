<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Ingredient;
use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\IngredientFlag;
use App\Repository\IngredientRepository;
use App\Service\Ingredient\IngredientIconsExporter;
use App\Service\Ingredient\IngredientIconValidator;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\File\JsonFileHandler;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'kookly:import:ingredients', description: 'Importe le référentiel d\'ingrédients (JSON) et exporte le dictionnaire d\'icônes')]
final class ImportIngredientsCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IngredientRepository $ingredients,
        private readonly IngredientIconValidator $iconValidator,
        private readonly IngredientIconsExporter $exporter,
        #[Autowire('%kookly.fixtures_dir%')]
        private readonly string $fixturesDir,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Fichier JSON (défaut : le plus récent kookly_ingredients_*.json du dossier data/)')]
        ?string $file = null,
    ): int {
        $file ??= $this->latestDataFile();
        if (null === $file || !is_file($file)) {
            $io->error('Fichier d\'ingrédients introuvable.');

            return Command::FAILURE;
        }

        /** @var list<array<string, mixed>>|null $rows */
        $rows = (new JsonFileHandler())->readJson($file);
        if (!\is_array($rows)) {
            $io->error('JSON invalide : '.$file);

            return Command::FAILURE;
        }

        /** @var array<string, Ingredient> $bySlug */
        $bySlug = [];
        foreach ($this->ingredients->findAll() as $existing) {
            $bySlug[$existing->getSlug()] = $existing;
        }

        $created = $updated = 0;
        foreach ($rows as $row) {
            $slug = (string) $row['slug'];
            $icon = isset($row['icon']) ? (string) $row['icon'] : null;
            $errors = $this->iconValidator->errors($icon);
            if ([] !== $errors) {
                $io->warning(\sprintf('%s : icône ignorée (%s)', $slug, implode(' ', $errors)));
                $icon = null;
            }
            $diets = array_map(DietTag::from(...), $row['compatibleDiets'] ?? []);
            $flags = array_map(IngredientFlag::from(...), $row['dietaryFlags'] ?? []);
            $aisle = IngredientAisle::from((string) $row['aisle']);

            $ingredient = $bySlug[$slug] ?? null;
            if (null === $ingredient) {
                $ingredient = new Ingredient((string) $row['name'], $slug, $aisle, (bool) $row['isPantryStaple'], $diets, $icon, $flags);
                $this->em->persist($ingredient);
                $bySlug[$slug] = $ingredient;
                ++$created;
            } else {
                $ingredient->update((string) $row['name'], $slug, $aisle, (bool) $row['isPantryStaple'], $diets, $icon, $flags);
                ++$updated;
            }
        }
        $this->em->flush();
        $count = $this->exporter->export();

        $io->success(\sprintf('%d ingrédient(s) créé(s), %d mis à jour ; %d icône(s) exportée(s) dans public%s.', $created, $updated, $count, IngredientIconsExporter::PUBLIC_PATH));

        return Command::SUCCESS;
    }

    private function latestDataFile(): ?string
    {
        $files = glob(rtrim($this->fixturesDir, '/\\').\DIRECTORY_SEPARATOR.'kookly_ingredients_*.json') ?: [];
        sort($files);

        return [] === $files ? null : end($files);
    }
}
