<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\IngredientPayload;
use App\Entity\Ingredient;
use App\Exception\ApiProblem;
use App\Repository\IngredientRepository;
use App\Repository\RecipeIngredientRepository;
use App\Service\Ingredient\IngredientIconValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class IngredientAdmin
{
    public function __construct(
        private EntityManagerInterface $em,
        private IngredientRepository $ingredients,
        private RecipeIngredientRepository $lines,
        private SluggerInterface $slugger,
        private IngredientIconValidator $iconValidator,
    ) {
    }

    public function find(string $id): Ingredient
    {
        $ingredient = Uuid::isValid($id) ? $this->ingredients->find(Uuid::fromString($id)) : null;

        return $ingredient ?? throw ApiProblem::notFound('Ingrédient introuvable.');
    }

    public function create(IngredientPayload $payload): Ingredient
    {
        $slug = $this->resolveSlug($payload, null);
        $this->iconValidator->assertValid($payload->icon);
        $ingredient = new Ingredient(
            $payload->name,
            $slug,
            $payload->aisle,
            $payload->isPantryStaple,
            $payload->compatibleDiets,
            $payload->icon,
            $payload->dietaryFlags,
        );
        $this->em->persist($ingredient);
        $this->em->flush();

        return $ingredient;
    }

    public function update(string $id, IngredientPayload $payload): Ingredient
    {
        $ingredient = $this->find($id);
        $this->iconValidator->assertValid($payload->icon);
        $ingredient->update(
            $payload->name,
            $this->resolveSlug($payload, $ingredient),
            $payload->aisle,
            $payload->isPantryStaple,
            $payload->compatibleDiets,
            $payload->icon,
            $payload->dietaryFlags,
        );
        $this->em->flush();

        return $ingredient;
    }

    public function delete(string $id): void
    {
        $ingredient = $this->find($id);
        $usages = $this->lines->countRecipesUsing($ingredient);
        if ($usages > 0) {
            throw ApiProblem::conflict(
                \sprintf('Ingrédient utilisé dans %d recette(s) : suppression impossible.', $usages),
                'ingredient_in_use',
            );
        }

        $this->em->remove($ingredient);
        $this->em->flush();
    }

    private function resolveSlug(IngredientPayload $payload, ?Ingredient $current): string
    {
        $slug = null !== $payload->slug && '' !== trim($payload->slug)
            ? trim($payload->slug)
            : $this->slugger->slug($payload->name)->lower()->toString();
        if ($this->ingredients->slugExists($slug, $current)) {
            throw ApiProblem::invalid(['slug' => [\sprintf('Le slug « %s » est déjà utilisé.', $slug)]]);
        }

        return $slug;
    }
}
