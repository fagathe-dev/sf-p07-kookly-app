<?php

declare(strict_types=1);

namespace App;

use App\DataFixtures\AppFixtures;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel implements CompilerPassInterface
{
    use MicroKernelTrait;

    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition('doctrine.fixtures_load_command')) {
            $container->getDefinition('doctrine.fixtures_load_command')
                ->addMethodCall('addOption', [
                    'prod',
                    null,
                    InputOption::VALUE_NONE,
                    'Mode production : charge le catalogue sans créer les utilisateurs par défaut',
                ])
                ->addMethodCall('addOption', [
                    'dev',
                    null,
                    InputOption::VALUE_NONE,
                    'Mode développement : crée également les utilisateurs par défaut (admin, couple, nouveau)',
                ]);
        }

        if (!class_exists(Fixture::class) && $container->hasDefinition(AppFixtures::class)) {
            $container->removeDefinition(AppFixtures::class);
        }
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
