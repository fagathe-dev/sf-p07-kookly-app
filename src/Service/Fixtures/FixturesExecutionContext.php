<?php

declare(strict_types=1);

namespace App\Service\Fixtures;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Porte le mode d'exécution des fixtures (prod vs dev) :
 * - en mode prod (--prod ou APP_ENV=prod sans --dev) : aucun utilisateur par défaut n'est créé ;
 * - en mode dev (défaut hors prod, ou --dev) : crée les comptes de démonstration (admin, couple, nouveau).
 */
final class FixturesExecutionContext
{
    private bool $prodMode;

    public function __construct(
        #[Autowire('%kernel.environment%')]
        string $environment,
    ) {
        $this->prodMode = 'prod' === $environment;
    }

    public function setProdMode(bool $prodMode): void
    {
        $this->prodMode = $prodMode;
    }

    public function isProd(): bool
    {
        return $this->prodMode;
    }
}
