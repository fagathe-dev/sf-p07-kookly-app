<?php

declare(strict_types=1);

namespace App\Twig;

use App\Service\Recipe\RecipeScaler;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Fonctions et filtres Twig de Kookly :
 * - `ingredient_icon(slug, name, size, inlineOverride)` : insère l'emoji ou le SVG sanitisé ;
 * - `kookly_scale(quantity, baseServings, targetServings, isScalable)` ;
 * - `|kookly_qty` : format français (« 1,5 »).
 */
final class KooklyExtension implements ResetInterface
{
    public const DEFAULT_FALLBACK_EMOJI = '🥘';

    /** @var array<string, string>|null */
    private ?array $iconsCache = null;

    public function __construct(
        private readonly RecipeScaler $scaler,
        #[Autowire('%kookly.ingredient_icons_file%')]
        private readonly string $iconsFile,
    ) {
    }

    #[AsTwigFunction('ingredient_icon', isSafe: ['html'])]
    public function ingredientIcon(
        string $slug,
        string $name = '',
        string $size = 'md',
        ?string $inlineOverride = null,
    ): string {
        $icons = $this->loadIcons();
        $raw = trim((string) ($inlineOverride ?? $icons[$slug] ?? ''));

        $sizeClass = match ($size) {
            'sm' => ' kk-ingredient-icon-sm',
            'lg' => ' kk-ingredient-icon-lg',
            default => '',
        };
        $aria = '' !== trim($name)
            ? \sprintf('role="img" aria-label="%s"', htmlspecialchars($name, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'))
            : 'aria-hidden="true"';

        if ('' === $raw) {
            return \sprintf('<span class="kk-ingredient-icon%s" %s>%s</span>', $sizeClass, $aria, self::DEFAULT_FALLBACK_EMOJI);
        }

        if (str_starts_with(strtolower($raw), '<svg')) {
            return \sprintf('<span class="kk-ingredient-icon%s" %s>%s</span>', $sizeClass, $aria, self::sanitizeSvg($raw));
        }

        return \sprintf(
            '<span class="kk-ingredient-icon%s" %s>%s</span>',
            $sizeClass,
            $aria,
            htmlspecialchars($raw, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'),
        );
    }

    #[AsTwigFunction('kookly_scale')]
    public function scaleQuantity(float $quantity, int $baseServings, int $targetServings, bool $isScalable): float
    {
        return $this->scaler->scale($quantity, $baseServings, $targetServings, $isScalable);
    }

    #[AsTwigFilter('kookly_qty')]
    public function formatQuantity(float|int $value): string
    {
        $rounded = round((float) $value, 1);
        if (abs($rounded - round($rounded)) < 0.001) {
            return (string) (int) round($rounded);
        }

        return str_replace('.', ',', number_format($rounded, 1, '.', ''));
    }

    public static function sanitizeSvg(string $raw): string
    {
        $clean = preg_replace([
            '/<\s*script[\s\S]*?<\s*\/\s*script\s*>/i',
            '/<\s*script[^>]*\/?>/i',
            '/<\s*foreignObject[\s\S]*?<\s*\/\s*foreignObject\s*>/i',
            '/\son[a-z]+\s*=\s*"[^"]*"/i',
            '/\son[a-z]+\s*=\s*\'[^\']*\'/i',
            '/\son[a-z]+\s*=\s*[^\s>]+/i',
            '/(href|src)\s*=\s*(["\'])\s*(?:javascript|data|https?):[^"\']*\2/i',
        ], '', $raw);

        return (string) $clean;
    }

    public function reset(): void
    {
        $this->iconsCache = null;
    }

    /** @return array<string, string> */
    private function loadIcons(): array
    {
        if (null !== $this->iconsCache) {
            return $this->iconsCache;
        }
        if (!is_file($this->iconsFile)) {
            return $this->iconsCache = [];
        }

        $decoded = json_decode((string) file_get_contents($this->iconsFile), true);

        return $this->iconsCache = \is_array($decoded) ? $decoded : [];
    }
}
