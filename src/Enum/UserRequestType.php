<?php

declare(strict_types=1);

namespace App\Enum;

/** Demandes à usage unique envoyées par e-mail (lien ou code à 6 chiffres). */
enum UserRequestType: string
{
    /** Lien reçu à l'inscription (72 h). */
    case EMAIL_VERIFICATION = 'EMAIL_VERIFICATION';
    /** Lien de réinitialisation du mot de passe (24 h). */
    case PASSWORD_RESET = 'PASSWORD_RESET';
    /** Lien envoyé sur la nouvelle adresse (24 h). */
    case EMAIL_CHANGE = 'EMAIL_CHANGE';
    /** Code de confirmation de suppression du compte (10 min). */
    case ACCOUNT_DELETION = 'ACCOUNT_DELETION';
}
