<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserPantryRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserPantryRepository::class)]
#[ORM\Table(name: 'user_pantry')]
#[ORM\UniqueConstraint(name: 'uniq_user_pantry', columns: ['user_id', 'ingredient_id'])]
class UserPantry
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ingredient $ingredient;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $user, Ingredient $ingredient, \DateTimeImmutable $updatedAt)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->ingredient = $ingredient;
        $this->updatedAt = $updatedAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getIngredient(): Ingredient
    {
        return $this->ingredient;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
