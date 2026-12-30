<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DietTag;
use App\Enum\IngredientAisle;
use App\Enum\IngredientFlag;
use App\Repository\IngredientRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: IngredientRepository::class)]
#[ORM\Table(name: 'ingredients')]
#[ORM\UniqueConstraint(name: 'uniq_ingredients_slug', columns: ['slug'])]
class Ingredient
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(length: 140)]
    private string $slug;

    #[ORM\Column(length: 20, enumType: IngredientAisle::class)]
    private IngredientAisle $aisle;

    #[ORM\Column]
    private bool $isPantryStaple = false;

    /** @var list<string> valeurs publiques de DietTag */
    #[ORM\Column(type: 'json')]
    private array $compatibleDiets = [];

    /** @var list<string> valeurs de IngredientFlag (PORK, ALCOHOL, SHELLFISH, MEAT, DAIRY) */
    #[ORM\Column(type: 'json')]
    private array $dietaryFlags = [];

    /**
     * Emoji (« 🥑 ») ou SVG inline (« <svg …>…</svg> »), validé par IngredientIconValidator.
     * Exporté dans public/data/ingredients-icons.json.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $icon = null;

    /**
     * @param list<DietTag>        $compatibleDiets
     * @param list<IngredientFlag> $dietaryFlags
     */
    public function __construct(
        string $name,
        string $slug,
        IngredientAisle $aisle,
        bool $isPantryStaple,
        array $compatibleDiets,
        ?string $icon = null,
        array $dietaryFlags = [],
    ) {
        $this->id = Uuid::v7();
        $this->update($name, $slug, $aisle, $isPantryStaple, $compatibleDiets, $icon, $dietaryFlags);
    }

    /**
     * @param list<DietTag>        $compatibleDiets
     * @param list<IngredientFlag> $dietaryFlags
     */
    public function update(
        string $name,
        string $slug,
        IngredientAisle $aisle,
        bool $isPantryStaple,
        array $compatibleDiets,
        ?string $icon = null,
        array $dietaryFlags = [],
    ): void {
        $this->name = trim($name);
        $this->slug = $slug;
        $this->aisle = $aisle;
        $this->isPantryStaple = $isPantryStaple;
        $this->compatibleDiets = array_values(array_unique(array_map(
            static fn (DietTag $diet): string => $diet->value,
            array_filter($compatibleDiets, static fn (DietTag $diet): bool => $diet->isPublicBadge()),
        )));
        $this->dietaryFlags = array_values(array_unique(array_map(
            static fn (IngredientFlag $flag): string => $flag->value,
            $dietaryFlags,
        )));
        $icon = null !== $icon ? trim($icon) : null;
        $this->icon = '' === $icon ? null : $icon;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getAisle(): IngredientAisle
    {
        return $this->aisle;
    }

    public function isPantryStaple(): bool
    {
        return $this->isPantryStaple;
    }

    /** @return list<DietTag> */
    public function getCompatibleDiets(): array
    {
        return array_values(array_filter(
            array_map(DietTag::tryFrom(...), $this->compatibleDiets),
            static fn (?DietTag $diet): bool => null !== $diet && $diet->isPublicBadge(),
        ));
    }

    /** @return list<IngredientFlag> */
    public function getDietaryFlags(): array
    {
        return array_values(array_filter(array_map(IngredientFlag::tryFrom(...), $this->dietaryFlags)));
    }

    public function hasFlag(IngredientFlag $flag): bool
    {
        return \in_array($flag->value, $this->dietaryFlags, true);
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }
}
