<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Someone who can be booked. They sign in with their email address. */
#[ORM\Entity]
class StaffMember implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const array SLOT_LENGTHS = [15, 30, 45, 60];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private string $password = '';

    /** @var Collection<int, WorkingHours> */
    #[ORM\OneToMany(targetEntity: WorkingHours::class, mappedBy: 'staff', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['weekday' => 'ASC'])]
    private Collection $hours;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        /** The name in the booking address, such as "ana" in /book/ana. */
        #[ORM\Column(length: 60, unique: true)]
        private string $slug,
        #[ORM\Column(length: 180, unique: true)]
        private string $email,
        /** Working hours are in this time zone. */
        #[ORM\Column(length: 64)]
        private string $timezone,
        #[ORM\Column]
        private bool $admin = false,
        #[ORM\Column]
        private int $slotMinutes = 30,
    ) {
        $this->email = mb_strtolower($email);
        $this->hours = new ArrayCollection();
    }

    /** Opens one weekday, 1 for Monday to 7 for Sunday. Times are minutes after midnight. */
    public function open(int $weekday, int $opens, int $closes): void
    {
        $hours = $this->hoursOn($weekday);
        if (null === $hours) {
            $this->hours->add(new WorkingHours($this, $weekday, $opens, $closes));
        } else {
            $hours->change($opens, $closes);
        }
    }

    public function close(int $weekday): void
    {
        $hours = $this->hoursOn($weekday);
        if (null !== $hours) {
            $this->hours->removeElement($hours);
        }
    }

    public function hoursOn(int $weekday): ?WorkingHours
    {
        return $this->hours->findFirst(static fn (int $i, WorkingHours $h) => $h->getWeekday() === $weekday);
    }

    public function setSlotMinutes(int $minutes): void
    {
        if (!\in_array($minutes, self::SLOT_LENGTHS, true)) {
            throw new \InvalidArgumentException('Unknown appointment length.');
        }
        $this->slotMinutes = $minutes;
    }

    public function getSlotMinutes(): int
    {
        return $this->slotMinutes;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getTimezone(): \DateTimeZone
    {
        return new \DateTimeZone($this->timezone);
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function getUserIdentifier(): string
    {
        \assert('' !== $this->email);

        return $this->email;
    }

    public function getRoles(): array
    {
        return $this->admin ? ['ROLE_STAFF', 'ROLE_ADMIN'] : ['ROLE_STAFF'];
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hash): void
    {
        $this->password = $hash;
    }
}
