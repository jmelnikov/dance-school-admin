<?php

namespace App\Service;

use App\Entity\Schedule;
use App\Enum\ScheduleFormat;
use App\Repository\BookingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

class ScheduleService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BookingRepository $bookings,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param array<int, array{int, int}> $workingHours
     *
     * @throws ScheduleException
     */
    public function configure(Schedule $schedule, ScheduleFormat $format, int $capacity, array $workingHours): void
    {
        $connection = $this->em->getConnection();

        $connection->transactional(function () use ($connection, $schedule, $format, $capacity, $workingHours) {
            // Та же блокировка, что и при записи клиента: пока идёт проверка,
            // новая запись не появится
            $connection->executeStatement('UPDATE schedule SET id = id WHERE id = ?', [$schedule->getId()]);
            $this->em->refresh($schedule);

            $limit = ScheduleFormat::Individual === $format ? 1 : $capacity;
            $busiest = $this->bookings->findBusiestSlot($schedule, $this->clock->now());
            if (null !== $busiest && $busiest['clients'] > $limit) {
                throw new ScheduleException(sprintf(
                    'На %s уже записано клиентов: %d. Лимит мест не может быть меньше.',
                    $busiest['startsAt']->format('d.m.Y H:i'),
                    $busiest['clients'],
                ));
            }

            $schedule->configure($format, $capacity, $workingHours);
            $this->em->flush();
        });
    }
}
