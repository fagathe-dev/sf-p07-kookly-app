<?php

declare(strict_types=1);

namespace App\Service\Ingredient;

use App\Exception\ApiProblem;

/**
 * Une icône d'ingrédient est un emoji (texte court) ou un SVG inline sanitisé.
 */
final readonly class IngredientIconValidator
{
    public const MAX_SVG_LENGTH = 20000;
    public const MAX_EMOJI_LENGTH = 16;

    public function assertValid(?string $icon, string $field = 'icon'): void
    {
        $errors = $this->errors($icon);
        if ([] !== $errors) {
            throw ApiProblem::invalid([$field => $errors]);
        }
    }

    /** @return list<string> */
    public function errors(?string $icon): array
    {
        $icon = null !== $icon ? trim($icon) : '';
        if ('' === $icon) {
            return [];
        }

        if (!str_starts_with(strtolower($icon), '<svg')) {
            return mb_strlen($icon) > self::MAX_EMOJI_LENGTH || str_contains($icon, '<')
                ? ['Indiquez un emoji ou un code SVG commençant par « <svg ».']
                : [];
        }

        $errors = [];
        if (\strlen($icon) > self::MAX_SVG_LENGTH) {
            $errors[] = \sprintf('Le SVG ne doit pas dépasser %d caractères.', self::MAX_SVG_LENGTH);
        }
        if (!str_ends_with(strtolower($icon), '</svg>')) {
            $errors[] = 'Le SVG doit se terminer par « </svg> ».';
        }
        $forbidden = [
            '/<\s*script/i' => 'balise <script>',
            '/\son[a-z]+\s*=/i' => 'gestionnaire d\'événement (on…=)',
            '/javascript\s*:/i' => 'URL javascript:',
            '/<\s*foreignObject/i' => 'balise <foreignObject>',
            '/(?:href|src)\s*=\s*["\']\s*(?:https?:|\/\/|data:)/i' => 'ressource externe',
        ];
        foreach ($forbidden as $pattern => $label) {
            if (1 === preg_match($pattern, $icon)) {
                $errors[] = \sprintf('Le SVG contient un élément interdit : %s.', $label);
            }
        }
        if ([] === $errors) {
            $previous = libxml_use_internal_errors(true);
            $valid = false !== simplexml_load_string($icon, options: \LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if (!$valid) {
                $errors[] = 'Le SVG n\'est pas un XML valide.';
            }
        }

        return $errors;
    }
}
