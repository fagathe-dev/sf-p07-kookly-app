<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Auth\AdminUserManager;
use Fagathe\CorePhp\Enum\LoggerLevelEnum;
use Fagathe\CorePhp\Trait\LoggerTrait;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Alias projet `app:create-admin` (SKILL.md) reposant sur AdminUserManager,
 * sans jamais journaliser ni mot de passe ni adresse e-mail.
 */
#[AsCommand(name: 'app:create-admin', description: 'Crée un compte administrateur vérifié (ROLE_ADMIN)')]
final class CreateAdminCommand
{
    use LoggerTrait;

    private const LOG_FILE = 'command/app-create-admin';

    public function __construct(private readonly AdminUserManager $adminManager)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Nom d\'utilisateur')]
        ?string $username = null,
        #[Argument('Adresse e-mail')]
        ?string $email = null,
        #[Argument('Mot de passe')]
        ?string $password = null,
    ): int {
        $username = trim((string) ($username ?? $io->ask('Nom d\'utilisateur')));
        $email = trim((string) ($email ?? $io->ask('Adresse e-mail')));
        $password = (string) ($password ?? $io->askHidden('Mot de passe'));

        if ('' === $username || !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $io->error('Veuillez indiquer un nom d\'utilisateur non vide et une adresse e-mail valide.');

            return Command::FAILURE;
        }
        if ($this->adminManager->usernameExists($username)) {
            $io->error(\sprintf('Le nom d\'utilisateur « %s » est déjà utilisé.', $username));

            return Command::FAILURE;
        }
        if ($this->adminManager->emailExists($email)) {
            $io->error('Cette adresse e-mail est déjà utilisée.');

            return Command::FAILURE;
        }

        try {
            $this->adminManager->createAdmin($username, $email, $password, 'ROLE_ADMIN');
        } catch (\Throwable $e) {
            $io->error($e->getMessage());
            $this->generateLog(
                LoggerLevelEnum::Error,
                ['message' => 'Échec de création administrateur', 'data' => ['username' => $username], 'exception' => $e],
                ['action' => 'command.app_create_admin.error'],
                self::LOG_FILE,
            );

            return Command::FAILURE;
        }

        $this->generateLog(
            LoggerLevelEnum::Info,
            ['message' => 'Administrateur créé', 'data' => ['username' => $username, 'role' => 'ROLE_ADMIN']],
            ['action' => 'command.app_create_admin.success'],
            self::LOG_FILE,
        );
        $io->success(\sprintf('Administrateur « %s » créé avec ROLE_ADMIN.', $username));

        return Command::SUCCESS;
    }
}
