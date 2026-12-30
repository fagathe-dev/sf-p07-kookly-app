<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\User;
use App\Enum\UserRequestType;
use App\Exception\ApiProblem;
use App\Mailer\Dto\AccountVerificationMailDto;
use App\Mailer\Dto\ForgotPasswordMailDto;
use App\Mailer\Dto\RegistrationConfirmedMailDto;
use App\Mailer\MailDispatcher;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\Mailer\Exception\MailerExceptionInterface;
use Fagathe\CorePhp\Mailer\Exception\RecipientUnreachableException;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Inscription, vérification d'adresse e-mail et réinitialisation de mot de passe.
 * La connexion elle-même passe par le `form_login` natif de Symfony Security (username ou e-mail + mot de passe).
 */
final readonly class AuthService
{
    public const VERIFICATION_TTL_HOURS = 72;
    public const PASSWORD_RESET_TTL_HOURS = 24;

    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private UserRequestManager $requests,
        private MailDispatcher $mailer,
        private PasswordPolicy $passwordPolicy,
        private UrlGeneratorInterface $urls,
        private ClockInterface $clock,
    ) {
    }

    public function register(
        string $username,
        string $email,
        string $plainPassword,
        ?string $firstname = null,
    ): User {
        $username = mb_strtolower(trim($username));
        $email = mb_strtolower(trim($email));

        $errors = [];
        if (1 !== preg_match('/^[a-z0-9._-]{3,80}$/', $username)) {
            $errors['username'] = ['Le nom d\'utilisateur doit comporter entre 3 et 80 caractères (lettres, chiffres, points, tirets).'];
        } elseif (null !== $this->users->findOneByUsername($username)) {
            $errors['username'] = ['Ce nom d\'utilisateur est déjà utilisé.'];
        }

        if ('' === $email || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = ['Veuillez saisir une adresse e-mail valide.'];
        } elseif (null !== $this->users->findOneByEmail($email)) {
            $errors['email'] = ['Cette adresse e-mail est déjà utilisée.'];
        }

        $pwdErrors = $this->passwordPolicy->validate($plainPassword);
        if ([] !== $pwdErrors) {
            $errors['password'] = $pwdErrors;
        }

        if ([] !== $errors) {
            throw ApiProblem::invalid($errors);
        }

        $now = $this->clock->now();
        $user = new User($email, ['ROLE_USER'], $now, $username);
        $user->rename($firstname, null, $now);
        $user->changePassword($this->hasher->hashPassword($user, $plainPassword));
        $this->em->persist($user);
        $this->em->flush();

        try {
            $this->sendVerificationLink($user);
        } catch (RecipientUnreachableException) {
            $this->cancelRegistration($user);
            throw ApiProblem::invalid(['email' => ['Le domaine de cette adresse e-mail ne peut pas recevoir de messages.']]);
        } catch (MailerExceptionInterface) {
            $this->cancelRegistration($user);
            throw new ApiProblem(502, "Impossible d'envoyer l'e-mail de vérification pour le moment. Réessayez plus tard.", 'mailer_unavailable');
        }

        return $user;
    }

    public function verifyEmail(string $token): User
    {
        $request = $this->requests->findActiveByToken($token, UserRequestType::EMAIL_VERIFICATION)
            ?? throw ApiProblem::invalid(['token' => ['Ce lien de vérification est invalide ou a expiré.']]);

        $user = $request->getUser();
        $wasVerified = $user->isVerified();
        $user->verifyEmail($this->clock->now());
        $this->requests->consume($request);

        if (!$wasVerified) {
            $this->mailer->dispatchSilently(new RegistrationConfirmedMailDto(
                $user->getEmail(),
                $user->getDisplayName(),
                $this->urls->generate('auth_login', [], UrlGeneratorInterface::ABSOLUTE_URL),
            ));
        }

        return $user;
    }

    public function resendVerification(string $emailOrUsername): void
    {
        $user = $this->users->loadUserByIdentifier($emailOrUsername);
        if (null !== $user && !$user->isVerified()) {
            try {
                $this->sendVerificationLink($user);
            } catch (MailerExceptionInterface) {
                // Réponse constante (anti-énumération)
            }
        }
    }

    public function forgotPassword(string $emailOrUsername): void
    {
        $user = $this->users->loadUserByIdentifier($emailOrUsername);
        if (null === $user) {
            return;
        }

        $created = $this->requests->create($user, UserRequestType::PASSWORD_RESET, self::PASSWORD_RESET_TTL_HOURS * 3600, true, false);
        $this->mailer->dispatchSilently(new ForgotPasswordMailDto(
            $user->getEmail(),
            $user->getDisplayName(),
            $this->urls->generate('auth_reset_password', ['token' => (string) $created['token']], UrlGeneratorInterface::ABSOLUTE_URL),
            self::PASSWORD_RESET_TTL_HOURS,
        ));
    }

    public function resetPassword(string $token, string $plainPassword): void
    {
        $this->passwordPolicy->assertStrong($plainPassword);

        $request = $this->requests->findActiveByToken($token, UserRequestType::PASSWORD_RESET)
            ?? throw ApiProblem::invalid(['token' => ['Le lien de réinitialisation est invalide ou a expiré. Faites une nouvelle demande.']]);

        $user = $request->getUser();
        $now = $this->clock->now();
        $user->changePassword($this->hasher->hashPassword($user, $plainPassword));
        $user->verifyEmail($now);
        $this->requests->consume($request);
    }

    /**
     * @throws MailerExceptionInterface
     */
    private function sendVerificationLink(User $user): void
    {
        $created = $this->requests->create($user, UserRequestType::EMAIL_VERIFICATION, self::VERIFICATION_TTL_HOURS * 3600, true, false);
        $this->mailer->dispatch(new AccountVerificationMailDto(
            $user->getEmail(),
            $user->getDisplayName(),
            $this->urls->generate('auth_verify_email', ['token' => (string) $created['token']], UrlGeneratorInterface::ABSOLUTE_URL),
            self::VERIFICATION_TTL_HOURS,
        ));
    }

    private function cancelRegistration(User $user): void
    {
        $this->em->remove($user);
        $this->em->flush();
    }
}
