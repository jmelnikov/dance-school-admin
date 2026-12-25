<?php

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\User;
use App\Repository\BookingRepository;
use App\Service\BookingException;
use App\Service\BookingService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

class MyBookingsController extends AbstractController
{
    #[Route('/my', name: 'my', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, BookingRepository $bookings, ClockInterface $clock): Response
    {
        $upcoming = $archive = [];
        foreach ($bookings->findForClient($user) as $booking) {
            if ($booking->isCancelled() || $booking->getStartsAt() <= $clock->now()) {
                array_unshift($archive, $booking);
            } else {
                $upcoming[] = $booking;
            }
        }

        return $this->render('my/index.html.twig', ['upcoming' => $upcoming, 'archive' => $archive]);
    }

    #[Route('/my/bookings/{id}/cancel', name: 'my_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsCsrfTokenValid('cancel')]
    public function cancel(Booking $booking, #[CurrentUser] User $user, BookingService $bookingService): Response
    {
        if ($booking->getClient() !== $user) {
            throw $this->createNotFoundException();
        }

        try {
            $bookingService->cancel($booking);
            $this->addFlash('success', 'Запись отменена.');
        } catch (BookingException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('my');
    }
}
