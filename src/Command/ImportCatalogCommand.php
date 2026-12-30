<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'kookly:import:catalog', description: 'Importe les ingrédients (et icônes) puis les recettes sans purger la base')]
final class ImportCatalogCommand
{
    public function __construct(
        private readonly ImportIngredientsCommand $importIngredients,
        private readonly ImportRecipesCommand $importRecipes,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->section('1/2 — Import des ingrédients et export des icônes');
        if (Command::SUCCESS !== ($this->importIngredients)($io)) {
            return Command::FAILURE;
        }

        $io->section('2/2 — Import des recettes');

        return ($this->importRecipes)($io);
    }
}
