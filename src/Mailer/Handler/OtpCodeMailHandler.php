<?php

declare(strict_types=1);

namespace App\Mailer\Handler;

use App\Mailer\Dto\OtpCodeMailDto;
use App\Mailer\MailHandlerInterface;
use Fagathe\CorePhp\Mailer\AbstractMailerHandler;
use Symfony\Component\Mime\Address;

/**
 * @extends AbstractMailerHandler<OtpCodeMailDto>
 */
final class OtpCodeMailHandler extends AbstractMailerHandler implements MailHandlerInterface
{
    public static function getDtoClass(): string
    {
        return OtpCodeMailDto::class;
    }

    protected function getTemplate(): string
    {
        return 'emails/auth/otp_code.html.twig';
    }

    protected function getSubject(object $dto): string
    {
        return \sprintf('%s : %s', $dto->subjectPrefix, $dto->otpCode);
    }

    protected function getRecipients(object $dto): array
    {
        return [new Address($dto->recipientEmail, $dto->recipientName)];
    }
}
