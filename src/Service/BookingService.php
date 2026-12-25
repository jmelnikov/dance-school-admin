<?php

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Schedule;
use App\Entity\User;
use App\Repository\BookingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class BookingService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BookingRepository $bookings,
        private readonly WebhookSender $webhook,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws BookingException
     */
    public function book(
        Schedule $schedule,
        User $client,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $startsAt,
    ): Booking {
        $connection = $this->em->getConnection();

        $booking = $connection->transactional(function () use ($connection, $schedule, $client, $firstName, $lastName, $startsAt) {
            // Транзакция начинается с изменения строки расписания, поэтому
            // параллельная запись в тот же календарь ждёт её завершения.
            // Подсчёт мест ниже видит все уже сохранённые записи.
            $connection->executeStatement('UPDATE schedule SET id = id WHERE id = ?', [$schedule->getId()]);
            $this->em->refresh($schedule);

            $now = $this->clock->now();
            if (!$schedule->isOpenAt($startsAt, $now)) {
                throw new BookingException('Это время недоступно для записи. Выберите другое.');
            }
            if ($this->bookings->hasActive($schedule, $client, $startsAt)) {
                throw new BookingException('Вы уже записаны на это время.');
            }
            if ($this->bookings->countActive($schedule, $startsAt) >= $schedule->getCapacity()) {
                throw new BookingException('На это время больше нет мест. Выберите другое.');
            }

            $booking = new Booking($schedule, $client, $firstName, $lastName, $startsAt, $now);
            $this->em->persist($booking);
            $this->em->flush();

            return $booking;
        });

        // Отправка идёт после фиксации транзакции: сбой внешней системы
        // не отменяет запись и не держит блокировку базы.
        $booking->setWebhookStatus($this->webhook->bookingCreated($booking));
        $this->em->flush();

        return $booking;
    }

    /**
     * @throws BookingException
     */
    public function cancel(Booking $booking): void
    {
        $now = $this->clock->now();
        if ($booking->getStartsAt() <= $now) {
            throw new BookingException('Прошедшую запись отменить нельзя.');
        }

        $booking->cancel($now);
        $this->em->flush();
    }
}
