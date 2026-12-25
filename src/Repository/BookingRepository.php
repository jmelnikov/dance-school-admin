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

    public function hasActive(Schedule $schedule, User $client, \DateTimeImmutable $startsAt): bool
    {
        return 0 < $this->count([
            'schedule' => $schedule,
            'client' => $client,
            'startsAt' => $startsAt,
            'cancelledAt' => null,
        ]);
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
