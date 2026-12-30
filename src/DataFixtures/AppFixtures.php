<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Service\Fixtures\FixturesExecutionContext;
use App\Service\Fixtures\FixturesSeeder;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Données de base de Kookly :
 * - référentiel de 248 ingrédients (icônes emoji/SVG + dietaryFlags Halal/Casher) ;
 * - catalogue de 600 recettes publiées ;
 * - uniquement hors mode `--prod` (mode dev/test par défaut) :
 *     - 2 brouillons de démonstration pour le back-office ;
 *     - comptes de démonstration par défaut :
 *         admin   / admin@kookly.test   / Admin123!   (ROLE_ADMIN)
 *         couple  / couple@kookly.test  / Couple123!  (profil Couple, carnet, frigo, planning)
 *         nouveau / nouveau@kookly.test / Nouveau123! (onboarding non fait)
 *
 * Exemples :
 *   php bin/console doctrine:fixtures:load          # mode dev : crée les utilisateurs par défaut
 *   php bin/console doctrine:fixtures:load --prod   # mode prod : ne crée PAS les utilisateurs par défaut
 *   php bin/console app:fixtures:load --prod        # utilisable aussi en APP_ENV=prod (--no-dev)
 */
final class AppFixtures extends Fixture implements FixtureGroupInterface
{
    public const ADMIN_USERNAME = 'admin';
    public const ADMIN_EMAIL = 'admin@kookly.test';
    public const ADMIN_PASSWORD = 'Admin123!';

    public const COUPLE_USERNAME = 'couple';
    public const COUPLE_EMAIL = 'couple@kookly.test';
    public const COUPLE_PASSWORD = 'Couple123!';

    public const NEW_USER_USERNAME = 'nouveau';
    public const NEW_USER_EMAIL = 'nouveau@kookly.test';
    public const NEW_USER_PASSWORD = 'Nouveau123!';

    public function __construct(
        private readonly FixturesSeeder $seeder,
        private readonly FixturesExecutionContext $context,
    ) {
    }

    public static function getGroups(): array
    {
        return ['default', 'dev', 'prod'];
    }

    public function load(ObjectManager $manager): void
    {
        $createDefaultUsers = !$this->context->isProd();

        $this->seeder->seed($manager, createDefaultUsers: $createDefaultUsers);
    }
}
