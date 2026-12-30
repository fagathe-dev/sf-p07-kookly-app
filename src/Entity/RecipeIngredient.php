<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MeasurementUnit;
use App\Repository\RecipeIngredientRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: RecipeIngredientRepository::class)]
#[ORM\Table(name: 'recipe_ingredients')]
class RecipeIngredient
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'ingredients')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Recipe $recipe;

    // Pas de cascade : la suppression d'un ingrédient utilisé est bloquée (409 ingredient_in_use).
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Ingredient $ingredient;

    #[ORM\Column]
    private float $quantity;

    #[ORM\Column(length: 10, enumType: MeasurementUnit::class)]
    private MeasurementUnit $unit;

    #[ORM\Column]
    private bool $isScalable = true;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $alternatives = null;

    public function __construct(
        Recipe $recipe,
        Ingredient $ingredient,
        float $quantity,
        MeasurementUnit $unit,
        bool $isScalable,
        ?string $alternatives = null,
    ) {
        $this->id = Uuid::v7();
        $this->recipe = $recipe;
        $this->ingredient = $ingredient;
        $this->quantity = $quantity;
        $this->unit = $unit;
        $this->isScalable = $isScalable;
        $alternatives = null !== $alternatives ? trim($alternatives) : null;
        $this->alternatives = '' === $alternatives ? null : $alternatives;
        $recipe->addIngredient($this);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getRecipe(): Recipe
    {
        return $this->recipe;
    }

    public function getIngredient(): Ingredient
    {
        return $this->ingredient;
    }

    public function getQuantity(): float
    {
        return $this->quantity;
    }

    public function getUnit(): MeasurementUnit
    {
        return $this->unit;
    }

    public function isScalable(): bool
    {
        return $this->isScalable;
    }

    public function getAlternatives(): ?string
    {
        return $this->alternatives;
    }
}
