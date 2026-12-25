<?php

declare(strict_types=1);

namespace App\Entity;

use App\Booking\Slot;
use Doctrine\ORM\Mapping as ORM;

/**
 * One appointment. Times are stored in UTC.
 *
 * The unique index is the last line of defence against double booking. "active" is
 * true or NULL, never false: MySQL allows any number of NULLs in a unique index, so
 * a cancelled booking frees its slot but stays on record.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'one_active_booking_per_slot', columns: ['staff_id', 'starts_at', 'active'])]
class Booking
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column]
    private \DateTimeImmutable $endsAt;

    #[ORM\Column(nullable: true)]
    private ?bool $active = true;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    /** Only a hash is stored, so a copy of the database cannot cancel anything. */
    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private StaffMember $staff,
        Slot $slot,
        #[ORM\Column(length: 100)]
        private string $customerName,
        #[ORM\Column(length: 180)]
        private string $customerEmail,
        #[ORM\Column(length: 64)]
        private string $customerTimezone,
        #[ORM\Column(length: 500, nullable: true)]
        private ?string $note,
        #[\SensitiveParameter]
        string $token,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        $utc = new \DateTimeZone('UTC');
        $this->startsAt = $slot->start->setTimezone($utc);
        $this->endsAt = $slot->end->setTimezone($utc);
        $this->createdAt = $createdAt->setTimezone($utc);
        $this->tokenHash = self::hash($token);
    }

    public static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    public function cancel(\DateTimeImmutable $now): void
    {
        $this->active = null;
        $this->cancelledAt = $now->setTimezone(new \DateTimeZone('UTC'));
    }

    public function isActive(): bool
    {
        return true === $this->active;
    }

    public function canBeCancelled(\DateTimeImmutable $now): bool
    {
        return $this->isActive() && $this->startsAt > $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStaff(): StaffMember
    {
        return $this->staff;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function getCustomerName(): string
    {
        return $this->customerName;
    }

    public function getCustomerEmail(): string
    {
        return $this->customerEmail;
    }

    public function getCustomerTimezone(): \DateTimeZone
    {
        return new \DateTimeZone($this->customerTimezone);
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }
}
