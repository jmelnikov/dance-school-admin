<?php

namespace App\Repository;

use App\Entity\Booking;
use App\Entity\Schedule;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Booking>
 */
class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    public function countActive(Schedule $schedule, \DateTimeImmutable $startsAt): int
    {
        return $this->count(['schedule' => $schedule, 'startsAt' => $startsAt, 'cancelledAt' => null]);
    }

    /**
     * Действующая запись клиента к любому администратору, которая пересекается
     * по времени с записью, начинающейся в $startsAt.
     */
    public function findOverlapping(User $client, \DateTimeImmutable $startsAt): ?Booking
    {
        $duration = sprintf('%d minutes', Booking::DURATION_MINUTES);

        return $this->createQueryBuilder('b')
            ->andWhere('b.client = :client AND b.cancelledAt IS NULL')
            ->andWhere('b.startsAt > :after AND b.startsAt < :before')
            ->setParameter('client', $client)
            ->setParameter('after', $startsAt->modify('-'.$duration))
            ->setParameter('before', $startsAt->modify('+'.$duration))
            ->orderBy('b.startsAt')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Будущее время, на которое записано больше всего клиентов.
     *
     * @return array{startsAt: \DateTimeImmutable, clients: int}|null
     */
    public function findBusiestSlot(Schedule $schedule, \DateTimeImmutable $now): ?array
    {
        return $this->createQueryBuilder('b')
            ->select('b.startsAt AS startsAt', 'COUNT(b.id) AS clients')
            ->andWhere('b.schedule = :schedule AND b.cancelledAt IS NULL AND b.startsAt > :now')
            ->setParameter('schedule', $schedule)
            ->setParameter('now', $now)
            ->groupBy('b.startsAt')
            ->orderBy('clients', 'DESC')
            ->addOrderBy('b.startsAt')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Booking>
     */
    public function findActiveBetween(Schedule $schedule, \DateTimeImmutable $from, ?\DateTimeImmutable $to = null): array
    {
        $query = $this->createQueryBuilder('b')
            ->addSelect('c')
            ->join('b.client', 'c')
            ->andWhere('b.schedule = :schedule AND b.cancelledAt IS NULL AND b.startsAt >= :from')
            ->setParameter('schedule', $schedule)
            ->setParameter('from', $from)
            ->orderBy('b.startsAt')
            ->addOrderBy('b.id');

        if (null !== $to) {
            $query->andWhere('b.startsAt < :to')->setParameter('to', $to);
        }

        return $query->getQuery()->getResult();
    }

    /**
     * @return list<Booking>
     */
    public function findForClient(User $client): array
    {
        return $this->createQueryBuilder('b')
            ->addSelect('s', 'o')
            ->join('b.schedule', 's')
            ->join('s.owner', 'o')
            ->andWhere('b.client = :client')
            ->setParameter('client', $client)
            ->orderBy('b.startsAt')
            ->getQuery()
            ->getResult();
    }
}
