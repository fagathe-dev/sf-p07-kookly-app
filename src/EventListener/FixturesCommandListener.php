<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Service\Fixtures\FixturesExecutionContext;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Intercepte l'exécution de `doctrine:fixtures:load` afin de piloter le mode `--prod` / `--dev` :
 * - `--prod` (ou `--group=prod`) : désactive la création des utilisateurs par défaut ;
 * - `--dev` : active la création des utilisateurs par défaut (admin, couple, nouveau).
 */
#[AsEventListener(event: ConsoleEvents::COMMAND)]
final readonly class FixturesCommandListener
{
    public function __construct(
        private FixturesExecutionContext $context,
    ) {
    }

    public function __invoke(ConsoleCommandEvent $event): void
    {
        $command = $event->getCommand();
        if (null === $command || 'doctrine:fixtures:load' !== $command->getName()) {
            return;
        }

        $input = $event->getInput();
        $definition = $command->getDefinition();

        $isProdFlag = ($definition->hasOption('prod') && (bool) $input->getOption('prod'))
            || $input->hasParameterOption('--prod');
        $isDevFlag = ($definition->hasOption('dev') && (bool) $input->getOption('dev'))
            || $input->hasParameterOption('--dev');

        $groups = $definition->hasOption('group') ? (array) $input->getOption('group') : [];
        $hasProdGroup = \in_array('prod', $groups, true) && !\in_array('dev', $groups, true);

        if ($isProdFlag || $hasProdGroup) {
            $this->context->setProdMode(true);
            $event->getOutput()->writeln('  <comment>[Mode PROD]</comment> Les utilisateurs par défaut ne seront pas générés.');
        } elseif ($isDevFlag) {
            $this->context->setProdMode(false);
            $event->getOutput()->writeln('  <comment>[Mode DEV]</comment> Génération complète avec les utilisateurs par défaut.');
        }
    }
}
