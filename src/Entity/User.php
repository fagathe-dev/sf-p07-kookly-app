<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DietTag;
use App\Enum\NutritionalGoal;
use App\Media\MediaPath;
use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\UniqueConstraint(name: 'uniq_users_email', columns: ['email'])]
#[ORM\UniqueConstraint(name: 'uniq_users_username', columns: ['username'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const DEFAULT_SERVINGS = 2;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 80)]
    private string $username;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column]
    private string $password = '';

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column]
    private int $defaultServings = self::DEFAULT_SERVINGS;

    #[ORM\Column(length: 20, enumType: NutritionalGoal::class)]
    private NutritionalGoal $nutritionalGoal = NutritionalGoal::BALANCE;

    /** @var list<string> valeurs de DietTag (dont HALAL / KOSHER) */
    #[ORM\Column(type: 'json')]
    private array $defaultDiets = [];

    /** @var list<string> UUID d'ingrédients bannis définitivement */
    #[ORM\Column(type: 'json')]
    private array $excludedIngredientIds = [];

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $onboardingCompletedAt = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $firstname = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $lastname = null;

    #[ORM\Column(name: 'avatar_url', length: 255, nullable: true)]
    private ?string $avatar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * @param list<string> $roles
     */
    public function __construct(
        string $email,
        array $roles = ['ROLE_USER'],
        ?\DateTimeImmutable $createdAt = null,
        ?string $username = null,
    ) {
        $this->id = Uuid::v7();
        $this->email = mb_strtolower(trim($email));
        $normalizedUsername = null !== $username ? mb_strtolower(trim($username)) : '';
        $this->username = '' !== $normalizedUsername
            ? $normalizedUsername
            : self::deriveUsernameFromEmail($this->email);
        $this->roles = array_values(array_unique([...$roles, 'ROLE_USER']));
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function changeUsername(string $username, \DateTimeImmutable $now): void
    {
        $this->username = mb_strtolower(trim($username));
        $this->updatedAt = $now;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getUserIdentifier(): string
    {
        return '' !== $this->email ? $this->email : 'anonymous';
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function isAdmin(): bool
    {
        return \in_array('ROLE_ADMIN', $this->roles, true);
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function changePassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    public function eraseCredentials(): void
    {
    }

    public function getFirstname(): ?string
    {
        return $this->firstname;
    }

    public function getLastname(): ?string
    {
        return $this->lastname;
    }

    public function getDisplayName(): string
    {
        $fullName = trim(\sprintf('%s %s', $this->firstname ?? '', $this->lastname ?? ''));

        return '' !== $fullName ? $fullName : $this->username;
    }

    public function getAvatarPath(): ?string
    {
        return $this->avatar;
    }

    public function getAvatar(string $domain): ?string
    {
        return MediaPath::absolute($domain, $this->avatar);
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function isVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function rename(?string $firstname, ?string $lastname, \DateTimeImmutable $now): void
    {
        $this->firstname = null !== $firstname && '' !== trim($firstname) ? trim($firstname) : null;
        $this->lastname = null !== $lastname && '' !== trim($lastname) ? trim($lastname) : null;
        $this->updatedAt = $now;
    }

    public function changeAvatar(?string $path, \DateTimeImmutable $now): void
    {
        $this->avatar = MediaPath::normalize($path);
        $this->updatedAt = $now;
    }

    public function verifyEmail(\DateTimeImmutable $at): void
    {
        $this->emailVerifiedAt ??= $at;
        $this->updatedAt = $at;
    }

    public function changeEmail(string $email, \DateTimeImmutable $at): void
    {
        $this->email = mb_strtolower(trim($email));
        $this->emailVerifiedAt = $at;
        $this->updatedAt = $at;
    }

    public function getDefaultServings(): int
    {
        return $this->defaultServings;
    }

    public function getNutritionalGoal(): NutritionalGoal
    {
        return $this->nutritionalGoal;
    }

    /** @return list<DietTag> */
    public function getDefaultDiets(): array
    {
        return array_values(array_filter(array_map(DietTag::tryFrom(...), $this->defaultDiets)));
    }

    /** @return list<string> */
    public function getExcludedIngredientIds(): array
    {
        return $this->excludedIngredientIds;
    }

    public function getOnboardingCompletedAt(): ?\DateTimeImmutable
    {
        return $this->onboardingCompletedAt;
    }

    public function isOnboardingCompleted(): bool
    {
        return null !== $this->onboardingCompletedAt;
    }

    /**
     * @param list<DietTag>|null $defaultDiets
     * @param list<string>|null  $excludedIngredientIds
     */
    public function updatePreferences(
        ?int $defaultServings = null,
        ?NutritionalGoal $nutritionalGoal = null,
        ?array $defaultDiets = null,
        ?array $excludedIngredientIds = null,
    ): void {
        if (null !== $defaultServings) {
            $this->defaultServings = max(1, min(12, $defaultServings));
        }
        if (null !== $nutritionalGoal) {
            $this->nutritionalGoal = $nutritionalGoal;
        }
        if (null !== $defaultDiets) {
            $this->defaultDiets = array_values(array_unique(array_map(
                static fn (DietTag $diet): string => $diet->value,
                $defaultDiets,
            )));
        }
        if (null !== $excludedIngredientIds) {
            $this->excludedIngredientIds = array_values(array_unique($excludedIngredientIds));
        }
    }

    public function completeOnboarding(\DateTimeImmutable $at): void
    {
        $this->onboardingCompletedAt ??= $at;
    }

    private static function deriveUsernameFromEmail(string $email): string
    {
        $local = strstr($email, '@', true) ?: $email;
        $cleaned = (string) preg_replace('/[^a-z0-9._-]+/', '-', mb_strtolower($local));
        $trimmed = trim($cleaned, '.-_');

        return '' !== $trimmed ? mb_substr($trimmed, 0, 80) : 'membre';
    }
}
