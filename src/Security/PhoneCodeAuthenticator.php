<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\ScheduleRepository;
use App\Repository\UserRepository;
use App\Service\BookingException;
use App\Service\BookingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Единая точка подтверждения номера: вход, регистрация администратора и запись клиента.
 */
class PhoneCodeAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly PendingConfirmation $pending,
        private readonly UserRepository $users,
        private readonly ScheduleRepository $schedules,
        private readonly BookingService $bookingService,
        private readonly EntityManagerInterface $em,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire(env: 'VERIFICATION_CODE')]
        private readonly string $code,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->isMethod('POST') && 'confirm' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): Passport
    {
        $pending = $this->pending->get();
        if (null === $pending) {
            throw new CustomUserMessageAuthenticationException('Подтверждение устарело. Начните заново.');
        }
        if (!hash_equals($this->code, trim($request->request->getString('code')))) {
            throw new CustomUserMessageAuthenticationException('Неверный код.');
        }

        return new SelfValidatingPassport(
            new UserBadge($pending['phone'], fn () => $this->resolveUser($pending)),
            [new CsrfTokenBadge('confirm', $request->request->getString('_token'))],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        $pending = $this->pending->get();
        $this->pending->clear();

        /** @var User $user */
        $user = $token->getUser();

        return match ($pending['action']) {
            PendingConfirmation::BOOK => $this->finishBooking($request, $user, $pending),
            PendingConfirmation::REGISTER => $this->redirect('admin_schedule'),
            default => $this->redirect($user->getSchedule() ? 'admin' : 'my'),
        };
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $request->getSession()->getFlashBag()->add('error', strtr($exception->getMessageKey(), $exception->getMessageData()));

        return $this->redirect('confirm');
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->redirect('login');
    }

    private function resolveUser(array $pending): User
    {
        if (PendingConfirmation::LOGIN === $pending['action']) {
            return $this->users->findOneBy(['phone' => $pending['phone']])
                ?? throw new CustomUserMessageAuthenticationException('Пользователь не найден.');
        }

        $connection = $this->em->getConnection();

        return $connection->transactional(function () use ($connection, $pending) {
            // Один номер могут одновременно подтвердить с двух устройств:
            // второй запрос не упадёт, а возьмёт уже созданного пользователя
            $connection->executeStatement(
                'INSERT INTO app_user (phone, first_name, last_name) VALUES (?, ?, ?) ON CONFLICT (phone) DO NOTHING',
                [$pending['phone'], $pending['firstName'], $pending['lastName']],
            );
            $user = $this->users->findOneBy(['phone' => $pending['phone']]);

            // Клиент, который уже записывался, может стать администратором
            if (PendingConfirmation::REGISTER === $pending['action'] && null === $user->getSchedule()) {
                $user->rename($pending['firstName'], $pending['lastName']);
                $user->becomeAdmin($pending['businessName']);
                $this->em->flush();
            }

            return $user;
        });
    }

    private function finishBooking(Request $request, User $user, array $pending): Response
    {
        $flashes = $request->getSession()->getFlashBag();
        $schedule = $this->schedules->findOneBy(['slug' => $pending['slug']]);

        try {
            $this->bookingService->book(
                $schedule,
                $user,
                $pending['firstName'],
                $pending['lastName'],
                new \DateTimeImmutable($pending['startsAt']),
            );
        } catch (BookingException $e) {
            $flashes->add('error', $e->getMessage());

            return $this->redirect('calendar', ['slug' => $pending['slug']]);
        }

        $flashes->add('success', 'Вы записаны.');

        return $this->redirect('my');
    }

    private function redirect(string $route, array $parameters = []): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route, $parameters));
    }
}
