<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Fixtures\FixturesExecutionContext;
use App\Service\Fixtures\FixturesSeeder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Commande de chargement des fixtures disponible en `dev` comme en `prod`
 * (y compris après `composer install --no-dev` où DoctrineFixturesBundle est absent).
 */
#[AsCommand(
    name: 'app:fixtures:load',
    description: 'Charge les ingrédients et recettes Kookly (sans créer les utilisateurs par défaut si --prod)',
    aliases: ['kookly:fixtures:load'],
)]
final readonly class LoadFixturesCommand
{
    public function __construct(
        private EntityManagerInterface $em,
        private FixturesSeeder $seeder,
        private FixturesExecutionContext $context,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Mode production : ne crée pas les utilisateurs par défaut', name: 'prod')]
        bool $prod = false,
        #[Option('Mode développement : crée les utilisateurs et données de démonstration par défaut', name: 'dev')]
        bool $dev = false,
    ): int {
        if ($prod && $dev) {
            $io->error('Les options --prod et --dev sont mutuellement exclusives.');

            return Command::INVALID;
        }

        if ($prod) {
            $this->context->setProdMode(true);
        } elseif ($dev) {
            $this->context->setProdMode(false);
        }

        $isProd = $this->context->isProd();
        $io->note($isProd
            ? 'Mode PROD actif : chargement du catalogue uniquement (aucun utilisateur par défaut ne sera créé).'
            : 'Mode DEV actif : chargement du catalogue et des utilisateurs par défaut (admin, couple, nouveau).');

        $stats = $this->seeder->seed($this->em, createDefaultUsers: !$isProd);

        $io->success(\sprintf(
            '%d ingrédient(s), %d recette(s) et %d utilisateur(s) par défaut synchronisés.',
            $stats['ingredients'],
            $stats['recipes'],
            $stats['users'],
        ));

        return Command::SUCCESS;
    }
}
