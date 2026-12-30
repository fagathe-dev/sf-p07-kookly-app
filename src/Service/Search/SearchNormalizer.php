<?php

declare(strict_types=1);

namespace App\Service\Search;

use function Symfony\Component\String\u;

/**
 * Normalise les chaînes et requêtes de recherche en supprimant les accents,
 * ligatures (œ → oe, æ → ae), signes diacritiques et ponctuations afin d'assurer
 * un matching tolérant aux fautes d'accents et aux écarts d'encodage navigateur/serveur.
 */
final readonly class SearchNormalizer
{
    public static function normalize(?string $value): string
    {
        if (null === $value) {
            return '';
        }

        $trimmed = trim($value);
        if ('' === $trimmed) {
            return '';
        }

        // Répare les éventuels caractères UTF-8 mal décodés ou séquences combinantes avant translittération ASCII
        $cleaned = strtr($trimmed, [
            'Œ' => 'oe',
            'œ' => 'oe',
            'Æ' => 'ae',
            'æ' => 'ae',
            '’' => ' ',
            '\'' => ' ',
            '-' => ' ',
        ]);

        $ascii = u($cleaned)->ascii()->lower()->toString();
        $alnum = (string) preg_replace('/[^a-z0-9\s]+/', ' ', $ascii);
        $collapsed = (string) preg_replace('/\s+/', ' ', $alnum);

        return trim($collapsed);
    }

    /**
     * Découpe une requête utilisateur en jetons ASCII normalisés non vides.
     *
     * @return list<string>
     */
    public static function tokenize(?string $query): array
    {
        $normalized = self::normalize($query);
        if ('' === $normalized) {
            return [];
        }

        return array_values(array_filter(
            explode(' ', $normalized),
            static fn (string $token): bool => '' !== $token,
        ));
    }

    /**
     * Vérifie que tous les jetons normalisés de la requête apparaissent dans le texte cible normalisé.
     *
     * @param list<string> $queryTokens
     */
    public static function matchesTokens(string $haystack, array $queryTokens): bool
    {
        if ([] === $queryTokens) {
            return true;
        }

        $normalizedHaystack = self::normalize($haystack);
        if ('' === $normalizedHaystack) {
            return false;
        }

        foreach ($queryTokens as $token) {
            if (!str_contains($normalizedHaystack, $token)) {
                return false;
            }
        }

        return true;
    }
}
