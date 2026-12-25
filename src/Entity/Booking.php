<?php

namespace App\Entity;

use App\Enum\WebhookStatus;
use App\Repository\BookingRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\Index(name: 'booking_slot', columns: ['schedule_id', 'starts_at'])]
// Второй рубеж защиты: одна действующая запись клиента на одно время
#[ORM\UniqueConstraint(name: 'booking_active_unique', columns: ['schedule_id', 'client_id', 'starts_at'], options: ['where' => '(cancelled_at IS NULL)'])]
class Booking
{
    public const DURATION_MINUTES = 60;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Schedule $schedule;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $client;

    /** Имя, указанное при этой записи: оно может отличаться от имени в профиле. */
    #[ORM\Column(length: 100)]
    private string $firstName;

    #[ORM\Column(length: 100)]
    private string $lastName;

    #[ORM\Column]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    /** Результат последней отправки: о создании или об отмене записи. */
    #[ORM\Column(enumType: WebhookStatus::class)]
    private WebhookStatus $webhookStatus = WebhookStatus::Disabled;

    public function __construct(
        Schedule $schedule,
        User $client,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $createdAt,
    ) {
        $this->schedule = $schedule;
        $this->client = $client;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->startsAt = $startsAt;
        $this->createdAt = $createdAt;
    }

    public function cancel(\DateTimeImmutable $now): void
    {
        $this->cancelledAt ??= $now;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function isCancelled(): bool
    {
        return null !== $this->cancelledAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSchedule(): Schedule
    {
        return $this->schedule;
    }

    public function getClient(): User
    {
        return $this->client;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->startsAt->modify(sprintf('+%d minutes', self::DURATION_MINUTES));
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getWebhookStatus(): WebhookStatus
    {
        return $this->webhookStatus;
    }

    public function setWebhookStatus(WebhookStatus $status): void
    {
        $this->webhookStatus = $status;
    }
}
