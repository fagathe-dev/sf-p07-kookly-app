<?php

declare(strict_types=1);

namespace App\Mailer;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(self::TAG)]
interface MailHandlerInterface
{
    public const TAG = 'app.mail_handler';

    /** @return class-string */
    public static function getDtoClass(): string;
}
