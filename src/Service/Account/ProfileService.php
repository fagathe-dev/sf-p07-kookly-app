<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\User;
use App\Enum\UserRequestType;
use App\Exception\ApiProblem;
use App\Mailer\Dto\EmailChangeVerificationMailDto;
use App\Mailer\Dto\OtpCodeMailDto;
use App\Mailer\MailDispatcher;
use App\Media\MediaPath;
use App\Repository\UserRepository;
use App\Service\Auth\PasswordPolicy;
use App\Service\Auth\UserRequestManager;
use Doctrine\ORM\EntityManagerInterface;
use Fagathe\CorePhp\Mailer\Exception\MailerExceptionInterface;
use Fagathe\CorePhp\Mailer\Exception\RecipientUnreachableException;
use Fagathe\CorePhp\Uploader\FileUploadException;
use Fagathe\CorePhp\Uploader\UploaderService;
use Fagathe\CorePhp\Uploader\UploaderValidationService;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class ProfileService
{
    public const EMAIL_CHANGE_TTL_HOURS = 24;
    public const DELETION_CODE_TTL_SECONDS = 600;
    public const DELETION_CODE_MAX_ATTEMPTS = 5;
    public const AVATAR_MAX_SIZE = 2 * 1024 * 1024;
    public const AVATAR_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private EntityManagerInterface $em,
        private UserRepository $users,
        private UserPasswordHasherInterface $hasher,
        private UserRequestManager $requests,
        private MailDispatcher $mailer,
        private PasswordPolicy $passwordPolicy,
        private UrlGeneratorInterface $urls,
        private UploaderService $uploader,
        private UploaderValidationService $uploadValidator,
        private ClockInterface $clock,
    ) {
    }

    public function updateProfile(User $user, ?string $username, ?string $firstname, ?string $lastname): void
    {
        $now = $this->clock->now();
        if (null !== $username && '' !== trim($username)) {
            $normalized = mb_strtolower(trim($username));
            if (1 !== preg_match('/^[a-z0-9._-]{3,80}$/', $normalized)) {
                throw ApiProblem::invalid(['username' => ['Le nom d\'utilisateur doit comporter entre 3 et 80 caractères (lettres, chiffres, points, tirets).']]);
            }
            $existing = $this->users->findOneByUsername($normalized);
            if (null !== $existing && !$existing->getId()->equals($user->getId())) {
                throw ApiProblem::invalid(['username' => ['Ce nom d\'utilisateur est déjà utilisé.']]);
            }
            $user->changeUsername($normalized, $now);
        }

        $user->rename($firstname, $lastname, $now);
        $this->em->flush();
    }

    public function requestEmailChange(User $user, string $newEmail): string
    {
        $email = mb_strtolower(trim($newEmail));
        if ('' === $email || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw ApiProblem::invalid(['email' => ['Veuillez saisir une adresse e-mail valide.']]);
        }
        if ($email === $user->getEmail()) {
            throw ApiProblem::invalid(['email' => ['Cette adresse e-mail est déjà votre adresse actuelle.']]);
        }
        if (null !== $this->users->findOneByEmail($email)) {
            throw ApiProblem::invalid(['email' => ['Cette adresse e-mail est déjà utilisée.']]);
        }

        $created = $this->requests->create(
            $user,
            UserRequestType::EMAIL_CHANGE,
            self::EMAIL_CHANGE_TTL_HOURS * 3600,
            true,
            false,
            ['newEmail' => $email],
        );

        try {
            $this->mailer->dispatch(new EmailChangeVerificationMailDto(
                $email,
                $user->getDisplayName(),
                $this->urls->generate('auth_confirm_email_change', ['token' => (string) $created['token']], UrlGeneratorInterface::ABSOLUTE_URL),
                self::EMAIL_CHANGE_TTL_HOURS,
            ));
        } catch (RecipientUnreachableException) {
            $this->requests->consume($created['request']);
            throw ApiProblem::invalid(['email' => ['Le domaine de cette adresse ne semble pas pouvoir recevoir d\'e-mails.']]);
        } catch (MailerExceptionInterface) {
            $this->requests->consume($created['request']);
            throw new ApiProblem(502, "Impossible d'envoyer l'e-mail de confirmation pour le moment.", 'mailer_unavailable');
        }

        return $email;
    }

    public function confirmEmailChange(string $token): User
    {
        $request = $this->requests->findActiveByToken($token, UserRequestType::EMAIL_CHANGE)
            ?? throw ApiProblem::invalid(['token' => ['Le lien de confirmation est invalide ou a expiré.']]);

        $newEmail = (string) ($request->getPayload()['newEmail'] ?? '');
        $user = $request->getUser();
        $this->requests->consume($request);

        $existing = $this->users->findOneByEmail($newEmail);
        if ('' === $newEmail || (null !== $existing && !$existing->getId()->equals($user->getId()))) {
            throw ApiProblem::conflict('Cette adresse e-mail est désormais utilisée par un autre compte.', 'email_taken');
        }

        $user->changeEmail($newEmail, $this->clock->now());
        $this->em->flush();

        return $user;
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        if (!$this->hasher->isPasswordValid($user, $currentPassword)) {
            throw ApiProblem::invalid(['currentPassword' => ['Le mot de passe actuel est incorrect.']]);
        }
        $this->passwordPolicy->assertStrong($newPassword, 'newPassword');

        $user->changePassword($this->hasher->hashPassword($user, $newPassword));
        $this->em->flush();
    }

    public function updateAvatar(User $user, ?UploadedFile $file): void
    {
        if (null === $file || !$file->isValid()) {
            throw ApiProblem::invalid(['avatar' => ['Aucun fichier valide reçu (champ « avatar »).']]);
        }
        /** @var array<string>|bool $result */
        $result = $this->uploadValidator
            ->setAllowedMimeTypes(self::AVATAR_MIMES)
            ->setMaxSize(self::AVATAR_MAX_SIZE)
            ->validate($file);
        if (true !== $result) {
            throw ApiProblem::invalid(['avatar' => array_values($result)]);
        }

        $old = $user->getAvatarPath();
        try {
            $upload = $this->uploader
                ->setUploadDirectory('avatars/'.$user->getId()->toRfc4122())
                ->upload($file, $old);
        } catch (FileUploadException $e) {
            throw ApiProblem::invalid(['avatar' => [$e->getMessage()]]);
        }

        $user->changeAvatar($upload->relativePath, $this->clock->now());
        $this->em->flush();
    }

    public function requestDeletion(User $user): int
    {
        $created = $this->requests->create($user, UserRequestType::ACCOUNT_DELETION, self::DELETION_CODE_TTL_SECONDS, false, true);

        try {
            $this->mailer->dispatch(new OtpCodeMailDto(
                $user->getEmail(),
                $user->getDisplayName(),
                (string) $created['code'],
                'confirmer la suppression définitive de votre compte Kookly',
                '10 minutes',
                'Confirmation de suppression de compte',
            ));
        } catch (MailerExceptionInterface) {
            $this->requests->consume($created['request']);
            throw new ApiProblem(502, "Impossible d'envoyer le code de confirmation pour le moment.", 'mailer_unavailable');
        }

        return self::DELETION_CODE_TTL_SECONDS;
    }

    public function deleteAccount(User $user, string $code): void
    {
        $request = $this->requests->findLatestActive($user, UserRequestType::ACCOUNT_DELETION)
            ?? throw ApiProblem::invalid(['code' => ['Code invalide ou expiré. Demandez un nouveau code.']]);

        $result = $this->requests->verifyCode($request, $code, self::DELETION_CODE_MAX_ATTEMPTS);
        if ('valid' !== $result) {
            throw ApiProblem::invalid(['code' => ['locked' === $result ? 'Trop de tentatives. Demandez un nouveau code.' : 'Code invalide ou expiré.']]);
        }

        $avatar = $user->getAvatarPath();
        $this->em->remove($user);
        $this->em->flush();
        if (null !== $avatar && !MediaPath::isAbsoluteUrl($avatar)) {
            $this->uploader->delete($avatar);
        }
    }
}
