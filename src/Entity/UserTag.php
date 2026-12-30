<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserTagRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserTagRepository::class)]
#[ORM\Table(name: 'user_tags')]
class UserTag
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 40)]
    private string $label;

    #[ORM\Column(length: 7)]
    private string $colorHex;

    public function __construct(User $user, string $label, string $colorHex)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->rename($label, $colorHex);
    }

    public function rename(string $label, string $colorHex): void
    {
        $this->label = trim($label);
        $this->colorHex = strtoupper($colorHex);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user->getId()->equals($user->getId());
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getColorHex(): string
    {
        return $this->colorHex;
    }
}
