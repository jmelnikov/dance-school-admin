<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Действие, которое ждёт ввода кода подтверждения. Хранится в сессии.
 */
class PendingConfirmation
{
    public const LOGIN = 'login';
    public const REGISTER = 'register';
    public const BOOK = 'book';

    private const KEY = 'pending_confirmation';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /**
     * @param self::* $action
     */
    public function start(string $action, string $phone, array $data = []): void
    {
        $this->requestStack->getSession()->set(self::KEY, ['action' => $action, 'phone' => $phone] + $data);
    }

    public function get(): ?array
    {
        return $this->requestStack->getSession()->get(self::KEY);
    }

    public function clear(): void
    {
        $this->requestStack->getSession()->remove(self::KEY);
    }
}
