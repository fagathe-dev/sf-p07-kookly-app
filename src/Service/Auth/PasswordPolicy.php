<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Exception\ApiProblem;

/**
 * Politique de mot de passe : 8 caractères minimum, au moins une minuscule, une majuscule et un chiffre.
 */
final readonly class PasswordPolicy
{
    /** @return list<string> */
    public function validate(string $plainPassword): array
    {
        $errors = [];
        if (mb_strlen($plainPassword) < 8) {
            $errors[] = 'Le mot de passe doit comporter au moins 8 caractères.';
        }
        if (mb_strlen($plainPassword) > 4096) {
            $errors[] = 'Le mot de passe est trop long.';
        }
        if (1 !== preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)/u', $plainPassword)) {
            $errors[] = 'Le mot de passe doit contenir au moins une majuscule, une minuscule et un chiffre.';
        }

        return $errors;
    }

    public function assertStrong(string $plainPassword, string $field = 'password'): void
    {
        $errors = $this->validate($plainPassword);
        if ([] !== $errors) {
            throw ApiProblem::invalid([$field => $errors]);
        }
    }
}
