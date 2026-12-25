<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Один номер телефона — один пользователь. Он может быть и клиентом,
 * и администратором: администратора отличает наличие расписания.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $phone;

    #[ORM\Column(length: 100)]
    private string $firstName;

    #[ORM\Column(length: 100)]
    private string $lastName;

    #[ORM\OneToOne(mappedBy: 'owner', cascade: ['persist'])]
    private ?Schedule $schedule = null;

    public function __construct(string $phone, string $firstName, string $lastName)
    {
        $this->phone = $phone;
        $this->rename($firstName, $lastName);
    }

    public function rename(string $firstName, string $lastName): void
    {
        $this->firstName = $firstName;
        $this->lastName = $lastName;
    }

    public function becomeAdmin(?string $businessName): void
    {
        $this->schedule ??= new Schedule($this, $businessName);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getFullName(): string
    {
        return $this->firstName.' '.$this->lastName;
    }

    public function getSchedule(): ?Schedule
    {
        return $this->schedule;
    }

    public function getRoles(): array
    {
        return $this->schedule ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER'];
    }

    public function getUserIdentifier(): string
    {
        return $this->phone;
    }

    public function eraseCredentials(): void
    {
    }
}
