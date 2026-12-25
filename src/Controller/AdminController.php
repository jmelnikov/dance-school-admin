<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ScheduleType;
use App\Repository\BookingRepository;
use App\Service\ScheduleException;
use App\Service\ScheduleService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

class AdminController extends AbstractController
{
    #[Route('/admin', name: 'admin', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, BookingRepository $bookings, ClockInterface $clock): Response
    {
        $schedule = $user->getSchedule();
        if (null === $schedule->getSlug()) {
            return $this->redirectToRoute('admin_schedule');
        }

        $slots = [];
        foreach ($bookings->findActiveBetween($schedule, $clock->now()->modify('-1 hour')) as $booking) {
            $slots[$booking->getStartsAt()->format('Y-m-d H:i')][] = $booking;
        }

        return $this->render('admin/index.html.twig', [
            'schedule' => $schedule,
            'days' => ScheduleType::DAYS,
            'slots' => $slots,
        ]);
    }

    #[Route('/admin/schedule', name: 'admin_schedule', methods: ['GET', 'POST'])]
    public function schedule(Request $request, #[CurrentUser] User $user, ScheduleService $schedules): Response
    {
        $schedule = $user->getSchedule();
        $form = $this->createForm(ScheduleType::class, ScheduleType::toFormData($schedule))->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();

            try {
                $schedules->configure($schedule, $data['format'], $data['capacity'] ?? 1, ScheduleType::workingHours($data));
                $this->addFlash('success', 'Расписание сохранено.');

                return $this->redirectToRoute('admin');
            } catch (ScheduleException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('admin/schedule.html.twig', [
            'form' => $form,
            'days' => ScheduleType::DAYS,
        ]);
    }
}
