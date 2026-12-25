<?php

namespace App\Controller;

use App\Entity\Schedule;
use App\Entity\User;
use App\Form\PersonType;
use App\Repository\BookingRepository;
use App\Security\PendingConfirmation;
use App\Service\BookingException;
use App\Service\BookingService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/c/{slug}')]
class CalendarController extends AbstractController
{
    private const DAYS_PER_PAGE = 7;

    public function __construct(
        private readonly BookingRepository $bookings,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'calendar', methods: ['GET'])]
    public function index(#[MapEntity(mapping: ['slug' => 'slug'])] Schedule $schedule, Request $request): Response
    {
        $lastPage = intdiv(Schedule::HORIZON_DAYS, self::DAYS_PER_PAGE) - 1;
        $page = max(0, min($lastPage, (int) $request->query->get('page')));

        $now = $this->clock->now();
        $from = $now->setTime(0, 0)->modify(sprintf('+%d days', $page * self::DAYS_PER_PAGE));
        $to = $from->modify(sprintf('+%d days', self::DAYS_PER_PAGE));

        $taken = [];
        foreach ($this->bookings->findActiveBetween($schedule, $from, $to) as $booking) {
            $key = $booking->getStartsAt()->format('Y-m-d H:i');
            $taken[$key] = ($taken[$key] ?? 0) + 1;
        }

        $days = [];
        for ($day = $from; $day < $to; $day = $day->modify('+1 day')) {
            $slots = [];
            foreach ($schedule->slotsOn($day) as $startsAt) {
                if ($startsAt > $now) {
                    $free = $schedule->getCapacity() - ($taken[$startsAt->format('Y-m-d H:i')] ?? 0);
                    $slots[] = ['startsAt' => $startsAt, 'free' => max(0, $free)];
                }
            }
            $days[] = ['date' => $day, 'slots' => $slots];
        }

        return $this->render('calendar/index.html.twig', [
            'schedule' => $schedule,
            'days' => $days,
            'page' => $page,
            'lastPage' => $lastPage,
        ]);
    }

    #[Route('/book/{time}', name: 'book', requirements: ['time' => '\d{4}-\d{2}-\d{2}T\d{2}:\d{2}'], methods: ['GET', 'POST'])]
    public function book(
        #[MapEntity(mapping: ['slug' => 'slug'])] Schedule $schedule,
        string $time,
        Request $request,
        #[CurrentUser] ?User $user,
        BookingService $bookingService,
        PendingConfirmation $pending,
    ): Response {
        $startsAt = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $time);
        if (!$startsAt || !$schedule->isOpenAt($startsAt, $this->clock->now())) {
            return $this->backToCalendar($schedule, 'Это время недоступно для записи. Выберите другое.');
        }
        if ($this->bookings->countActive($schedule, $startsAt) >= $schedule->getCapacity()) {
            return $this->backToCalendar($schedule, 'На это время больше нет мест. Выберите другое.');
        }

        // Номер вошедшего клиента уже подтверждён: остаётся одна кнопка
        $form = $user
            ? $this->createFormBuilder()->getForm()
            : $this->createForm(PersonType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$user) {
                $data = $form->getData();
                $pending->start(PendingConfirmation::BOOK, $data['phone'], $data + [
                    'slug' => $schedule->getSlug(),
                    'startsAt' => $time,
                ]);

                return $this->redirectToRoute('confirm');
            }

            try {
                $bookingService->book($schedule, $user, $user->getFirstName(), $user->getLastName(), $startsAt);
            } catch (BookingException $e) {
                return $this->backToCalendar($schedule, $e->getMessage());
            }
            $this->addFlash('success', 'Вы записаны.');

            return $this->redirectToRoute('my');
        }

        return $this->render('calendar/book.html.twig', [
            'schedule' => $schedule,
            'startsAt' => $startsAt,
            'form' => $form,
        ]);
    }

    private function backToCalendar(Schedule $schedule, string $error): Response
    {
        $this->addFlash('error', $error);

        return $this->redirectToRoute('calendar', ['slug' => $schedule->getSlug()]);
    }
}
