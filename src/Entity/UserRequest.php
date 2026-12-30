<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UserRequestType;
use App\Repository\UserRequestRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Demande à usage unique (vérification d'e-mail, mot de passe oublié, changement d'e-mail,
 * suppression de compte). Le jeton et le code ne sont jamais stockés en clair : uniquement leur HMAC.
 */
#[ORM\Entity(repositoryClass: UserRequestRepository::class)]
#[ORM\Table(name: 'user_requests')]
#[ORM\Index(name: 'idx_user_requests_token', columns: ['token_hash'])]
#[ORM\Index(name: 'idx_user_requests_user_type', columns: ['user_id', 'type'])]
class UserRequest
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 30, enumType: UserRequestType::class)]
    private UserRequestType $type;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $tokenHash;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $codeHash;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $payload;

    #[ORM\Column]
    private int $failedAttempts = 0;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $usedAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * @param array<string, mixed>|null $payload
     */
    public function __construct(
        User $user,
        UserRequestType $type,
        ?string $tokenHash,
        ?string $codeHash,
        \DateTimeImmutable $createdAt,
        \DateTimeImmutable $expiresAt,
        ?array $payload = null,
    ) {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->type = $type;
        $this->tokenHash = $tokenHash;
        $this->codeHash = $codeHash;
        $this->createdAt = $createdAt;
        $this->expiresAt = $expiresAt;
        $this->payload = $payload;
    }

    public function isActive(\DateTimeImmutable $now): bool
    {
        return null === $this->usedAt && $this->expiresAt > $now;
    }

    public function consume(\DateTimeImmutable $now): void
    {
        $this->usedAt ??= $now;
    }

    public function registerFailedAttempt(): int
    {
        return ++$this->failedAttempts;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getType(): UserRequestType
    {
        return $this->type;
    }

    public function getTokenHash(): ?string
    {
        return $this->tokenHash;
    }

    public function getCodeHash(): ?string
    {
        return $this->codeHash;
    }

    /** @return array<string, mixed>|null */
    public function getPayload(): ?array
    {
        return $this->payload;
    }

    public function getFailedAttempts(): int
    {
        return $this->failedAttempts;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getUsedAt(): ?\DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
