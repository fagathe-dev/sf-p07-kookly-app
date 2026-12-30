<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\DataFixtures\AppFixtures;
use App\Entity\MealPlanSlot;
use App\Entity\User;
use App\Entity\UserPantry;
use App\Entity\UserRecipe;
use App\Entity\UserTag;
use App\Repository\IngredientRepository;
use App\Repository\RecipeRepository;
use App\Repository\UserRepository;
use App\Service\Fixtures\FixturesExecutionContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;

final class FixturesProdModeTest extends KernelTestCase
{
    public function testDoctrineFixturesLoadExposesProdAndDevFlagsAndTogglesContext(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $application->setAutoExit(false);

        $doctrineCommand = $application->find('doctrine:fixtures:load');
        self::assertTrue($doctrineCommand->getDefinition()->hasOption('prod'));
        self::assertTrue($doctrineCommand->getDefinition()->hasOption('dev'));

        $appCommand = $application->find('app:fixtures:load');
        self::assertTrue($appCommand->getDefinition()->hasOption('prod'));
        self::assertTrue($appCommand->getDefinition()->hasOption('dev'));

        /** @var FixturesExecutionContext $context */
        $context = static::getContainer()->get(FixturesExecutionContext::class);
        self::assertFalse($context->isProd());

        $appTester = new ApplicationTester($application);
        $exitCode = $appTester->run([
            'command' => 'doctrine:fixtures:load',
            '--dry-run' => true,
            '--prod' => true,
        ], ['interactive' => false]);

        self::assertSame(0, $exitCode);
        self::assertTrue($context->isProd());
        self::assertStringContainsString('[Mode PROD]', $appTester->getDisplay());
    }

    public function testProdFlagSkipsDefaultUsersWhileDevModeCreatesThem(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $application->setAutoExit(false);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        /** @var UserRepository $users */
        $users = static::getContainer()->get(UserRepository::class);
        /** @var IngredientRepository $ingredients */
        $ingredients = static::getContainer()->get(IngredientRepository::class);
        /** @var RecipeRepository $recipes */
        $recipes = static::getContainer()->get(RecipeRepository::class);

        // Nettoyage des utilisateurs existants (transaction isolée par DAMADoctrineTestBundle)
        $em->createQuery('DELETE FROM '.MealPlanSlot::class)->execute();
        $em->createQuery('DELETE FROM '.UserRecipe::class)->execute();
        $em->createQuery('DELETE FROM '.UserTag::class)->execute();
        $em->createQuery('DELETE FROM '.UserPantry::class)->execute();
        $em->createQuery('DELETE FROM '.User::class)->execute();
        $em->clear();

        self::assertSame(0, $users->count([]));

        // 1. Exécution avec --prod : aucun utilisateur par défaut ne doit être créé
        $tester = new CommandTester($application->find('app:fixtures:load'));
        $exitCode = $tester->execute(['--prod' => true], ['interactive' => false]);

        self::assertSame(0, $exitCode);
        self::assertSame(0, $users->count([]), 'En mode --prod, aucun compte par défaut ne doit être créé.');
        self::assertGreaterThan(200, $ingredients->count([]));
        self::assertGreaterThanOrEqual(600, $recipes->count([]));

        // 2. Exécution avec --dev : les 3 comptes par défaut (admin, couple, nouveau) sont créés
        $devExitCode = $tester->execute(['--dev' => true], ['interactive' => false]);

        self::assertSame(0, $devExitCode);
        self::assertSame(3, $users->count([]));
        self::assertNotNull($users->findOneBy(['email' => AppFixtures::ADMIN_EMAIL]));
        self::assertNotNull($users->findOneBy(['email' => AppFixtures::COUPLE_EMAIL]));
        self::assertNotNull($users->findOneBy(['email' => AppFixtures::NEW_USER_EMAIL]));
    }
}
