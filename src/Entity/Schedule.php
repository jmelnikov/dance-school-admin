<?php

namespace App\Entity;

use App\Enum\ScheduleFormat;
use App\Repository\ScheduleRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Расписание администратора: рабочие часы по дням недели и единый формат записи.
 */
#[ORM\Entity(repositoryClass: ScheduleRepository::class)]
class Schedule
{
    /** На сколько дней вперёд, включая сегодня, открыта запись. */
    public const HORIZON_DAYS = 28;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'schedule')]
    #[ORM\JoinColumn(nullable: false)]
    private User $owner;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $businessName;

    /** Адрес публичного календаря. Появляется после первой настройки. */
    #[ORM\Column(length: 20, unique: true, nullable: true)]
    private ?string $slug = null;

    #[ORM\Column(enumType: ScheduleFormat::class)]
    private ScheduleFormat $format = ScheduleFormat::Individual;

    #[ORM\Column]
    private int $capacity = 1;

    /**
     * Ключ — день недели (1 — понедельник, 7 — воскресенье),
     * значение — час начала и час окончания работы.
     *
     * @var array<int, array{int, int}>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $workingHours = [];

    public function __construct(User $owner, ?string $businessName)
    {
        $this->owner = $owner;
        $this->businessName = $businessName;
    }

    /**
     * @param array<int, array{int, int}> $workingHours
     */
    public function configure(ScheduleFormat $format, int $capacity, array $workingHours): void
    {
        $this->format = $format;
        $this->capacity = ScheduleFormat::Individual === $format ? 1 : $capacity;
        $this->workingHours = $workingHours;
        $this->slug ??= bin2hex(random_bytes(6));
    }

    /**
     * Все слоты дня по 60 минут, включая уже прошедшие.
     *
     * @return list<\DateTimeImmutable>
     */
    public function slotsOn(\DateTimeImmutable $day): array
    {
        $hours = $this->workingHours[(int) $day->format('N')] ?? null;
        if (null === $hours) {
            return [];
        }

        return array_map(
            static fn (int $hour) => $day->setTime($hour, 0),
            range($hours[0], $hours[1] - 1),
        );
    }

    public function isOpenAt(\DateTimeImmutable $startsAt, \DateTimeImmutable $now): bool
    {
        return $startsAt > $now
            && $startsAt < $now->setTime(0, 0)->modify(sprintf('+%d days', self::HORIZON_DAYS))
            && \in_array($startsAt, $this->slotsOn($startsAt), false);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getTitle(): string
    {
        return $this->businessName ?? $this->owner->getFullName();
    }

    public function getBusinessName(): ?string
    {
        return $this->businessName;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function getFormat(): ScheduleFormat
    {
        return $this->format;
    }

    public function isGroup(): bool
    {
        return ScheduleFormat::Group === $this->format;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    /**
     * @return array<int, array{int, int}>
     */
    public function getWorkingHours(): array
    {
        return $this->workingHours;
    }
}
