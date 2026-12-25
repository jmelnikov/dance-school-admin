<?php

namespace App\Controller;

use App\Form\PersonType;
use App\Form\PhoneType;
use App\Repository\UserRepository;
use App\Security\PendingConfirmation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AuthController extends AbstractController
{
    public function __construct(
        private readonly PendingConfirmation $pending,
        private readonly UserRepository $users,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->render('home.html.twig');
    }

    #[Route('/register', name: 'register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('admin');
        }

        $form = $this->createForm(PersonType::class, null, ['with_business' => true])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            if ($this->users->findOneBy(['phone' => $data['phone']])?->getSchedule()) {
                $form->get('phone')->addError(new FormError('Администратор с этим номером уже есть. Войдите в кабинет.'));
            } else {
                $this->pending->start(PendingConfirmation::REGISTER, $data['phone'], $data);

                return $this->redirectToRoute('confirm');
            }
        }

        return $this->render('auth/register.html.twig', ['form' => $form]);
    }

    #[Route('/login', name: 'login', methods: ['GET', 'POST'])]
    public function login(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute($this->isGranted('ROLE_ADMIN') ? 'admin' : 'my');
        }

        $form = $this->createFormBuilder()->add('phone', PhoneType::class)->getForm()->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $phone = $form->get('phone')->getData();
            if (null === $this->users->findOneBy(['phone' => $phone])) {
                $form->get('phone')->addError(new FormError('Этот номер ещё не зарегистрирован.'));
            } else {
                $this->pending->start(PendingConfirmation::LOGIN, $phone);

                return $this->redirectToRoute('confirm');
            }
        }

        return $this->render('auth/login.html.twig', ['form' => $form]);
    }

    /**
     * POST обрабатывает App\Security\PhoneCodeAuthenticator.
     */
    #[Route('/confirm', name: 'confirm', methods: ['GET', 'POST'])]
    public function confirm(#[Autowire(env: 'VERIFICATION_CODE')] string $testCode): Response
    {
        $pending = $this->pending->get();
        if (null === $pending) {
            return $this->redirectToRoute('login');
        }

        return $this->render('auth/confirm.html.twig', ['phone' => $pending['phone'], 'testCode' => $testCode]);
    }

    #[Route('/logout', name: 'logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Этот маршрут перехватывает firewall.');
    }
}
