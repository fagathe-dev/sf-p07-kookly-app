<?php

declare(strict_types=1);

namespace App\Service\Ingredient;

use App\Repository\IngredientRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Écrit de manière atomique le dictionnaire `public/data/ingredients-icons.json` ({ slug: emoji | "<svg…>" }).
 */
final readonly class IngredientIconsExporter
{
    public const PUBLIC_PATH = '/data/ingredients-icons.json';

    public function __construct(
        private IngredientRepository $ingredients,
        #[Autowire('%kookly.ingredient_icons_file%')]
        private string $targetFile,
    ) {
    }

    public function export(): int
    {
        $icons = [];
        foreach ($this->ingredients->findBy([], ['slug' => 'ASC']) as $ingredient) {
            $icon = $ingredient->getIcon();
            if (null !== $icon && '' !== $icon) {
                $icons[$ingredient->getSlug()] = $icon;
            }
        }

        $json = json_encode((object) $icons, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);

        $filesystem = new Filesystem();
        $filesystem->mkdir(\dirname($this->targetFile));
        $tmp = $this->targetFile.'.'.bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($tmp, $json, \LOCK_EX);
        $filesystem->rename($tmp, $this->targetFile, true);

        return \count($icons);
    }
}
