<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\User;
use App\Entity\UserRequest;
use App\Enum\UserRequestType;
use App\Repository\UserRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Création et vérification des demandes à usage unique hachées en HMAC-SHA256.
 */
final readonly class UserRequestManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private UserRequestRepository $requests,
        private ClockInterface $clock,
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array{request: UserRequest, token: string|null, code: string|null}
     */
    public function create(
        User $user,
        UserRequestType $type,
        int $ttlSeconds,
        bool $withToken,
        bool $withCode,
        ?array $payload = null,
    ): array {
        $now = $this->clock->now();
        foreach ($this->requests->findPending($user, $type) as $pending) {
            $pending->consume($now);
        }

        $token = $withToken ? bin2hex(random_bytes(32)) : null;
        $code = $withCode ? str_pad((string) random_int(0, 999999), 6, '0', \STR_PAD_LEFT) : null;

        $request = new UserRequest(
            $user,
            $type,
            null !== $token ? $this->hash($token) : null,
            null !== $code ? $this->hash($code.'|'.$user->getId()->toRfc4122()) : null,
            $now,
            $now->modify(\sprintf('+%d seconds', $ttlSeconds)),
            $payload,
        );
        $this->em->persist($request);
        $this->em->flush();

        return ['request' => $request, 'token' => $token, 'code' => $code];
    }

    public function findActiveByToken(string $rawToken, UserRequestType $type): ?UserRequest
    {
        if ('' === $rawToken) {
            return null;
        }
        $request = $this->requests->findOneByTokenHash($this->hash($rawToken), $type);

        return null !== $request && $request->isActive($this->clock->now()) ? $request : null;
    }

    public function findLatestActive(User $user, UserRequestType $type): ?UserRequest
    {
        $request = $this->requests->findLatestPending($user, $type);

        return null !== $request && $request->isActive($this->clock->now()) ? $request : null;
    }

    /**
     * @return 'valid'|'invalid'|'locked'
     */
    public function verifyCode(UserRequest $request, string $code, int $maxAttempts): string
    {
        $expected = $request->getCodeHash();
        $isValid = null !== $expected
            && 1 === preg_match('/^\d{6}$/', $code)
            && hash_equals($expected, $this->hash($code.'|'.$request->getUser()->getId()->toRfc4122()));

        if ($isValid) {
            return 'valid';
        }

        if ($request->registerFailedAttempt() >= $maxAttempts) {
            $request->consume($this->clock->now());
            $this->em->flush();

            return 'locked';
        }
        $this->em->flush();

        return 'invalid';
    }

    public function consume(UserRequest $request): void
    {
        $request->consume($this->clock->now());
        $this->em->flush();
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, $this->secret);
    }
}
