<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\UserRecipeStatus;
use App\Repository\UserRecipeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRecipeRepository::class)]
#[ORM\Table(name: 'user_recipes')]
#[ORM\UniqueConstraint(name: 'uniq_user_recipe', columns: ['user_id', 'recipe_id'])]
class UserRecipe
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Recipe $recipe;

    #[ORM\Column(length: 20, enumType: UserRecipeStatus::class)]
    private UserRecipeStatus $status = UserRecipeStatus::BOOKMARKED;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $rating = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $personalNote = null;

    #[ORM\Column]
    private int $cookedCount = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastCookedAt = null;

    /** @var Collection<int, UserTag> */
    #[ORM\ManyToMany(targetEntity: UserTag::class)]
    #[ORM\JoinTable(name: 'user_recipe_tags')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    private Collection $tags;

    public function __construct(User $user, Recipe $recipe)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->recipe = $recipe;
        $this->tags = new ArrayCollection();
    }

    public function bookmark(): void
    {
        $this->status = UserRecipeStatus::BOOKMARKED;
    }

    /**
     * Retire le marque-page : si la recette a déjà été cuisinée, l'entrée redevient COOKED ;
     * sinon retourne false pour que l'appelant la supprime.
     */
    public function unbookmark(): bool
    {
        if ($this->cookedCount > 0) {
            $this->status = UserRecipeStatus::COOKED;

            return true;
        }

        return false;
    }

    public function markCooked(\DateTimeImmutable $at, ?int $rating, ?string $personalNote): void
    {
        $this->status = UserRecipeStatus::COOKED;
        ++$this->cookedCount;
        $this->lastCookedAt = $at;
        if (null !== $rating) {
            $this->rating = max(1, min(5, $rating));
        }
        if (null !== $personalNote) {
            $note = trim($personalNote);
            $this->personalNote = '' === $note ? null : $note;
        }
    }

    /** @param list<UserTag> $tags */
    public function replaceTags(array $tags): void
    {
        $this->tags->clear();
        foreach ($tags as $tag) {
            $this->tags->add($tag);
        }
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getRecipe(): Recipe
    {
        return $this->recipe;
    }

    public function getStatus(): UserRecipeStatus
    {
        return $this->status;
    }

    public function getRating(): ?int
    {
        return $this->rating;
    }

    public function getPersonalNote(): ?string
    {
        return $this->personalNote;
    }

    public function getCookedCount(): int
    {
        return $this->cookedCount;
    }

    public function getLastCookedAt(): ?\DateTimeImmutable
    {
        return $this->lastCookedAt;
    }

    /** @return Collection<int, UserTag> */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function hasTag(string $tagId): bool
    {
        foreach ($this->tags as $tag) {
            if ($tag->getId()->toRfc4122() === $tagId) {
                return true;
            }
        }

        return false;
    }
}
