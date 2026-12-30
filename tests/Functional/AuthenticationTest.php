<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\DataFixtures\AppFixtures;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

final class AuthenticationTest extends WebTestCase
{
    public function testAuthPagesHaveNoindexMetaTag(): void
    {
        $client = static::createClient();

        foreach (['/login', '/register', '/verify-email', '/forgot-password'] as $path) {
            $crawler = $client->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSame(
                'noindex, nofollow',
                $crawler->filter('meta[name="robots"]')->attr('content'),
                \sprintf('La page %s doit être en noindex, nofollow.', $path),
            );
        }
    }

    public function testLoginWorksWithUsernameAndRedirectsToPantry(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::COUPLE_USERNAME,
            '_password' => AppFixtures::COUPLE_PASSWORD,
        ]);

        self::assertResponseRedirects('/mon-espace/frigo');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testLoginAlsoWorksWithEmailAddress(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::COUPLE_EMAIL,
            '_password' => AppFixtures::COUPLE_PASSWORD,
        ]);

        self::assertResponseRedirects('/mon-espace/frigo');
    }

    public function testLoginRedirectsNonOnboardedUserToOnboarding(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::NEW_USER_USERNAME,
            '_password' => AppFixtures::NEW_USER_PASSWORD,
        ]);

        self::assertResponseRedirects('/mon-espace/onboarding');
    }

    public function testWrongPasswordIsRejectedWithFrenchError(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::COUPLE_USERNAME,
            '_password' => 'MauvaisMotDePasse123',
        ]);

        self::assertResponseRedirects('/login');
        $crawler = $client->followRedirect();
        self::assertStringContainsString('Identifiant ou mot de passe incorrect.', $crawler->text());
    }

    public function testRegistrationRequiresEmailVerificationThenAutoLogsIn(): void
    {
        $client = static::createClient();
        $client->request('GET', '/register');
        self::assertResponseIsSuccessful();

        $client->submitForm('Créer mon compte', [
            'username' => 'claire_cuisine',
            'email' => 'claire@kookly.test',
            'firstname' => 'Claire',
            'password' => 'Secret123!',
            'confirm_password' => 'Secret123!',
        ]);

        self::assertResponseRedirects('/verify-email?registered=1');
        self::assertEmailCount(1);

        $messages = self::getMailerMessages();
        $email = end($messages);
        self::assertInstanceOf(Email::class, $email);
        $html = (string) $email->getHtmlBody();
        self::assertMatchesRegularExpression('#/verify-email\?token=([a-f0-9]{64})#', $html, 'Lien de vérification absent.');
        preg_match('#/verify-email\?token=([a-f0-9]{64})#', $html, $matches);
        $token = $matches[1];

        // Avant clic sur le lien : connexion refusée
        $client->request('GET', '/login');
        $client->submitForm('Se connecter', [
            '_username' => 'claire_cuisine',
            '_password' => 'Secret123!',
        ]);
        self::assertResponseRedirects('/login');
        $crawler = $client->followRedirect();
        self::assertStringContainsString('Veuillez vérifier votre adresse e-mail avant de vous connecter.', $crawler->text());

        // Clic sur le lien de vérification → activation + connexion automatique vers l'onboarding
        $client->request('GET', '/verify-email?token='.$token);
        self::assertResponseRedirects('/mon-espace/onboarding');
    }

    public function testForgotPasswordSendsResetLinkAndUpdatesPassword(): void
    {
        $client = static::createClient();
        $client->request('GET', '/forgot-password');

        $client->submitForm('Envoyer le lien', [
            'identifier' => AppFixtures::COUPLE_USERNAME,
        ]);
        self::assertResponseIsSuccessful();
        self::assertEmailCount(1);

        $messages = self::getMailerMessages();
        $email = end($messages);
        self::assertInstanceOf(Email::class, $email);
        preg_match('#/reset-password\?token=([a-f0-9]{64})#', (string) $email->getHtmlBody(), $matches);
        self::assertNotEmpty($matches[1] ?? null);

        $client->request('GET', '/reset-password?token='.$matches[1]);
        self::assertResponseIsSuccessful();
        $client->submitForm('Enregistrer mon mot de passe', [
            'password' => 'NouveauSecret99!',
            'confirm_password' => 'NouveauSecret99!',
        ]);
        self::assertResponseRedirects('/login');

        $client->followRedirect();
        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::COUPLE_USERNAME,
            '_password' => 'NouveauSecret99!',
        ]);
        self::assertResponseRedirects('/mon-espace/frigo');
    }

    public function testRoleAccessControlProtectsMemberSpaceAndBackOffice(): void
    {
        $client = static::createClient();

        // Visiteur anonyme : redirigé vers /login sur /mon-espace/*, 401 JSON sur /api/*
        $client->request('GET', '/mon-espace/frigo');
        self::assertResponseRedirects('/login');

        $client->request('GET', '/api/me');
        self::assertResponseStatusCodeSame(401);

        // Simple membre ROLE_USER : accès refusé (403) sur /admin
        $client->request('GET', '/login');
        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::COUPLE_USERNAME,
            '_password' => AppFixtures::COUPLE_PASSWORD,
        ]);
        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCanLogInByUsernameAndReachDashboard(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');
        $client->submitForm('Se connecter', [
            '_username' => AppFixtures::ADMIN_USERNAME,
            '_password' => AppFixtures::ADMIN_PASSWORD,
        ]);
        self::assertResponseRedirects('/mon-espace/frigo');

        $client->request('GET', '/admin');
        self::assertResponseIsSuccessful();
    }
}
